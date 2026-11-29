<?php

namespace App\Modules\Core\Bi;

use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;

/**
 * Seção de indicadores de um módulo, no formato consumido pelas telas.
 *
 * Valores numéricos são textos decimais (dinheiro com 2 casas) ou inteiros. `null` significa "sem dados" e é
 * apresentado de forma diferente de zero. `previous` é o mesmo indicador no período anterior, para a variação.
 *
 * @phpstan-type Metric array{key: string, label: string, value: int|string|null, previous: int|string|null, format: string, direction: string, href: string|null, hint: string|null, highlight: bool}
 * @phpstan-type Point array{key: string, label: string, value: string, previous: string|null}
 * @phpstan-type Series array{key: string, label: string, format: string, points: list<Point>, secondary: array{primary: string, label: string, points: list<Point>}|null}
 * @phpstan-type Row array{label: string, detail: string|null, value: int|string, href: string|null}
 * @phpstan-type Ranking array{key: string, label: string, format: string, style: string, rows: list<Row>, empty: string, hint: string|null}
 * @phpstan-type Alert array{level: string, message: string, href: string|null, module: string}
 */
final class BiSection
{
    /** @var list<Metric> */
    private array $metrics = [];

    /** @var list<Series> */
    private array $series = [];

    /** @var list<Ranking> */
    private array $rankings = [];

    /** @var list<Alert> */
    private array $alerts = [];

    /** @var list<string> */
    private array $notes = [];

    private bool $hasData = true;

    public function __construct(private BiProvider $provider) {}

    /**
     * @param  string  $format  money, number, percent, quantity ou days.
     * @param  string  $direction  up (maior é melhor), down (menor é melhor) ou neutral.
     */
    public function metric(string $key, string $label, int|string|null $value, int|string|null $previous = null, string $format = 'number', string $direction = 'up', ?string $href = null, ?string $hint = null, bool $highlight = false): self
    {
        $this->metrics[] = compact('key', 'label', 'value', 'previous', 'format', 'direction', 'href', 'hint', 'highlight');

        return $this;
    }

    /**
     * @param  array<string, string>  $current  Valores do período atual por intervalo (`BiPeriod::buckets()`).
     * @param  array<string, string>  $previous  Valores do período anterior pelos intervalos correspondentes.
     * @param  array{primary: string, label: string, values: array<string, string>}|null  $secondary  Segunda série (por exemplo,
     *                                                                                                despesas) e o nome da principal.
     */
    public function series(string $key, string $label, BiPeriod $period, array $current, array $previous = [], string $format = 'money', ?array $secondary = null): self
    {
        // Bancos devolvem somas com escalas diferentes (SQLite "180", MySQL "180.00"): a escala segue o formato.
        $normalize = fn (string $value): string => $format === 'money'
            ? (string) BigDecimal::of($value)->toScale(2, RoundingMode::HalfUp)
            : (string) BigDecimal::of($value)->toScale(4, RoundingMode::HalfUp)->strippedOfTrailingZeros();
        $point = fn (array $bucket, array $values, bool $withPrevious): array => [
            'key' => $bucket['key'],
            'label' => $bucket['label'],
            'value' => $normalize((string) ($values[$bucket['key']] ?? '0')),
            'previous' => $withPrevious && $bucket['previous_key'] !== null ? $normalize((string) ($previous[$bucket['previous_key']] ?? '0')) : null,
        ];
        $buckets = $period->buckets();

        $this->series[] = [
            'key' => $key,
            'label' => $label,
            'format' => $format,
            'points' => array_map(fn (array $bucket): array => $point($bucket, $current, true), $buckets),
            'secondary' => $secondary === null ? null : [
                'primary' => $secondary['primary'],
                'label' => $secondary['label'],
                'points' => array_map(fn (array $bucket): array => $point($bucket, $secondary['values'], false), $buckets),
            ],
        ];

        return $this;
    }

    /**
     * Linhas vindas de consultas são normalizadas aqui: rótulo e detalhe em texto, valor inteiro ou decimal em texto.
     *
     * @param  iterable<array<string, mixed>>  $rows  Linhas com label, detail, value e href.
     * @param  string  $style  list (ranking) ou bars (distribuição proporcional).
     */
    public function ranking(string $key, string $label, iterable $rows, string $format = 'money', string $style = 'list', string $empty = 'Sem dados no período.', ?string $hint = null): self
    {
        $normalized = [];

        foreach ($rows as $row) {
            $value = $row['value'] ?? 0;
            $normalized[] = [
                'label' => is_scalar($row['label'] ?? null) ? (string) $row['label'] : '',
                'detail' => is_scalar($row['detail'] ?? null) ? (string) $row['detail'] : null,
                'value' => is_int($value) ? $value : (is_scalar($value) ? (string) $value : 0),
                'href' => is_string($row['href'] ?? null) ? $row['href'] : null,
            ];
        }

        $this->rankings[] = ['key' => $key, 'label' => $label, 'format' => $format, 'style' => $style, 'rows' => $normalized, 'empty' => $empty, 'hint' => $hint];

        return $this;
    }

    /** @param  string  $level  info, warning ou danger. */
    public function alert(string $level, string $message, ?string $href = null): self
    {
        $this->alerts[] = ['level' => $level, 'message' => $message, 'href' => $href, 'module' => $this->provider->module()];

        return $this;
    }

    public function note(string $note): self
    {
        $this->notes[] = $note;

        return $this;
    }

    /** A empresa ainda não tem registros neste módulo: a tela mostra um estado vazio em vez de zeros. */
    public function withoutData(): self
    {
        $this->hasData = false;

        return $this;
    }

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        return [
            'module' => $this->provider->module(),
            'title' => $this->provider->title(),
            'href' => $this->provider->href(),
            'bi_href' => '/bi/'.$this->provider->module(),
            'has_data' => $this->hasData,
            'metrics' => $this->metrics,
            'series' => $this->series,
            'rankings' => $this->rankings,
            'alerts' => $this->alerts,
            'notes' => $this->notes,
        ];
    }
}
