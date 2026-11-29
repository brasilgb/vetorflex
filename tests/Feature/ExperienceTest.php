<?php

use App\Models\User;
use App\Modules\Commercial\Data\ProvisioningRequest;
use App\Modules\Commercial\Enums\CommercialStatus;
use App\Modules\Commercial\Models\Signup;
use App\Modules\Commercial\Notifications\ContractConfirmedNotification;
use App\Modules\Commercial\Notifications\TrialEndedNotification;
use App\Modules\Commercial\Notifications\TrialEndingNotification;
use App\Modules\Commercial\Notifications\WelcomeNotification;
use App\Modules\Commercial\Services\CompanyProvisioning;
use App\Modules\Commercial\Services\TrialService;
use App\Modules\ModuleManager\Models\PlatformModule;
use App\Modules\Tenancy\Models\Company;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;

/*
 * OMNICHANNEL-12: experiência pública e inicial (SEO, telas de acesso, erros, e-mails e avisos do período de teste).
 */

beforeEach(fn () => $this->withoutVite());

function experienceModule(string $identifier, array $attributes = []): PlatformModule
{
    return PlatformModule::query()->updateOrCreate(['identifier' => $identifier], [
        'name' => Str::headline($identifier),
        'description' => "Aplicação {$identifier}",
        'development_status' => PlatformModule::IMPLEMENTED,
        'commercially_available' => true,
        'dependencies' => [],
        'permissions' => [],
        ...$attributes,
    ]);
}

/** @return array{0: Company, 1: User} */
function experienceCompany(int $trialDays = 14, array $modules = ['sales']): array
{
    foreach ($modules as $identifier) {
        experienceModule($identifier);
    }

    $owner = User::factory()->create();
    $company = app(CompanyProvisioning::class)->provision(new ProvisioningRequest(key: (string) Str::uuid(), owner: $owner, actor: $owner, companyName: 'Loja Experiência', modules: $modules, trialDays: $trialDays));

    return [$company, $owner];
}

test('public pages render server-side SEO metadata and private pages are kept out of the index', function () {
    experienceModule('sales');

    $home = $this->get('/')->assertOk();
    $home->assertSee('<link rel="canonical" href="'.url('/').'">', false)
        ->assertSee('property="og:image" content="'.url('/brand/og-image.png').'"', false)
        ->assertSee('"@type":"SoftwareApplication"', false)
        ->assertSee('content="index, follow"', false)
        ->assertDontSee('aggregateRating', false);
    $home->assertInertia(fn ($page) => $page->component('welcome')->where('seo.canonical', url('/')));

    $this->get('/termos')->assertOk()->assertSee('<link rel="canonical" href="'.route('legal.terms').'">', false);
    $this->get('/login')->assertOk()->assertSee('<meta name="robots" content="noindex, nofollow">', false)->assertHeader('X-Robots-Tag', 'noindex, nofollow');
    $this->get('/cadastro')->assertOk()->assertHeader('X-Robots-Tag', 'noindex, nofollow');
});

test('robots.txt blocks everything outside production and the sitemap lists only public pages', function () {
    $this->get('/robots.txt')->assertOk()->assertHeader('Content-Type', 'text/plain; charset=UTF-8')->assertSee('Disallow: /');

    app()->detectEnvironment(fn () => 'production');
    $robots = $this->get('/robots.txt')->assertOk()->getContent();
    expect($robots)->toContain('Disallow: /rootadmin')->toContain('Disallow: /dashboard')->toContain('Sitemap: '.route('sitemap'));
    $this->get('/')->assertHeaderMissing('X-Robots-Tag');
    $this->get('/login')->assertHeader('X-Robots-Tag', 'noindex, nofollow');

    $sitemap = $this->get('/sitemap.xml')->assertOk()->assertHeader('Content-Type', 'application/xml; charset=UTF-8')->getContent();
    expect($sitemap)->toContain('<loc>'.url('/').'</loc>')->toContain('<loc>'.route('legal.privacy').'</loc>')
        ->not->toContain('login')->not->toContain('cadastro')->not->toContain('rootadmin');
});

