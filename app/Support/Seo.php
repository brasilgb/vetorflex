<?php

namespace App\Support;

/**
 * Metadados de SEO das páginas públicas, renderizados no servidor por `app.blade.php`.
 * Páginas sem `seo` (autenticação, painel, RootAdmin, erros) recebem `noindex`.
 */
class Seo
{
    /** Rotas públicas indexáveis (também listadas no sitemap). */
    public const INDEXABLE_ROUTES = ['home', 'legal.privacy', 'legal.terms'];

    /**
     * @param  array<string, mixed>|null  $structured  dados estruturados (JSON-LD) coerentes com a página
     * @return array{title: string, description: string, canonical: string, image: string, index: bool, structured: array<string, mixed>|null}
     */
    public static function page(string $title, string $description, string $routeName, ?array $structured = null): array
    {
        return [
            'title' => $title,
            'description' => $description,
            'canonical' => route($routeName),
            'image' => url('/brand/og-image.png'),
            'index' => true,
            'structured' => $structured,
        ];
    }

    /**
     * Organização e aplicação, sem avaliações, preços ou números inventados.
     *
     * @return array<string, mixed>
     */
    public static function organization(): array
    {
        $company = (string) config('commercial.company.name');
        $email = config('commercial.contact.email');

        return [
            '@context' => 'https://schema.org',
            '@graph' => [
                array_filter([
                    '@type' => 'Organization',
                    '@id' => url('/').'#organization',
                    'name' => $company,
                    'url' => url('/'),
                    'logo' => url('/brand/icon-512.png'),
                    'email' => $email ?: null,
                ]),
                [
                    '@type' => 'SoftwareApplication',
                    'name' => 'VetorFlex',
                    'url' => url('/'),
                    'applicationCategory' => 'BusinessApplication',
                    'operatingSystem' => 'Web',
                    'inLanguage' => 'pt-BR',
                    'description' => 'Sistema de gestão modular para pequenos negócios: escolha as aplicações de que a empresa precisa.',
                    'publisher' => ['@id' => url('/').'#organization'],
                ],
            ],
        ];
    }
}
