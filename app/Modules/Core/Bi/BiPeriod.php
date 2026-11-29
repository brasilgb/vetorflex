<?php

namespace App\Modules\Core\Bi;

use Carbon\CarbonImmutable;
use Illuminate\Validation\ValidationException;

/**
 * Período de análise no fuso da empresa e o período anterior de mesma extensão, usado nas comparações.
 *
 * Regras do período anterior: "Hoje" compara com ontem; "Mês atual" com o mesmo intervalo de dias do mês anterior;
 * "Mês anterior" com o mês que o antecede; "Ano atual" com o mesmo intervalo do ano anterior; os demais (últimos N
 * dias e personalizado) com a janela de mesmo tamanho imediatamente anterior.
 */
final class BiPeriod
{
    public const PRESETS = [
        'today' => 'Hoje',
        'yesterday' => 'Ontem',
        'last_7' => 'Últimos 7 dias',
        'last_30' => 'Últimos 30 dias',
        'this_month' => 'Mês atual',
        'last_month' => 'Mês anterior',
        'this_year' => 'Ano atual',
        'custom' => 'Personalizado',
    ];

    public const DEFAULT = 'this_month';

    /** Períodos maiores que este número de dias são agrupados por mês nos gráficos. */
    private const DAILY_LIMIT = 62;

    private const MAX_DAYS = 1100;

    private function __construct(
        public readonly string $preset,
        public readonly CarbonImmutable $start,
        public readonly CarbonImmutable $end,
        public readonly CarbonImmutable $previousStart,
        public readonly CarbonImmutable $previousEnd,
        public readonly string $timezone,
    ) {}

    public static function resolve(?string $preset, ?string $from, ?string $until, string $timezone, ?CarbonImmutable $now = null): self
    {
        $today = ($now ?? CarbonImmutable::now($timezone))->setTimezone($timezone)->startOfDay();
        $preset = array_key_exists((string) $preset, self::PRESETS) ? (string) $preset : self::DEFAULT;

        if ($preset === 'custom') {
            return self::custom($from, $until, $timezone, $today);
        }

        [$start, $end, $previousStart, $previousEnd] = match ($preset) {
            'today' => [$today, $today, $today->subDay(), $today->subDay()],
            'yesterday' => [$today->subDay(), $today->subDay(), $today->subDays(2), $today->subDays(2)],
            'last_7' => [$today->subDays(6), $today, $today->subDays(13), $today->subDays(7)],
            'last_30' => [$today->subDays(29), $today, $today->subDays(59), $today->subDays(30)],
            'last_month' => [
                $today->startOfMonth()->subMonthNoOverflow(),
                $today->startOfMonth()->subDay(),
                $today->startOfMonth()->subMonthsNoOverflow(2),
                $today->startOfMonth()->subMonthNoOverflow()->subDay(),
            ],
            'this_year' => [$today->startOfYear(), $today, $today->startOfYear()->subYear(), self::sameDayIn($today->subYearNoOverflow(), $today->subYearNoOverflow())],
            default => [
                $today->startOfMonth(),
                $today,
                $today->startOfMonth()->subMonthNoOverflow(),
                self::sameDayIn($today->startOfMonth()->subMonthNoOverflow(), $today),
            ],
        };

        return new self($preset, $start, $end, $previousStart, $previousEnd, $timezone);
    }

    private static function custom(?string $from, ?string $until, string $timezone, CarbonImmutable $today): self
    {
        try {
            $start = CarbonImmutable::createFromFormat('!Y-m-d', (string) $from, $timezone);
            $end = CarbonImmutable::createFromFormat('!Y-m-d', (string) $until, $timezone);
        } catch (\Throwable) {
            $start = $end = false;
        }

        if (! $start instanceof CarbonImmutable || ! $end instanceof CarbonImmutable) {
            throw ValidationException::withMessages(['from' => 'Informe as datas inicial e final do período.']);
        }

        if ($end->lt($start)) {
            throw ValidationException::withMessages(['until' => 'A data final deve ser igual ou posterior à inicial.']);
        }

        if ($start->diffInDays($end) > self::MAX_DAYS) {
            throw ValidationException::withMessages(['from' => 'O período personalizado pode ter no máximo 3 anos.']);
        }

        $days = (int) $start->diffInDays($end) + 1;

        return new self('custom', $start, $end, $start->subDays($days), $start->subDay(), $timezone);
    }

