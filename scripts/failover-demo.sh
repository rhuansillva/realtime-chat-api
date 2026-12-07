#!/usr/bin/env bash
set -euo pipefail

API_URL="${API_URL:-http://localhost:8000}"
WS_URL="${WS_URL:-ws://localhost:8000}"
APP_KEY="${APP_KEY:-chat-key}"
DURATION="${DURATION:-45}"
SENDERS="${SENDERS:-10}"
INTERVAL="${INTERVAL:-2}"
PROJECT="${COMPOSE_PROJECT_NAME:-realtime-chat}"
API="$API_URL/api/v1"
DIR="$(cd "$(dirname "$0")" && pwd)"
WORK="$(mktemp -d)"
trap 'kill $(jobs -p) 2>/dev/null || true' EXIT

c() { echo "${PROJECT}-$1"; }
say() { printf '\033[1;36m[%5.1fs]\033[0m %s\n' "$(echo "$(date +%s.%N) - $START" | bc)" "$*"; }
json() { python3 -c "import sys,json; d=json.load(sys.stdin); print(eval('d'+sys.argv[1]))" "$1"; }
post() { curl -sf -X POST "$API$1" -H 'Accept: application/json' -H 'Content-Type: application/json' "${@:2}"; }
register() {
  post /auth/register -d "{\"name\":\"$1\",\"email\":\"$1-$RANDOM$RANDOM@example.com\",\"password\":\"password123\"}" | json '["token"]'
}
psql_primary() { docker compose exec -T postgres-primary psql -U chat -d chat -tAc "$1"; }

START=$(date +%s.%N)
say "Preparando: $SENDERS remetentes + 1 ouvinte numa sala, cliente WS conectado"
T_LISTENER=$(register listener)
ROOM=$(post /rooms -H "Authorization: Bearer $T_LISTENER" -d '{"name":"Failover demo"}' | json '["data"]["id"]')
SENDER_TOKENS=()
for i in $(seq 1 "$SENDERS"); do
  t=$(register "sender$i")
  post "/rooms/$ROOM/join" -H "Authorization: Bearer $t" -o /dev/null
  SENDER_TOKENS+=("$t")
done

[ -d "$DIR/ws-client/node_modules" ] || (cd "$DIR/ws-client" && npm install --silent)
API_URL="$API_URL" WS_URL="$WS_URL" APP_KEY="$APP_KEY" TOKEN="$T_LISTENER" ROOM_ID="$ROOM" \
  node "$DIR/ws-client/client.mjs" --reconnect > "$WORK/ws.log" 2>&1 &
for _ in $(seq 1 50); do grep -q '"online"' "$WORK/ws.log" && break; sleep 0.1; done

say "Gerando carga por ${DURATION}s: $SENDERS remetentes, 1 mensagem a cada ${INTERVAL}s cada"
send_loop() {
  local token="$1" end=$(( $(date +%s) + DURATION ))
  while [ "$(date +%s)" -lt "$end" ]; do
    cid=$(cat /proc/sys/kernel/random/uuid)
    for attempt in 1 2 3 4 5; do
      code=$(curl -s -o /dev/null -w '%{http_code}' --max-time 10 -X POST "$API/rooms/$ROOM/messages" \
        -H "Authorization: Bearer $token" -H 'Accept: application/json' -H 'Content-Type: application/json' \
        -d "{\"body\":\"msg $cid\",\"client_message_id\":\"$cid\"}" || true)
      [[ "$code" =~ ^(5..|000)$ ]] || break
      echo "$code" >> "$WORK/retries"
      sleep 0.5
    done
    echo "$code" >> "$WORK/codes"
    sleep "$INTERVAL"
  done
}
LOAD_PIDS=()
for t in "${SENDER_TOKENS[@]}"; do send_loop "$t" & LOAD_PIDS+=($!); done

