# Implantação e rollback

Guia para publicar o VetorFlex em produção. Nenhum deploy foi executado até a OMNICHANNEL-12; publicar exige
autorização do proprietário. O roteiro de conferência está em `VETORFLEX-CHECKLIST-PRODUCAO.md` e parte dele é verificada por
`php artisan vetorflex:production-check`.

## Requisitos

- **PHP 8.4** com as extensões: `pdo_mysql`, `mbstring`, `bcmath`, `intl`, `gd`, `zip`, `openssl`, `curl`, `fileinfo` e `redis` (phpredis) ou `predis`.
- **Banco**: MySQL 8.4 (alvo de produção), validado na OMNICHANNEL-12 (ver "Validação no MySQL 8.4"). O MariaDB 11.8 segue em uso no desenvolvimento local.
- **Redis 7**: filas, cache e sessão em produção.
- **Node 20+**: só para gerar os assets (`npm ci && npm run build`). O servidor não precisa de Node em execução.
- **Servidor web**: Nginx ou Caddy com HTTPS, apontando para `public/`.

## Variáveis de ambiente (produção)

| Variável                                                   | Valor recomendado                                             | Observação                                                                                                                             |
| ---------------------------------------------------------- | ------------------------------------------------------------- | -------------------------------------------------------------------------------------------------------------------------------------- |
| `APP_ENV` / `APP_DEBUG`                                    | `production` / `false`                                        | Nunca `true` em produção.                                                                                                              |
| `APP_URL`                                                  | `https://<domínio>`                                           | Usado nos links de e-mail (redefinição de senha, convite, confirmação do responsável fiscal) e nas URLs de webhook.                    |
| `APP_KEY`                                                  | `php artisan key:generate --show` (uma vez)                   | Criptografa credenciais, CSC e chaves de integração. **Perder a chave torna esses dados ilegíveis**; guarde-a fora do servidor.        |
| `APP_LOCALE` / `APP_FALLBACK_LOCALE`                       | `pt_BR` / `en`                                                |                                                                                                                                        |
| `DB_*`                                                     | Usuário próprio da aplicação, sem privilégios de superusuário |                                                                                                                                        |
| `QUEUE_CONNECTION`                                         | `redis`                                                       | Transmissão fiscal, webhooks e arquivos rodam na fila.                                                                                 |
| `CACHE_STORE` / `SESSION_DRIVER`                           | `redis`                                                       |                                                                                                                                        |
| `SESSION_SECURE_COOKIE`                                    | `true`                                                        | Exige HTTPS.                                                                                                                           |
| `MAIL_*`                                                   | SMTP transacional com SPF, DKIM e DMARC no domínio            | **Obrigatório**: sem e-mail não há boas-vindas, convites, avisos de teste, redefinição de senha nem confirmação do responsável fiscal. |
| `COMMERCIAL_CONTACT_EMAIL` / `COMMERCIAL_CONTACT_WHATSAPP` | Canais comerciais reais                                       | Sem eles, a página pública mostra apenas o formulário.                                                                                 |
| `COMMERCIAL_TRIAL_DAYS`                                    | `14`                                                          |                                                                                                                                        |
| `FISCAL_STORAGE_ROOT`                                      | Volume persistente com backup                                 | XML e PDF fiscais (guarda obrigatória).                                                                                                |

Credenciais de provedores (Efí, Spedy) **não** ficam no `.env`:

- as da plataforma são informadas no RootAdmin;
- as das empresas, nas telas de configuração.

Todas são guardadas criptografadas com a `APP_KEY`.

## Processos

- **Web**: PHP-FPM atrás do servidor web.
- **Fila**: `php artisan queue:work redis --tries=3 --timeout=90 --sleep=1`, sob Supervisor ou systemd, com reinício automático.
    - Mantenha ao menos 1 processo.
    - Depois de cada deploy, rode `php artisan queue:restart`.
- **Agendador**: `* * * * * php /caminho/artisan schedule:run >> /dev/null 2>&1`. Tarefas agendadas:
    - `finance:generate-recurrences` (diária);
    - `payments:reconcile` (15 em 15 minutos);
    - `fiscal:reconcile` (5 em 5 minutos);
    - `commercial:expire-trials` (diária, 00:10);
    - limpezas das etapas anteriores.
