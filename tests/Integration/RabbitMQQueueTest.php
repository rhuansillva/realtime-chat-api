<?php

namespace Tests\Integration;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Tests\Fixtures\AlwaysFailingJob;
use Tests\Fixtures\RecordingJob;
use Tests\TestCase;
use VladimirYuldashev\LaravelQueueRabbitMQ\Queue\RabbitMQQueue;

class RabbitMQQueueTest extends TestCase
{
    use RefreshDatabase;

    private string $queue;

    protected function setUp(): void
    {
        parent::setUp();

        $host = config('queue.connections.rabbitmq.hosts.0.host');
        $port = (int) config('queue.connections.rabbitmq.hosts.0.port');
        if (! @fsockopen($host, $port, $errno, $errstr, 1)) {
            $this->markTestSkipped("RabbitMQ indisponível em {$host}:{$port}");
        }

        $this->queue = 'it-'.Str::lower(Str::random(8));
        Artisan::call('rabbitmq:setup', ['--queue' => [$this->queue]]);
    }

    protected function tearDown(): void
    {
        if (isset($this->queue)) {
            $this->rabbit()->deleteQueue($this->queue);
            $this->rabbit()->deleteQueue($this->queue.'.failed');
        }

        parent::tearDown();
    }

    public function test_setup_declares_quorum_queue_with_dead_letter(): void
    {
        $this->assertTrue($this->rabbit()->isQueueExists($this->queue));
        $this->assertTrue($this->rabbit()->isQueueExists($this->queue.'.failed'));
    }

    public function test_job_is_consumed_and_acknowledged(): void
    {
        $key = 'it:'.Str::random();
        Queue::connection('rabbitmq')->pushOn($this->queue, new RecordingJob($key));

        $this->workUntil(fn () => Cache::has($key));

        $this->assertSame('processed', Cache::get($key));
        $this->assertSame(0, $this->messageCount($this->queue));
    }

    public function test_job_that_exhausts_retries_goes_to_dead_letter_queue(): void
    {
        Queue::connection('rabbitmq')->pushOn($this->queue, new AlwaysFailingJob);

        $this->workUntil(fn () => $this->messageCount($this->queue.'.failed') > 0);

        $this->assertSame(0, $this->messageCount($this->queue));
        $this->assertSame(1, $this->messageCount($this->queue.'.failed'));
        $this->assertDatabaseCount('failed_jobs', 1);
    }

    private function workUntil(callable $condition): void
    {
        for ($i = 0; $i < 30 && ! $condition(); $i++) {
            Artisan::call('queue:work', [
                'connection' => 'rabbitmq',
                '--queue' => $this->queue,
                '--once' => true,
                '--sleep' => 0,
            ]);
            usleep(100_000);
        }

        $this->assertTrue((bool) $condition(), 'Condição não atingida após processar a fila.');
    }

    private function rabbit(): RabbitMQQueue
    {
        return Queue::connection('rabbitmq');
    }

    private function messageCount(string $queue): int
    {
        [, $count] = $this->rabbit()->getChannel()->queue_declare($queue, true);

        return (int) $count;
    }
}
