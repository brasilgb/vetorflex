<?php

namespace App\Modules\Payments\Bi;

use App\Modules\Core\Bi\BiContext;
use App\Modules\Core\Bi\BiProvider;
use App\Modules\Core\Bi\BiSection;
use App\Modules\Core\Bi\BiSeries;
use App\Modules\Core\Commerce\PaymentMethod;
use App\Modules\Payments\Enums\ChargeOrigin;
use App\Modules\Payments\Enums\PaymentPermission;
use App\Modules\Payments\Services\ChargeQueries;
use Illuminate\Support\Facades\DB;

/**
 * Cobranças pelos estados e transações reais (`ChargeQueries`). Recebido são as transações confirmadas pelo
 * provedor no período, descontados os estornos; não inclui baixas manuais do Financeiro.
 */
class PaymentsBiProvider implements BiProvider
{
    public function __construct(private ChargeQueries $queries) {}

    public function module(): string
    {
        return 'payments';
    }

    public function title(): string
    {
        return 'Pagamentos';
    }

    public function permission(): string
    {
        return PaymentPermission::View->value;
    }

    public function href(): string
    {
        return '/payments';
    }

    public function section(BiContext $context): BiSection
    {
        $section = new BiSection($this);
        $company = $context->company;

        if (! DB::table('payment_charges')->where('company_id', $company->id)->exists()) {
            return $section->withoutData();
        }

        $period = $context->period;
        $filters = fn (bool $previous): array => ['from' => $previous ? $period->previousFrom() : $period->from(), 'until' => $previous ? $period->previousUntil() : $period->until(), 'provider' => null, 'origin' => null];
        [$current, $previous] = [$this->queries->dashboard($company, $filters(false)), $this->queries->dashboard($company, $filters(true))];
        $transactions = fn () => DB::table('payment_transactions')->where('company_id', $company->id);

        $section
            ->metric('received', 'Recebido por cobranças', $current['received'], $previous['received'], 'money', href: '/payments/charges', highlight: true, hint: 'Transações confirmadas pelo provedor, descontados os estornos.')
            ->metric('issued', 'Cobranças emitidas', $current['issued'], $previous['issued'], href: '/payments/charges', highlight: true)
            ->metric('paid', 'Cobranças pagas', $current['paid'], $previous['paid'], href: '/payments/charges?status=paid')
            ->metric('collection_rate', 'Taxa de pagamento', $current['collection_rate'], $previous['collection_rate'], 'percent', hint: 'Cobranças pagas sobre as emitidas no período.')
            ->metric('pending', 'Em aberto', $current['pending'], format: 'money', direction: 'neutral', href: '/payments/charges?status=pending')
            ->metric('overdue', 'Vencidas', $current['overdue'], format: 'money', direction: 'down', href: '/payments/charges?status=overdue')
            ->series('received', 'Recebido por cobranças', $period, BiSeries::sum($transactions(), 'paid_at', 'amount - refunded_amount', $period, timestamp: true), BiSeries::sum($transactions(), 'paid_at', 'amount - refunded_amount', $period, true, true))
            ->ranking('by_method', 'Recebido por forma de pagamento', array_map(fn (array $row): array => ['label' => PaymentMethod::tryFrom($row['key'])?->label() ?? ($row['key'] === 'boleto' ? 'Boleto' : $row['key']), 'detail' => "{$row['count']} transação(ões)", 'value' => $row['total'], 'href' => null], $current['by_method']), 'money', 'bars')
            ->ranking('by_origin', 'Recebido por origem', array_map(fn (array $row): array => ['label' => ChargeOrigin::tryFrom($row['key'])?->label() ?? $row['key'], 'detail' => "{$row['count']} transação(ões)", 'value' => $row['total'], 'href' => null], $current['by_origin']), 'money', 'bars');

        if ($current['fees'] !== null) {
            $section->metric('fees', 'Tarifas do provedor', $current['fees'], format: 'money', direction: 'down');
        }

        if ((float) $current['overdue'] > 0) {
            $section->alert('warning', 'R$ '.number_format((float) $current['overdue'], 2, ',', '.').' em cobranças vencidas sem pagamento.', '/payments/charges?status=overdue');
        }

        if ($current['failures'] > 0) {
            $section->alert('danger', "{$current['failures']} falha(s) de cobrança ou de notificação do provedor para verificar.", '/payments');
        }

        return $section;
    }
}