- **Health check**: `GET /up` responde 200 quando a aplicação inicializa.
    - Monitore também a fila: idade do job mais antigo e a tabela `failed_jobs`.
    - Monitore o último `schedule:run`.

### Docker (produção)

Desde a OMNICHANNEL-12 há imagem própria e pilha de produção, validadas localmente:

- `Dockerfile` com alvos:
    - `app`: PHP-FPM 8.4 Alpine com `pdo_mysql`, `redis`, `gd`, `intl`, `bcmath`, `zip`, `pcntl` e `opcache`; roda como `www-data`, com _health check_ por `cgi-fcgi` e `opcache.validate_timestamps=0`;
    - `web`: Nginx com os arquivos públicos compilados e cabeçalhos de segurança.
- `compose.production.yaml`:
    - `app`, `worker` (`queue:work redis`), `scheduler` (`schedule:work`), `web` e `redis` (AOF);
    - MySQL 8.4 opcional (perfil `database`);
    - volumes persistentes (`vetorflex-storage`, `vetorflex-redis`, `vetorflex-mysql`), `restart: unless-stopped`, logs `json-file` com rotação e _health checks_ em todos os serviços.
- `docker/entrypoint.sh`:
    - recusa iniciar sem `APP_KEY`;
    - gera os caches (`php artisan optimize`) com as variáveis reais;
    - **não** roda migrations.
- `.env.production.example`: modelo das variáveis. O `.env.production` real fica fora do Git (permissão `600`).

Padrões reaproveitados da infraestrutura do VetorOS: imagem PHP-FPM + worker e agendador como serviços da mesma imagem, cópia do build do front-end, logs com rotação e proxy HTTPS da `infra-abrasil`. Não há dependência entre as aplicações: o VetorFlex tem rede, Redis e volumes próprios. Para usar o MySQL compartilhado da `infra-abrasil`, crie o banco e o usuário dedicados (como em `mysql-init/01-databases.sh`) e aponte `DB_HOST` para ele.

```bash
cp .env.production.example .env.production && chmod 600 .env.production   # preencher
docker compose -f compose.production.yaml --env-file .env.production build
docker compose -f compose.production.yaml --env-file .env.production up -d
docker compose -f compose.production.yaml exec app php artisan migrate --force     # após o backup
docker compose -f compose.production.yaml exec app php artisan vetorflex:production-check
```

`compose.yaml` continua sendo só para desenvolvimento (MySQL e Redis locais). O worker dele passou a usar a base PHP da imagem de produção, que tem as extensões.

## HTTPS e domínio

