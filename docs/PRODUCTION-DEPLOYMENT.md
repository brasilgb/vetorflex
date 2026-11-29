# Implantação em produção — VetorFlex na infra-abrasil

Criado na OMNICHANNEL-13. É o roteiro específico para a VPS da ABrasilSistemas (`srv1990862`, Docker, Nginx +
Certbot em contêiner). Os procedimentos gerais (variáveis, processos, atualização e rollback) estão em
`DEPLOYMENT.md`; a conferência item a item, em `PRODUCTION-CHECKLIST.md`; backup e restauração, em
`BACKUP-RESTORE.md`.

> **Nada deste roteiro foi executado na VPS.** A implantação depende de autorização expressa e das decisões
> listadas em "Pré-requisitos do responsável".

## 1. Arquitetura na VPS

```text
Internet ──443──▶ infra-abrasil-nginx-1 (Nginx + Let's Encrypt, rede infra-abrasil-network)
                       │  proxy HTTP → vetorflex-web:80
                       ▼
          ┌──────────── projeto Compose "vetorflex" ────────────┐
          │ web (Nginx, arquivos compilados, cabeçalhos)         │
          │   └─FastCGI→ app (PHP-FPM 8.4)                       │
          │ worker (queue:work redis) · scheduler (schedule:work)│
          │ redis (próprio, AOF, nome vetorflex-redis)           │
          └──────────────────────────────────────────────────────┘
                       │ app/worker/scheduler → mysql:3306
                       ▼
          infra-abrasil-mysql-1 (MySQL 8.4 compartilhado; banco vetorflex, usuário vetorflex_user)
```

- **Padrão das demais aplicações:** MySQL 8.4 compartilhado com banco e usuário dedicados, Nginx da infra como
  único ponto de entrada, HTTPS por Let's Encrypt, logs `json-file` com rotação e `restart: unless-stopped`.
- **Isolamento:**
    - projeto Compose próprio (`vetorflex`), imagens próprias (`vetorflex-app`, `vetorflex-web`);
    - Redis próprio, sem dividir chaves, filas ou sessões com outras aplicações;
    - volume próprio de arquivos (`vetorflex_vetorflex-storage`);
    - usuário de banco com privilégio só no banco `vetorflex`;
    - nenhum serviço existente é recriado: só o vhost novo no Nginx e o banco novo no MySQL.
- **Diferença deliberada:** o VetorFlex tem o próprio Nginx (`web`) com os arquivos compilados dentro da imagem.
  O Nginx da infra faz proxy HTTP, sem montar volumes de build. Rollback de imagem, portanto, reverte também os
  arquivos públicos.

Arquivos:

| Arquivo                                             | Função                                                                    |
| --------------------------------------------------- | ------------------------------------------------------------------------- |
| `Dockerfile`                                        | alvos `app` (PHP-FPM, worker, agendador) e `web` (Nginx)                  |
| `compose.production.yaml`                           | pilha isolada (com MySQL próprio opcional, perfil `database`)             |
| `compose.infra-abrasil.yaml`                        | override para esta VPS: MySQL compartilhado e entrada pelo Nginx da infra |
| `.env.production.example`                           | modelo das variáveis (sem segredos)                                       |
| `docker/infra-abrasil/nginx-vetorflex.conf.example` | vhost do Nginx da infra (modelo, domínio a definir)                       |
| `docker/infra-abrasil/backup-vetorflex.sh`          | backup do banco e dos arquivos, com checksum e retenção                   |
| `docker/infra-abrasil/restore-vetorflex.sh`         | restauração de um backup (ambiente isolado ou produção)                   |

Atalho usado abaixo:

```bash
cd /opt/infra-abrasil/gateway/vetorflex
# O .env da infra vem primeiro: fornece ABRASIL_MAIL_* (SMTP institucional) para o override.
alias vf='docker compose -f compose.production.yaml -f compose.infra-abrasil.yaml --env-file /opt/infra-abrasil/.env --env-file .env.production'
```

## 2. Recursos necessários

Medidos na validação local da OMNICHANNEL-13 (ver `OMNICHANNEL-13.md`, seção "Recursos"). A VPS tem 4 vCPU,
15 GiB de RAM e 139 GB livres; os serviços atuais usam cerca de 3,1 GiB.

