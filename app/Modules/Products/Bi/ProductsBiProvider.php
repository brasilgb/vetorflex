<?php

namespace App\Modules\Products\Bi;

use App\Modules\Core\Bi\BiContext;
use App\Modules\Core\Bi\BiProvider;
use App\Modules\Core\Bi\BiSection;
use App\Modules\Core\Bi\BiSeries;
use App\Modules\Core\Commerce\CommercialMath;
use App\Modules\Products\Enums\ProductPermission;
use App\Modules\Products\Enums\ProductType;
use App\Modules\Products\Services\ProductIndicators;
use App\Modules\Sales\Enums\SaleOrderStatus;
use App\Modules\Sales\Enums\SalePermission;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Composição do catálogo. Saldo e reposição só com permissão de estoque do catálogo; valor do estoque só com
 * permissão de custo; produtos mais vendidos dependem de Vendas.
 */
class ProductsBiProvider implements BiProvider
{
    private const RANKING_SIZE = 8;

    public function __construct(private ProductIndicators $indicators) {}

    public function module(): string
    {
        return 'products';
    }

    public function title(): string
    {
        return 'Produtos';
    }

    public function permission(): string
    {
        return ProductPermission::View->value;
    }

    public function href(): string
    {
        return '/products';
    }

    public function section(BiContext $context): BiSection
    {
        $section = new BiSection($this);
        $id = $context->company->id;
        $products = fn (): Builder => DB::table('products')->where('products.company_id', $id);

        if (! $products()->exists()) {
            return $section->withoutData();
        }

        $period = $context->period;
        $canInventory = $context->can(ProductPermission::ViewInventory->value);
        $indicators = $this->indicators->for($context->company, $canInventory, $context->can(ProductPermission::ViewCost->value));

        $section
            ->metric('active', 'Produtos ativos', (int) $indicators['active'], href: '/products?active=1', direction: 'neutral', highlight: true)
            ->metric('inactive', 'Inativos', (int) $indicators['inactive'], href: '/products?active=0', direction: 'neutral')
            ->metric('new', 'Novos no período', $products()->whereBetween('created_at', $period->utcRange())->count(), $products()->whereBetween('created_at', $period->utcRange(true))->count(), highlight: true)
            ->series('new', 'Produtos cadastrados', $period, BiSeries::sum($products(), 'created_at', '1', $period, timestamp: true), BiSeries::sum($products(), 'created_at', '1', $period, true, true), 'number')
            ->ranking('by_type', 'Composição do catálogo', $products()->where('is_active', true)->groupBy('type')->selectRaw('type, count(*) as total')->orderByDesc('total')->get()
                ->map(fn (object $row): array => ['label' => ProductType::tryFrom((string) $row->type)?->label() ?? (string) $row->type, 'detail' => null, 'value' => (int) $row->total, 'href' => '/products?type='.$row->type])->values()->all(), 'number', 'bars')
            ->ranking('by_category', 'Produtos ativos por categoria', $products()->where('products.is_active', true)
                ->leftJoin('product_categories', 'product_categories.id', '=', 'products.product_category_id')
                ->groupBy('products.product_category_id', 'product_categories.name')
                ->selectRaw('products.product_category_id as category_id, product_categories.name, count(*) as total')
                ->orderByDesc('total')->orderBy('product_categories.name')->limit(self::RANKING_SIZE)->get()
                ->map(fn (object $row): array => ['label' => (string) ($row->name ?? 'Sem categoria'), 'detail' => null, 'value' => (int) $row->total, 'href' => $row->category_id === null ? null : "/products?category={$row->category_id}"])->values()->all(), 'number', 'bars');

        if ($canInventory) {
            $section
                ->metric('low', 'Abaixo do mínimo', (int) $indicators['low'], direction: 'down', href: '/products?stock=low')
                ->metric('out', 'Sem estoque', (int) $indicators['out'], direction: 'down', href: '/products?stock=out');

            if ((int) $indicators['low'] > 0) {
                $section->alert('warning', "{$indicators['low']} produto(s) abaixo do estoque mínimo precisam de reposição.", '/products?stock=low');
            }
        }

        if (array_key_exists('stock_value', $indicators)) {
            $section->metric('stock_value', 'Valor em estoque (custo cadastrado)', (string) $indicators['stock_value'], format: 'money', direction: 'neutral', hint: (int) $indicators['stock_without_cost'] > 0 ? "{$indicators['stock_without_cost']} item(ns) com saldo e sem custo ficaram fora do valor." : null);
        }

        if ($context->integrates('sales', SalePermission::ViewIndicators->value)) {
            $section->ranking('top_sold', 'Mais vendidos no período', $this->topSold($context), 'money');
        }

        return $section;
    }

    /** @return list<array{label: string, detail: string|null, value: string, href: string|null}> */
    private function topSold(BiContext $context): array
    {
        return array_values(DB::table('sale_order_items')->join('sale_orders', 'sale_orders.id', '=', 'sale_order_items.sale_order_id')
            ->leftJoin('product_variants', 'product_variants.id', '=', 'sale_order_items.product_variant_id')
            ->where('sale_orders.company_id', $context->company->id)
            ->whereIn('sale_orders.status', array_map(fn (SaleOrderStatus $status): string => $status->value, SaleOrderStatus::effective()))
            ->whereBetween('sale_orders.order_date', $context->period->dateRange())
            ->groupBy('sale_order_items.product_variant_id', 'product_variants.product_id', 'sale_order_items.description', 'sale_order_items.unit_code')
            ->selectRaw('product_variants.product_id, sale_order_items.description, sale_order_items.unit_code, sum(sale_order_items.quantity) as quantity, sum(sale_order_items.total) as value')
            ->orderByDesc('value')->orderBy('sale_order_items.description')->limit(self::RANKING_SIZE)->get()
            ->map(fn (object $row): array => [
                'label' => (string) $row->description,
                'detail' => BigDecimal::of((string) $row->quantity)->toScale(3, RoundingMode::HalfUp)->strippedOfTrailingZeros().' '.$row->unit_code,
                'value' => CommercialMath::money((string) $row->value),
                'href' => $row->product_id === null ? null : "/products/{$row->product_id}",
            ])->all());
    }
}
