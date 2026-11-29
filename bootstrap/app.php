<?php

use App\Http\Middleware\AddRobotsHeader;
use App\Http\Middleware\EnsureCompanyRecords;
use App\Http\Middleware\EnsureModulePermission;
use App\Http\Middleware\EnsureRootAdmin;
use App\Http\Middleware\HandleAppearance;
use App\Http\Middleware\HandleInertiaRequests;
use App\Http\Middleware\ResolveTenant;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Middleware\AddLinkHeadersForPreloadedAssets;
use Illuminate\Http\Request;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->alias([
            'tenant' => ResolveTenant::class,
            'tenant.records' => EnsureCompanyRecords::class,
            'module.permission' => EnsureModulePermission::class,
            'root.admin' => EnsureRootAdmin::class,
        ]);
        // A autorização do RootAdmin vem antes da resolução dos modelos da rota: um usuário comum recebe 403 sem
        // descobrir se o registro existe (sem enumeração de identificadores) e o resultado não depende do banco.
        $middleware->prependToPriorityList(before: SubstituteBindings::class, prepend: EnsureRootAdmin::class);
        $middleware->encryptCookies(except: ['appearance', 'sidebar_state']);
        // Notificações dos provedores de pagamento: autenticadas pelo token secreto da conta e pela origem.
        $middleware->validateCsrfTokens(except: ['webhooks/payments/*', 'webhooks/fiscal/*']);

        $middleware->web(append: [
            HandleAppearance::class,
            HandleInertiaRequests::class,
            AddLinkHeadersForPreloadedAssets::class,
            AddRobotsHeader::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );

        // Páginas de erro com a identidade do VetorFlex. Em depuração, 500 e 503 mantêm o detalhamento do framework.
        $exceptions->respond(function (Response $response, Throwable $exception, Request $request): Response {
            $status = $response->getStatusCode();

            if (! in_array($status, [403, 404, 419, 429, 500, 503], true)
                || ($status >= 500 && config('app.debug') && ! app()->isDownForMaintenance())
                || ($request->expectsJson() && ! $request->header('X-Inertia'))
                || $request->is('webhooks/*')) {
                return $response;
            }

            // Sessão expirada numa navegação do Inertia: volta à página com o aviso, sem perder o contexto.
            if ($status === 419 && $request->header('X-Inertia')) {
                Inertia::flash('toast', ['type' => 'error', 'message' => 'Sua sessão expirou. Atualize a página e tente novamente.']);

                return back();
            }

            try {
                return Inertia::render('errors/status', ['status' => $status])->toResponse($request)->setStatusCode($status);
            } catch (Throwable) {
                // Sem assets compilados ou com falha na renderização: página estática.
                return $response;
            }
        });
    })->create();
