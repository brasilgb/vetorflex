<?php

/*
 * Ajustes do VetorFlex sobre os padrões de e-mail do framework (os demais valores vêm do .env e do framework).
 * SMTP de produção: ver docs/PRODUCTION-CHECKLIST.md e .env.example (MAIL_*).
 */
return [
    'default' => env('MAIL_MAILER', 'log'),

    'mailers' => [
        'smtp' => [
            'transport' => 'smtp',
            'scheme' => env('MAIL_SCHEME'),
            'url' => env('MAIL_URL'),
            'host' => env('MAIL_HOST', '127.0.0.1'),
            'port' => env('MAIL_PORT', 2525),
            'username' => env('MAIL_USERNAME'),
            'password' => env('MAIL_PASSWORD'),
            'timeout' => (int) env('MAIL_TIMEOUT', 20),
            // Vazio conta como ausente: um EHLO sem nome é recusado pelo SMTP ("501 Missing hostname").
            'local_domain' => env('MAIL_EHLO_DOMAIN') ?: parse_url((string) env('APP_URL', 'http://localhost'), PHP_URL_HOST),
        ],
        'log' => [
            'transport' => 'log',
            'channel' => env('MAIL_LOG_CHANNEL'),
        ],
        'array' => [
            'transport' => 'array',
        ],
        'failover' => [
            'transport' => 'failover',
            'mailers' => ['smtp', 'log'],
            'retry_after' => 60,
        ],
    ],

    'from' => [
        // Variável vazia (comum ao copiar o exemplo) não pode gerar e-mail sem remetente; `vetorflex:production-check` alerta.
        'address' => env('MAIL_FROM_ADDRESS') ?: 'nao-responda@vetorflex.local',
        'name' => env('MAIL_FROM_NAME') ?: 'VetorFlex',
    ],

    'reply_to' => [
        'address' => env('MAIL_REPLY_TO_ADDRESS') ?: null,
        'name' => env('MAIL_REPLY_TO_NAME', 'Equipe VetorFlex'),
    ],

    'markdown' => [
        'theme' => 'vetorflex',
        'paths' => [
            resource_path('views/vendor/mail'),
        ],
    ],
];