| Serviço   | Limite de memória | CPU | Observação                                                              |
| --------- | ----------------- | --- | ----------------------------------------------------------------------- |
| app       | 1 GiB             | 1,5 | PHP-FPM, até 20 processos; uso real em repouso bem abaixo               |
| worker    | 512 MiB           | 1,0 | e-mails, notificações, integrações                                      |
| scheduler | 256 MiB           | 0,5 | conciliações e expiração do teste                                       |
| web       | 128 MiB           | 0,5 | arquivos estáticos e FastCGI                                            |
| redis     | 256 MiB           | 0,5 | `maxmemory 192mb`, `volatile-lru` (fila e chaves sem prazo preservadas) |
| MySQL     | compartilhado     | —   | banco novo; crescimento inicial de dezenas de MB                        |

- **Imagens:** `app` ≈ 262 MB, `web` ≈ 79 MB por versão. Mantenha a versão anterior para rollback.
- **Armazenamento:** volume de arquivos (imagens, anexos, XML/PDF fiscais) começa vazio; reserve alguns GB e
  acompanhe com `docker system df -v`. Backups em `/opt/infra-abrasil/backups/vetorflex` (30 dias).

## 3. Pré-requisitos do responsável

Sem eles a implantação não começa:

1. **Autorização expressa** para implantar e para o merge definitivo em `main` da versão aprovada.
2. ~~Domínio~~ **resolvido:** `vetorflex.com.br` e `www.vetorflex.com.br` com A `2.25.235.159` (29/11/2026).
3. ~~E-mail transacional~~ **decidido:** conta institucional `contato@abrasilsistemas.com.br`, a mesma de todas as
   aplicações. As credenciais vêm do `.env` da infra (`ABRASIL_MAIL_*`) pelo override; nada a preencher no
   `.env.production`. SPF e DKIM ok; DMARC em `p=none` (`PRODUCTION-CHECKLIST.md`, seção 6).
4. **Contato comercial:** `COMMERCIAL_CONTACT_EMAIL=contato@abrasilsistemas.com.br` (já no modelo) e, se houver,
   `COMMERCIAL_CONTACT_WHATSAPP`.
5. **Cofre** para a `APP_KEY` e o `.env.production` (fora da VPS).
6. **Dados do primeiro RootAdmin** (nome e e-mail; a senha é digitada por ele na criação).
7. **Configuração comercial**: preços e quais aplicações abrir para venda. Nada é definido sem autorização.

## 4. Primeira implantação

### 4.1 Código e imagens

```bash
cd /opt/infra-abrasil/gateway/vetorflex
git fetch origin && git checkout <tag-ou-commit-aprovado>
export VETORFLEX_TAG=$(git rev-parse --short HEAD)
vf build app web          # worker e scheduler usam a imagem do app
docker image ls 'vetorflex-*'
```

### 4.2 Segredos

```bash
cp .env.production.example .env.production && chmod 600 .env.production
docker run --rm vetorflex-app:$VETORFLEX_TAG php artisan key:generate --show   # copie para APP_KEY e para o cofre
openssl rand -base64 33                                                          # senha do banco (DB_PASSWORD)
```

Preencha: `APP_KEY`, `APP_URL=https://vetorflex.com.br`, `DB_PASSWORD`, `COMMERCIAL_CONTACT_WHATSAPP` (se houver) e
`VETORFLEX_TAG`. `DB_HOST`, `REDIS_HOST` e `MAIL_*` (SMTP institucional) são definidos pelo override. Não reutilize senhas de outros sistemas.

### 4.3 Banco dedicado no MySQL compartilhado

O `mysql-init/01-databases.sh` da infra só roda num volume vazio; para um banco novo, crie manualmente:

```bash
docker exec -i infra-abrasil-mysql-1 sh -c 'MYSQL_PWD="$MYSQL_ROOT_PASSWORD" mysql -uroot' <<'SQL'
CREATE DATABASE IF NOT EXISTS vetorflex CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
CREATE USER IF NOT EXISTS 'vetorflex_user'@'%' IDENTIFIED BY '<DB_PASSWORD do .env.production>';
GRANT ALL PRIVILEGES ON vetorflex.* TO 'vetorflex_user'@'%';
FLUSH PRIVILEGES;
SQL
```

Para manter a infra reproduzível, acrescente as mesmas linhas a `mysql-init/01-databases.sh` (com
`VETORFLEX_DB_PASSWORD`) num commit da infra-abrasil.

### 4.4 Migrations, catálogo e primeiro RootAdmin

```bash
vf run --rm --no-deps app php artisan migrate --force
vf run --rm --no-deps app php artisan db:seed --class=PlatformModuleSeeder --force
vf run --rm --no-deps app php artisan rootadmin:create      # interativo; senha digitada, nunca em argumento
```