- Certificado TLS válido (Let's Encrypt ou equivalente) e redirecionamento de HTTP para HTTPS.
- Cabeçalhos recomendados: HSTS, `X-Content-Type-Options: nosniff`, `Referrer-Policy: strict-origin-when-cross-origin`.
- **Webhooks**: precisam de HTTPS público.
    - Pagamentos: `https://<domínio>/webhooks/payments/efi/<token>`, registrado pela tela de configurações da empresa.
    - Fiscal: `https://<domínio>/webhooks/fiscal/spedy`, registrado no RootAdmin.

## Primeira implantação

```bash
composer install --no-dev --optimize-autoloader
npm ci && npm run build
php artisan key:generate                    # somente na primeira vez
php artisan migrate --force
php artisan db:seed --class=PlatformModuleSeeder --force   # catálogo; não cria dados de demonstração
php artisan rootadmin:create                # primeiro administrador da plataforma
php artisan storage:link
php artisan config:cache && php artisan route:cache && php artisan view:cache && php artisan event:cache
```

- Os seeders de demonstração (`DatabaseSeeder`) recusam-se a rodar fora de `local` e `testing`. Não os execute em produção.
- No RootAdmin, antes de abrir a venda:
    - preencha valores e textos do catálogo;
    - disponibilize as aplicações;
    - configure os provedores (sandbox até a homologação).

## Atualização (deploy)

1. Faça o backup (ver abaixo) e anote o commit em produção.
2. Ative o modo de manutenção: `php artisan down --retry=60`.
3. Atualize o código, rode `composer install --no-dev -o` e `npm ci && npm run build`.
4. `php artisan migrate --force`.
5. `php artisan optimize` e `php artisan queue:restart`.
6. `php artisan up`. Confira `/up`, o login, a fila e o log.

As migrations das etapas são aditivas. Quando alguma exigir janela, a etapa informa.

## Backups e recuperação

- **Banco**: dump diário consistente, retido por 30 dias, com uma cópia fora do servidor.
    - MySQL: `mysqldump --single-transaction --routines --triggers`.
    - O dump também é a base do rollback de migrations.
- **Arquivos**:
    - `storage/app/private` (anexos, imagens e documentos fiscais);
    - o volume de `FISCAL_STORAGE_ROOT`.
    - Documentos fiscais têm guarda legal: não os descarte.
- **`APP_KEY` e `.env`**: em cofre separado. Sem a `APP_KEY`, credenciais e certificados criptografados são irrecuperáveis.
- **Teste de restauração**: restaure periodicamente num ambiente separado e confira login, uma empresa e um documento fiscal.

## Rollback

1. `php artisan down`.
2. Volte o código para o commit anterior e reconstrua os assets (`npm ci && npm run build`).
3. **Banco**:
    - se a versão nova só acrescentou colunas e tabelas (caso das etapas até aqui), o código anterior convive com elas e o rollback de schema é desnecessário;
    - se houver incompatibilidade, restaure o dump feito antes do deploy;
    - use `php artisan migrate:rollback --step=N` apenas para migrations sem dados novos, pois remover colunas apaga dados.
4. `php artisan optimize:clear && php artisan optimize && php artisan queue:restart`, depois `php artisan up`.
5. Documentos fiscais transmitidos e cobranças emitidas durante a versão revertida continuam válidos nos provedores. A conciliação (`fiscal:reconcile`, `payments:reconcile`) atualiza a situação após o retorno.

## Logs

- Canal `daily` (ou `stack` com `daily` e um serviço externo), com retenção de 14 a 30 dias.
- Os logs não contêm credenciais, CSC, certificados nem payloads completos (garantido pelos módulos).
- **Auditoria de negócio**: tabela `audit_logs`, consultável no RootAdmin.

## Segurança e isolamento (checklist)

- [ ] `APP_DEBUG=false`, HTTPS e cookies seguros.
- [ ] Usuário de banco sem privilégios administrativos.
- [ ] RootAdmin com senha forte; administradores revisados.
- [ ] O isolamento entre empresas é garantido por `company_id` + `tenant.records` e coberto pela suíte de testes.
- [ ] Permissões e dependências dos módulos: o catálogo é a fonte e o backend valida tudo.
- [ ] Rate limiting ativo: login 5/min, cadastro 5/min, contato 10/h, webhooks.
- [ ] Emissão fiscal em produção somente após homologação e liberação por empresa no RootAdmin.

## Validação no MySQL 8.4

Concluída na OMNICHANNEL-12, com MySQL 8.4.11 em contêiner temporário (`utf8mb4_unicode_ci`, `sql_mode` padrão do 8.4 com `ONLY_FULL_GROUP_BY` e `STRICT_TRANS_TABLES`):

- `migrate` completo (38 migrations), `migrate:reset` e nova aplicação;
- seeders, incluindo os demonstrativos de ambiente local;
- regressão completa com `php artisan test --parallel` apontando para o MySQL 8.4;
- esquema conferido:
    - 95 tabelas InnoDB, todas em `utf8mb4_unicode_ci`;
    - 35 colunas JSON;
    - 243 chaves estrangeiras e 475 índices;
    - nenhum nome acima de 64 caracteres;
- transações com isolamento `REPEATABLE-READ`.

Resultado final: 573 aprovados e 2 ignorados (575 testes). O único teste que divergiu na primeira rodada revelou que o vínculo de modelo da rota rodava antes da checagem de RootAdmin: um usuário comum recebia 404 em vez de 403 conforme o identificador existisse ou não. Isso foi corrigido com a prioridade de middleware em `bootstrap/app.php`. Detalhes em `OMNICHANNEL-12.md`.

Para repetir:

```bash
docker run -d --name vf-mysql84 -e MYSQL_ROOT_PASSWORD=<senha-local> -p 127.0.0.1:33084:3306 mysql:8.4 \
  --character-set-server=utf8mb4 --collation-server=utf8mb4_unicode_ci
DB_CONNECTION=mysql DB_HOST=127.0.0.1 DB_PORT=33084 DB_DATABASE=vetorflex_test DB_USERNAME=root DB_PASSWORD=<senha-local> \
  php artisan test --parallel
```
