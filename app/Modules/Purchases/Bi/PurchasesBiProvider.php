<?php

namespace App\Modules\Purchases\Bi;

use App\Modules\Core\Bi\BiContext;
use App\Modules\Core\Bi\BiProvider;
use App\Modules\Core\Bi\BiSection;
use App\Modules\Core\Bi\BiSeries;
use App\Modules\Purchases\Enums\PurchaseOrderStatus;
use App\Modules\Purchases\Enums\PurchasePermission;
use App\Modules\Purchases\Services\PurchaseIndicators;
use Brick\Math\BigDecimal;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Compras sobre os indicadores do próprio módulo (`PurchaseIndicators`). Valores só com permissão de custo; sem ela,
 * a evolução e os rankings usam a quantidade de pedidos.
 */
class PurchasesBiProvider implements BiProvider
{
    /** Aumento de custo de aquisição, em %, que gera alerta. */
    private const COST_ALERT = 10;

    public function __construct(private PurchaseIndicators $indicators) {}

    public function module(): string
    {
        return 'purchases';
    }

    public function title(): string
    {
        return 'Compras';
    }

    public function permission(): string
    {
        return PurchasePermission::View->value;
    }

    public function href(): string
    {
        return '/purchases';
    }

    public function section(BiContext $context): BiSection
    {
        $section = new BiSection($this);
        $company = $context->company;

        if (! DB::table('purchase_orders')->where('company_id', $company->id)->exists()) {
            return $section->withoutData();
        }

        $period = $context->period;
        $canCost = $context->can(PurchasePermission::ViewCost->value);
        $data = $this->indicators->for($company, $period->from(), $period->until(), $canCost);
        $effective = fn (): Builder => DB::table('purchase_orders')->where('company_id', $company->id)
            ->whereIn('status', array_map(fn (PurchaseOrderStatus $status): string => $status->value, PurchaseOrderStatus::effective()));
        $previous = $effective()->whereBetween('order_date', $period->dateRange(true));

        $section
            ->metric('orders', 'Pedidos de compra', $data['orders_count'], (clone $previous)->count(), href: '/purchases/orders', direction: 'neutral', highlight: ! $canCost)
            ->metric('pending', 'Pedidos em aberto', $data['pending_count'], href: '/purchases/orders', direction: 'neutral')
            ->metric('late', 'Pedidos atrasados', $data['late_count'], href: '/purchases/orders', direction: 'down');

        if ($canCost) {
            $section
                ->metric('ordered', 'Total comprado', $data['ordered_value'], (string) BigDecimal::of((string) ((clone $previous)->sum('total') ?: '0'))->toScale(2), 'money', 'neutral', '/purchases/orders', highlight: true)
                ->metric('received', 'Recebido no período', $data['received_value'], format: 'money', direction: 'neutral', href: '/purchases/receipts')
                ->metric('returned', 'Devolvido a fornecedores', $data['returned_value'], format: 'money', direction: 'down', href: '/purchases/returns')
                ->series('ordered', 'Compras no período', $period, BiSeries::sum($effective(), 'order_date', 'total', $period), BiSeries::sum($effective(), 'order_date', 'total', $period, true));
            $increases = array_values(array_filter($data['cost_changes'], fn (array $row): bool => $row['variation'] !== null && BigDecimal::of($row['variation'])->isGreaterThanOrEqualTo(self::COST_ALERT)));
            $section->ranking('cost_changes', 'Variação do custo de aquisição', array_map(fn (array $row): array => [
                'label' => $row['description'],
                'detail' => 'de R$ '.number_format((float) $row['previous'], 2, ',', '.').' para R$ '.number_format((float) $row['current'], 2, ',', '.'),
                'value' => (string) $row['variation'],
                'href' => null,
            ], array_slice($data['cost_changes'], 0, 8)), 'percent', hint: 'Custo médio de aquisição no período comparado ao anterior.');

            if ($increases !== []) {
                $section->alert('warning', count($increases).' produto(s) com aumento de custo de aquisição de '.self::COST_ALERT.'% ou mais.', '/purchases');
            }
        } else {
            $section->series('orders', 'Pedidos no período', $period, BiSeries::sum($effective(), 'order_date', '1', $period), BiSeries::sum($effective(), 'order_date', '1', $period, true), 'number');
        }

        $section
            ->ranking('top_suppliers', 'Principais fornecedores', array_map(fn (array $row): array => ['label' => $row['name'], 'detail' => "{$row['orders']} pedido(s)", 'value' => $canCost ? $row['value'] : $row['orders'], 'href' => "/purchases/suppliers/{$row['supplier_profile_id']}"], $data['top_suppliers']), $canCost ? 'money' : 'number')
            ->ranking('top_products', 'Produtos mais comprados', array_map(fn (array $row): array => ['label' => $row['description'], 'detail' => self::quantity($row['quantity']).' '.$row['unit_code'], 'value' => $canCost ? $row['value'] : self::quantity($row['quantity']), 'href' => null], $data['top_products']), $canCost ? 'money' : 'quantity');

        if ($data['late_count'] > 0) {
            $section->alert('danger', "{$data['late_count']} pedido(s) de compra com entrega atrasada.", '/purchases/orders');
        }

        return $section;
    }

    private static function quantity(string $value): string
    {
        return (string) BigDecimal::of($value)->strippedOfTrailingZeros();
    }
}
