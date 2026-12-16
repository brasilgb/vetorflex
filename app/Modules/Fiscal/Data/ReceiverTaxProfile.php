<?php

namespace App\Modules\Fiscal\Data;

use App\Modules\Parties\Enums\IcmsTaxpayerIndicator;
use App\Modules\Parties\Support\StateRegistration;

/**
 * Classificação do destinatário gravada na própria NF-e, independente do provedor. Campo nulo = não informado.
 *
 * Única presunção: CPF sem inscrição estadual e sem indicador é não contribuinte e consumidor final. CNPJ, ou qualquer
 * destinatário com inscrição, precisa ser classificado por quem emite.
 */
readonly class ReceiverTaxProfile
{
    private function __construct(
        public ?IcmsTaxpayerIndicator $indicator,
        public ?bool $finalConsumer,
        public ?string $stateRegistration,
    ) {}

    /** @param array<string, mixed> $receiver */
    public static function fromReceiver(array $receiver): self
    {
        $indicator = IcmsTaxpayerIndicator::tryFrom((int) ($receiver['icms_taxpayer_indicator'] ?? 0));
        $final = isset($receiver['final_consumer']) && $receiver['final_consumer'] !== '' ? (bool) $receiver['final_consumer'] : null;
        $registration = StateRegistration::digits($receiver['state_registration'] ?? null);
        $individual = strlen((string) preg_replace('/\D+/', '', (string) ($receiver['document'] ?? ''))) === 11;

        if ($indicator === null && $individual && $registration === null && ! StateRegistration::isExemptText($receiver['state_registration'] ?? null)) {
            $indicator = IcmsTaxpayerIndicator::NonTaxpayer;
            $final ??= true;
        }

        return new self($indicator, $final, $registration);
    }
}