test('errors render the branded page with the right status', function () {
    $this->get('/pagina-que-nao-existe')->assertNotFound()->assertInertia(fn ($page) => $page->component('errors/status')->where('status', 404));

    [$company, $owner] = experienceCompany();
    $operator = User::factory()->create();
    $operator->companies()->attach($company, ['role' => 'operator', 'is_active' => true, 'permissions' => []]);
    $this->actingAs($operator)->withSession(['active_company_id' => $company->id])
        ->get('/rootadmin')->assertForbidden()->assertInertia(fn ($page) => $page->component('errors/status')->where('status', 403));

    // Requisições JSON continuam recebendo JSON.
    $this->getJson('/pagina-que-nao-existe')->assertNotFound()->assertJsonStructure(['message']);
});

test('users without an active company get the access screen: choice, suspended company or no company', function () {
    [$first, $owner] = experienceCompany();
    $second = Company::factory()->create(['name' => 'Segunda Loja']);
    $owner->companies()->attach($second, ['role' => 'owner', 'is_active' => true, 'permissions' => []]);
    $suspended = Company::factory()->create(['name' => 'Loja Suspensa', 'status' => 'suspended']);
    $owner->companies()->attach($suspended, ['role' => 'owner', 'is_active' => true, 'permissions' => []]);

    $this->actingAs($owner)->get('/dashboard')->assertOk()->assertInertia(fn ($page) => $page->component('auth/select-company')
        ->has('companies', 2)->where('suspended', ['Loja Suspensa'])->where('pendingSignup', false));

    $onlySuspended = User::factory()->create();
    $onlySuspended->companies()->attach($suspended, ['role' => 'operator', 'is_active' => true, 'permissions' => []]);
    $this->actingAs($onlySuspended)->get('/dashboard')->assertInertia(fn ($page) => $page->component('auth/select-company')->has('companies', 0)->where('suspended', ['Loja Suspensa']));

    $this->actingAs(User::factory()->create())->get('/dashboard')->assertInertia(fn ($page) => $page->component('auth/select-company')->has('companies', 0)->where('suspended', []));
});

test('an expired trial has its own screen and active subscriptions are sent back to the panel', function () {
    [$company, $owner] = experienceCompany();
    $this->actingAs($owner)->withSession(['active_company_id' => $company->id]);

    $this->get('/assinatura')->assertRedirect('/dashboard');

    $company->update(['trial_ends_at' => now()->subDay()]);
    $this->get('/assinatura')->assertOk()->assertInertia(fn ($page) => $page->component('auth/trial-ended')
        ->where('company.name', 'Loja Experiência')->where('subscription.status', 'expired')->where('applications', ['Sales']));
});

test('a public signup sends the verification email in Portuguese and the welcome message exactly once', function () {
    Notification::fake();
    experienceModule('sales');

    $this->post('/cadastro', [
        'name' => 'Ana', 'email' => 'ana@exemplo.test', 'password' => 'senha-segura-123', 'password_confirmation' => 'senha-segura-123',
        'company_name' => 'Ateliê da Ana', 'modules' => ['sales'], 'accept_terms' => true, 'idempotency_key' => (string) Str::uuid(),
    ])->assertRedirect(route('verification.notice'));
    $user = User::query()->where('email', 'ana@exemplo.test')->sole();

    Notification::assertSentTo($user, VerifyEmail::class, function (VerifyEmail $notification) use ($user): bool {
        $mail = $notification->toMail($user);

        return $mail->subject === 'Confirme seu e-mail no VetorFlex' && $mail->actionText === 'Confirmar e-mail';
    });

    $this->actingAs($user)->get(URL::temporarySignedRoute('verification.verify', now()->addHour(), ['id' => $user->id, 'hash' => sha1($user->email)]));
    $this->get('/dashboard');
    $this->get('/dashboard')->assertInertia(fn ($page) => $page->component('dashboard')->where('overview.company.name', 'Ateliê da Ana'));
    $this->get('/dashboard');

    Notification::assertSentToTimes($user, WelcomeNotification::class, 1);
    Notification::assertSentTo($user, WelcomeNotification::class, fn (WelcomeNotification $notification): bool => $notification->company->name === 'Ateliê da Ana' && $notification->applications === ['Sales']);
    expect(Signup::query()->sole()->status)->toBe(Signup::PROVISIONED);
});

