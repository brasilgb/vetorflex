<?php

namespace App\Modules\Core\Bi;

use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder as EloquentBuilder;
use Illuminate\Database\Query\Builder;

/**
 * Agregação por intervalo do gráfico, feita no banco. Colunas de data são agrupadas diretamente; colunas de data e
 * hora (gravadas em UTC) são agrupadas por hora UTC e depois convertidas para o dia/mês no fuso da empresa, o que
 * mantém o resultado correto sem funções de fuso específicas de cada banco. São no máximo 24 linhas por dia.
 */
final class BiSeries
{
    /**
     * @param  literal-string  $column  Coluna de data (ou data e hora, com `$timestamp`).
     * @param  literal-string  $expression  Expressão somada, por exemplo `total` ou `1` para contagem.
     * @param  Builder|EloquentBuilder<covariant \Illuminate\Database\Eloquent\Model>  $query  Consulta já filtrada por empresa e situação, sem período.
     * @return array<string, string> Total por intervalo (`Y-m-d` ou `Y-m`).
     */
    public static function sum(Builder|EloquentBuilder $query, string $column, string $expression, BiPeriod $period, bool $previous = false, bool $timestamp = false): array
    {
        $base = $query instanceof EloquentBuilder ? $query->toBase() : $query;
        $base = clone $base;
        [$from, $until] = $timestamp ? $period->utcRange($previous) : $period->dateRange($previous);
        $bucket = match (true) {
            $timestamp => "substr({$column}, 1, 13)",
            $period->granularity() === 'day' => "substr({$column}, 1, 10)",
            default => "substr({$column}, 1, 7)",
        };
        $rows = $base->whereBetween($column, [$from, $until])
            ->selectRaw("{$bucket} as bucket, sum({$expression}) as total")
            ->groupByRaw($bucket)
            ->get();
        $totals = [];

        foreach ($rows as $row) {
            $key = $timestamp
                ? CarbonImmutable::createFromFormat('Y-m-d H', (string) $row->bucket, 'UTC')->setTimezone($period->timezone)->format($period->granularity() === 'day' ? 'Y-m-d' : 'Y-m')
                : (string) $row->bucket;
            $totals[$key] = (string) BigDecimal::of($totals[$key] ?? '0')->plus(BigDecimal::of((string) ($row->total ?? '0')));
        }

        return $totals;
    }

    /** Variação percentual entre dois valores; nula quando não há base de comparação. */
    public static function variation(string|int|null $current, string|int|null $previous): ?string
    {
        if ($current === null || $previous === null || BigDecimal::of((string) $previous)->isZero()) {
            return null;
        }

        return (string) BigDecimal::of((string) $current)->minus((string) $previous)->multipliedBy(100)
            ->dividedBy((string) $previous, 1, RoundingMode::HalfUp);
    }
}
