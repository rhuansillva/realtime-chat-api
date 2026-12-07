# Realtime Chat

Chat em tempo real com API em **Laravel 13**, **Octane + FrankenPHP**, **Reverb** (WebSockets), **Sanctum**, **PostgreSQL** com réplica de leitura, **RabbitMQ** (filas quorum + dead-letter) e **Redis**, e frontend em **Vue 3 + TypeScript**. O foco está em alta disponibilidade: tudo roda com réplicas, e uma demo derruba containers enquanto o sistema recebe carga, sem perder mensagens.

![Sala com duas pessoas online, mensagens e aviso de digitando](docs/screenshot-sala.png)

- Salas com presença online (presence channels), indicador "digitando…" (whisper) e histórico paginado por cursor
- Frontend Vue com envio otimista, reenvio seguro e ressincronização automática quando a conexão cai
- Envio idempotente (`client_message_id`), broadcast assíncrono via RabbitMQ e rate limiting
- Docker Compose com Nginx, 2 réplicas de front/API/Reverb/workers, Postgres primário + réplica e cluster RabbitMQ de 3 nós
- Manifests Kubernetes (HPA, PDB, probes) e Terraform na AWS (EKS, RDS Multi-AZ, ElastiCache, Amazon MQ)
- CI no GitHub Actions: Pint, testes contra Postgres/RabbitMQ reais, testes do front, E2E com Playwright na stack completa, validação de IaC e build das imagens

## Arquitetura

```mermaid
flowchart LR
    C[Navegador<br/>Vue SPA] --> N[Nginx / Ingress]

    N -- "/ (estático)" --> WEB[Frontend<br/>Nginx x2]
    N -- "/api/*" --> A1[API Octane #1]
    N -- "/api/*" --> A2[API Octane #2]
    N -- "/app (WS)" --> R1[Reverb #1]
    N -- "/app (WS)" --> R2[Reverb #2]

    A1 & A2 -- escrita --> PG[(Postgres<br/>primário)]
    A1 & A2 -- leitura --> PGR[(Postgres<br/>réplica)]
    PG -. streaming replication .-> PGR

    A1 & A2 -- "publica BroadcastMessageJob" --> MQ{{RabbitMQ<br/>cluster 3 nós<br/>fila quorum}}
    MQ --> W1[Worker #1]
    MQ --> W2[Worker #2]
    MQ -. "esgotou tentativas" .-> DLQ[[broadcasts.failed]]

    W1 & W2 -- "HTTP publish" --> R1 & R2
    R1 <-- "pub/sub" --> RD[(Redis)]
    R2 <-- "pub/sub" --> RD
    A1 & A2 -- "cache / rate limit" --> RD
```

Fluxo de uma mensagem:

1. `POST /api/v1/rooms/{id}/messages` chega a qualquer réplica da API.
2. A API valida, checa se o usuário é membro e grava a mensagem no **primário** (uma transação; `client_message_id` único por usuário).
3. Depois do commit, publica `BroadcastMessageJob` na fila quorum `broadcasts` e responde `201`.
4. Um worker consome o job e publica o evento `message.sent` no Reverb.
5. O Reverb que recebeu o publish o repassa pelo Redis, e todas as instâncias o entregam aos clientes conectados no canal `presence-room.{id}`.

### Camadas

```
Controllers  →  FormRequests / Resources  →  Services  →  Repositories (interfaces)  →  Models
app/Http/Controllers/Api   app/Http/Requests      app/Services   app/Repositories/{Contracts,Eloquent}
                           app/Http/Resources
```

