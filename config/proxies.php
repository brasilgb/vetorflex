<?php

/*
 * Proxies confiáveis (cabeçalhos X-Forwarded-*). Em produção o VetorFlex fica atrás do proxy HTTPS da infraestrutura
 * e do contêiner `web`; sem isso, a aplicação veria as requisições como HTTP, geraria URLs http e recusaria os links
 * assinados (verificação de e-mail, convites). Lista separada por vírgulas; aplicada em AppServiceProvider.
 */
return [
    'trusted' => array_values(array_filter(array_map('trim', explode(',', (string) env('TRUSTED_PROXIES', '127.0.0.1,10.0.0.0/8,172.16.0.0/12,192.168.0.0/16'))))),
];
