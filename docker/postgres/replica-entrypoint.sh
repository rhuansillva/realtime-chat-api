#!/bin/bash
set -euo pipefail

if [ ! -s "$PGDATA/PG_VERSION" ]; then
    echo "Aguardando primário em ${PRIMARY_HOST}..."
    until pg_isready -h "$PRIMARY_HOST" -p 5432 -U "$REPLICATION_USER"; do sleep 1; done

    export PGPASSWORD="$REPLICATION_PASSWORD"
    pg_basebackup -h "$PRIMARY_HOST" -p 5432 -U "$REPLICATION_USER" \
        -D "$PGDATA" -X stream -R -S replica_1 -P
    chmod 0700 "$PGDATA"
fi

exec postgres -c hot_standby=on
