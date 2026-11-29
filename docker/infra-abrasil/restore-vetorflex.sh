#!/bin/sh
# VetorFlex — restauração de um backup feito por backup-vetorflex.sh.
#
# Uso:
#   docker/infra-abrasil/restore-vetorflex.sh <diretório-do-backup> <contêiner-mysql> <banco-destino> <volume-destino>
#
# Exemplo em ambiente isolado (recomendado antes de qualquer restauração em produção):
#   docker/infra-abrasil/restore-vetorflex.sh /opt/infra-abrasil/backups/vetorflex/20261129-020000 \
#       vetorflex-restore-mysql vetorflex vetorflex-restore-storage
#
# Confere os checksums antes de tocar em qualquer coisa. O banco de destino é recriado do zero e o volume de destino
# é esvaziado: confira os nomes. Em produção, pare app/worker/scheduler antes (docs/BACKUP-RESTORE.md).
set -eu

[ $# -eq 4 ] || { echo "uso: $0 <backup> <contêiner-mysql> <banco> <volume>" >&2; exit 2; }
SRC="$1"; MYSQL="$2"; DB="$3"; VOLUME="$4"

(cd "$SRC" && sha256sum -c SHA256SUMS)

DUMP=$(ls "$SRC"/*.sql.gz | head -n 1)
echo "restaurando $DUMP em $MYSQL/$DB"
docker exec "$MYSQL" sh -c "MYSQL_PWD=\"\$MYSQL_ROOT_PASSWORD\" mysql -uroot -e 'DROP DATABASE IF EXISTS \`$DB\`; CREATE DATABASE \`$DB\` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;'"
zcat "$DUMP" | docker exec -i "$MYSQL" sh -c "MYSQL_PWD=\"\$MYSQL_ROOT_PASSWORD\" mysql -uroot \"$DB\""

echo "restaurando arquivos em $VOLUME"
docker volume create "$VOLUME" >/dev/null
docker run --rm -v "$VOLUME":/data -v "$(cd "$SRC" && pwd)":/backup:ro alpine:3.22 \
    sh -c 'find /data -mindepth 1 -delete && tar -C /data -xzf /backup/storage.tar.gz && chown -R 82:82 /data'

echo "restauração concluída. Confira com a mesma APP_KEY: login, uma empresa e um arquivo privado."
