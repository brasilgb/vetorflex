<?php

namespace App\Modules\Fiscal\Bi;

use App\Modules\Core\Bi\BiContext;
use App\Modules\Core\Bi\BiProvider;
use App\Modules\Core\Bi\BiSection;
use App\Modules\Core\Bi\BiSeries;
use App\Modules\Fiscal\Enums\DocumentType;
use App\Modules\Fiscal\Enums\FiscalPermission;
use App\Modules\Fiscal\Enums\FiscalStatus;
use App\Modules\Fiscal\Services\FiscalQueries;
use Illuminate\Support\Facades\DB;

/**
 * Documentos fiscais pelos estados reais gravados (`FiscalQueries`). Autorizados contam pela data de emissão;
 * pendentes e rejeitados são a situação atual, sem filtro de período.
 */
class FiscalBiProvider implements BiProvider
{
    public function __construct(private FiscalQueries $queries) {}

    public function module(): string
    {
        return 'fiscal';
    }

    public function title(): string
    {
        return 'Fiscal';
    }

    public function permission(): string
    {
        return FiscalPermission::View->value;
    }

    public function href(): string
    {
        return '/fiscal';
    }

    public function section(BiContext $context): BiSection
    {
        $section = new BiSection($this);
        $company = $context->company;

        if (! DB::table('fiscal_documents')->where('company_id', $company->id)->exists()) {
            return $section->withoutData();
        }

        $period = $context->period;
        $current = $this->queries->indicators($company, $period->start->startOfDay(), $period->end->endOfDay());
        $previous = $this->queries->indicators($company, $period->previousStart->startOfDay(), $period->previousEnd->endOfDay());
        $authorized = fn () => DB::table('fiscal_documents')->where('company_id', $company->id)->where('status', FiscalStatus::Authorized->value);

        $section
            ->metric('authorized_count', 'Documentos autorizados', $current['authorized_count'], $previous['authorized_count'], href: '/fiscal/documents?status=authorized', highlight: true)
            ->metric('authorized_total', 'Valor autorizado', $current['authorized_total'], $previous['authorized_total'], 'money', 'neutral', '/fiscal/documents?status=authorized', highlight: true)
            ->metric('submitted_count', 'Documentos transmitidos', $current['submitted_count'], $previous['submitted_count'], href: '/fiscal/documents')
            ->metric('cancelled_count', 'Cancelados no período', $current['cancelled_count'], $previous['cancelled_count'], direction: 'down', href: '/fiscal/documents?status=cancelled')
            ->metric('pending', 'Em processamento', $current['pending'], direction: 'down', href: '/fiscal/documents')
            ->metric('rejected', 'Rejeitados ou denegados', $current['rejected'], direction: 'down', href: '/fiscal/documents?status=rejected')
            ->series('authorized', 'Valor autorizado', $period, BiSeries::sum($authorized(), 'issued_at', 'total', $period, timestamp: true), BiSeries::sum($authorized(), 'issued_at', 'total', $period, true, true))
            ->ranking('by_status', 'Documentos por situação', array_map(
                fn (string $status, int $count): array => ['label' => FiscalStatus::tryFrom($status)?->label() ?? $status, 'detail' => null, 'value' => $count, 'href' => "/fiscal/documents?status={$status}"],
                array_keys($current['by_status']),
                array_values($current['by_status']),
            ), 'number', 'bars', hint: 'Situação atual de todos os documentos da empresa.')
            ->ranking('authorized_by_type', 'Valor autorizado por tipo', array_map(
                fn (string $type, array $row): array => ['label' => DocumentType::tryFrom($type)?->shortLabel() ?? $type, 'detail' => "{$row['count']} documento(s)", 'value' => $row['total'], 'href' => "/fiscal/documents?status=authorized&type={$type}"],
                array_keys($current['authorized_by_type']),
                array_values($current['authorized_by_type']),
            ), 'money', 'bars', hint: 'Documentos autorizados no período, por tipo.');

        if ($current['rejected'] > 0) {
            $section->alert('danger', "{$current['rejected']} documento(s) fiscal(is) rejeitado(s) ou denegado(s) precisam de correção.", '/fiscal/documents?status=rejected');
        }

        if ($current['pending'] > 0) {
            $section->alert('info', "{$current['pending']} documento(s) fiscal(is) aguardando retorno da SEFAZ ou do provedor.", '/fiscal/documents');
        }

        return $section;
    }
}
