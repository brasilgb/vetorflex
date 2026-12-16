<?php

namespace App\Modules\Fiscal\Services;

use App\Modules\Fiscal\Data\StateBenefitTable;
use Carbon\CarbonInterface;

/**
 * Tabelas estaduais de cBenef, uma por arquivo e versão. Atualizar a tabela de uma UF, ou incluir outra UF, é só
 * acrescentar o arquivo: vale a versão mais recente já publicada na data da emissão.
 */
class StateBenefitTables
{
    /** @var array<string, list<StateBenefitTable>> Da mais recente para a mais antiga. */
    private array $loaded = [];

    /** Nulo quando a UF ainda não tem tabela no sistema: nenhuma regra é presumida. */
    public function for(string $state, CarbonInterface $date): ?StateBenefitTable
    {
        foreach ($this->versions($state) as $table) {
            if ($table->availableFrom <= $date->toDateString()) {
                return $table;
            }
        }

        return null;
    }

    /** @return list<StateBenefitTable> */
    private function versions(string $state): array
    {
        if (preg_match('/^[A-Z]{2}$/', $state) !== 1) {
            return [];
        }

        return $this->loaded[$state] ??= array_map(
            fn (string $file): StateBenefitTable => StateBenefitTable::fromArray(json_decode((string) file_get_contents($file), true, flags: JSON_THROW_ON_ERROR)),
            array_reverse(glob(resource_path("fiscal/benefits/{$state}/*.json")) ?: []),
        );
    }
}
