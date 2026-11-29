<?php

namespace App\Modules\Finance\Bi;

use App\Modules\Core\Bi\BiContext;
use App\Modules\Core\Bi\BiProvider;
use App\Modules\Core\Bi\BiSection;
use App\Modules\Core\Bi\BiSeries;
use App\Modules\Core\Commerce\CommercialMath;
use App\Modules\Finance\Enums\FinancePermission;
use App\Modules\Finance\Enums\TitleKind;
use App\Modules\Finance\Queries\FinanceDashboard;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Financeiro sobre a visão do próprio módulo (`FinanceDashboard`). Realizado são as baixas efetivas (descontados
 * estornos), previsto são os títulos em aberto e vencido é o aberto com vencimento passado; os três nunca são
 * somados entre si, nem com o faturamento de Vendas.
 */
class FinanceBiProvider implements BiProvider
{
    public function __construct(private FinanceDashboard $dashboard) {}

    public function module(): string
    {
        return 'finance';
    }

    public function title(): string
    {
        return 'Financeiro';
    }

    public function permission(): string
    {
        return FinancePermission::ViewDashboard->value;
    }

    public function href(): string
    {
        return '/finance';
    }

    public function section(BiContext $context): BiSection
    {
        $section = new BiSection($this);
        $company = $context->company;

        if (! DB::table('finance_titles')->where('company_id', $company->id)->exists() && ! DB::table('finance_movements')->where('company_id', $company->id)->exists()) {
            return $section->withoutData();
        }

        $period = $context->period;
        $data = $this->dashboard->for($company, $period->from(), $period->until(), null);
        $previous = $this->dashboard->realized($company, $period->previousFrom(), $period->previousUntil(), null);
        $default = BigDecimal::of($data['to_receive'])->isPositive()
            ? (string) BigDecimal::of($data['overdue_receivable'])->multipliedBy(100)->dividedBy($data['to_receive'], 1, RoundingMode::HalfUp) : null;
        $settlements = fn (TitleKind $kind): Builder => DB::table('finance_movements')
            ->join('finance_settlements', 'finance_settlements.id', '=', 'finance_movements.finance_settlement_id')
            ->join('finance_titles', 'finance_titles.id', '=', 'finance_settlements.finance_title_id')
            ->where('finance_movements.company_id', $company->id)->where('finance_movements.is_operational', true)
            ->where('finance_titles.kind', $kind->value);

        $receivables = $context->can(FinancePermission::ViewReceivables->value) ? '/finance/receivables' : null;
        $payables = $context->can(FinancePermission::ViewPayables->value) ? '/finance/payables' : null;
        $overdue = fn (?string $href): ?string => $href === null ? null : "{$href}?status=overdue";

        $section
            ->metric('received', 'Recebido', $data['received'], $previous['income'], 'money', href: '/finance/movements', highlight: true, hint: 'Baixas efetivas de contas a receber no período, descontados os estornos.')
            ->metric('paid', 'Pago', $data['paid'], $previous['expense'], 'money', 'down', '/finance/movements', highlight: true)
            ->metric('result', 'Resultado realizado', $data['result'], CommercialMath::money(BigDecimal::of($previous['income'])->minus($previous['expense'])), 'money', hint: 'Recebido menos pago no período.')
            ->metric('balance', 'Saldo disponível', $data['available_balance'], format: 'money', direction: 'neutral', href: '/finance/accounts')
            ->metric('to_receive', 'A receber (em aberto)', $data['to_receive'], format: 'money', direction: 'neutral', href: $receivables)
            ->metric('to_pay', 'A pagar (em aberto)', $data['to_pay'], format: 'money', direction: 'neutral', href: $payables)
            ->metric('overdue_receivable', 'Recebíveis vencidos', $data['overdue_receivable'], format: 'money', direction: 'down', href: $overdue($receivables))
            ->metric('overdue_payable', 'Contas vencidas a pagar', $data['overdue_payable'], format: 'money', direction: 'down', href: $overdue($payables))
            ->metric('default_rate', 'Inadimplência', $default, format: 'percent', direction: 'down', hint: 'Recebíveis vencidos sobre o total a receber em aberto.')
            ->series('realized', 'Recebido e pago', $period,
                BiSeries::sum($settlements(TitleKind::Receivable), 'finance_movements.occurred_at', 'finance_movements.amount', $period),
                BiSeries::sum($settlements(TitleKind::Receivable), 'finance_movements.occurred_at', 'finance_movements.amount', $period, true),
                'money',
                ['primary' => 'Recebido', 'label' => 'Pago', 'values' => BiSeries::sum($settlements(TitleKind::Payable), 'finance_movements.occurred_at', '-finance_movements.amount', $period)],
            )
            ->ranking('expenses_by_category', 'Despesas pagas por categoria', array_map(fn (array $row): array => ['label' => $row['category'], 'detail' => null, 'value' => $row['total'], 'href' => null], array_slice($data['expenses_by_category'], 0, 8)), 'money', 'bars')
            ->ranking('projection', 'Projeção dos próximos 30 dias', array_map(fn (array $row): array => [
                'label' => $row['label'],
                'detail' => 'Entradas R$ '.number_format((float) $row['forecast_in'], 2, ',', '.').' · saídas R$ '.number_format((float) $row['forecast_out'], 2, ',', '.'),
                'value' => $row['balance'],
                'href' => '/finance/cash-flow',
            ], $data['projection']['rows']), 'money', hint: 'Saldo projetado ao fim de cada semana pelos títulos em aberto.')
            ->ranking('next_due', 'Próximos vencimentos', array_map(fn (array $row): array => [
                'label' => $row['description'],
                'detail' => ($row['kind'] === TitleKind::Receivable->value ? 'A receber' : 'A pagar').' · '.implode('/', array_reverse(explode('-', $row['due_date']))).($row['party_name'] ? ' · '.$row['party_name'] : ''),
                'value' => $row['open'],
                'href' => "/finance/titles/{$row['id']}",
            ], $data['next_due']), 'money');

        foreach ([['overdue_receivable', 'danger', 'em recebíveis vencidos', $overdue($receivables)], ['overdue_payable', 'danger', 'em contas a pagar vencidas', $overdue($payables)], ['due_soon_payable', 'warning', 'em contas a pagar vencem nos próximos 7 dias', $payables], ['due_soon_receivable', 'info', 'a receber vencem nos próximos 7 dias', $receivables]] as [$key, $level, $text, $href]) {
            if (BigDecimal::of($data[$key])->isPositive()) {
                $section->alert($level, 'R$ '.number_format((float) $data[$key], 2, ',', '.')." {$text}.", $href);
            }
        }

        return $section;
    }
}