    /** O mesmo dia do mês de `$reference` dentro do mês de `$month`, limitado ao último dia desse mês. */
    private static function sameDayIn(CarbonImmutable $month, CarbonImmutable $reference): CarbonImmutable
    {
        return $month->startOfMonth()->addDays(min($reference->day, $month->daysInMonth) - 1);
    }

    public function from(): string
    {
        return $this->start->format('Y-m-d');
    }

    public function until(): string
    {
        return $this->end->format('Y-m-d');
    }

    public function previousFrom(): string
    {
        return $this->previousStart->format('Y-m-d');
    }

    public function previousUntil(): string
    {
        return $this->previousEnd->format('Y-m-d');
    }

    /**
     * Limites em UTC para colunas de data e hora (gravadas em UTC): do início do primeiro dia ao fim do último, no
     * fuso da empresa.
     *
     * @return array{string, string}
     */
    public function utcRange(bool $previous = false): array
    {
        $start = $previous ? $this->previousStart : $this->start;
        $end = $previous ? $this->previousEnd : $this->end;

        return [$start->startOfDay()->utc()->format('Y-m-d H:i:s'), $end->endOfDay()->utc()->format('Y-m-d H:i:s')];
    }

    /** @return array{string, string} */
    public function dateRange(bool $previous = false): array
    {
        return $previous ? [$this->previousFrom(), $this->previousUntil()] : [$this->from(), $this->until()];
    }

    public function days(): int
    {
        return (int) $this->start->diffInDays($this->end) + 1;
    }

    public function granularity(): string
    {
        return $this->days() > self::DAILY_LIMIT ? 'month' : 'day';
    }

    /**
     * Intervalos do gráfico do período atual, com o intervalo correspondente do período anterior.
     *
     * @return list<array{key: string, label: string, previous_key: string|null}>
     */
    public function buckets(): array
    {
        $buckets = [];

        if ($this->granularity() === 'day') {
            for ($day = $this->start, $index = 0; $day->lte($this->end); $day = $day->addDay(), $index++) {
                $previous = $this->previousStart->addDays($index);
                $buckets[] = ['key' => $day->format('Y-m-d'), 'label' => $day->format('d/m'), 'previous_key' => $previous->lte($this->previousEnd) ? $previous->format('Y-m-d') : null];
            }

            return $buckets;
        }

        for ($month = $this->start->startOfMonth(), $index = 0; $month->lte($this->end); $month = $month->addMonthNoOverflow(), $index++) {
            $previous = $this->previousStart->startOfMonth()->addMonthsNoOverflow($index);
            $buckets[] = ['key' => $month->format('Y-m'), 'label' => $month->format('m/Y'), 'previous_key' => $previous->lte($this->previousEnd) ? $previous->format('Y-m') : null];
        }

        return $buckets;
    }

    public function label(): string
    {
        $range = $this->from() === $this->until() ? $this->start->format('d/m/Y') : $this->start->format('d/m/Y').' a '.$this->end->format('d/m/Y');

        return $this->preset === 'custom' ? $range : self::PRESETS[$this->preset].' ('.$range.')';
    }

    public function cacheKey(): string
    {
        return "{$this->preset}:{$this->from()}:{$this->until()}";
    }

    /** @return array<string, string|int> */
    public function toArray(): array
    {
        return [
            'preset' => $this->preset,
            'from' => $this->from(),
            'until' => $this->until(),
            'previous_from' => $this->previousFrom(),
            'previous_until' => $this->previousUntil(),
            'label' => $this->label(),
            'granularity' => $this->granularity(),
            'days' => $this->days(),
        ];
    }
}
