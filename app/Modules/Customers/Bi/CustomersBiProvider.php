<?php

namespace App\Modules\Customers\Bi;

use App\Modules\Core\Bi\BiContext;
use App\Modules\Core\Bi\BiProvider;
use App\Modules\Core\Bi\BiSection;
use App\Modules\Core\Bi\BiSeries;
use App\Modules\Core\Commerce\CommercialMath;
use App\Modules\Customers\Enums\CustomerPermission;
use App\Modules\Parties\Models\PartyRole;
use App\Modules\Sales\Enums\SaleOrderStatus;
use App\Modules\Sales\Enums\SalePermission;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Carteira de clientes. A data de entrada é a do vínculo de cliente (uma pessoa já cadastrada como fornecedor passa a
 * contar como cliente quando recebe esse papel). Recorrência, ranking e clientes sem comprar dependem de Vendas.
 */
class CustomersBiProvider implements BiProvider
{
    private const RANKING_SIZE = 5;

    private const INACTIVE_DAYS = 90;

    public function module(): string
    {
        return 'customers';
    }

    public function title(): string
    {
        return 'Clientes';
    }

    public function permission(): string
    {
        return CustomerPermission::View->value;
    }

    public function href(): string
    {
        return '/customers';
    }

    public function section(BiContext $context): BiSection
    {
        $section = new BiSection($this);
        $id = $context->company->id;
        $roles = fn (): Builder => DB::table('party_roles')->where('party_roles.company_id', $id)->where('party_roles.role', PartyRole::CUSTOMER);

        if (! $roles()->exists()) {
            return $section->withoutData();
        }

        $period = $context->period;
        [, $until] = $period->utcRange();
        [, $previousUntil] = $period->utcRange(true);
        $status = fn (bool $active): int => $roles()->join('parties', 'parties.id', '=', 'party_roles.party_id')->where('parties.is_active', $active)->count();

        $section
            ->metric('portfolio', 'Clientes na carteira', $roles()->where('created_at', '<=', $until)->count(), $roles()->where('created_at', '<=', $previousUntil)->count(), href: '/customers', highlight: true)
            ->metric('new', 'Novos clientes', $roles()->whereBetween('created_at', $period->utcRange())->count(), $roles()->whereBetween('created_at', $period->utcRange(true))->count(), href: '/customers', highlight: true)
            ->metric('active', 'Ativos', $status(true), href: '/customers?active=1', direction: 'neutral')
            ->metric('inactive', 'Inativos', $status(false), href: '/customers?active=0', direction: 'neutral')
            ->series('new', 'Novos clientes', $period, BiSeries::sum($roles(), 'created_at', '1', $period, timestamp: true), BiSeries::sum($roles(), 'created_at', '1', $period, true, true), 'number');

        if (! $context->integrates('sales', SalePermission::ViewIndicators->value)) {
            return $section->note('Recorrência, ranking e clientes sem comprar aparecem quando Vendas estiver habilitado e você tiver acesso aos indicadores de vendas.');
        }

        return $this->withSales($section, $context);
    }

    private function withSales(BiSection $section, BiContext $context): BiSection
    {
        $id = $context->company->id;
        $effective = array_map(fn (SaleOrderStatus $status): string => $status->value, SaleOrderStatus::effective());
        $orders = fn (bool $previous = false): Builder => DB::table('sale_orders')->where('sale_orders.company_id', $id)->whereIn('sale_orders.status', $effective)
            ->whereNotNull('sale_orders.customer_party_id')->whereBetween('sale_orders.order_date', $context->period->dateRange($previous));
        $buyers = fn (bool $previous = false): int => $orders($previous)->distinct()->count('sale_orders.customer_party_id');
        $recurring = fn (bool $previous = false): int => DB::query()->fromSub($orders($previous)->select('sale_orders.customer_party_id')->groupBy('sale_orders.customer_party_id')->havingRaw('count(*) > 1'), 'recurring')->count();
        $rate = fn (int $recurring, int $buyers): ?string => $buyers === 0 ? null : (string) BigDecimal::of($recurring)->multipliedBy(100)->dividedBy($buyers, 1, RoundingMode::HalfUp);
        [$current, $previous] = [$buyers(), $buyers(true)];
        $today = CarbonImmutable::parse($context->today());
        $lapsed = DB::query()->fromSub(
            DB::table('sale_orders')->where('company_id', $id)->whereIn('status', $effective)->whereNotNull('customer_party_id')
                ->where('order_date', '>=', $today->subDays(365)->format('Y-m-d'))
                ->select('customer_party_id')->groupBy('customer_party_id')
                ->havingRaw('max(order_date) < ?', [$today->subDays(self::INACTIVE_DAYS)->format('Y-m-d')]),
            'lapsed',
        )->count();

        $section
            ->metric('buyers', 'Clientes que compraram', $current, $previous, href: '/sales/orders')
            ->metric('recurrence', 'Recorrência', $rate($recurring(), $current), $rate($recurring(true), $previous), 'percent', hint: 'Clientes com mais de uma venda no período sobre os clientes que compraram.')
            ->ranking('top_customers', 'Clientes que mais compraram', $orders()->join('parties', 'parties.id', '=', 'sale_orders.customer_party_id')
                ->groupBy('sale_orders.customer_party_id', 'parties.name')
                ->selectRaw('sale_orders.customer_party_id as id, parties.name, count(*) as orders, sum(sale_orders.total) as value')
                ->orderByDesc('value')->orderBy('parties.name')->limit(self::RANKING_SIZE)->get()
                ->map(fn (object $row): array => ['label' => (string) $row->name, 'detail' => "{$row->orders} venda(s)", 'value' => CommercialMath::money((string) $row->value), 'href' => "/customers/{$row->id}"])->values()->all());

        if ($lapsed > 0) {
            $section->alert('warning', "{$lapsed} cliente(s) compraram no último ano, mas não compram há mais de ".self::INACTIVE_DAYS.' dias.', '/customers');
        }

        return $section;
    }
}
