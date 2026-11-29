# Backup e restauração — VetorFlex

Criado na OMNICHANNEL-13. Complementa `PRODUCTION-DEPLOYMENT.md` (implantação na infra-abrasil) e `DEPLOYMENT.md`
(rollback de código).

> **Um backup só vale depois de restaurado.** O procedimento abaixo foi executado de ponta a ponta na
> OMNICHANNEL-13, em ambiente local isolado (evidências na seção 6).

## 1. O que precisa ser protegido

| Item                  | Onde fica                                                  | Como é protegido                                                |
| --------------------- | ---------------------------------------------------------- | --------------------------------------------------------------- |
| Banco `vetorflex`     | MySQL 8.4 compartilhado da infra (`infra-abrasil-mysql-1`) | backup geral diário da infra + `backup-vetorflex.sh`            |
| Arquivos privados     | volume `vetorflex_vetorflex-storage` (`storage/app`)       | `backup-vetorflex.sh` (`storage.tar.gz`)                        |
| — imagens de produtos | `storage/app/private/...`                                  | idem (servidas só pela aplicação, com autorização)              |
| — XML e PDF fiscais   | `storage/app/private/fiscal` (ou `FISCAL_STORAGE_ROOT`)    | idem; **guarda legal**, nunca descartar                         |
| `APP_KEY`             | `.env.production`                                          | **cofre fora da VPS**                                           |
| `.env.production`     | `gateway/vetorflex/.env.production` (600)                  | **cofre fora da VPS**                                           |
| Redis                 | volume `vetorflex_vetorflex-redis`                         | não precisa de backup: só fila, cache e sessões (ver abaixo)    |
| Imagens Docker        | `vetorflex-app:<tag>`, `vetorflex-web:<tag>`               | reconstruíveis a partir do Git; manter a anterior para rollback |

**Sem a `APP_KEY` o backup não serve por inteiro.** Credenciais de provedores (Efí, Spedy), certificados e
importações pendentes são gravados criptografados com ela. No teste da seção 6, o mesmo backup restaurado com
outra chave deixou a credencial ilegível (`DecryptException`), enquanto o resto do banco abriu normalmente.

Sobre o Redis: perder o Redis derruba as sessões (usuários entram de novo) e pode perder jobs ainda não
processados (e-mails em fila). Cobranças e documentos fiscais são reconciliados pelo agendador
(`payments:reconcile`, `fiscal:reconcile`), então nada financeiro ou fiscal depende só da fila.

## 2. Backup

### 2.1 Automático (VPS)

- **Banco:** o `scripts/backup-mysql.sh` da infra (cron 02:30, 14 dias) salva todos os bancos do MySQL compartilhado,
  incluindo o `vetorflex`, assim que ele existir.
- **Banco + arquivos do VetorFlex:** `docker/infra-abrasil/backup-vetorflex.sh` (cron sugerido 02:45, 30 dias):

```bash
45 2 * * * /opt/infra-abrasil/gateway/vetorflex/docker/infra-abrasil/backup-vetorflex.sh >> /var/log/vetorflex-backup.log 2>&1
```

O script:

- faz o `mysqldump --single-transaction --routines --events --triggers` dentro do contêiner do MySQL. A senha root
  é lida lá dentro e nunca passa pela linha de comando do host;
- só aceita o dump que termina em `Dump completed`;
- empacota o volume de arquivos com um contêiner `alpine` somente leitura;
- grava `SHA256SUMS` e deixa tudo com permissão 600 em diretório 700;
- aplica a retenção só depois de um backup completo; em caso de falha, sai com erro e não apaga nada.

Variáveis para outros ambientes: `VETORFLEX_BACKUP_ROOT`, `VETORFLEX_RETENTION`, `VETORFLEX_MYSQL`, `VETORFLEX_DB` e
`VETORFLEX_VOLUME` (ver o cabeçalho do script).

### 2.2 Antes de cada implantação

```bash
docker/infra-abrasil/backup-vetorflex.sh /opt/infra-abrasil/backups/vetorflex/pre-deploy-$(date +%Y%m%d-%H%M)
```

Diretórios com nome fora do padrão de data não entram na retenção automática: apague-os manualmente quando não
forem mais necessários.

### 2.3 Cópia fora do servidor (pendente de decisão)

Hoje todos os backups da infra ficam no mesmo disco da VPS. Uma falha do disco ou a perda da VPS leva junto o
sistema e os backups. **É preciso decidir o destino externo** (outro provedor, armazenamento de objetos, máquina
do escritório) e agendar a cópia, por exemplo com `rclone` ou `rsync` de `/opt/infra-abrasil/backups/vetorflex`.
A cópia externa deve ser criptografada, porque contém dados pessoais de clientes das empresas.

## 3. Política de retenção

| Conjunto                          | Retenção                                     |
| --------------------------------- | -------------------------------------------- |
| Diário da infra (todos os bancos) | 14 dias (`BACKUP_RETENTION_DAYS`)            |
| Diário do VetorFlex               | 30 dias (`VETORFLEX_RETENTION`)              |
| Pré-implantação                   | até a próxima versão estável; depois, manual |
| Cópia externa                     | a definir (sugestão: 12 mensais)             |
| Documentos fiscais                | dentro do próprio sistema, pelo prazo legal  |

