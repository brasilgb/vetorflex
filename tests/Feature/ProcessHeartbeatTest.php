<?php

use App\Modules\Core\Jobs\RecordQueueHeartbeat;
use App\Modules\Core\Services\ProcessHeartbeat;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\Queue;

test('the scheduler records its own heartbeat and queues the worker heartbeat', function () {
    Queue::fake();
    $heartbeat = app(ProcessHeartbeat::class);

    expect($heartbeat->status(ProcessHeartbeat::SCHEDULER))->toMatchArray(['minutes' => null, 'healthy' => false]);

    $events = collect(app(Schedule::class)->events())->keyBy(fn ($event) => $event->description);
    $events['heartbeat:scheduler']->run(app());
    $events['heartbeat:queue']->run(app());

    expect($heartbeat->status(ProcessHeartbeat::SCHEDULER)['healthy'])->toBeTrue();
    Queue::assertPushed(RecordQueueHeartbeat::class);
});

test('the worker heartbeat only counts while it is recent', function () {
    $heartbeat = app(ProcessHeartbeat::class);
    (new RecordQueueHeartbeat)->handle($heartbeat);

    expect($heartbeat->status(ProcessHeartbeat::QUEUE)['healthy'])->toBeTrue();

    $this->travel(ProcessHeartbeat::MAX_AGE[ProcessHeartbeat::QUEUE] + 1)->minutes();

    expect($heartbeat->status(ProcessHeartbeat::QUEUE))->toMatchArray(['healthy' => false]);
});

test('the production check reports a stopped scheduler and worker without failing on them alone', function () {
    $this->artisan('vetorflex:production-check')
        ->expectsOutputToContain('Agendador (schedule:work)')
        ->expectsOutputToContain('nenhum sinal: processo não iniciado');
});
