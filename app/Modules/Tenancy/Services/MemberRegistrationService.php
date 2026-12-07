<?php

namespace App\Modules\Tenancy\Services;

use App\Models\User;
use App\Modules\Core\Services\AuditService;
use App\Modules\Tenancy\Enums\CompanyRole;
use App\Modules\Tenancy\Models\Company;
use App\Modules\Tenancy\Models\CompanyMembership;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Cadastro de usuários pela própria empresa, em "Usuários e permissões".
 *
 * Regras: o proprietário cadastra administradores e operadores; o administrador cadastra apenas operadores. Ninguém
 * cadastra proprietários nem concede o papel RootAdmin. O novo vínculo nasce sem permissões, concedidas depois pela
 * tela de permissões. Um e-mail que já tem conta na plataforma é apenas vinculado: nome e senha dessa conta não mudam.
 */
class MemberRegistrationService
{
    public function __construct(private AuditService $audit) {}

    /**
     * Papéis que o responsável pode atribuir. Sem vínculo (RootAdmin atuando pela ficha da empresa), administradores e
     * operadores; proprietários nunca são atribuídos por aqui.
     *
     * @return list<CompanyRole>
     */
    public function assignableRoles(?CompanyMembership $actor): array
    {
        return match (true) {
            $actor === null => [CompanyRole::Administrator, CompanyRole::Operator],
            $actor->isOwner() => [CompanyRole::Administrator, CompanyRole::Operator],
            $actor->role === CompanyRole::Administrator => [CompanyRole::Operator],
            default => [],
        };
    }

    /**
     * @return array{user: User, existing: bool}
     */
    public function register(Company $company, User $actorUser, ?CompanyMembership $actor, string $name, string $email, CompanyRole $role, ?string $password): array
    {
        if (! in_array($role, $this->assignableRoles($actor), true)) {
            throw ValidationException::withMessages(['role' => 'Você não pode cadastrar usuários com este papel.']);
        }

        return DB::transaction(function () use ($company, $actorUser, $name, $email, $role, $password): array {
            $user = User::query()->where('email', $email)->lockForUpdate()->first();
            $existing = $user !== null;

            if ($user !== null && CompanyMembership::query()->where('company_id', $company->id)->where('user_id', $user->id)->exists()) {
                throw ValidationException::withMessages(['email' => 'Este usuário já faz parte da empresa.']);
            }

            if ($user === null) {
                if ($password === null || $password === '') {
                    throw ValidationException::withMessages(['password' => 'Informe a senha do novo usuário.']);
                }

                $user = new User(['name' => $name, 'email' => $email, 'password' => $password]);
                $user->forceFill(['email_verified_at' => now()])->save();
            }

            $user->companies()->attach($company, ['role' => $role->value, 'is_active' => true, 'permissions' => []]);
            $this->audit->record('company.member_added', $company, $actorUser, $user, [
                'user_name' => $user->name,
                'email' => $user->email,
                'role' => $role->value,
                'existing_account' => $existing,
            ]);

            return ['user' => $user, 'existing' => $existing];
        });
    }
}
