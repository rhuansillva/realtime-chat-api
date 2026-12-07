<?php

return [

    'messages_per_minute' => (int) env('CHAT_MESSAGES_PER_MINUTE', 30),

    'auth_per_minute' => (int) env('CHAT_AUTH_PER_MINUTE', 10),

    'broadcast_queue' => env('CHAT_BROADCAST_QUEUE', 'broadcasts'),

    'rabbitmq_queues' => ['default', env('CHAT_BROADCAST_QUEUE', 'broadcasts')],

];
