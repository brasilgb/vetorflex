<?php

namespace App\Modules\Core\Jobs;

use App\Modules\Core\Services\ProcessHeartbeat;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/** Colocado na fila pelo agendador: só grava o sinal se um worker estiver processando a fila. */
class RecordQueueHeartbeat implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public function handle(ProcessHeartbeat $heartbeat): void
    {
        $heartbeat->beat(ProcessHeartbeat::QUEUE);
    }
}
