<?php

namespace App\Modules\Sales\Bi;

use App\Modules\Core\Bi\BiContext;
use App\Modules\Core\Bi\BiProvider;
use App\Modules\Core\Bi\BiSection;
use App\Modules\Core\Bi\BiSeries;
use App\Modules\Core\Commerce\CommercialMath;
use App\Modules\Customers\Enums\CustomerPermission;
use App\Modules\Sales\Enums\SaleOrderStatus;
use App\Modules\Sales\Enums\SalePermission;
use App\Modules\Sales\Services\SaleIndicators;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Vendas sobre os indicadores do próprio módulo (`SaleIndicators`). Valor vendido é o total das vendas efetivas
 * (confirmadas em diante, sem canceladas e rascunhos) pela data da venda; não é valor recebido, que pertence ao
 * Financeiro. Vendas do PDV também geram vendas aqui; por isso Vendas e PDV nunca são somados no painel.
 */
class SalesBiProvider implements BiProvider
{
    /** Queda, em %, em relação ao período anterior que gera alerta. */
    private const DROP_ALERT = 20;

    public function __construct(private SaleIndicators $indicators) {}

    public function module(): string
    {
        return 'sales';
    }

    public function title(): string
    {
        return 'Vendas';
    }

    public function permission(): string
    {
        return SalePermission::ViewIndicators->value;
    }

    public function href(): string
    {
        return '/sales';
    }

    public function section(BiContext $context): BiSection
    {
        $section = new BiSection($this);
        $company = $context->company;

        if (! DB::table('sale_orders')->where('company_id', $company->id)->exists()) {
            return $section->withoutData();
        }

        $period = $context->period;
        $data = $this->indicators->for($company, $period->from(), $period->until(), $context->can(SalePermission::ViewMargin->value));
        $effective = fn (): Builder => DB::table('sale_orders')->where('company_id', $company->id)
            ->whereIn('status', array_map(fn (SaleOrderStatus $status): string => $status->value, SaleOrderStatus::effective()));
        $previous = $effective()->whereBetween('order_date', $period->dateRange(true))->selectRaw('count(*) as orders, coalesce(sum(total), 0) as sold')->first();
        $previousCount = (int) ($previous->orders ?? 0);
        $previousSold = CommercialMath::money((string) ($previous->sold ?? '0'));
        $previousCancelled = DB::table('sale_orders')->where('company_id', $company->id)->where('status', SaleOrderStatus::Cancelled->value)->whereBetween('order_date', $period->dateRange(true))->count();
        $previousTicket = $previousCount === 0 ? null : (string) BigDecimal::of($previousSold)->dividedBy($previousCount, 2, RoundingMode::HalfUp);

        $section
            ->metric('sold', 'Valor vendido', $data['sold_value'], $previousSold, 'money', href: '/sales/orders', highlight: true, hint: 'Vendas efetivas pela data da venda. Não é o valor recebido.')
            ->metric('orders', 'Vendas', $data['orders_count'], $previousCount, href: '/sales/orders', highlight: true)
            ->metric('ticket', 'Ticket médio', $data['average_ticket'], $previousTicket, 'money')
            ->metric('returned', 'Devoluções', $data['returned_value'], format: 'money', direction: 'down', href: '/sales/returns')
            ->metric('cancelled', 'Cancelamentos', $data['cancelled_count'], $previousCancelled, direction: 'down', href: '/sales/orders?status=cancelled')
            ->metric('pending', 'Vendas a atender', $data['pending_count'], href: '/sales/fulfillments', direction: 'neutral')
            ->metric('conversion', 'Conversão de orçamentos', $data['conversion_rate'], format: 'percent', href: '/sales/quotes', hint: "{$data['quotes_issued']} orçamento(s) emitido(s) no período.")
            ->series('sold', 'Valor vendido', $period, BiSeries::sum($effective(), 'order_date', 'total', $period), BiSeries::sum($effective(), 'order_date', 'total', $period, true));

        if ($data['margin'] !== null) {
            $section->metric('margin', 'Margem bruta', $data['margin']['percent'], format: 'percent', hint: 'Receita dos atendimentos menos o custo histórico, descontadas as devoluções.'.($data['margin']['items_without_cost'] > 0 ? " {$data['margin']['items_without_cost']} item(ns) sem custo ficaram fora do cálculo." : ''));
        }

        $linkCustomers = $context->integrates('customers', CustomerPermission::View->value);
        $section
            ->ranking('top_products', 'Produtos mais vendidos', array_map(fn (array $row): array => ['label' => (string) $row['description'], 'detail' => BigDecimal::of($row['quantity'])->strippedOfTrailingZeros().' '.$row['unit_code'], 'value' => $row['value'], 'href' => null], $data['top_products']))
            ->ranking('top_customers', 'Clientes que mais compraram', array_map(fn (array $row): array => ['label' => $row['name'] ?: 'Cliente', 'detail' => "{$row['orders']} venda(s)", 'value' => $row['value'], 'href' => $linkCustomers ? "/customers/{$row['customer_party_id']}" : null], $data['top_customers']));

        if (count($data['by_seller']) > 1) {
            $section->ranking('by_seller', 'Vendas por vendedor', array_map(fn (array $row): array => ['label' => $row['name'], 'detail' => "{$row['orders']} venda(s)", 'value' => $row['value'], 'href' => null], $data['by_seller']));
        }

        $variation = BiSeries::variation($data['sold_value'], $previousSold);

        if ($variation !== null && BigDecimal::of($variation)->isLessThanOrEqualTo(-self::DROP_ALERT)) {
            $section->alert('warning', 'Vendas '.number_format(abs((float) $variation), 1, ',', '.').'% abaixo do período anterior.', '/sales');
        }

        return $section;
    }
}
