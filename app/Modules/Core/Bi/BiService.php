<?php

namespace App\Modules\Core\Bi;

use App\Modules\ModuleManager\Models\PlatformModule;
use App\Modules\Tenancy\Models\Company;
use App\Modules\Tenancy\Services\TenantContext;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;

/**
 * Monta as seções de BI do usuário na empresa ativa, na ordem do catálogo, e guarda cada seção em cache.
 *
 * A chave do cache separa empresa, módulo, período, módulos habilitados e permissões do usuário, de modo que
 * nenhum resultado é reaproveitado entre empresas ou entre usuários com acessos diferentes. Habilitar ou desabilitar
 * um módulo muda a chave; mudanças nos dados aparecem em até TTL segundos, ou imediatamente com "Atualizar dados"
 * (que troca a versão do cache da empresa).
 */
class BiService
{
    public const TTL = 300;

    /** Versão do formato das seções: mudar o formato exige trocar este valor, para não reaproveitar cache antigo. */
    private const FORMAT = 'v1';

    public function __construct(private BiRegistry $registry, private TenantContext $tenants) {}

    public function context(Request $request, BiPeriod $period): ?BiContext
    {
        $company = $this->tenants->activeCompany($request);

        if (! $company instanceof Company) {
            return null;
        }

        return new BiContext(
            $company,
            $period,
            array_values($this->tenants->enabledModules($request)->map(fn (PlatformModule $module): string => $module->identifier)->all()),
            $this->tenants->permissions($request),
        );
    }

    /** @return list<BiProvider> Providers que o usuário pode ver, na ordem do catálogo de módulos. */
    public function available(BiContext $context): array
    {
        return array_values(array_filter(
            array_map(fn (string $module): ?BiProvider => $this->registry->get($module), $context->modules),
            fn (?BiProvider $provider): bool => $provider !== null && $context->can($provider->permission()),
        ));
    }

    /** @return array<string, mixed>|null Seção do módulo, ou nulo quando o usuário não pode vê-la. */
    public function section(BiContext $context, string $module): ?array
    {
        foreach ($this->available($context) as $provider) {
            if ($provider->module() === $module) {
                return $this->cached($context, $provider);
            }
        }

        return null;
    }

    /** @return list<array<string, mixed>> */
    public function sections(BiContext $context): array
    {
        return array_map(fn (BiProvider $provider): array => $this->cached($context, $provider), $this->available($context));
    }

    public function refresh(Company $company): void
    {
        Cache::forever($this->versionKey($company), (string) now()->getTimestampMs());
    }

    /** @return array<string, mixed> */
    private function cached(BiContext $context, BiProvider $provider): array
    {
        $scope = hash('xxh128', implode(',', $context->modules).'|'.implode(',', $context->permissions));
        $version = (string) Cache::get($this->versionKey($context->company), '0');
        $key = 'bi:'.self::FORMAT.":{$context->company->id}:{$version}:{$provider->module()}:{$context->period->cacheKey()}:{$scope}";

        return Cache::remember($key, self::TTL, fn (): array => $provider->section($context)->toArray());
    }

    private function versionKey(Company $company): string
    {
        return "bi:version:{$company->id}";
    }
}
