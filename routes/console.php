<?php

use App\Modules\Commercial\Services\TrialService;
use App\Modules\Core\Jobs\RecordQueueHeartbeat;
use App\Modules\Core\Services\ProcessHeartbeat;
use App\Modules\Finance\Services\FinanceRecurrenceService;
use App\Modules\Fiscal\Services\FiscalCorrectionService;
use App\Modules\Fiscal\Services\FiscalDisablementService;
use App\Modules\Fiscal\Services\FiscalDocumentService;
use App\Modules\Payments\Services\WebhookService;
use App\Modules\Products\Models\ProductImport;
use App\Modules\Purchases\Models\SupplierImport;
use App\Modules\Sales\Services\SaleQuoteService;
use App\Modules\Tenancy\Models\Company;
use App\Modules\Tenancy\Services\TenantContext;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Sinais de vida do agendador e do worker (ver ProcessHeartbeat).
Schedule::call(fn (ProcessHeartbeat $heartbeat) => $heartbeat->beat(ProcessHeartbeat::SCHEDULER))->everyMinute()->name('heartbeat:scheduler');
Schedule::job(new RecordQueueHeartbeat)->everyFiveMinutes()->name('heartbeat:queue');

Schedule::command('model:prune', ['--model' => [ProductImport::class, SupplierImport::class]])->daily();

Artisan::command('sales:expire-quotes', function (SaleQuoteService $quotes, TenantContext $tenants) {
    $expired = 0;

    foreach (Company::query()->where('status', 'active')->orderBy('id')->get() as $company) {
        if ($tenants->enabledModulesFor($company)->contains('identifier', 'sales')) {
            $expired += $quotes->expireDue($company, null, now($company->timezone)->format('Y-m-d'));
        }
    }

    $this->info("Orçamentos expirados: {$expired}.");
})->purpose('Expira orçamentos emitidos com validade vencida');

Schedule::command('sales:expire-quotes')->dailyAt('00:10');

Artisan::command('finance:generate-recurrences', function (FinanceRecurrenceService $recurrences, TenantContext $tenants) {
    $created = 0;

    foreach (Company::query()->where('status', 'active')->orderBy('id')->get() as $company) {
        if ($tenants->enabledModulesFor($company)->contains('identifier', 'finance')) {
            $created += $recurrences->generateAll($company);
        }
    }

    $this->info("Títulos recorrentes gerados: {$created}.");
})->purpose('Gera os títulos das receitas e despesas recorrentes, sem baixa automática');

Schedule::command('finance:generate-recurrences')->dailyAt('00:20');

Artisan::command('payments:reconcile', function (WebhookService $webhooks) {
    $result = $webhooks->reconcile(limit: (int) config('payments.reconcile_batch'));
    $this->info("Cobranças conciliadas: {$result['synced']}; falhas: {$result['failed']}; marcadas como vencidas: {$result['overdue']}.");
})->purpose('Consulta os provedores para conciliar cobranças em aberto e marca as vencidas');

Schedule::command('payments:reconcile')->everyFifteenMinutes()->withoutOverlapping();

Artisan::command('fiscal:reconcile', function (FiscalDocumentService $documents, FiscalCorrectionService $corrections, FiscalDisablementService $disablements) {
    $result = $documents->reconcile();
    $this->info("Documentos fiscais consultados: {$result['checked']}; atualizados: {$result['changed']}; recolocados na fila: {$result['requeued']}.");
    $result = $corrections->reconcile();
    $this->info("Cartas de correção conferidas: {$result['checked']}; registradas: {$result['registered']}.");
    $result = $disablements->reconcile();
    $this->info("Inutilizações consultadas: {$result['checked']}; atualizadas: {$result['changed']}.");
})->purpose('Consulta o provedor fiscal para documentos, cartas de correção e inutilizações pendentes');

Schedule::command('fiscal:reconcile')->everyFiveMinutes()->withoutOverlapping();

Artisan::command('commercial:expire-trials', function (TrialService $trials) {
    $this->info('Períodos de teste encerrados: '.$trials->expireOverdue().'.');
})->purpose('Marca como encerrados os períodos de teste vencidos e avisa os responsáveis (uma vez por empresa)');

Artisan::command('commercial:remind-trials', function (TrialService $trials) {
    $this->info('Avisos de fim de teste enviados: '.$trials->remindEnding().'.');
})->purpose('Avisa os responsáveis, uma vez por empresa, que o período de teste está terminando');

Schedule::command('commercial:expire-trials')->dailyAt('00:10');
Schedule::command('commercial:remind-trials')->dailyAt('09:00');
