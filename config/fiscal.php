<?php

return [
    'spedy' => [
        // Rotas base da API v1 da Spedy (docs.spedy.com.br). Sandbox e produção são contas separadas.
        'base_urls' => [
            'sandbox' => 'https://sandbox-api.spedy.com.br/v1',
            'production' => 'https://api.spedy.com.br/v1',
        ],
        'timeout' => (int) env('FISCAL_SPEDY_TIMEOUT', 30),
        // Tolerância de horário da assinatura do webhook (Standard Webhooks), em segundos.
        'webhook_tolerance' => 300,
    ],

    // Disco privado dos XML e PDF (config/filesystems.php, disco `fiscal`).
    'disk' => env('FISCAL_DISK', 'fiscal'),

    // Prazo sem confirmação após o envio: o documento passa a "Falha de comunicação" e pode ser reenviado com o
    // mesmo identificador (a consulta pelo identificador vem antes).
    'unconfirmed_after_minutes' => (int) env('FISCAL_UNCONFIRMED_AFTER_MINUTES', 30),

    // Carta de correção sem evento da SEFAZ no provedor depois deste prazo: dada como não registrada, e uma nova
    // carta (com todas as correções) pode ser enviada.
    'correction_confirmation_minutes' => (int) env('FISCAL_CORRECTION_CONFIRMATION_MINUTES', 60),
    // Carta enviada sem resposta do provedor (timeout) e sem evento depois deste prazo: não registrada.
    'correction_unconfirmed_minutes' => (int) env('FISCAL_CORRECTION_UNCONFIRMED_MINUTES', 15),

    // Inutilização sem resposta: só pode ser reenviada depois de conferida no provedor e não localizada, passado este
    // prazo desde o último envio.
    'disablement_recheck_minutes' => (int) env('FISCAL_DISABLEMENT_RECHECK_MINUTES', 15),

    // Aviso de vencimento do certificado A1 (dias).
    'certificate_warning_days' => 30,
];
