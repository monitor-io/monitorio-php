<?php

namespace Monitorio\Laravel\Logging;

use Monitorio\Client;
use Monitorio\Laravel\Telemetry\TelemetryEmitter;
use Monitorio\Monolog\Handler;
use Illuminate\Contracts\Container\Container;
use Monolog\Handler\NullHandler;
use Monolog\Logger;
use Throwable;

class MonitorioLogChannel
{
    public function __construct(private Container $app)
    {
    }

    public function __invoke(array $config = []): Logger
    {
        $name = isset($config['name']) && is_string($config['name']) && $config['name'] !== ''
            ? $config['name']
            : 'monitorio';

        try {
            $enabled = $this->app->bound('config')
                ? (bool) $this->app['config']->get('monitorio.enabled', true)
                : true;

            if (!$enabled) {
                return new Logger($name, class_exists(NullHandler::class) ? [new NullHandler()] : []);
            }

            $client = $this->app->make(Client::class);
            $level = $config['level'] ?? 'error';
            $bubble = array_key_exists('bubble', $config) ? (bool) $config['bubble'] : true;

            return new Logger($name, [new Handler($client, $level, $bubble)]);
        } catch (Throwable $e) {
            if ($this->app->bound(TelemetryEmitter::class)) {
                try {
                    $this->app->make(TelemetryEmitter::class)->logInternalError(
                        'Monitorio log channel setup failed: ' . $e->getMessage()
                    );
                } catch (Throwable) {
                    // ignore
                }
            }

            return new Logger($name, class_exists(NullHandler::class) ? [new NullHandler()] : []);
        }
    }
}
