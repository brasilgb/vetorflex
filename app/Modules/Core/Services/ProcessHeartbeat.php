<?php

namespace App\Modules\Core\Services;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Cache;

/**
 * Sinal de vida do agendador e da fila. O agendador grava o próprio sinal a cada minuto e coloca na fila, a cada
 * cinco minutos, um job que grava o sinal do worker. Sem esses processos, conciliações fiscais e de pagamentos,
 * e-mails e avisos de teste param sem nenhum erro visível; o `vetorflex:production-check` e o RootAdmin mostram a
 * idade de cada sinal.
 */
class ProcessHeartbeat
{
    public const SCHEDULER = 'scheduler';

    public const QUEUE = 'queue';

    /** Idade máxima, em minutos, para considerar o processo ativo. */
    public const MAX_AGE = [self::SCHEDULER => 3, self::QUEUE => 12];

    public function beat(string $process): void
    {
        Cache::forever($this->key($process), now()->toIso8601String());
    }

    public function lastBeat(string $process): ?CarbonImmutable
    {
        $value = Cache::get($this->key($process));

        return is_string($value) ? CarbonImmutable::parse($value) : null;
    }

    /** @return array{last_beat: string|null, minutes: int|null, healthy: bool} */
    public function status(string $process): array
    {
        $last = $this->lastBeat($process);
        $minutes = $last === null ? null : (int) $last->diffInMinutes(now());

        return ['last_beat' => $last?->toIso8601String(), 'minutes' => $minutes, 'healthy' => $minutes !== null && $minutes <= self::MAX_AGE[$process]];
    }

    private function key(string $process): string
    {
        return "platform:heartbeat:{$process}";
    }
}
