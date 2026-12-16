<?php

namespace App\Modules\Fiscal\Services;

use App\Modules\Fiscal\Data\ReceiverTaxProfile;
use App\Modules\Fiscal\Enums\DocumentType;
use App\Modules\Fiscal\Models\FiscalDocument;
use App\Modules\Fiscal\Models\FiscalSetting;
use App\Modules\Parties\Enums\IcmsTaxpayerIndicator;
use App\Modules\Parties\Support\StateRegistration;
use Illuminate\Support\Str;

/**
 * Regras da NF-e sobre o destinatário (contribuinte, inscrição estadual, consumidor final) e a coerência com CFOP e
 * natureza da operação. Valem para qualquer provedor. Nada é corrigido aqui: `problems` impede a emissão e `warnings`
 * pede a conferência de quem emite.
 */
class GoodsOperationRules
{
    public const DEFAULT_NATURE = 'Venda de mercadoria';

    /** UFs cuja SEFAZ recusa "contribuinte isento" (rejeição 805). */
    private const STATES_WITHOUT_EXEMPT = ['AM', 'BA', 'CE', 'GO', 'MG', 'MS', 'MT', 'PE', 'RN', 'SE'];

    /** CFOPs interestaduais de venda destinada a não contribuinte. */
    private const NON_TAXPAYER_CFOPS = ['6107', '6108'];

    /** @return array{problems: list<string>, warnings: list<string>} */
    public function check(FiscalDocument $document, FiscalSetting $setting): array
    {
        if ($document->type !== DocumentType::Nfe) {
            return ['problems' => [], 'warnings' => []];
        }

        $receiver = $document->receiver ?? [];
        $profile = ReceiverTaxProfile::fromReceiver($receiver);
        $state = Str::upper(trim((string) ($receiver['address']['state'] ?? '')));
        $issuerState = Str::upper(trim((string) ($setting->address['state'] ?? '')));
        $interstate = $state !== '' && $issuerState !== '' && $state !== $issuerState;
        $cfops = $this->cfops($document, $setting);
        $problems = $warnings = [];

        if ($profile->indicator === null) {
            $problems[] = 'Informe o indicador de contribuinte do ICMS do destinatário.';
        }

        if ($profile->finalConsumer === null) {
            $problems[] = 'Informe se a operação é com consumidor final.';
        }

        if ($profile->indicator === IcmsTaxpayerIndicator::Taxpayer && $profile->stateRegistration === null) {
            $problems[] = 'Destinatário contribuinte do ICMS: informe a inscrição estadual.';
        }

        if ($profile->indicator === IcmsTaxpayerIndicator::Exempt) {
            if ($profile->stateRegistration !== null) {
                $problems[] = 'Contribuinte isento não tem inscrição estadual: apague o número ou revise o indicador de contribuinte.';
            }

            if (in_array($state, self::STATES_WITHOUT_EXEMPT, true)) {
                $problems[] = "A SEFAZ de {$state} não aceita contribuinte isento de inscrição. Revise o indicador de contribuinte do destinatário.";
            } elseif ($state === 'SP') {
                $warnings[] = 'A SEFAZ de SP pode recusar contribuinte isento de inscrição (rejeição 805). Confira a classificação do destinatário.';
            }
        } elseif ($profile->indicator !== null && $profile->stateRegistration !== null && $state !== '' && ! StateRegistration::isValid($receiver['state_registration'] ?? null, $state)) {
            $problems[] = "A inscrição estadual do destinatário não é válida para {$state}. Confira o número e a UF do endereço.";
        }

        if ($profile->indicator === IcmsTaxpayerIndicator::NonTaxpayer) {
            if ($profile->finalConsumer === false) {
                $problems[] = 'Operação com não contribuinte exige consumidor final (rejeição 696 da SEFAZ). Revise o indicador de contribuinte ou o consumidor final, conforme a operação real.';
            }

            // O CFOP interno do item vira interestadual na emissão (5102 → 6102).
            if ($interstate && array_intersect($cfops, ['5101', '5102', '6101', '6102']) !== []) {
                $warnings[] = 'Venda interestadual a não contribuinte costuma usar CFOP 6107 ou 6108. Confira o CFOP com o contador.';
            }
        } elseif ($profile->indicator !== null && array_intersect($cfops, self::NON_TAXPAYER_CFOPS) !== []) {
            $problems[] = 'Os CFOPs 6107 e 6108 são de venda a não contribuinte, mas o destinatário está classificado como contribuinte.';
        }

        $consignment = array_values(array_filter($cfops, fn (string $cfop): bool => in_array(substr($cfop, 1), ['917', '918', '113', '114'], true)));

        if ($consignment !== [] && $profile->finalConsumer === true) {
            $warnings[] = 'CFOP '.implode(', ', $consignment).' é de consignação (mercadoria para revenda), mas a operação está marcada como consumidor final. Confira os dados.';
        }

        $other = array_values(array_filter($cfops, fn (string $cfop): bool => ! $this->isSale($cfop)));
        $nature = trim((string) ($document->tax_data['operation_nature'] ?? ''));

        if ($other !== [] && ($nature === '' || Str::startsWith(Str::lower($nature), 'venda')) && count($other) === count($cfops)) {
            $problems[] = 'CFOP '.implode(', ', $other).' não é de venda: informe a natureza da operação correspondente.';
        }

        return ['problems' => $problems, 'warnings' => $warnings];
    }

    public static function nature(FiscalDocument $document): string
    {
        return trim((string) ($document->tax_data['operation_nature'] ?? '')) ?: self::DEFAULT_NATURE;
    }

    /** @return list<string> */
    private function cfops(FiscalDocument $document, FiscalSetting $setting): array
    {
        $cfops = array_map(fn (array $item): string => (string) preg_replace('/\D+/', '', (string) (($item['cfop'] ?? null) ?: ($setting->product_defaults['cfop'] ?? ''))), $document->items);

        return array_values(array_unique(array_filter($cfops, fn (string $cfop): bool => strlen($cfop) === 4)));
    }

    /** Transferências, devoluções, remessas, bonificações e retornos não são venda. */
    private function isSale(string $cfop): bool
    {
        return preg_match('/^[567](15|2[01]|41|50|55[2-7]|60|66|9(?!22|3[23]))/', $cfop) !== 1;
    }
}