Resultado esperado: 39 migrations, 9 módulos fora da venda, provedores Efí e Spedy indisponíveis, 1 RootAdmin,
nenhuma empresa ou movimentação.

### 4.5 Serviços

```bash
vf up -d
vf ps                                      # todos healthy
vf exec app php artisan vetorflex:production-check
```

### 4.6 Nginx e certificado

1. Copie os blocos de `docker/infra-abrasil/nginx-vetorflex.conf.example` para `nginx/conf.d/apps.conf` da infra,
   trocando `__VETORFLEX_DOMAIN__` por `vetorflex.com.br`. Ative primeiro só o bloco HTTP (porta 80).
2. `docker compose exec nginx nginx -t && docker compose exec nginx nginx -s reload` (na raiz da infra).
3. Emita o certificado pelo Certbot da infra (webroot `/var/www/certbot`), como nas demais aplicações.
4. Ative os blocos HTTPS, `nginx -t` e `reload`.
5. Confira: `curl -fsS https://<domínio>/up` e `curl -sI https://<domínio>/login | grep -i x-robots-tag`.

Nenhum outro vhost é alterado. A renovação automática (`scripts/renew-certs.sh`, cron 03:00) passa a cobrir o
novo certificado.

### 4.7 Backup agendado

```bash
# crontab do root, depois do backup geral (02:30):
45 2 * * * /opt/infra-abrasil/gateway/vetorflex/docker/infra-abrasil/backup-vetorflex.sh >> /var/log/vetorflex-backup.log 2>&1
```

O banco já entra no backup diário geral da infra; este agendamento acrescenta os arquivos e um dump próprio.
Cópia fora do servidor: ver `BACKUP-RESTORE.md`.

### 4.8 Homologação pós-implantação

Seguir `PRODUCTION-CHECKLIST.md`, seções 6, 9 e 11: e-mails reais (verificação, recuperação, convite), jornada de
cadastro com uma empresa de teste, telas em desktop e celular. Integrações Efí e Spedy continuam bloqueadas.

## 5. Atualização

```bash
cd /opt/infra-abrasil/gateway/vetorflex
docker/infra-abrasil/backup-vetorflex.sh                 # backup antes de tudo
git rev-parse --short HEAD > ../vetorflex-previous-tag   # versão atual, para rollback
git fetch origin && git checkout <nova-versão>
export VETORFLEX_TAG=$(git rev-parse --short HEAD)       # e atualize VETORFLEX_TAG no .env.production
vf build app web
vf run --rm --no-deps app php artisan migrate --force    # só se a versão trouxer migrations
vf up -d --no-deps app worker scheduler web
vf exec app php artisan queue:restart
curl -fsS https://<domínio>/up
```

Sempre recrie `app`, `worker` e `scheduler` juntos: os três usam a mesma imagem e um worker antigo continuaria
processando a fila com o código anterior.

## 6. Rollback

1. `export VETORFLEX_TAG=$(cat ../vetorflex-previous-tag)` (e no `.env.production`).
2. `vf up -d --no-deps app worker scheduler web` — as imagens anteriores continuam locais, sem rebuild.
3. Migrations aditivas (todas até aqui) dispensam reverter o banco. Se a versão nova tiver alterado dados de forma
   incompatível, restaure o backup feito no passo 1 da atualização (`BACKUP-RESTORE.md`, seção "Produção").
4. `vf exec app php artisan queue:restart` e confira `/up`, login e fila.

## 7. Recuperação após falha de implantação

| Sintoma                                   | Ação                                                                                           |
| ----------------------------------------- | ---------------------------------------------------------------------------------------------- |
| `app` não sobe: "APP_KEY não definida"    | `.env.production` incompleto. Restaure do cofre.                                               |
| `app` unhealthy, `optimize` falhou no log | Erro de configuração; `vf logs app`. Corrija o `.env.production` ou volte a imagem (rollback). |
| Migration falhou no meio                  | Não repita às cegas. Restaure o dump pré-deploy, volte a imagem e analise o erro.              |
| 502 no domínio                            | `vf ps`; `web` precisa estar na rede `infra-abrasil-network` com o nome `vetorflex-web`.       |
| E-mails não chegam                        | `vf logs worker`; confira `MAIL_*` e SPF/DKIM do remetente.                                    |
| Fila parada                               | `vf restart worker`; confira `failed_jobs`.                                                    |

Em qualquer falha, as demais aplicações não são afetadas: o VetorFlex só compartilha o MySQL (banco próprio) e o
Nginx (vhost próprio). Para tirar o VetorFlex do ar sem mexer no resto: `vf stop` e remover o vhost.
