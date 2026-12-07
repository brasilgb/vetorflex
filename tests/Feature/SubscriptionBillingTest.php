<?php

declare(strict_types=1);

use App\Modules\Commercial\Enums\CommercialStatus;
use App\Modules\Commercial\Services\SubscriptionBilling;
use App\Modules\Commercial\Services\TrialService;
use App\Modules\Core\Models\AuditLog;
use App\Modules\ModuleManager\Models\PlatformModule;
use App\Modules\Tenancy\Models\Company;
use Carbon\CarbonImmutable;
use Illuminate\Validation\ValidationException;

test('a confirmed payment activates the company once and preserves the remaining trial', function () {
    [$company] = trialCompany();
    PlatformModule::query()->where('identifier', 'customers')->update(['monthly_price' => '39.90']);
    $billing = app(SubscriptionBilling::class);
    $paidAt = CarbonImmutable::now();
    $trialEnd = CarbonImmutable::instance($company->trial_ends_at);

    $invoice = $billing->reserve($company, 'pix');
    expect($invoice->amount)->toBe('39.90');
    expect($billing->reserve($company, 'pix')->id)->toBe($invoice->id);
    expect(fn () => $billing->reserve($company, 'billet'))->toThrow(ValidationException::class);

    $invoice->update(['provider_charge_id' => 'confirmed-charge']);
    expect(fn () => $billing->settle($invoice, 'confirmed-charge', '39.89', $paidAt))->toThrow(ValidationException::class);

    $billing->settle($invoice, 'confirmed-charge', '39.90', $paidAt);
    $billing->settle($invoice, 'confirmed-charge', '39.90', $paidAt);

    $company->refresh();
    expect($company->commercial_status)->toBe(CommercialStatus::Active);
    expect($company->subscription_paid_until?->toIso8601String())
        ->toBe($trialEnd->setTimezone($company->timezone)->addMonthNoOverflow()->utc()->toIso8601String());
    expect(AuditLog::query()->where('event', 'company.subscription_paid')->count())->toBe(1);

    $this->travel(2)->months();
    expect(app(TrialService::class)->blocksWrites($company))->toBeTrue();
    expect(Company::query()->whereKey($company->id)->whereEffectiveCommercialStatus(CommercialStatus::Expired)->exists())->toBeTrue();
});

test('the checkout refuses a partial monthly total when a module has no price', function () {
    [$company] = trialCompany(['customers', 'products']);
    PlatformModule::query()->where('identifier', 'customers')->update(['monthly_price' => '39.90']);
    PlatformModule::query()->where('identifier', 'products')->update(['monthly_price' => null]);

    expect(fn () => app(SubscriptionBilling::class)->reserve($company, 'pix'))->toThrow(ValidationException::class);
});
