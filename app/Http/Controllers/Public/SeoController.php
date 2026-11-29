<?php

namespace App\Http\Controllers\Public;

use App\Http\Controllers\Controller;
use App\Support\Seo;
use Illuminate\Http\Response;

/** `robots.txt` e `sitemap.xml` gerados a partir do APP_URL, sem expor áreas privadas. */
class SeoController extends Controller
{
    public function robots(): Response
    {
        $lines = app()->isProduction()
            ? ['User-agent: *', 'Allow: /', 'Disallow: /dashboard', 'Disallow: /rootadmin', 'Disallow: /login', 'Disallow: /cadastro', 'Disallow: /forgot-password', 'Disallow: /reset-password', 'Disallow: /email', 'Disallow: /settings', 'Disallow: /company', 'Disallow: /webhooks', '', 'Sitemap: '.route('sitemap')]
            // Fora de produção (homologação, desenvolvimento) nada é indexado.
            : ['User-agent: *', 'Disallow: /'];

        return response(implode("\n", $lines)."\n", 200, ['Content-Type' => 'text/plain; charset=UTF-8']);
    }

    public function sitemap(): Response
    {
        $urls = array_map(fn (string $name): string => '    <url><loc>'.e(route($name)).'</loc></url>', Seo::INDEXABLE_ROUTES);
        $xml = '<?xml version="1.0" encoding="UTF-8"?>'."\n".'<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">'."\n".implode("\n", $urls)."\n".'</urlset>'."\n";

        return response($xml, 200, ['Content-Type' => 'application/xml; charset=UTF-8']);
    }
}
