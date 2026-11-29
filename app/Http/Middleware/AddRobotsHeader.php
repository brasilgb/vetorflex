<?php

namespace App\Http\Middleware;

use App\Support\Seo;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Garante que nada além das páginas públicas seja indexado (autenticação, painel, RootAdmin, webhooks, erros). */
class AddRobotsHeader
{
    /** @param  Closure(Request): (Response)  $next */
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);
        $indexable = app()->isProduction() && in_array($request->route()?->getName(), [...Seo::INDEXABLE_ROUTES, 'sitemap', 'robots'], true) && $response->isSuccessful();

        if (! $indexable && ! $response->headers->has('X-Robots-Tag')) {
            $response->headers->set('X-Robots-Tag', 'noindex, nofollow');
        }

        return $response;
    }
}