Controllers só orquestram HTTP. Regras de negócio (idempotência, paginação, publicação na fila) ficam nos services. Acesso a dados fica nos repositórios, registrados no container com `bind`, nunca `singleton` (ver [Octane](#cuidados-com-o-octane)).

## Como rodar

### Stack completa com alta disponibilidade (Docker)

Requisitos: Docker com Compose v2.

```bash
docker compose up -d --build --wait
```

| Serviço | Endereço |
|---|---|
| Frontend | http://localhost:8000 |
| API | http://localhost:8000/api/v1 |
| WebSocket (Reverb) | ws://localhost:8000/app/chat-key |
| RabbitMQ Management | http://localhost:15673 (chat / secret) |

O serviço one-shot `migrate` roda as migrations e declara a topologia do RabbitMQ (`php artisan rabbitmq:setup`) antes de API, Reverb e workers subirem.

Smoke test ponta a ponta (cadastro, sala, WebSocket, mensagem pela fila, idempotência, histórico):

```bash
scripts/smoke.sh
```

> A rede do compose usa a subnet `10.89.0.0/24`, para não depender dos pools padrão do Docker. Se conflitar com a sua rede, use `CHAT_SUBNET=172.31.250.0/24 docker compose up -d`.

### Desenvolvimento local (PHP no host)

Requisitos: PHP 8.3+ com `pdo_pgsql`, `redis`, `pcntl` e `sockets`, Composer e Docker (só para a infraestrutura).

```bash
composer install
cp .env.example .env && php artisan key:generate

docker compose -f docker-compose.dev.yml up -d --wait   # Postgres primário+réplica, RabbitMQ, Redis
php artisan migrate
php artisan rabbitmq:setup

# Em terminais separados:
php artisan octane:frankenphp --port=8000
php artisan reverb:start --port=8081
php artisan queue:work rabbitmq --queue=broadcasts,default --sleep=0.1
```

Frontend em modo dev (hot reload), apontando para a stack do compose em `:8000`:

```bash
cd frontend
npm install
cp .env.example .env
npm run dev        # http://localhost:5173 (o Vite repassa /api e /app para :8000)
```

### Testes

```bash
docker compose -f docker-compose.dev.yml up -d --wait
php artisan test        # 39 testes: Feature + Integration (RabbitMQ real)
vendor/bin/pint --test
```

Os testes usam o banco `testing` no Postgres (criado pelo script de init do primário). A suíte `Integration` publica e consome jobs num RabbitMQ real e confere que um job que esgota as tentativas vai para a dead-letter queue. Se o RabbitMQ não estiver acessível, ela é pulada.

| Arquivo | Cobre |
|---|---|
| `AuthTest` | cadastro, login, logout (revoga só o token atual), rotas protegidas |
| `RoomTest` | criar/listar (`?mine=1`), entrar/sair (idempotente), membros só para membros |
| `MessageHistoryTest` | paginação por cursor `?before=`, autor, autorização, validação |
| `SendMessageTest` | envio + job na fila, idempotência, conflito entre salas, 403, rate limit |
| `ChannelAuthorizationTest` | `/api/broadcasting/auth`: membro recebe `channel_data`, não membro 403 |
| `BroadcastPublisherTest` | reconexão após queda do broker; mensagem aceita mesmo sem fila |
| `OctaneSafetyTest` | nada de singletons com estado, nada de `static` mutável, auth sem vazamento |
| `RabbitMQQueueTest` | filas quorum + DLX, consumo com ack, job falho na `*.failed` |

Frontend:

```bash
cd frontend
npm run lint && npm run typecheck
npm test                 # 22 testes (Vitest)
npx playwright test      # E2E contra a stack do compose (http://localhost:8000)
```

| Arquivo | Cobre |
|---|---|
| `lib/messages.spec.ts` | merge sem duplicatas (WS, resposta do POST e resync em qualquer ordem), ordenação, agrupamento |
| `stores/room.spec.ts` | envio otimista, WS antes da resposta, falha e retry com o mesmo `client_message_id` |
| `lib/typing.spec.ts` | throttle do aviso de digitando e expiração |
| `api/http.spec.ts` | erros tipados (422, 429 com `Retry-After`, 401) |
| `components/Composer.spec.ts` | Enter envia, Shift+Enter quebra linha |
| `e2e/chat.spec.ts` | dois navegadores: entrar na sala, presença, digitando, mensagens nos dois sentidos, saída |

## Frontend

SPA em Vue 3 (`<script setup>`, TypeScript), Vue Router, Pinia, Tailwind CSS v4 e `laravel-echo` + `pusher-js`, em `frontend/`. É servida pelo mesmo Nginx da API, na mesma origem, então não precisa de CORS.

**O que tem:**

- cadastro e login com erros por campo, e aviso de "tente em N s" quando o rate limit bloqueia;
- lista de salas (todas ou só as minhas), criar sala, entrar e sair;
- histórico com scroll infinito para cima (`?before=`), mensagens agrupadas por autor e por dia;
- quem está online (anel âmbar no avatar) e painel de membros;
- "Fulano está digitando…" via whisper;
- banner quando a conexão em tempo real cai, com ressincronização automática quando ela volta;
- layout responsivo: no celular, as salas abrem num menu lateral.

**Decisões:**

- **Envio otimista com reenvio seguro.** A mensagem aparece na hora como "enviando", com um `client_message_id` gerado no navegador (`crypto.randomUUID()`). Se o envio falhar (rede, 5xx, 429), ela fica marcada e "Tentar de novo" reenvia com o **mesmo** id. Se a primeira tentativa tiver chegado a gravar, a API devolve a mensagem existente em vez de duplicar.
- **Uma lista, três fontes.** A mesma mensagem pode chegar pela resposta do POST, pelo evento `message.sent` e pela ressincronização, em qualquer ordem. `mergeMessages` deduplica por (autor, `client_message_id`) e ordena pelo `id` do servidor.
- **Ressincronização.** Quando o WebSocket reconecta, o pusher-js se reinscreve no canal e o front busca a página mais recente do histórico. Faz isso duas vezes, com 2 s de intervalo, porque a leitura vem da réplica do Postgres.
- **Token no `localStorage`.** É simples e sobrevive a recarregar a página, mas fica acessível a scripts da página. O Nginx do front envia uma Content-Security-Policy restrita (scripts só da própria origem) para reduzir o risco de XSS. A alternativa, autenticação SPA do Sanctum com cookie `HttpOnly`, exige sessão e CSRF.

## API

Todas as rotas ficam em `/api/v1`, recebem e devolvem JSON e (exceto cadastro e login) exigem `Authorization: Bearer <token>`.

| Método | Rota | Descrição |
|---|---|---|
| POST | `/auth/register` | `{name, email, password, device_name?}`, devolve `201 {token, user}` |
| POST | `/auth/login` | `{email, password, device_name?}`, devolve `200 {token, user}` |
| POST | `/auth/logout` | revoga o token atual, `204` |
| GET | `/me` | usuário autenticado |
| GET | `/rooms?mine=1&per_page=20` | salas (cursor pagination), com `members_count` e `is_member` |
| POST | `/rooms` | `{name, description?}`; quem cria já entra na sala |
| GET | `/rooms/{id}` | detalhes da sala |
| POST | `/rooms/{id}/join` | entrar (idempotente), `204` |
| POST | `/rooms/{id}/leave` | sair, `204` |
| GET | `/rooms/{id}/members` | membros (só para membros) |
| GET | `/rooms/{id}/messages?before={id}&limit=50` | histórico, do mais novo para o mais antigo |
| POST | `/rooms/{id}/messages` | `{body, client_message_id (uuid)}`, devolve `201` ou `200` quando é reenvio |
| POST | `/api/broadcasting/auth` | autorização do presence channel (usada pelo cliente WebSocket) |

Exemplo:

```bash
TOKEN=$(curl -s -X POST localhost:8000/api/v1/auth/register \
  -H 'Content-Type: application/json' -H 'Accept: application/json' \
  -d '{"name":"Ana","email":"ana@example.com","password":"password123"}' | jq -r .token)

ROOM=$(curl -s -X POST localhost:8000/api/v1/rooms -H "Authorization: Bearer $TOKEN" \
  -H 'Content-Type: application/json' -d '{"name":"Geral"}' | jq .data.id)

curl -s -X POST localhost:8000/api/v1/rooms/$ROOM/messages -H "Authorization: Bearer $TOKEN" \
  -H 'Content-Type: application/json' \
  -d "{\"body\":\"Olá!\",\"client_message_id\":\"$(uuidgen)\"}"
```

Histórico paginado:

```json
{
  "data": [{ "id": 42, "body": "...", "user": { "id": 1, "name": "Ana" }, "client_message_id": "...", "created_at": "..." }],
  "meta": { "next_before": 41, "has_more": true }
}
```

Para buscar a próxima página, use `?before={meta.next_before}`. A consulta usa o índice `(room_id, id)` e busca `limit + 1` linhas para saber se há mais páginas sem fazer `COUNT(*)`.

### Tempo real (protocolo Pusher, servido pelo Reverb)

| Canal | `presence-room.{id}`: só membros da sala recebem autorização |
|---|---|
| Presença | `pusher_internal:subscription_succeeded` (quem está online), `member_added`, `member_removed` |
| Mensagens | evento `message.sent` com o mesmo payload do `MessageResource` |
| Digitando | client event `client-typing` (whisper), repassado pelo Reverb sem passar pela API; só aceito de quem está inscrito no canal (`accept_client_events_from: members`) e sujeito ao rate limit do Reverb |

Com Laravel Echo: `Echo.join('room.1').here(...).joining(...).leaving(...).listen('.message.sent', ...).listenForWhisper('typing', ...)`.

Além do frontend, `scripts/ws-client/client.mjs` é um cliente de linha de comando que fala o protocolo (usado pelos scripts de smoke e de failover):

```bash
cd scripts/ws-client && npm install
TOKEN=... ROOM_ID=1 API_URL=http://localhost:8000 WS_URL=ws://localhost:8000 node client.mjs --typing --reconnect
```

## Decisões técnicas

**Broadcast via fila em vez de síncrono.** A API não espera o Reverb: grava, publica o job e responde. Se o Reverb estiver lento ou fora do ar, o envio continua funcionando; o worker repete com backoff (1s, 2s, 5s, 10s) e, esgotadas as 5 tentativas, a mensagem vai para a `broadcasts.failed`. O payload vai dentro do job, então o worker não consulta o banco (e não corre o risco de ler a réplica antes de a mensagem chegar nela).

**Filas quorum + dead-letter.** Filas quorum replicam cada mensagem entre os nós do cluster (Raft) e sobrevivem à queda de um nó, ao contrário das classic queues espelhadas, que estão obsoletas. Um job que falha em definitivo é rejeitado pelo driver, e o broker o encaminha para a exchange `chat.dlx`. `php artisan rabbitmq:setup` declara essa topologia com os mesmos argumentos que o driver usa, pois argumentos divergentes causariam `PRECONDITION_FAILED`.

**At-least-once e idempotência.** Se um worker morre antes do ack, o RabbitMQ reentrega a mensagem, então um evento pode chegar duas vezes. Os clientes deduplicam pelo `id`. No envio, o `client_message_id` (UUID gerado pelo cliente) com constraint única `(user_id, client_message_id)` torna o `POST` seguro para reenviar: a segunda chamada devolve `200` com a mesma mensagem e não publica outro broadcast. Corridas entre duas requisições simultâneas são resolvidas pela constraint. Reusar o id em outra sala devolve `409`.

**Reconexão quando um nó do RabbitMQ cai.** No Octane, o `QueueManager` e a conexão AMQP vivem entre requests. O `reconnect()` do driver volta ao mesmo host. O `BroadcastPublisher` descarta o `QueueManager` resolvido e tenta de novo, e a nova conexão sorteia outro nó de `RABBITMQ_HOSTS`. Se o cluster inteiro estiver fora, a mensagem continua gravada e a API responde `201`: o histórico é a fonte da verdade e o tempo real é best-effort.

**Split read/write com `sticky`.** Leituras vão para a réplica e escritas para o primário. Com `sticky => true`, depois de uma escrita o mesmo request lê do primário. As checagens que não podem sofrer com o lag de replicação (ser membro logo após entrar na sala, deduplicação por `client_message_id`) usam `useWritePdo()` de forma explícita.

**Paginação por cursor (`?before=`).** Offset fica lento em tabelas grandes e "pula" ou repete itens quando chegam mensagens novas. O cursor pelo `id` é estável e usa o índice.

**Rate limiting.** O envio é limitado por usuário e por sala (`CHAT_MESSAGES_PER_MINUTE`, padrão 30/min). Login e cadastro são limitados por IP. O contador fica no Redis, compartilhado entre réplicas. `trustProxies` garante que o IP é o do cliente, e não o do Nginx: sem isso, todos os usuários dividiriam o mesmo limite.

**Worker com `queue:work` e `--sleep=0.1`.** O comando `rabbitmq:consume` do driver (push via `basic_consume`) é incompatível com o `Worker` do Laravel 13 na versão 15.0.2 (`ArgumentCountError` em `registerTimeoutHandler`). Com `queue:work` em polling a cada 100 ms, a latência fim a fim fica em torno de 150 ms.

**Uma imagem, vários papéis.** `docker/entrypoint.sh` sobe `api`, `reverb`, `worker` ou `migrate` com `exec`, para que o processo PHP receba o `SIGTERM` diretamente. Octane e Reverb tratam o sinal e encerram de forma graciosa. `queue:work` termina o job atual antes de sair. `--max-requests` (Octane) e `--max-jobs`/`--max-time` (worker) reciclam processos periodicamente.

### Cuidados com o Octane

Com o Octane, a aplicação é carregada uma vez e atende milhares de requests no mesmo processo. Então:

- repositórios e services são registrados com `bind` (nova instância por resolução) e não guardam estado;
- não há propriedades ou variáveis `static` mutáveis em `app/` (o `OctaneSafetyTest` verifica isso);
- nada guarda o usuário autenticado em construtor de objeto compartilhado; o usuário vem sempre do request;
- o rate limiter e o cache usam Redis, nunca memória do processo.

## Demo de failover

```bash
docker compose up -d --build --wait
scripts/failover-demo.sh
```

Durante 45 segundos, 10 usuários enviam mensagens (dentro do rate limit) e um cliente WebSocket escuta a sala. Enquanto isso o script:

1. mata uma réplica da API (`docker kill`): o Nginx tira a réplica do balanceamento e repete o request na outra;
2. para um worker (`docker stop`, SIGTERM): ele termina o job atual e o outro worker continua;
3. mata um nó do RabbitMQ: a fila quorum elege outro líder e API e workers reconectam em outro nó;
4. mata os dois Reverb, um de cada vez: o cliente WebSocket reconecta na instância viva e ressincroniza pelo histórico;
5. religa tudo (o papel do orquestrador).

Resultado de uma execução:

```
================ Resultado ================
Requisições enviadas:          215
Respostas 2xx:                 215
Códigos HTTP (resposta final): 215×201
Reenvios do cliente (5xx/timeout, mesmo client_message_id): 0
Mensagens no banco:            215
Eventos recebidos no WS:       215 (reconexões: 1, recuperadas do histórico: 80)
Mensagens vistas pelo cliente: 215 (convergiu 0s após o fim da carga)
Mensagens na DLQ:              0
Lag da réplica Postgres:       00:00:00.001181
===========================================
```

O que isso mostra:

- **Nenhuma mensagem perdida nem duplicada.** Requests que estavam em andamento numa réplica derrubada às vezes recebem `504`. O cliente da demo reenvia com o **mesmo** `client_message_id`, como um cliente real deve fazer, e a idempotência garante uma única gravação. Em algumas execuções aparecem alguns reenvios; o total no banco continua igual ao enviado.
- **O WebSocket é best-effort; o histórico é a fonte da verdade.** Eventos emitidos enquanto o cliente reconectava não chegam pelo WS. O cliente busca `GET /messages` ao se inscrever de novo (duas vezes, porque a leitura vem da réplica) e recupera o que faltou. "Eventos recebidos" conta também entregas repetidas (at-least-once), que o cliente descarta.
- **Broadcasts atrasados, não perdidos.** Logo depois de um Reverb cair ou voltar, o DNS do serviço ainda pode apontar para uma instância que não aceita conexões. O job falha e volta à fila com backoff (1, 2, 5 e 10 s). A demo espera o cliente convergir com o banco e informa quanto tempo levou.

Para derrubar algo à mão:

```bash
docker kill realtime-chat-api-1         # e observe: curl localhost:8000/up continua 200
docker kill realtime-chat-rabbitmq-1-1  # a fila quorum continua; veja a UI em :15673
docker compose exec rabbitmq-2 rabbitmq-queues quorum_status broadcasts
```

## Kubernetes

`deploy/k8s` (kustomize): Deployments `web`, `api`, `reverb` e `worker`, Job de migração, Services, Ingress (ingress-nginx: `/api` para a API, `/app` para o Reverb, o resto para o front), HPA (CPU; memória também no Reverb, porque ela cresce com o número de conexões) e PodDisruptionBudgets.

- `maxUnavailable: 0` no rolling update e `topologySpreadConstraints` por zona e por nó
- startup, readiness e liveness probes em `/up` (API e Reverb); `preStop` para o pod sair dos endpoints antes do SIGTERM
- `terminationGracePeriodSeconds` do worker maior que o timeout do job
- containers sem root, `allowPrivilegeEscalation: false`, capabilities removidas
- o HPA do Reverb desce devagar, porque cada pod removido derruba conexões

```bash
kubectl apply -k deploy/k8s
```

`secret.example.yaml` tem valores fictícios. Em produção, use External Secrets (AWS Secrets Manager) ou Sealed Secrets. Para os workers, o KEDA com scaler de RabbitMQ (pelo tamanho da fila) é uma alternativa melhor que CPU.

## Terraform (AWS)

`deploy/terraform`:

| Recurso | Configuração |
|---|---|
| VPC | 3 AZs, subnets públicas, privadas e de banco, NAT gateway por AZ |
| EKS | managed node group com mínimo de 3 nós (1 por AZ) |
| RDS PostgreSQL | primário **Multi-AZ** (failover automático, mesmo endpoint) + **read replica** |
| ElastiCache Redis | réplica, failover automático Multi-AZ, TLS e auth token |
| Amazon MQ (RabbitMQ) | `CLUSTER_MULTI_AZ` (3 nós), privado, TLS na porta 5671 |
| Security group | banco, Redis e MQ acessíveis só pelos nós do EKS |

```bash
cd deploy/terraform
cp terraform.tfvars.example terraform.tfvars
terraform init && terraform plan
```

Os outputs (`db_host`, `db_read_host`, `redis_url`, `rabbitmq_host`) preenchem o ConfigMap e o Secret do Kubernetes. A configuração é validada no CI (`fmt` + `validate`), mas não foi aplicada: criar a infraestrutura gera custos na AWS.

## CI

`.github/workflows/ci.yml`:

- **lint**: `pint --test`
- **tests**: PHP 8.3 com Postgres, RabbitMQ e Redis como services (a suíte de integração usa o RabbitMQ real)
- **iac**: `kubeconform -strict` nos manifests e `terraform fmt/validate`
- **frontend**: ESLint, `vue-tsc`, Vitest e build
- **e2e**: sobe a stack inteira com `docker compose`, roda `scripts/smoke.sh` e o Playwright
- **build**: imagens da API e do front com cache do GitHub Actions; push para o GHCR só na `main`

## Estrutura

```
app/
  Console/Commands/RabbitMQSetup.php   topologia do RabbitMQ (quorum + DLX)
  Events/MessageSent.php               evento no presence channel
  Http/{Controllers/Api,Requests,Resources}
  Jobs/BroadcastMessageJob.php         retry com backoff, DLQ
  Policies/RoomPolicy.php
  Repositories/{Contracts,Eloquent}
  Services/                            Auth, Room, Message, BroadcastPublisher
docker/                                entrypoint, nginx, postgres (replicação), rabbitmq (cluster)
deploy/k8s/                            manifests (kustomize)
deploy/terraform/                      AWS
frontend/                              SPA Vue 3 (src/{api,stores,realtime,lib,components,views}, e2e/)
scripts/                               smoke.sh, failover-demo.sh, ws-client/
tests/{Feature,Integration}
```
