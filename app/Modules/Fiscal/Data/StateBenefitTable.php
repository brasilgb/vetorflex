<?php

namespace App\Modules\Fiscal\Data;

use Carbon\CarbonInterface;

/**
 * Uma versão da tabela estadual de cBenef (`resources/fiscal/benefits/{UF}/{versão}.json`), transcrita da publicação
 * oficial: códigos, CSTs aceitos, aplicação ao Simples Nacional e fim da vigência.
 *
 * @phpstan-type BenefitEntry array{csts: list<int>, simples: bool, until: string|null, basis: string|null, description: string, note: string|null}
 */
final readonly class StateBenefitTable
{
    /**
     * @param  array<string, string>  $requiredFrom  Início da obrigatoriedade por modelo (`nfe`, `nfce`).
     * @param  list<int>  $cstsWithBenefit
     * @param  list<int>  $cstsWithoutBenefit
     * @param  array<array-key, BenefitEntry>  $codes
     */
    public function __construct(
        public string $state,
        public string $version,
        public string $availableFrom,
        private array $requiredFrom,
        private array $cstsWithBenefit,
        private array $cstsWithoutBenefit,
        private array $codes,
    ) {}

    /** @param array<string, mixed> $data */
    public static function fromArray(array $data): self
    {
        return new self($data['state'], $data['version'], $data['available_from'], $data['required_from'], $data['csts_with_benefit'], $data['csts_without_benefit'], $data['codes']);
    }

    public function isRequired(string $documentType, CarbonInterface $date): bool
    {
        $from = $this->requiredFrom[$documentType] ?? null;

        return $from !== null && $date->toDateString() >= $from;
    }

    public function cstNeedsCode(int $cst): bool
    {
        return in_array($cst, $this->cstsWithBenefit, true);
    }

    public function cstRefusesCode(int $cst): bool
    {
        return in_array($cst, $this->cstsWithoutBenefit, true);
    }

    /** @return BenefitEntry|null */
    public function find(string $code): ?array
    {
        return $this->codes[$code] ?? null;
    }
}
