<?php

namespace App\Modules\Fiscal\Services;

use App\Modules\Fiscal\Enums\DocumentType;
use App\Modules\Fiscal\Models\FiscalDocument;
use App\Modules\Fiscal\Models\FiscalSetting;
use App\Modules\Products\Support\BenefitCode;
use Carbon\CarbonImmutable;
use Illuminate\Support\Str;

/**
 * Confere o cBenef de cada item da NF-e/NFC-e com a tabela da UF do emitente: exigência por CST e data, código da UF,
 * vigência, CST aceito e aplicação ao Simples Nacional. Vale para qualquer provedor.
 *
 * `issues` impede a emissão (só o que a regra publicada comprova) e `warnings` pede conferência. Nenhum código é
 * sugerido, nem pelo CFOP, e nada é exigido em UF sem tabela no sistema.
 *
 * @phpstan-type ItemIssue array{item: int, field: string, message: string}
 */
class FiscalBenefitValidator
{
    private const STATES = ['AC', 'AL', 'AM', 'AP', 'BA', 'CE', 'DF', 'ES', 'GO', 'MA', 'MG', 'MS', 'MT', 'PA', 'PB', 'PE', 'PI', 'PR', 'RJ', 'RN', 'RO', 'RR', 'RS', 'SC', 'SE', 'SP', 'TO'];

    /** CSOSN de isenção, imunidade e não tributação: a tabela oficial é por CST, então só pedem conferência. */
    private const CSOSN_TO_REVIEW = ['103', '300', '400'];

    public function __construct(private StateBenefitTables $tables) {}

    /** @return array{issues: list<ItemIssue>, warnings: list<string>} */
    public function check(FiscalDocument $document, FiscalSetting $setting): array
    {
        $issues = $warnings = [];

        if ($document->type === DocumentType::Nfse) {
            return ['issues' => [], 'warnings' => []];
        }

        $date = CarbonImmutable::now('America/Sao_Paulo');
        $state = Str::upper(trim((string) ($setting->address['state'] ?? '')));
        $table = $this->tables->for($state, $date);
        $simples = $setting->usesCsosn();

        foreach ($document->items as $index => $item) {
            $line = $index + 1;
            $code = BenefitCode::normalize($item['c_benef'] ?? null);
            $situation = trim((string) (($item['icms_situation'] ?? null) ?: ($setting->product_defaults['icms_situation'] ?? '')));
            $issue = function (string $message) use (&$issues, $index, $line): void {
                $issues[] = ['item' => $index, 'field' => 'c_benef', 'message' => "Item {$line} — {$message}"];
            };

            if ($table === null) {
                if ($code !== null) {
                    $warnings[] = "Item {$line} — o sistema ainda não tem a tabela de cBenef da UF do emitente".($state === '' ? '' : " ({$state})").": confira o código {$code} com o contador.";
                }

                continue;
            }

            // Sem CST/CSOSN, a falta dele já é uma pendência do item.
            if ($situation === '') {
                continue;
            }

            if ($code === null) {
                if (! $table->isRequired($document->type->value, $date)) {
                    continue;
                }

                if (! $simples && $table->cstNeedsCode((int) $situation)) {
                    $issue('Código de benefício fiscal não informado para a tributação selecionada.');
                } elseif ($simples && in_array($situation, self::CSOSN_TO_REVIEW, true)) {
                    $warnings[] = "Item {$line} — {$state} exige o código de benefício fiscal (cBenef) também do Simples Nacional em operações com isenção ou não incidência. Confira o CSOSN {$situation} com o contador.";
                }

                continue;
            }

            if (! $simples && $table->cstRefusesCode((int) $situation)) {
                $issue("O CST {$situation} não usa código de benefício fiscal em {$state}. Apague o código ou revise o CST.");

                continue;
            }

            $entry = $table->find($code);

            if ($entry === null) {
                $prefix = substr($code, 0, 2);

                // Código novo pode ainda não estar na versão da tabela; código de outra UF nunca vale.
                if ($code === BenefitCode::NONE || $prefix !== $state) {
                    $issue("O código de benefício fiscal {$code} não é de {$state}, UF do emitente".(in_array($prefix, self::STATES, true) && $prefix !== $state ? " (é de {$prefix})" : '').'.');
                } else {
                    $warnings[] = "Item {$line} — o código {$code} não consta na tabela de cBenef de {$state} disponível no sistema (versão {$table->version}). Confira na tabela vigente da SEFAZ.";
                }

                continue;
            }

            if ($entry['until'] !== null && $date->toDateString() > $entry['until']) {
                $issue("O código de benefício fiscal {$code} deixou de valer em ".CarbonImmutable::parse($entry['until'])->format('d/m/Y').'.');

                continue;
            }

            if ($simples) {
                if (! $entry['simples']) {
                    $issue("O código de benefício fiscal {$code} não se aplica ao Simples Nacional.");
                }
            } elseif (! in_array((int) $situation, $entry['csts'], true)) {
                $accepted = implode(', ', array_map(fn (int $cst): string => sprintf('%02d', $cst), $entry['csts']));
                $issue("O código de benefício fiscal {$code} não vale para o CST {$situation} (aceita: {$accepted}).");
            }

            if ($entry['note'] !== null && $entry['until'] === null) {
                $warnings[] = "Item {$line} — {$code}: ".Str::finish($entry['note'], '.');
            }
        }

        return ['issues' => $issues, 'warnings' => array_values(array_unique($warnings))];
    }
}
