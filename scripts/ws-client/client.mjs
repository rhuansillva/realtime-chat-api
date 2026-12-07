import WebSocket from 'ws';

const env = (name, fallback) => process.env[name] ?? fallback;
const API_URL = env('API_URL', 'http://localhost:8000');
const WS_URL = env('WS_URL', 'ws://localhost:8000');
const APP_KEY = env('APP_KEY', 'chat-key');
const TOKEN = env('TOKEN');
const ROOM_ID = env('ROOM_ID');
const sendTyping = process.argv.includes('--typing');
const reconnect = process.argv.includes('--reconnect');
const exitAfterArg = process.argv.find((a) => a.startsWith('--exit-after='));
const exitAfter = exitAfterArg ? Number(exitAfterArg.split('=')[1]) : Infinity;

if (!TOKEN || !ROOM_ID) {
  console.error('Defina TOKEN e ROOM_ID.');
  process.exit(1);
}

const channel = `presence-room.${ROOM_ID}`;
let ws;
let received = 0;
let subscriptions = 0;
const seen = new Set();

const log = (label, data) => console.log(JSON.stringify({ at: new Date().toISOString(), label, data }));

function connect() {
  ws = new WebSocket(`${WS_URL}/app/${APP_KEY}?protocol=7&client=node&version=1.0`);

  ws.on('message', async (raw) => {
    const msg = JSON.parse(raw.toString());
    const data = typeof msg.data === 'string' ? safeJson(msg.data) : msg.data;

    switch (msg.event) {
      case 'pusher:connection_established':
        log('connected', data);
        await subscribe(data.socket_id);
        return;
      case 'pusher:ping':
        ws.send(JSON.stringify({ event: 'pusher:pong', data: {} }));
        return;
      case 'pusher_internal:subscription_succeeded':
        log('online', Object.values(data.presence?.hash ?? {}));
        if (++subscriptions > 1) {
          await resync();
          setTimeout(resync, 2000);
        }
        if (sendTyping) {
          ws.send(JSON.stringify({ event: 'client-typing', channel, data: { typing: true } }));
          log('whisper-sent', { event: 'client-typing' });
        }
        return;
      case 'pusher_internal:member_added':
        log('joining', data.user_info);
        break;
      case 'pusher_internal:member_removed':
        log('leaving', data);
        break;
      case 'pusher:error':
        log('error', data);
        return;
      case 'message.sent':
        seen.add(data.id);
        log(msg.event, data);
        break;
      default:
        log(msg.event, data);
    }

    if (++received >= exitAfter) {
      ws.close();
      process.exit(0);
    }
  });

  ws.on('close', (code) => {
    log('closed', { code });
    if (reconnect) setTimeout(connect, 1000);
  });

  ws.on('error', (err) => {
    log('ws-error', err.message);
    if (!reconnect) process.exit(1);
  });
}

connect();

async function subscribe(socketId) {
  const res = await fetch(`${API_URL}/api/broadcasting/auth`, {
    method: 'POST',
    headers: {
      Authorization: `Bearer ${TOKEN}`,
      Accept: 'application/json',
      'Content-Type': 'application/json',
    },
    body: JSON.stringify({ socket_id: socketId, channel_name: channel }),
  });

  if (!res.ok) {
    log('auth-failed', { status: res.status, body: await res.text() });
    if (!reconnect) process.exit(1);
    return;
  }

  const { auth, channel_data } = await res.json();
  ws.send(JSON.stringify({ event: 'pusher:subscribe', data: { channel, auth, channel_data } }));
}

async function resync() {
  const res = await fetch(`${API_URL}/api/v1/rooms/${ROOM_ID}/messages?limit=100`, {
    headers: { Authorization: `Bearer ${TOKEN}`, Accept: 'application/json' },
  });
  if (!res.ok) return log('resync-failed', { status: res.status });

  const { data } = await res.json();
  const missed = data.filter((m) => !seen.has(m.id));
  for (const m of missed) {
    seen.add(m.id);
    log('message.recovered', { id: m.id });
  }
  log('resynced', { recovered: missed.length });
}

function safeJson(s) {
  try {
    return JSON.parse(s);
  } catch {
    return s;
  }
}
