<?php

namespace App\Http\Controllers\RootAdmin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Company\StoreCompanyMemberRequest;
use App\Http\Requests\Company\UpdateCompanyMemberRoleRequest;
use App\Http\Requests\Company\UpdateCompanyMemberStatusRequest;
use App\Models\User;
use App\Modules\Tenancy\Enums\CompanyRole;
use App\Modules\Tenancy\Models\Company;
use App\Modules\Tenancy\Services\MemberAdministrationService;
use App\Modules\Tenancy\Services\MemberRegistrationService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;

/**
 * Usuários de uma empresa, administrados pelo RootAdmin na ficha da empresa (aba "Usuários e permissões").
 *
 * O RootAdmin não concede permissões de módulo (não tem vínculo na empresa) e não altera proprietários. Usa as mesmas
 * regras de cadastro, perfil, situação e redefinição de senha que a própria empresa.
 */
class CompanyMemberController extends Controller
{
    public function __construct(private MemberRegistrationService $registration, private MemberAdministrationService $administration) {}

    public function store(StoreCompanyMemberRequest $request, Company $company): RedirectResponse
    {
        $result = $this->registration->register(
            $company,
            $request->user(),
            null,
            (string) $request->validated('name'),
            (string) $request->validated('email'),
            CompanyRole::from((string) $request->validated('role')),
            $request->validated('password'),
        );
        $name = $result['user']->name;
        Inertia::flash('toast', ['type' => 'success', 'message' => $result['existing']
            ? "A conta de {$name} já existia na plataforma e foi vinculada a {$company->name}; a senha não mudou."
            : "Usuário {$name} cadastrado em {$company->name}."]);

        return back();
    }

    public function role(UpdateCompanyMemberRoleRequest $request, Company $company, User $member): RedirectResponse
    {
        $this->administration->changeRole($company, $request->user(), null, $member, CompanyRole::from((string) $request->validated('role')));
        Inertia::flash('toast', ['type' => 'success', 'message' => "Perfil de acesso de {$member->name} atualizado em {$company->name}."]);

        return back();
    }

    public function status(UpdateCompanyMemberStatusRequest $request, Company $company, User $member): RedirectResponse
    {
        $active = (bool) $request->validated('is_active');
        $this->administration->setActive($company, $request->user(), null, $member, $active);
        Inertia::flash('toast', ['type' => 'success', 'message' => $active
            ? "Vínculo de {$member->name} reativado em {$company->name}."
            : "Vínculo de {$member->name} desativado em {$company->name}. O acesso às demais empresas não muda."]);

        return back();
    }

    public function passwordReset(Request $request, Company $company, User $member): RedirectResponse
    {
        $this->administration->sendPasswordReset($company, $request->user(), null, $member);
        Inertia::flash('toast', ['type' => 'success', 'message' => "Enviamos o link de redefinição de senha para {$member->email}."]);

        return back();
    }
}
