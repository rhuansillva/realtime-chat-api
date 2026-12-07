#!/bin/sh
set -e

cache_config() {
    php artisan config:cache
    php artisan route:cache
    php artisan event:cache
}

role="${1:-api}"
shift || true

case "$role" in
    api)
        cache_config
        exec php artisan octane:frankenphp \
            --host=0.0.0.0 --port="${PORT:-8000}" \
            --workers="${OCTANE_WORKERS:-auto}" \
            --max-requests="${OCTANE_MAX_REQUESTS:-500}" "$@"
        ;;
    reverb)
        cache_config
        exec php artisan reverb:start --host=0.0.0.0 --port="${REVERB_SERVER_PORT:-8080}" "$@"
        ;;
    worker)
        cache_config
        exec php artisan queue:work rabbitmq \
            --queue="${WORKER_QUEUES:-broadcasts,default}" \
            --sleep=0.1 --tries=5 --timeout=30 \
            --max-jobs="${WORKER_MAX_JOBS:-1000}" --max-time="${WORKER_MAX_TIME:-3600}" "$@"
        ;;
    migrate)
        php artisan migrate --force
        exec php artisan rabbitmq:setup
        ;;
    *)
        exec "$role" "$@"
        ;;
esac
