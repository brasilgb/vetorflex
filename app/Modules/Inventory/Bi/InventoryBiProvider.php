<?php

namespace App\Modules\Inventory\Bi;

use App\Modules\Core\Bi\BiContext;
use App\Modules\Core\Bi\BiProvider;
use App\Modules\Core\Bi\BiSection;
use App\Modules\Core\Bi\BiSeries;
use App\Modules\Inventory\Enums\InventoryPermission;
use App\Modules\Inventory\Enums\MovementType;
use App\Modules\Inventory\Services\StockReports;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Estoque: saldo, reposição, movimentação, giro e curva ABC. Transferências entre depósitos não são entradas nem
 * saídas da empresa e ficam fora das somas. O valor (custo médio) e a curva ABC por valor exigem permissão de custo;
 * sem ela, a curva é feita pela quantidade.
 */
class InventoryBiProvider implements BiProvider
{
    private const NO_MOVEMENT_DAYS = 90;

    /** Mínimo de itens movimentados para que a curva ABC tenha significado. */
    private const ABC_MINIMUM = 10;

    private const RANKING_SIZE = 8;

    public function __construct(private StockReports $reports) {}

    public function module(): string
    {
        return 'inventory';
    }

    public function title(): string
    {
        return 'Estoque';
    }

    public function permission(): string
    {
        return InventoryPermission::View->value;
    }

    public function href(): string
    {
        return '/inventory';
    }

    public function section(BiContext $context): BiSection
    {
        $section = new BiSection($this);
        $company = $context->company;
        $period = $context->period;
        $canCost = $context->can(InventoryPermission::ViewCost->value);
        $dashboard = $this->reports->dashboard($company, ['from' => $period->from(), 'until' => $period->until(), 'warehouse' => null, 'days' => self::NO_MOVEMENT_DAYS], $canCost);

        if ($dashboard['items'] === 0) {
            return $section->withoutData();
        }

        $movements = fn (): Builder => DB::table('inventory_movements')->where('inventory_movements.company_id', $company->id)
            ->whereNotIn('inventory_movements.type', [MovementType::TransferIn->value, MovementType::TransferOut->value]);
        $entries = 'case when inventory_movements.quantity > 0 then inventory_movements.quantity else 0 end';
        $exits = 'case when inventory_movements.quantity < 0 then -inventory_movements.quantity else 0 end';
        $totals = fn (bool $previous): object => $movements()->whereBetween('occurred_at', $period->utcRange($previous))
            ->selectRaw("coalesce(sum({$entries}), 0) as entries, coalesce(sum({$exits}), 0) as exits")->first() ?? (object) ['entries' => 0, 'exits' => 0];
        [$current, $previous] = [$totals(false), $totals(true)];
        $balance = (string) (DB::table('inventory_balances')->where('company_id', $company->id)->where('quantity', '>', 0)->sum('quantity') ?: '0');
        $turnover = BigDecimal::of($balance)->isPositive() && BigDecimal::of((string) $current->exits)->isPositive()
            ? (string) BigDecimal::of((string) $current->exits)->dividedBy($balance, 2, RoundingMode::HalfUp) : null;

        $section
            ->metric('with_balance', 'Itens com saldo', $dashboard['with_balance'], href: '/inventory/items?situation=with_balance', direction: 'neutral', highlight: true)
            ->metric('without_balance', 'Itens sem estoque', $dashboard['without_balance'], href: '/inventory/items?situation=zero', direction: 'down')
            ->metric('low_stock', 'Abaixo do mínimo', $dashboard['low_stock'], href: '/inventory/items?situation=low', direction: 'down', highlight: true)
            ->metric('no_movement', 'Sem movimentação há '.self::NO_MOVEMENT_DAYS.' dias', $dashboard['no_movement'], href: '/inventory/reports', direction: 'down')
            ->metric('entries', 'Entradas (quantidade)', self::quantity($current->entries), self::quantity($previous->entries), 'quantity', 'neutral', '/inventory/movements')
            ->metric('exits', 'Saídas (quantidade)', self::quantity($current->exits), self::quantity($previous->exits), 'quantity', 'neutral', '/inventory/movements')
            ->metric('turnover', 'Giro no período', $turnover, format: 'decimal', direction: 'neutral', hint: 'Saídas do período divididas pelo saldo atual em estoque.')
            ->series('movements', 'Entradas e saídas', $period, BiSeries::sum($movements(), 'inventory_movements.occurred_at', $entries, $period, timestamp: true), BiSeries::sum($movements(), 'inventory_movements.occurred_at', $entries, $period, true, true), 'quantity', [
                'primary' => 'Entradas',
                'label' => 'Saídas',
                'values' => BiSeries::sum($movements(), 'inventory_movements.occurred_at', $exits, $period, timestamp: true),
            ]);

        if ($canCost && $dashboard['value'] !== null) {
            $section->metric('value', 'Valor em estoque (custo médio)', $dashboard['value']['value'], format: 'money', direction: 'neutral', highlight: true, hint: $dashboard['value']['items_without_cost'] > 0 ? "{$dashboard['value']['items_without_cost']} item(ns) com saldo e sem custo ficaram fora do valor." : null);
        }

        $section->ranking('by_warehouse', 'Itens com saldo por depósito', array_map(fn (array $warehouse): array => ['label' => $warehouse['name'], 'detail' => null, 'value' => $warehouse['items'], 'href' => '/inventory/items?warehouse='.$warehouse['id']], $dashboard['by_warehouse']), 'number', 'bars');
        $this->abc($section, $context, $movements, $canCost);

        if ($dashboard['low_stock'] > 0) {
            $section->alert('warning', "{$dashboard['low_stock']} item(ns) abaixo do estoque mínimo precisam de reposição.", '/inventory/items?situation=low');
        }

        if ($dashboard['no_movement'] > 0) {
            $section->alert('info', "{$dashboard['no_movement']} item(ns) com saldo sem movimentação há mais de ".self::NO_MOVEMENT_DAYS.' dias.', '/inventory/reports');
        }

        return $section;
    }