test('the first panel visit after verification shows the welcome state', function () {
    [$company, $owner] = experienceCompany();

    $this->actingAs($owner)->get('/dashboard?verified=1')->assertRedirect('/dashboard');
    $this->get('/dashboard')->assertInertia(fn ($page) => $page->component('dashboard')->where('firstAccess', true));
    $this->get('/dashboard')->assertInertia(fn ($page) => $page->where('firstAccess', false));
});

test('password reset emails and invitation links are branded and keep the secure token flow', function () {
    Notification::fake();
    $user = User::factory()->create(['email' => 'pessoa@exemplo.test']);

    $this->post('/forgot-password', ['email' => 'pessoa@exemplo.test']);
    Notification::assertSentTo($user, ResetPassword::class, function (ResetPassword $notification) use ($user): bool {
        $mail = $notification->toMail($user);

        return $mail->subject === 'Redefinição de senha do VetorFlex' && str_contains((string) $mail->actionUrl, $notification->token);
    });

    $this->get('/reset-password/token-qualquer?email=pessoa@exemplo.test&convite=1')->assertOk()
        ->assertInertia(fn ($page) => $page->component('auth/reset-password')->where('invitation', true));
});

test('trial reminders and the end-of-trial notice are sent once per company and reopen after an extension', function () {
    Notification::fake();
    [$company, $owner] = experienceCompany(trialDays: 2);
    [$later] = experienceCompany(trialDays: 30);
    $trials = app(TrialService::class);

    expect($trials->remindEnding())->toBe(1)->and($trials->remindEnding())->toBe(0);
    Notification::assertSentToTimes($owner, TrialEndingNotification::class, 1);
    expect($later->refresh()->trial_reminder_sent_at)->toBeNull();

    $this->travel(3)->days();
    expect($trials->expireOverdue())->toBe(1);
    $trials->expireOverdue();
    Notification::assertSentToTimes($owner, TrialEndedNotification::class, 1);
    expect($company->refresh())->commercial_status->toBe(CommercialStatus::Expired)->trial_ended_notified_at->not->toBeNull();

    $admin = User::factory()->create(['is_root_admin' => true]);
    $trials->extend($company, $admin, now()->addDays(10)->toImmutable(), 'Pedido do cliente');
    expect($company->refresh())->trial_reminder_sent_at->toBeNull()->trial_ended_notified_at->toBeNull();

    $this->artisan('commercial:remind-trials')->assertSuccessful();
    $this->artisan('commercial:expire-trials')->assertSuccessful();
});

test('the contract confirmation is sent only on the first contract', function () {
    Notification::fake();
    [$company, $owner] = experienceCompany();
    $admin = User::factory()->create(['is_root_admin' => true]);
    $trials = app(TrialService::class);

    $trials->contract($company, $admin, 'Proposta 12');
    $trials->contract($company->refresh(), $admin, 'Aditivo');

    Notification::assertSentToTimes($owner, ContractConfirmedNotification::class, 1);
});

test('notification emails render with the VetorFlex theme', function () {
    [$company, $owner] = experienceCompany();
    $html = (string) (new WelcomeNotification($company, ['Sales']))->toMail($owner)->render();

    expect($html)->toContain('vetorflex-logo-email.png')->toContain('Boas-vindas')->toContain('ABrasilSistemas')
        ->toContain('#0f766e')->not->toContain('Laravel')->not->toContain('Regards');
});

test('requests forwarded by the private-network proxy keep the https scheme and host', function () {
    experienceModule('sales');

    $this->withServerVariables(['REMOTE_ADDR' => '172.18.0.5'])->withHeader('X-Forwarded-Proto', 'https')->withHeader('X-Forwarded-Host', 'app.exemplo.test')
        ->get('/')->assertInertia(fn ($page) => $page->where('seo.canonical', 'https://app.exemplo.test'));
});

test('forwarded headers from a public origin are ignored', function () {
    experienceModule('sales');

    $this->withServerVariables(['REMOTE_ADDR' => '203.0.113.9'])->withHeader('X-Forwarded-Proto', 'https')->withHeader('X-Forwarded-Host', 'atacante.test')
        ->get('/')->assertInertia(fn ($page) => $page->where('seo.canonical', url('/')));
    expect(url('/'))->not->toContain('atacante.test')->toStartWith('http://');
});
