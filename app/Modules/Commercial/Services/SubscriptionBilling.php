<?php

declare(strict_types=1);

namespace App\Modules\Commercial\Services;

use App\Modules\Commercial\Enums\CommercialStatus;
use App\Modules\Commercial\Models\SubscriptionInvoice;
use App\Modules\Core\Commerce\CommercialMath;
use App\Modules\Core\Services\AuditService;
use App\Modules\Tenancy\Models\Company;
use Brick\Math\BigDecimal;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

final class SubscriptionBilling
{
    public function __construct(private readonly AuditService $audit) {}

    public function reserve(Company $company, string $method): SubscriptionInvoice
    {
        return DB::transaction(function () use ($company, $method): SubscriptionInvoice {
            $company = Company::query()->lockForUpdate()->findOrFail($company->id);
            $pending = SubscriptionInvoice::query()->where('company_id', $company->id)
                ->whereNull('paid_at')->whereNull('cancelled_at')->first();

            if ($pending !== null) {
                if ($pending->method !== $method) {
                    throw ValidationException::withMessages(['payment' => 'Já existe uma cobrança em aberto.']);
                }

                return $pending;
            }

            $modules = $company->moduleAssignments()->whereNull('deactivated_at')
                ->join('platform_modules', 'platform_modules.id', '=', 'company_modules.platform_module_id')
                ->orderBy('platform_modules.id')->toBase()->get(['platform_modules.name', 'platform_modules.monthly_price']);
            $total = BigDecimal::zero();
            $items = [];

            foreach ($modules as $module) {
                if ($module->monthly_price === null) {
                    throw ValidationException::withMessages(['payment' => 'Há módulos sem preço configurado. Fale com o atendimento.']);
                }

                $amount = CommercialMath::money((string) $module->monthly_price);
                $total = $total->plus($amount);
                $items[] = ['name' => (string) $module->name, 'amount' => $amount];
            }

            if (! $total->isPositive()) {
                throw ValidationException::withMessages(['payment' => 'A empresa precisa ter um valor mensal configurado.']);
            }

            return SubscriptionInvoice::query()->create([
                'company_id' => $company->id,
                'reference' => Str::random(32),
                'items' => $items,
                'amount' => CommercialMath::money($total),
                'method' => $method,
            ]);
        }, 3);
    }

    /** Recebe somente um resultado de consulta autenticada da cobrança à Efí. */
    public function settle(SubscriptionInvoice $invoice, string $chargeId, string $amount, CarbonImmutable $paidAt): void
    {
        DB::transaction(function () use ($invoice, $chargeId, $amount, $paidAt): void {
            $company = Company::query()->lockForUpdate()->findOrFail($invoice->company_id);
            $invoice = SubscriptionInvoice::query()->lockForUpdate()->findOrFail($invoice->id);

            if ($chargeId === '' || $invoice->provider_charge_id !== $chargeId || ! BigDecimal::of($invoice->amount)->isEqualTo($amount)) {
                throw ValidationException::withMessages(['payment' => 'A confirmação diverge da cobrança registrada.']);
            }

            if ($invoice->paid_at !== null) {
                return;
            }

            if ($invoice->cancelled_at !== null) {
                throw ValidationException::withMessages(['payment' => 'Pagamento de cobrança cancelada requer conciliação.']);
            }

            $start = $paidAt;

            foreach ([$company->subscription_paid_until, $company->commercial_status === CommercialStatus::Trial ? $company->trial_ends_at : null] as $end) {
                if ($end !== null && $end->greaterThan($start)) {
                    $start = CarbonImmutable::instance($end);
                }
            }

            $paidUntil = $start->setTimezone($company->timezone)->addMonthNoOverflow()->utc();
            $invoice->update(['paid_at' => $paidAt]);
            $company->forceFill([
                'commercial_status' => CommercialStatus::Active,
                'contracted_at' => $company->contracted_at ?? $paidAt,
                'subscription_paid_until' => $paidUntil,
            ])->save();

            $this->audit->record('company.subscription_paid', $company, null, $invoice, ['paid_until' => $paidUntil->toIso8601String()]);
        }, 3);
    }
}
