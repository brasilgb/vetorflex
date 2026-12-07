<?php

namespace App\Modules\Commercial\Services;

use App\Models\User;
use App\Modules\Commercial\Enums\CommercialStatus;
use App\Modules\Commercial\Notifications\ContractConfirmedNotification;
use App\Modules\Commercial\Notifications\TrialEndedNotification;
use App\Modules\Commercial\Notifications\TrialEndingNotification;
use App\Modules\Core\Services\AuditService;
use App\Modules\Tenancy\Models\Company;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\ValidationException;

/**
 * Período de teste controlado pelo servidor. Vencido o teste, a empresa continua acessando e consultando seus dados,
 * mas as operações de gravação ficam bloqueadas até a contratação. Não há cobrança automática: contratar é um
 * registro expresso do RootAdmin. Ativar ou desativar módulos nunca reinicia o teste.
 */
class TrialService
{
    public function __construct(private AuditService $audit) {}

    /** Situação efetiva, considerando o vencimento mesmo antes da rotina de expiração. */
    public function status(Company $company): CommercialStatus
    {
        if ($company->commercial_status === CommercialStatus::Trial && $company->trial_ends_at !== null && $company->trial_ends_at->isPast()) {
            return CommercialStatus::Expired;
        }

        if ($company->commercial_status === CommercialStatus::Active && $company->subscription_paid_until?->isPast()) {
            return CommercialStatus::Expired;
        }

        return $company->commercial_status;
    }

    public function blocksWrites(Company $company): bool
    {
        return $this->status($company) === CommercialStatus::Expired;
    }

    /** @return array{status: string, label: string, trial_started_at: string|null, trial_ends_at: string|null, days_left: int|null, blocks_writes: bool} */
    public function summary(Company $company): array
    {
        $status = $this->status($company);

        return [
            'status' => $status->value,
            'label' => $status->label(),
            'trial_started_at' => $company->trial_started_at?->toIso8601String(),
            'trial_ends_at' => $company->trial_ends_at?->toIso8601String(),
            'days_left' => $status === CommercialStatus::Trial && $company->trial_ends_at !== null ? $this->daysLeft($company) : null,
            'blocks_writes' => $status === CommercialStatus::Expired,
        ];
    }

    /**
     * Dias de calendário restantes no fuso da empresa, sem contar hoje: no dia do cadastro de um teste de 14 dias, 14;
     * no último dia, 0. Arredondar horas para cima mostrava um dia a mais que o anunciado.
     */
    private function daysLeft(Company $company): int
    {
        $timezone = $company->timezone ?: config('app.timezone');
        $today = now($timezone)->startOfDay();

        return max(0, (int) $today->diffInDays($company->trial_ends_at?->copy()->setTimezone($timezone)->startOfDay(), false));
    }

    /** Prorroga (ou reabre) o teste até a data informada, com justificativa auditada. */
    public function extend(Company $company, User $actor, CarbonImmutable $until, string $reason): Company
    {
        if ($company->commercial_status === CommercialStatus::Active) {
            throw ValidationException::withMessages(['trial_ends_at' => 'A empresa já está contratada.']);
        }

        if ($until->lte(now()) || ($company->trial_ends_at !== null && $until->lte($company->trial_ends_at))) {
            throw ValidationException::withMessages(['trial_ends_at' => 'Informe uma data posterior ao vencimento atual e a hoje.']);
        }

        $before = $company->trial_ends_at?->toIso8601String();
        $company->update(['commercial_status' => CommercialStatus::Trial, 'trial_started_at' => $company->trial_started_at ?? now(), 'trial_ends_at' => $until->endOfDay(), 'trial_reminder_sent_at' => null, 'trial_ended_notified_at' => null]);
        $this->audit->record('company.trial_extended', $company, $actor, $company, ['from' => $before, 'to' => $company->trial_ends_at?->toIso8601String(), 'reason' => $reason]);

        return $company;
    }

    /** Registra a contratação expressa (sem cobrança automática). A confirmação é enviada só na primeira contratação. */
    public function contract(Company $company, User $actor, string $reason): Company
    {
        $isFirst = $company->contracted_at === null;
        $company->update(['commercial_status' => CommercialStatus::Active, 'contracted_at' => $company->contracted_at ?? now()]);
        $this->audit->record('company.contracted', $company, $actor, $company, ['reason' => $reason]);

        if ($isFirst) {
            Notification::send($company->owners()->get(), new ContractConfirmedNotification($company, $this->applicationNames($company)));
        }

        return $company;
    }

    /**
     * Marca como encerrados os testes vencidos (rotina diária) e avisa os responsáveis uma única vez.
     * O bloqueio de gravação já vale pelo cálculo de `status`.
     */
    public function expireOverdue(): int
    {
        $expired = Company::query()->where('commercial_status', CommercialStatus::Trial)->where('trial_ends_at', '<', now())->update(['commercial_status' => CommercialStatus::Expired]);

        Company::query()->where('commercial_status', CommercialStatus::Expired)->where('status', 'active')->whereNull('trial_ended_notified_at')->whereNotNull('trial_ends_at')
            ->orderBy('id')->each(function (Company $company): void {
                // Marca antes de enviar: uma falha de envio não gera repetição em massa na próxima execução.
                if (Company::query()->whereKey($company->id)->whereNull('trial_ended_notified_at')->update(['trial_ended_notified_at' => now()]) === 1) {
                    Notification::send($company->owners()->get(), new TrialEndedNotification($company));
                }
            });

        return $expired;
    }

    /** Avisa, uma vez por empresa, que o teste termina nos próximos dias (`commercial.trial_reminder_days`). */
    public function remindEnding(): int
    {
        $sent = 0;
        $days = max(1, (int) config('commercial.trial_reminder_days', 3));

        Company::query()->where('commercial_status', CommercialStatus::Trial)->where('status', 'active')->whereNull('trial_reminder_sent_at')
            ->whereBetween('trial_ends_at', [now(), now()->addDays($days)])
            ->orderBy('id')->each(function (Company $company) use (&$sent): void {
                if (Company::query()->whereKey($company->id)->whereNull('trial_reminder_sent_at')->update(['trial_reminder_sent_at' => now()]) === 1) {
                    Notification::send($company->owners()->get(), new TrialEndingNotification($company));
                    $sent++;
                }
            });

        return $sent;
    }

    /** @return list<string> */
    public function applicationNames(Company $company): array
    {
        return array_values($company->moduleAssignments()->whereNull('deactivated_at')->join('platform_modules', 'platform_modules.id', '=', 'company_modules.platform_module_id')->orderBy('platform_modules.sort_order')->pluck('platform_modules.name')->all());
    }
}