    /**
     * Curva ABC das saídas do período: classe A até 80% do total acumulado, B até 95%, C o restante.
     *
     * @param  \Closure(): Builder  $movements
     */
    private function abc(BiSection $section, BiContext $context, \Closure $movements, bool $byValue): void
    {
        $measure = $byValue ? '-inventory_movements.quantity * coalesce(inventory_movements.unit_cost, 0)' : '-inventory_movements.quantity';
        $rows = $movements()->where('inventory_movements.quantity', '<', 0)->whereBetween('inventory_movements.occurred_at', $context->period->utcRange())
            ->join('product_variants', 'product_variants.id', '=', 'inventory_movements.product_variant_id')
            ->join('products', 'products.id', '=', 'product_variants.product_id')
            ->groupBy('inventory_movements.product_variant_id', 'products.id', 'products.name', 'product_variants.label')
            ->selectRaw("products.id as product_id, products.name, product_variants.label, sum({$measure}) as total")
            ->havingRaw("sum({$measure}) > 0")->orderByDesc('total')->limit(5000)->get();
        $format = $byValue ? 'money' : 'quantity';
        $section->ranking('top_exits', $byValue ? 'Maiores saídas (valor de custo)' : 'Maiores saídas (quantidade)', $rows->take(self::RANKING_SIZE)
            ->map(fn (object $row): array => ['label' => $row->label === null ? (string) $row->name : "{$row->name} — {$row->label}", 'detail' => null, 'value' => $byValue ? (string) BigDecimal::of((string) $row->total)->toScale(2, RoundingMode::HalfUp) : self::quantity($row->total), 'href' => "/products/{$row->product_id}"])->values()->all(), $format);

        if ($rows->count() < self::ABC_MINIMUM) {
            $section->note('A curva ABC aparece quando ao menos '.self::ABC_MINIMUM.' itens tiverem saídas no período.');

            return;
        }

        $total = $rows->reduce(fn (BigDecimal $carry, object $row): BigDecimal => $carry->plus((string) $row->total), BigDecimal::zero());
        $classes = ['A' => [0, BigDecimal::zero()], 'B' => [0, BigDecimal::zero()], 'C' => [0, BigDecimal::zero()]];
        $accumulated = BigDecimal::zero();

        foreach ($rows as $row) {
            $share = $accumulated->multipliedBy(100)->dividedBy($total, 4, RoundingMode::HalfUp);
            $class = $share->isLessThan(80) ? 'A' : ($share->isLessThan(95) ? 'B' : 'C');
            $classes[$class] = [$classes[$class][0] + 1, $classes[$class][1]->plus((string) $row->total)];
            $accumulated = $accumulated->plus((string) $row->total);
        }

        $section->ranking('abc', 'Curva ABC das saídas', array_map(fn (string $class): array => [
            'label' => "Classe {$class}",
            'detail' => $classes[$class][1]->multipliedBy(100)->dividedBy($total, 1, RoundingMode::HalfUp).'% '.($byValue ? 'do valor' : 'da quantidade'),
            'value' => $classes[$class][0],
            'href' => null,
        ], array_keys($classes)), 'number', 'bars', hint: 'Itens por classe: A concentra 80% das saídas, B os 15% seguintes e C os 5% finais.');
    }

    private static function quantity(mixed $value): string
    {
        return (string) BigDecimal::of((string) ($value ?? '0'))->toScale(4, RoundingMode::HalfUp)->strippedOfTrailingZeros();
    }
}
