<?php

namespace App\Modules\Core\Bi;

/**
 * Providers de indicadores registrados pelos módulos (tag `bi.providers`, em `AppServiceProvider`). Um módulo sem
 * provider simplesmente não aparece no BI.
 */
final class BiRegistry
{
    /** @var array<string, BiProvider> */
    private array $providers = [];

    /** @param  iterable<BiProvider>  $providers */
    public function __construct(iterable $providers)
    {
        foreach ($providers as $provider) {
            $this->providers[$provider->module()] = $provider;
        }
    }

    /** @return array<string, BiProvider> */
    public function all(): array
    {
        return $this->providers;
    }

    public function get(string $module): ?BiProvider
    {
        return $this->providers[$module] ?? null;
    }
}
