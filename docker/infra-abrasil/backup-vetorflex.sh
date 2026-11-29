#!/bin/sh
# VetorFlex — backup do banco e dos arquivos persistentes (volume vetorflex-storage), com checksum e retenção.
#
# Uso (na VPS, a partir de qualquer diretório):
#   docker/infra-abrasil/backup-vetorflex.sh [destino]
#
# Variáveis opcionais:
#   VETORFLEX_BACKUP_ROOT   raiz dos backups              (padrão: /opt/infra-abrasil/backups/vetorflex)
#   VETORFLEX_RETENTION     dias de retenção               (padrão: 30)
#   VETORFLEX_MYSQL         contêiner do MySQL             (padrão: infra-abrasil-mysql-1)
#   VETORFLEX_DB            banco                          (padrão: vetorflex)
#   VETORFLEX_VOLUME        volume dos arquivos            (padrão: vetorflex_vetorflex-storage)
#
# A senha do MySQL é lida dentro do contêiner (MYSQL_ROOT_PASSWORD), nunca passa pela linha de comando do host.
# Um dump só é aceito se terminar com "Dump completed". Se algo falhar, sai com erro e não aplica a retenção.
# A APP_KEY e o .env.production NÃO entram aqui: ficam em cofre separado (docs/BACKUP-RESTORE.md).
set -eu

ROOT="${VETORFLEX_BACKUP_ROOT:-/opt/infra-abrasil/backups/vetorflex}"
RETENTION="${VETORFLEX_RETENTION:-30}"
MYSQL="${VETORFLEX_MYSQL:-infra-abrasil-mysql-1}"
DB="${VETORFLEX_DB:-vetorflex}"
VOLUME="${VETORFLEX_VOLUME:-vetorflex_vetorflex-storage}"
DEST="${1:-$ROOT/$(date +%Y%m%d-%H%M%S)}"

umask 077
mkdir -p "$DEST"
echo "[$(date '+%F %T')] backup do VetorFlex em $DEST"

docker exec "$MYSQL" sh -c "MYSQL_PWD=\"\$MYSQL_ROOT_PASSWORD\" mysqldump -uroot --no-tablespaces --single-transaction --routines --events --triggers --set-gtid-purged=OFF \"$DB\"" \
    | gzip > "$DEST/$DB.sql.gz.tmp"
if ! zcat "$DEST/$DB.sql.gz.tmp" | tail -n 1 | grep -q 'Dump completed'; then
    rm -f "$DEST/$DB.sql.gz.tmp"
    echo "FALHA: dump do banco $DB incompleto" >&2
    exit 1
fi
mv "$DEST/$DB.sql.gz.tmp" "$DEST/$DB.sql.gz"
echo "  ok banco    $DB ($(du -h "$DEST/$DB.sql.gz" | cut -f1))"

docker volume inspect "$VOLUME" >/dev/null
docker run --rm -v "$VOLUME":/data:ro -v "$DEST":/backup alpine:3.22 \
    tar -C /data -czf /backup/storage.tar.gz .
tar -tzf "$DEST/storage.tar.gz" >/dev/null
echo "  ok arquivos $VOLUME ($(du -h "$DEST/storage.tar.gz" | cut -f1))"

(cd "$DEST" && sha256sum ./*.gz > SHA256SUMS)
chmod 600 "$DEST"/*   # o tar roda num contêiner e não herda o umask do host

# Retenção: só diretórios com nome de data (AAAAMMDD-HHMMSS) dentro da raiz padrão.
if [ "$(dirname "$DEST")" = "$ROOT" ]; then
    find "$ROOT" -mindepth 1 -maxdepth 1 -type d -name '[0-9][0-9][0-9][0-9][0-9][0-9][0-9][0-9]-[0-9][0-9][0-9][0-9][0-9][0-9]' -mtime "+$RETENTION" -exec rm -rf {} +
fi

echo "[$(date '+%F %T')] backup concluído ($(du -sh "$DEST" | cut -f1)); retenção de $RETENTION dias"
