<?php

namespace App\Providers;

use App\Models\User;
use App\Modules\Commercial\Listeners\ProvisionVerifiedSignup;
use App\Modules\Core\Bi\BiRegistry;
use App\Modules\Customers\Bi\CustomersBiProvider;
use App\Modules\Finance\Bi\FinanceBiProvider;
use App\Modules\Finance\Listeners\SyncPaymentOperations;
use App\Modules\Finance\Listeners\SyncPosOperations;
use App\Modules\Finance\Listeners\SyncPurchaseObligations;
use App\Modules\Finance\Listeners\SyncSaleReceivables;
use App\Modules\Fiscal\Bi\FiscalBiProvider;
use App\Modules\Inventory\Bi\InventoryBiProvider;
use App\Modules\Payments\Bi\PaymentsBiProvider;
use App\Modules\Payments\Events\PaymentReceived;
use App\Modules\Payments\Events\PaymentRefundConfirmed;
use App\Modules\Pos\Bi\PosBiProvider;
use App\Modules\Pos\Events\PosCashMovementRecorded;
use App\Modules\Pos\Events\PosRefundIssued;
use App\Modules\Pos\Events\PosSaleCompleted;
use App\Modules\Products\Bi\ProductsBiProvider;
use App\Modules\Purchases\Bi\PurchasesBiProvider;
use App\Modules\Purchases\Contracts\PurchaseObligationSource;
use App\Modules\Purchases\Events\PurchaseBalanceClosed;
use App\Modules\Purchases\Events\PurchaseCancelled;
use App\Modules\Purchases\Events\PurchaseConfirmed;
use App\Modules\Purchases\Events\PurchaseReceiptReversed;
use App\Modules\Purchases\Events\PurchaseReturnRegistered;
use App\Modules\Purchases\Services\PurchaseObligations;
use App\Modules\Sales\Bi\SalesBiProvider;
use App\Modules\Sales\Contracts\SaleReceivableSource;
use App\Modules\Sales\Events\SaleBalanceClosed;
use App\Modules\Sales\Events\SaleCancelled;
use App\Modules\Sales\Events\SaleConfirmed;
use App\Modules\Sales\Events\SaleFulfillmentReversed;
use App\Modules\Sales\Events\SaleReturnRegistered;
use App\Modules\Sales\Services\SaleReceivables;
use App\Modules\Tenancy\Models\Company;
use App\Policies\Modules\Tenancy\Policies\CompanyPolicy;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Events\Verified;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Middleware\TrustProxies;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        // Indicadores de BI: cada módulo registra o próprio provider; o painel só exibe os módulos habilitados.
        $this->app->tag([
            CustomersBiProvider::class,
            ProductsBiProvider::class,
            InventoryBiProvider::class,
            PurchasesBiProvider::class,
            SalesBiProvider::class,
            PosBiProvider::class,
            FinanceBiProvider::class,
            FiscalBiProvider::class,
            PaymentsBiProvider::class,
        ], 'bi.providers');
        $this->app->singleton(BiRegistry::class, fn ($app): BiRegistry => new BiRegistry($app->tagged('bi.providers')));

        $this->app->bind(PurchaseObligationSource::class, PurchaseObligations::class);
        $this->app->bind(SaleReceivableSource::class, SaleReceivables::class);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        $this->configureDefaults();
        $this->configureAuthMail();
        // Atrás do proxy HTTPS: confia nos cabeçalhos X-Forwarded-* das redes configuradas (config/proxies.php).
        TrustProxies::at(config('proxies.trusted'));
        Gate::policy(Company::class, CompanyPolicy::class);
        $this->registerFinanceIntegrations();
    }

    /**
     * Integrações opcionais do Financeiro: os ouvintes ignoram empresas sem o módulo.
     */
    protected function registerFinanceIntegrations(): void
    {
        Event::listen([SaleConfirmed::class, SaleCancelled::class, SaleReturnRegistered::class, SaleBalanceClosed::class, SaleFulfillmentReversed::class], SyncSaleReceivables::class);
        Event::listen([PurchaseConfirmed::class, PurchaseCancelled::class, PurchaseReturnRegistered::class, PurchaseBalanceClosed::class, PurchaseReceiptReversed::class], SyncPurchaseObligations::class);
        Event::listen([PosSaleCompleted::class, PosRefundIssued::class, PosCashMovementRecorded::class], SyncPosOperations::class);
        Event::listen(Verified::class, ProvisionVerifiedSignup::class);
        Event::listen([PaymentReceived::class, PaymentRefundConfirmed::class], SyncPaymentOperations::class);
    }

    /** E-mails de verificação e de redefinição de senha com a identidade e o idioma do VetorFlex. */
    protected function configureAuthMail(): void
    {
        VerifyEmail::toMailUsing(fn (User $notifiable, string $url): MailMessage => (new MailMessage)
            ->subject('Confirme seu e-mail no VetorFlex')
            ->greeting("Falta pouco, {$notifiable->name}!")
            ->line('Confirme seu endereço de e-mail para ativar a conta. Logo em seguida, o ambiente da sua empresa é criado com as aplicações escolhidas.')
            ->action('Confirmar e-mail', $url)
            ->line('O link vale por '.config('auth.verification.expire', 60).' minutos. Se você não criou uma conta no VetorFlex, ignore esta mensagem.'));

        ResetPassword::toMailUsing(function (User $notifiable, string $token): MailMessage {
            $minutes = (int) config('auth.passwords.'.config('auth.defaults.passwords').'.expire', 60);

            return (new MailMessage)
                ->subject('Redefinição de senha do VetorFlex')
                ->greeting('Olá!')
                ->line('Recebemos um pedido para redefinir a senha da sua conta no VetorFlex.')
                ->action('Criar nova senha', route('password.reset', ['token' => $token, 'email' => $notifiable->getEmailForPasswordReset()]))
                ->line("O link vale por {$minutes} minutos.")
                ->line('Se você não fez esse pedido, nenhuma ação é necessária: sua senha atual continua valendo.');
        });
    }

    /**
     * Configure default behaviors for production-ready applications.
     */
    protected function configureDefaults(): void
    {
        Date::use(CarbonImmutable::class);

        DB::prohibitDestructiveCommands(
            app()->isProduction(),
        );

        // Consultas N+1 viram erro no desenvolvimento e nos testes (auditoria OMNICHANNEL-12.1); em produção, nunca
        // derrubam uma tela.
        Model::preventLazyLoading(! app()->isProduction());

        // Política única em todos os ambientes: no mínimo 8 caracteres, sem exigência de composição (senhas só com
        // números são aceitas).
        Password::defaults(fn (): Password => Password::min(8));
    }
}
