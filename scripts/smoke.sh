#!/usr/bin/env bash
set -euo pipefail

API_URL="${API_URL:-http://localhost:8000}"
WS_URL="${WS_URL:-ws://localhost:8000}"
APP_KEY="${APP_KEY:-chat-key}"
API="$API_URL/api/v1"
DIR="$(cd "$(dirname "$0")" && pwd)"

json() { python3 -c "import sys,json; d=json.load(sys.stdin); print(eval('d'+sys.argv[1]))" "$1"; }
post() { curl -sf -X POST "$API$1" -H 'Accept: application/json' -H 'Content-Type: application/json' "${@:2}"; }
get()  { curl -sf "$API$1" -H 'Accept: application/json' "${@:2}"; }

register() {
  post /auth/register -d "{\"name\":\"$1\",\"email\":\"$1-$RANDOM$RANDOM@example.com\",\"password\":\"password123\"}" | json '["token"]'
}

echo "1) Cadastrando usuários"
T1=$(register ana)
T2=$(register bia)

echo "2) Ana cria sala, Bia entra"
ROOM=$(post /rooms -H "Authorization: Bearer $T1" -d '{"name":"Smoke test"}' | json '["data"]["id"]')
post "/rooms/$ROOM/join" -H "Authorization: Bearer $T2" -o /dev/null
echo "   sala $ROOM, membros: $(get "/rooms/$ROOM/members" -H "Authorization: Bearer $T1" | json '["data"].__len__()')"

echo "3) Bia conecta no presence channel presence-room.$ROOM"
[ -d "$DIR/ws-client/node_modules" ] || (cd "$DIR/ws-client" && npm install --silent)
WS_LOG=$(mktemp)
API_URL="$API_URL" WS_URL="$WS_URL" APP_KEY="$APP_KEY" TOKEN="$T2" ROOM_ID="$ROOM" \
  node "$DIR/ws-client/client.mjs" --exit-after=1 > "$WS_LOG" 2>&1 &
WS_PID=$!
for _ in $(seq 1 50); do grep -q '"online"' "$WS_LOG" && break; sleep 0.1; done
grep '"online"' "$WS_LOG" || { cat "$WS_LOG"; exit 1; }

echo "4) Ana envia mensagem"
CID=$(python3 -c 'import uuid; print(uuid.uuid4())')
BODY="{\"body\":\"olá do smoke test\",\"client_message_id\":\"$CID\"}"
post "/rooms/$ROOM/messages" -H "Authorization: Bearer $T1" -d "$BODY" -w '   HTTP %{http_code}\n' -o /dev/null

echo "5) Aguardando evento message.sent no WebSocket (fila -> worker -> Reverb)"
for _ in $(seq 1 100); do kill -0 $WS_PID 2>/dev/null || break; sleep 0.1; done
grep '"message.sent"' "$WS_LOG" || { echo "   evento não recebido"; cat "$WS_LOG"; kill $WS_PID 2>/dev/null; exit 1; }

echo "6) Reenvio com o mesmo client_message_id (idempotente)"
post "/rooms/$ROOM/messages" -H "Authorization: Bearer $T1" -d "$BODY" -w '   HTTP %{http_code}\n' -o /dev/null

echo "7) Histórico"
get "/rooms/$ROOM/messages?limit=10" -H "Authorization: Bearer $T2" | json '["data"].__len__()' | sed 's/^/   mensagens: /'

echo "OK"
