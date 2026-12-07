<?php

namespace App\Console\Commands;

use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Queue;
use VladimirYuldashev\LaravelQueueRabbitMQ\Queue\RabbitMQQueue;

#[Signature('rabbitmq:setup {--connection=rabbitmq : Conexão de fila} {--queue=* : Filas (padrão: config chat.rabbitmq_queues)}')]
#[Description('Declara filas quorum, exchange de dead-letter e filas *.failed no RabbitMQ')]
class RabbitMQSetup extends Command
{
    public function handle(): int
    {
        $connectionName = $this->option('connection');

        /** @var RabbitMQQueue $rabbit */
        $rabbit = Queue::connection($connectionName);
        $options = config("queue.connections.{$connectionName}.options.queue");
        $dlx = $options['failed_exchange'];
        $quorum = filter_var($options['quorum'], FILTER_VALIDATE_BOOL);
        $typeArgs = $quorum ? ['x-queue-type' => 'quorum'] : [];

        $rabbit->declareExchange($dlx, 'direct', durable: true);
        $this->components->info("Exchange de dead-letter: {$dlx}");

        foreach ($this->option('queue') ?: config('chat.rabbitmq_queues') as $queue) {
            $failed = sprintf($options['failed_routing_key'], $queue);

            $rabbit->declareQueue($failed, durable: true, arguments: $typeArgs);
            $rabbit->bindQueue($failed, $dlx, $failed);

            $rabbit->declareQueue($queue, durable: true, arguments: [
                'x-dead-letter-exchange' => $dlx,
                'x-dead-letter-routing-key' => $failed,
                ...$typeArgs,
            ]);

            $this->components->twoColumnDetail($queue, $failed);
        }

        return self::SUCCESS;
    }
}
