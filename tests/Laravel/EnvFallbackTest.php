<?php

namespace Monitorio\Tests\Laravel;

use Illuminate\Config\Repository;
use Monitorio\Laravel\Telemetry\TelemetryEmitter;

class EnvFallbackTest extends TestCase
{
    private function withEnv(array $vars, callable $fn)
    {
        $previous = [];
        foreach ($vars as $name => $value) {
            $previous[$name] = [
                'getenv' => getenv($name),
                'env' => array_key_exists($name, $_ENV) ? $_ENV[$name] : null,
                'has_env' => array_key_exists($name, $_ENV),
                'server' => array_key_exists($name, $_SERVER) ? $_SERVER[$name] : null,
                'has_server' => array_key_exists($name, $_SERVER),
            ];

            if ($value === null) {
                putenv($name);
                unset($_ENV[$name], $_SERVER[$name]);
            } else {
                putenv($name . '=' . $value);
                $_ENV[$name] = $value;
                $_SERVER[$name] = $value;
            }
        }

        try {
            return $fn();
        } finally {
            foreach ($previous as $name => $state) {
                if ($state['getenv'] === false) {
                    putenv($name);
                } else {
                    putenv($name . '=' . $state['getenv']);
                }
                if ($state['has_env']) {
                    $_ENV[$name] = $state['env'];
                } else {
                    unset($_ENV[$name]);
                }
                if ($state['has_server']) {
                    $_SERVER[$name] = $state['server'];
                } else {
                    unset($_SERVER[$name]);
                }
            }
        }
    }

    public function testLaravelConfigPrefersMonitorioEnvVarsOverCronitorEnvVars(): void
    {
        $this->withEnv([
            'MONITORIO_ENABLED' => 'false',
            'CRONITOR_ENABLED' => 'true',
            'MONITORIO_API_KEY' => 'mon_key',
            'CRONITOR_API_KEY' => 'cron_key',
            'MONITORIO_API_VERSION' => '2025-01-01',
            'CRONITOR_API_VERSION' => '2020-10-01',
            'MONITORIO_ENVIRONMENT' => 'production',
            'CRONITOR_ENVIRONMENT' => 'staging',
            'MONITORIO_INGEST_KEY' => 'mon_ingest',
            'CRONITOR_INGEST_KEY' => 'cron_ingest',
            'MONITORIO_INGEST_URL' => 'https://eu.ingest.monitor.io',
            'CRONITOR_INGEST_URL' => 'https://cronitor.link',
            'MONITORIO_RELEASE' => '2.0.0',
            'CRONITOR_RELEASE' => '1.0.0',
            'MONITORIO_CAPTURE_EXCEPTIONS' => 'false',
            'CRONITOR_CAPTURE_EXCEPTIONS' => 'true',
            'MONITORIO_SEND_DEFAULT_PII' => 'true',
            'CRONITOR_SEND_DEFAULT_PII' => 'false',
            'MONITORIO_CAPTURE_FRAME_VARS' => 'true',
            'CRONITOR_CAPTURE_FRAME_VARS' => 'false',
            'MONITORIO_MAX_BREADCRUMBS' => '42',
            'CRONITOR_MAX_BREADCRUMBS' => '25',
        ], function (): void {
            $config = require __DIR__ . '/../../config/monitorio.php';

            $this->assertFalse($config['enabled']);
            $this->assertSame('mon_key', $config['api_key']);
            $this->assertSame('2025-01-01', $config['api_version']);
            $this->assertSame('production', $config['environment']);
            $this->assertSame('mon_ingest', $config['ingest_key']);
            $this->assertSame('https://eu.ingest.monitor.io', $config['ingest_url']);
            $this->assertSame('2.0.0', $config['release']);
            $this->assertFalse($config['capture_exceptions']);
            $this->assertTrue($config['send_default_pii']);
            $this->assertTrue($config['capture_frame_vars']);
            $this->assertSame(42, $config['max_breadcrumbs']);
        });
    }

    public function testLaravelConfigFallsBackToCronitorEnvVarsWhenMonitorioUnset(): void
    {
        $this->withEnv([
            'MONITORIO_ENABLED' => null,
            'CRONITOR_ENABLED' => 'false',
            'MONITORIO_API_KEY' => null,
            'CRONITOR_API_KEY' => 'cron_key',
            'MONITORIO_API_VERSION' => null,
            'CRONITOR_API_VERSION' => '2020-10-01',
            'MONITORIO_ENVIRONMENT' => null,
            'CRONITOR_ENVIRONMENT' => 'staging',
            'MONITORIO_INGEST_KEY' => null,
            'CRONITOR_INGEST_KEY' => 'cron_ingest',
            'MONITORIO_INGEST_URL' => null,
            'CRONITOR_INGEST_URL' => 'https://eu.cronitor.link',
            'MONITORIO_RELEASE' => null,
            'CRONITOR_RELEASE' => '1.0.0',
            'MONITORIO_CAPTURE_EXCEPTIONS' => null,
            'CRONITOR_CAPTURE_EXCEPTIONS' => 'false',
            'MONITORIO_SEND_DEFAULT_PII' => null,
            'CRONITOR_SEND_DEFAULT_PII' => 'true',
            'MONITORIO_CAPTURE_FRAME_VARS' => null,
            'CRONITOR_CAPTURE_FRAME_VARS' => 'true',
            'MONITORIO_MAX_BREADCRUMBS' => null,
            'CRONITOR_MAX_BREADCRUMBS' => '25',
        ], function (): void {
            $config = require __DIR__ . '/../../config/monitorio.php';

            $this->assertFalse($config['enabled']);
            $this->assertSame('cron_key', $config['api_key']);
            $this->assertSame('2020-10-01', $config['api_version']);
            $this->assertSame('staging', $config['environment']);
            $this->assertSame('cron_ingest', $config['ingest_key']);
            $this->assertSame('https://eu.cronitor.link', $config['ingest_url']);
            $this->assertSame('1.0.0', $config['release']);
            $this->assertFalse($config['capture_exceptions']);
            $this->assertTrue($config['send_default_pii']);
            $this->assertTrue($config['capture_frame_vars']);
            $this->assertSame(25, $config['max_breadcrumbs']);
        });
    }

    public function testTelemetryEmitterDetectsIngestKeyFromMonitorioOrCronitorEnv(): void
    {
        $config = new Repository(['monitorio' => ['enabled' => true]]);

        $this->withEnv(['MONITORIO_INGEST_KEY' => 'mon_key', 'CRONITOR_INGEST_KEY' => null], function () use ($config): void {
            $this->assertTrue((new TelemetryEmitter($config))->hasIngestKey());
        });

        $this->withEnv(['MONITORIO_INGEST_KEY' => null, 'CRONITOR_INGEST_KEY' => 'cron_key'], function () use ($config): void {
            $this->assertTrue((new TelemetryEmitter($config))->hasIngestKey());
        });

        $this->withEnv(['MONITORIO_INGEST_KEY' => null, 'CRONITOR_INGEST_KEY' => null], function () use ($config): void {
            $this->assertFalse((new TelemetryEmitter($config))->hasIngestKey());
        });
    }
}
