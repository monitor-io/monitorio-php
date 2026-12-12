<?php

namespace Monitorio\Tests\Laravel;

use Monitorio\Client;
use Monitorio\Laravel\Console\SyncCommand;
use Monitorio\Laravel\Queue\QueueTelemetrySubscriber;
use Monitorio\Laravel\Scheduler\ScheduledTaskTelemetrySubscriber;
use Monitorio\Laravel\Telemetry\TelemetryEmitter;

class ServiceProviderTest extends TestCase
{
    public function testQueueSubscriberIsRegistered(): void
    {
        $subscriber = $this->app->make(QueueTelemetrySubscriber::class);

        $this->assertInstanceOf(QueueTelemetrySubscriber::class, $subscriber);
    }

    public function testScheduledTaskSubscriberIsRegistered(): void
    {
        $subscriber = $this->app->make(ScheduledTaskTelemetrySubscriber::class);

        $this->assertInstanceOf(ScheduledTaskTelemetrySubscriber::class, $subscriber);
    }

    public function testSyncCommandIsResolvable(): void
    {
        $command = $this->app->make(SyncCommand::class);

        $this->assertInstanceOf(SyncCommand::class, $command);
    }

    public function testClientIsBoundToSharedTelemetryClient(): void
    {
        $this->app['config']->set('monitorio.ingest_key', 'ing_shared');

        $client = $this->app->make(Client::class);
        $emitter = $this->app->make(TelemetryEmitter::class);

        $this->assertSame($emitter->client(), $client);
        $this->assertSame('ing_shared', $client->ingestKey);
    }
}
