#!/bin/sh
# VetorFlex — inicialização do contêiner (app, worker e agendador usam a mesma imagem).
# Migrations NÃO são executadas automaticamente: rode-as de forma explícita e após o backup (ver PRODUCTION-CHECKLIST).
set -eu

if [ -z "${APP_KEY:-}" ]; then
    echo "vetorflex: APP_KEY não definida; recusando iniciar (as credenciais criptografadas dependem dela)." >&2
    exit 1
fi

mkdir -p storage/app/private storage/framework/cache/data storage/framework/sessions storage/framework/views storage/logs bootstrap/cache

# Caches de configuração, rotas, eventos e views gerados com as variáveis reais de produção.
php artisan optimize --no-interaction >/dev/null || echo "vetorflex: aviso: php artisan optimize falhou; seguindo sem cache" >&2

exec "$@"
