<?php

namespace App\Modules\Tenancy\Services;

use App\Models\User;
use App\Modules\Core\Services\AuditService;
use App\Modules\Tenancy\Enums\CompanyRole;
use App\Modules\Tenancy\Models\Company;
use App\Modules\Tenancy\Models\CompanyMembership;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Password;
use Illuminate\Validation\ValidationException;

/**
 * Perfil de acesso e situação do vínculo de um usuário com a empresa, e o link de redefinição de senha.
 *
 * Regras: o vínculo é sempre local à empresa; desativar um vínculo não altera os demais. A autorização segue
 * {@see MemberPermissionService::canManage()}. O RootAdmin, atuando pela ficha da empresa, não tem vínculo próprio: pode
 * alterar qualquer membro que não seja proprietário. A empresa mantém sempre um administrador ativo.
 */
class MemberAdministrationService
{
    public function __construct(private AuditService $audit, private MemberPermissionService $permissions, private MemberRegistrationService $registration) {}

    /**
     * @return list<CompanyRole>
     */
    public function assignableRoles(?CompanyMembership $actor): array
    {
        return $this->registration->assignableRoles($actor);
    }

    public function changeRole(Company $company, User $actorUser, ?CompanyMembership $actor, User $target, CompanyRole $role): void
    {
        DB::transaction(function () use ($company, $actorUser, $actor, $target, $role): void {
            $this->lockCompany($company);
            $membership = $this->lockedMembership($company, $target);
            $this->authorize($actor, $actorUser, $membership, $target);

            if (! in_array($role, $this->assignableRoles($actor), true)) {
                throw ValidationException::withMessages(['role' => 'Você não pode atribuir este perfil.']);
            }

            if ($membership->role === $role) {
                return;
            }

            $loosesAdministration = $this->isAdministrative($membership->role) && ! $this->isAdministrative($role);

            if ($loosesAdministration) {
                $this->guardLastAdministrator($company, $membership);
            }

            $from = $membership->role;
            $membership->role = $role;
            $membership->save();

            $this->audit->record('company.member_role_changed', $company, $actorUser, $target, [
                'user_name' => $target->name,
                'from' => $from->value,
                'to' => $role->value,
            ]);
        });
    }

    public function setActive(Company $company, User $actorUser, ?CompanyMembership $actor, User $target, bool $active): void
    {
        DB::transaction(function () use ($company, $actorUser, $actor, $target, $active): void {
            $this->lockCompany($company);
            $membership = $this->lockedMembership($company, $target);
            $this->authorize($actor, $actorUser, $membership, $target);

            if ($membership->is_active === $active) {
                return;
            }

            if (! $active && $this->isAdministrative($membership->role)) {
                $this->guardLastAdministrator($company, $membership);
            }

            $membership->is_active = $active;
            $membership->save();

            $this->audit->record($active ? 'company.member_activated' : 'company.member_deactivated', $company, $actorUser, $target, [
                'user_name' => $target->name,
                'role' => $membership->role->value,
            ]);
        });
    }

    public function canRemove(CompanyMembership $actor, User $actorUser, CompanyMembership $membership, User $target): bool
    {
        return ! $target->is_root_admin && $this->permissions->canManage($actor, $actorUser, $membership, $target);
    }

    public function remove(Company $company, User $actorUser, CompanyMembership $actor, User $target): void
    {
        DB::transaction(function () use ($company, $actorUser, $actor, $target): void {
            $this->lockCompany($company);
            $membership = $this->lockedMembership($company, $target);
            $target->refresh();

            if (! $this->canRemove($actor, $actorUser, $membership, $target)) {
                throw ValidationException::withMessages(['member' => 'Você não pode excluir este usuário da empresa.']);
            }

            if ($membership->is_active && $this->isAdministrative($membership->role)) {
                $this->guardLastAdministrator($company, $membership);
            }

            $membership->delete();

            $this->audit->record('company.member_removed', $company, $actorUser, $target, [
                'user_name' => $target->name,
                'role' => $membership->role->value,
            ]);
        });
    }

    /**
     * Envia o link de redefinição de senha ao próprio e-mail do usuário. Quem administra não define a senha de terceiros.
     */
    public function sendPasswordReset(Company $company, User $actorUser, ?CompanyMembership $actor, User $target): void
    {
        $membership = $this->lockedMembership($company, $target);
        $this->authorize($actor, $actorUser, $membership, $target);

        $status = Password::broker()->sendResetLink(['email' => $target->email]);

        if ($status !== Password::RESET_LINK_SENT) {
            throw ValidationException::withMessages(['member' => __($status)]);
        }

        $this->audit->record('company.member_password_reset_sent', $company, $actorUser, $target, ['user_name' => $target->name]);
    }

    private function lockCompany(Company $company): void
    {
        Company::query()->whereKey($company->id)->lockForUpdate()->firstOrFail();
    }

    private function lockedMembership(Company $company, User $target): CompanyMembership
    {
        $membership = CompanyMembership::query()
            ->where('company_id', $company->id)
            ->where('user_id', $target->id)
            ->lockForUpdate()
            ->first();

        if ($membership === null) {
            throw new ModelNotFoundException('Vínculo inexistente nesta empresa.');
        }

        return $membership;
    }

    private function authorize(?CompanyMembership $actor, User $actorUser, CompanyMembership $membership, User $target): void
    {
        $allowed = $actor === null
            ? $membership->role !== CompanyRole::Owner
            : $this->permissions->canManage($actor, $actorUser, $membership, $target);

        if (! $allowed) {
            throw ValidationException::withMessages(['member' => 'Você não pode alterar este usuário.']);
        }
    }

    private function isAdministrative(CompanyRole $role): bool
    {
        return in_array($role, [CompanyRole::Owner, CompanyRole::Administrator], true);
    }

    /**
     * Impede deixar a empresa sem nenhum proprietário ou administrador ativo.
     */
    private function guardLastAdministrator(Company $company, CompanyMembership $membership): void
    {
        $others = CompanyMembership::query()
            ->where('company_id', $company->id)
            ->where('is_active', true)
            ->whereIn('role', [CompanyRole::Owner->value, CompanyRole::Administrator->value])
            ->where('user_id', '!=', $membership->user_id)
            ->count();

        if ($others === 0) {
            throw ValidationException::withMessages(['member' => 'Mantenha ao menos um administrador ativo na empresa.']);
        }
    }
}
