<?php

namespace App\Modules\Core\Bi;

use App\Modules\Tenancy\Models\Company;

/**
 * O que um provider de indicadores pode considerar: a empresa, o período, os módulos habilitados para ela e as
 * permissões efetivas do usuário (já restritas aos módulos habilitados).
 */
final class BiContext
{
    /**
     * @param  list<string>  $modules
     * @param  list<string>  $permissions
     */
    public function __construct(
        public readonly Company $company,
        public readonly BiPeriod $period,
        public readonly array $modules,
        public readonly array $permissions,
    ) {}

    public function enabled(string $module): bool
    {
        return in_array($module, $this->modules, true);
    }

    public function can(string $permission): bool
    {
        return in_array($permission, $this->permissions, true);
    }

    /** Integração entre módulos: os dois habilitados e o usuário com a permissão do outro módulo. */
    public function integrates(string $module, string $permission): bool
    {
        return $this->enabled($module) && $this->can($permission);
    }

    public function today(): string
    {
        return now($this->company->timezone)->format('Y-m-d');
    }
}