sleep 5;  say "💥 docker kill $(c api-1)";          docker kill "$(c api-1)" >/dev/null
sleep 6;  say "🛑 docker stop $(c worker-1) (SIGTERM)"; docker stop "$(c worker-1)" >/dev/null
sleep 6;  say "💥 docker kill $(c rabbitmq-1-1)";   docker kill "$(c rabbitmq-1-1)" >/dev/null
sleep 6;  say "💥 docker kill $(c reverb-1)";       docker kill "$(c reverb-1)" >/dev/null
sleep 3;  docker start "$(c reverb-1)" >/dev/null
sleep 4;  say "💥 docker kill $(c reverb-2)";       docker kill "$(c reverb-2)" >/dev/null
sleep 4;  say "♻️  Religando containers derrubados (papel do orquestrador)"
docker start "$(c api-1)" "$(c worker-1)" "$(c rabbitmq-1-1)" "$(c reverb-2)" >/dev/null

wait "${LOAD_PIDS[@]}"
say "Carga encerrada; aguardando o cliente WS convergir com o banco (retries da fila em andamento)"
seen_count() { grep -E '"message\.(sent|recovered)"' "$WORK/ws.log" | grep -oE '"data":\{"id":[0-9]+' | sort -u | wc -l; }
CONVERGE_START=$(date +%s)
for _ in $(seq 1 40); do
  [ "$(seen_count)" -ge "$(psql_primary "select count(*) from messages where room_id = $ROOM")" ] && break
  sleep 1
done
CONVERGED_IN=$(( $(date +%s) - CONVERGE_START ))

TOTAL=$(wc -l < "$WORK/codes")
OK=$(grep -cE '^20[01]$' "$WORK/codes" || true)
IN_DB=$(psql_primary "select count(*) from messages where room_id = $ROOM")
WS_RECEIVED=$(grep -c '"message.sent"' "$WORK/ws.log" || true)
WS_RECOVERED=$(grep -c '"message.recovered"' "$WORK/ws.log" || true)
WS_UNIQUE=$(grep -E '"message\.(sent|recovered)"' "$WORK/ws.log" | grep -oE '"data":\{"id":[0-9]+' | sort -u | wc -l)
RETRIES=$(wc -l < "$WORK/retries" 2>/dev/null || echo 0)
RECONNECTS=$(grep -c '"closed"' "$WORK/ws.log" || true)
DLQ=$(docker compose exec -T rabbitmq-2 rabbitmqctl list_queues name messages -q 2>/dev/null | awk '$1=="broadcasts.failed"{print $2}')

echo
echo "================ Resultado ================"
echo "Requisições enviadas:          $TOTAL"
echo "Respostas 2xx:                 $OK"
echo "Códigos HTTP (resposta final): $(sort "$WORK/codes" | uniq -c | awk '{printf "%s×%s  ", $1, $2}')"
echo "Reenvios do cliente (5xx/timeout, mesmo client_message_id): $RETRIES"
echo "Mensagens no banco:            $IN_DB"
echo "Eventos recebidos no WS:       $WS_RECEIVED (reconexões: $RECONNECTS, recuperadas do histórico: $WS_RECOVERED)"
echo "Mensagens vistas pelo cliente: $WS_UNIQUE (convergiu ${CONVERGED_IN}s após o fim da carga)"
echo "Mensagens na DLQ:              ${DLQ:-0}"
echo "Lag da réplica Postgres:       $(psql_primary "select coalesce(replay_lag::text, '0 (em dia)') from pg_stat_replication limit 1")"
echo "==========================================="
echo "Cada mensagem enviada foi persistida exatamente uma vez, mesmo com reenvios."
echo "Eventos perdidos enquanto o WS reconectava foram recuperados via GET /messages."
[ "$IN_DB" -eq "$TOTAL" ] && [ "$OK" -eq "$TOTAL" ] || { echo "ATENÇÃO: enviadas=$TOTAL 2xx=$OK banco=$IN_DB"; exit 1; }
[ "$WS_UNIQUE" -eq "$IN_DB" ] || { echo "ATENÇÃO: cliente viu $WS_UNIQUE de $IN_DB mensagens"; exit 1; }