## 4. Restauração em ambiente isolado (teste periódico)

Repita ao menos uma vez por mês e depois de mudanças grandes de schema. Nada aqui toca na produção.

```bash
B=/opt/infra-abrasil/backups/vetorflex/<AAAAMMDD-HHMMSS>

# 1. MySQL 8.4 descartável, sem rede externa
docker run -d --name vf-restore-mysql -e MYSQL_ROOT_PASSWORD=<senha-temporária> mysql:8.4 \
    --character-set-server=utf8mb4 --collation-server=utf8mb4_unicode_ci
docker network create vf-restore && docker network connect vf-restore vf-restore-mysql

# 2. Restauração (confere os checksums antes de tudo)
docker/infra-abrasil/restore-vetorflex.sh "$B" vf-restore-mysql vetorflex vf-restore-storage

# 3. Conferência com a APP_KEY do cofre, usando a mesma imagem da produção
docker run --rm --network vf-restore -v vf-restore-storage:/var/www/html/storage/app \
    -e APP_ENV=production -e APP_KEY='<do cofre>' -e DB_CONNECTION=mysql -e DB_HOST=vf-restore-mysql \
    -e DB_DATABASE=vetorflex -e DB_USERNAME=root -e DB_PASSWORD=<senha-temporária> \
    -e CACHE_STORE=array -e SESSION_DRIVER=array -e QUEUE_CONNECTION=sync \
    --entrypoint php vetorflex-app:<tag> artisan tinker --execute '...contagens, credencial, arquivo...'

# 4. Limpeza
docker rm -f vf-restore-mysql && docker volume rm vf-restore-storage && docker network rm vf-restore
```

Conferir, no mínimo:

- contagem de usuários, empresas, clientes e auditoria igual à da origem no momento do backup;
- uma senha conhecida validada contra o hash restaurado;
- uma credencial criptografada legível;
- o SHA-256 de um arquivo privado igual ao da origem.

## 5. Restauração em produção

Só com autorização e depois de comparar o backup em ambiente isolado (seção 4).

```bash
cd /opt/infra-abrasil/gateway/vetorflex
alias vf='docker compose -f compose.production.yaml -f compose.infra-abrasil.yaml --env-file /opt/infra-abrasil/.env --env-file .env.production'
docker/infra-abrasil/backup-vetorflex.sh /opt/infra-abrasil/backups/vetorflex/antes-da-restauracao-$(date +%Y%m%d-%H%M)
vf stop app worker scheduler web
docker/infra-abrasil/restore-vetorflex.sh <backup> infra-abrasil-mysql-1 vetorflex vetorflex_vetorflex-storage
vf exec redis redis-cli FLUSHALL     # sessões e caches anteriores deixam de valer
vf start app worker scheduler web
vf exec app php artisan vetorflex:production-check
```

- A restauração recria **somente** o banco `vetorflex` (os demais bancos do MySQL compartilhado não são tocados) e
  esvazia **somente** o volume indicado. Confira os nomes antes de rodar.
- Depois da restauração, rode `payments:reconcile` e `fiscal:reconcile` para alinhar cobranças e notas emitidas
  depois do backup.

## 6. Evidência — teste real (OMNICHANNEL-13, 29/11/2026)

Ambiente: produção simulada `vf-o13` (imagem de produção, MySQL 8.4.11 próprio, Redis, worker e agendador), em
`/var/tmp/vetor-scratch/omnichannel-13`, isolada das aplicações da VPS. A base passou pela jornada completa do
cliente antes do backup.

1. Gravados na origem: uma credencial de teste criptografada (provedor Spedy, que continuou indisponível) e o
   arquivo privado `o13/restore-proof.txt`, SHA-256 `472a2983…a5926f7003`.
2. `backup-vetorflex.sh` → `vetorflex.sql.gz` (21 KB) e `storage.tar.gz`, com `SHA256SUMS`.
3. `restore-vetorflex.sh` num MySQL 8.4 novo (`vf-o13-restore-mysql`) e num volume novo
   (`vf-o13-restore-storage`): checksums `OK`.
4. Conferência com a imagem de produção:

| Verificação                    | Origem      | Restaurado                        |
| ------------------------------ | ----------- | --------------------------------- |
| Usuários / empresas / clientes | 4/2/2       | 4/2/2                             |
| Módulos do catálogo            | 9           | 9                                 |
| Registros de auditoria         | 14          | 14                                |
| Login do cliente (hash)        | —           | válido; empresa `active`          |
| Credencial criptografada       | —           | legível com a mesma `APP_KEY`     |
| Credencial com outra `APP_KEY` | —           | **ilegível** (`DecryptException`) |
| SHA-256 do arquivo privado     | `472a2983…` | `472a2983…` (idêntico)            |

Correção feita durante o teste: o `storage.tar.gz` saía com permissão 644, porque o `tar` roda num contêiner e não
herda o `umask` do host. O script agora aplica 600 em todos os arquivos do backup.
