<?php

namespace Monitorio\Tests;

use AspectMock\Test as test;
use Monitorio\Client;
use Monitorio\ConfigurationException;
use Monitorio\Monitor;

final class EnvFallbackTest extends TestBase
{
    private function withEnv(array $vars, callable $fn)
    {
        $previous = [];
        foreach ($vars as $name => $value) {
            $previous[$name] = getenv($name);
            if ($value === null) {
                putenv($name);
            } else {
                putenv($name . '=' . $value);
            }
        }

        try {
            return $fn();
        } finally {
            foreach ($previous as $name => $value) {
                if ($value === false) {
                    putenv($name);
                } else {
                    putenv($name . '=' . $value);
                }
            }
        }
    }

    public function testMonitorioEnvVarsTakePrecedenceOverCronitorEnvVars()
    {
        $env = [
            'MONITORIO_API_KEY' => 'mon_api_key',
            'CRONITOR_API_KEY' => 'cron_api_key',
            'MONITORIO_API_VERSION' => '2025-01-01',
            'CRONITOR_API_VERSION' => '2020-10-01',
            'MONITORIO_ENVIRONMENT' => 'production',
            'CRONITOR_ENVIRONMENT' => 'staging',
            'MONITORIO_INGEST_KEY' => 'mon_ingest_key',
            'CRONITOR_INGEST_KEY' => 'cron_ingest_key',
            'MONITORIO_INGEST_URL' => 'https://eu.ingest.monitor.io',
            'CRONITOR_INGEST_URL' => 'https://cronitor.link',
            'MONITORIO_RELEASE' => '2.0.0',
            'CRONITOR_RELEASE' => '1.0.0',
            'MONITORIO_TIMEOUT' => '12',
            'CRONITOR_TIMEOUT' => '7',
            'MONITORIO_INGEST_TIMEOUT' => '3',
            'CRONITOR_INGEST_TIMEOUT' => '9',
            'MONITORIO_CONFIG' => null,
            'CRONITOR_CONFIG' => null,
        ];

        $this->withEnv($env, function () {
            $client = new Client(null);
            $this->assertSame('mon_api_key', $client->apiKey);
            $this->assertSame('2025-01-01', $client->apiVersion);
            $this->assertSame('production', $client->environment);
            $this->assertSame('mon_ingest_key', $client->ingestKey);
            $this->assertSame('https://eu.ingest.monitor.io', $client->ingestUrl);
            $this->assertSame('2.0.0', $client->release);
            $this->assertSame(12.0, $client->timeout);
            $this->assertSame(3.0, $client->ingestTimeout);
        });
    }

    public function testCronitorEnvVarsServeAsFallbackWhenMonitorioUnset()
    {
        $env = [
            'MONITORIO_API_KEY' => null,
            'CRONITOR_API_KEY' => 'cron_api_key',
            'MONITORIO_API_VERSION' => null,
            'CRONITOR_API_VERSION' => '2020-10-01',
            'MONITORIO_ENVIRONMENT' => null,
            'CRONITOR_ENVIRONMENT' => 'staging',
            'MONITORIO_INGEST_KEY' => null,
            'CRONITOR_INGEST_KEY' => 'cron_ingest_key',
            'MONITORIO_INGEST_URL' => null,
            'CRONITOR_INGEST_URL' => 'https://eu.cronitor.link',
            'MONITORIO_RELEASE' => null,
            'CRONITOR_RELEASE' => '1.0.0',
            'MONITORIO_TIMEOUT' => null,
            'CRONITOR_TIMEOUT' => '7',
            'MONITORIO_INGEST_TIMEOUT' => null,
            'CRONITOR_INGEST_TIMEOUT' => '2',
            'MONITORIO_CONFIG' => null,
            'CRONITOR_CONFIG' => null,
        ];

        $this->withEnv($env, function () {
            $client = new Client(null);
            $this->assertSame('cron_api_key', $client->apiKey);
            $this->assertSame('2020-10-01', $client->apiVersion);
            $this->assertSame('staging', $client->environment);
            $this->assertSame('cron_ingest_key', $client->ingestKey);
            $this->assertSame('https://eu.cronitor.link', $client->ingestUrl);
            $this->assertSame('1.0.0', $client->release);
            $this->assertSame(7.0, $client->timeout);
            $this->assertSame(2.0, $client->ingestTimeout);
        });
    }

    public function testConfigEnvVarPrefersMonitorioOverCronitor()
    {
        $dir = sys_get_temp_dir() . '/monitorio-env-config-' . bin2hex(random_bytes(6));
        mkdir($dir);
        $monPath = $dir . '/a.yaml';
        $cronPath = $dir . '/b.yaml';
        file_put_contents($monPath, "apiKey: from_mon_config\nenvironment: mon_env\n");
        file_put_contents($cronPath, "apiKey: from_cron_config\nenvironment: cron_env\n");

        try {
            $this->withEnv([
                'MONITORIO_API_KEY' => null,
                'CRONITOR_API_KEY' => null,
                'MONITORIO_ENVIRONMENT' => null,
                'CRONITOR_ENVIRONMENT' => null,
                'MONITORIO_CONFIG' => $monPath,
                'CRONITOR_CONFIG' => $cronPath,
            ], function () {
                $client = new Client(null);
                $this->assertSame('from_mon_config', $client->apiKey);
                $this->assertSame('mon_env', $client->environment);
            });

            $this->withEnv([
                'MONITORIO_API_KEY' => null,
                'CRONITOR_API_KEY' => null,
                'MONITORIO_ENVIRONMENT' => null,
                'CRONITOR_ENVIRONMENT' => null,
                'MONITORIO_CONFIG' => null,
                'CRONITOR_CONFIG' => $cronPath,
            ], function () {
                $client = new Client(null);
                $this->assertSame('from_cron_config', $client->apiKey);
                $this->assertSame('cron_env', $client->environment);
            });
        } finally {
            @unlink($monPath);
            @unlink($cronPath);
            @rmdir($dir);
        }
    }

    public function testStandaloneMonitorPrefersMonitorioEnvVarsWithCronitorFallback()
    {
        $urls = new \ArrayObject();
        $timeouts = new \ArrayObject();
        test::double('Monitorio\HttpClient', [
            'get' => function ($path, $params = []) use ($urls, $timeouts) {
                $urls->append($this->baseUrl . $path);
                $timeouts->append(isset($params['timeout']) ? (float) $params['timeout'] : null);
                return ['code' => 200, 'content' => ''];
            },
        ]);

        $this->withEnv([
            'MONITORIO_INGEST_KEY' => 'mon_key',
            'CRONITOR_INGEST_KEY' => 'cron_key',
            'MONITORIO_INGEST_URL' => 'https://eu.ingest.monitor.io',
            'CRONITOR_INGEST_URL' => 'https://ingest.monitor.io',
            'MONITORIO_INGEST_TIMEOUT' => '4',
            'CRONITOR_INGEST_TIMEOUT' => '8',
        ], function () {
            $this->assertTrue((new Monitor('nightly'))->ping(['state' => 'run']));
        });

        $this->withEnv([
            'MONITORIO_INGEST_KEY' => null,
            'CRONITOR_INGEST_KEY' => 'cron_key',
            'MONITORIO_INGEST_URL' => null,
            'CRONITOR_INGEST_URL' => 'https://eu.cronitor.link',
            'MONITORIO_INGEST_TIMEOUT' => null,
            'CRONITOR_INGEST_TIMEOUT' => '8',
        ], function () {
            $this->assertTrue((new Monitor('nightly'))->ping(['state' => 'run']));
        });

        $this->assertCount(2, $urls);
        $this->assertStringStartsWith('https://eu.ingest.monitor.io/p/mon_key/nightly?state=run', $urls[0]);
        $this->assertSame(4.0, $timeouts[0]);
        $this->assertStringStartsWith('https://eu.ingest.monitor.io/p/cron_key/nightly?state=run', $urls[1]);
        $this->assertSame(8.0, $timeouts[1]);
    }

    public function testReadConfigPrefersMonitorioYamlAndFallsBackToCronitorYaml()
    {
        $dir = sys_get_temp_dir() . '/monitorio-yaml-fallback-' . bin2hex(random_bytes(6));
        mkdir($dir);
        $previousDir = getcwd();

        $this->withEnv(['MONITORIO_CONFIG' => null, 'CRONITOR_CONFIG' => null], function () use ($dir, $previousDir) {
            chdir($dir);
            try {
                // Neither exists -> ConfigurationException
                $client = new Client('api_key');
                $threw = false;
                try {
                    $client->readConfig();
                } catch (ConfigurationException $e) {
                    $threw = true;
                }
                $this->assertTrue($threw, 'Expected ConfigurationException when neither monitorio.yaml nor cronitor.yaml exists');

                // Only cronitor.yaml exists -> falls back to ./cronitor.yaml
                file_put_contents($dir . '/cronitor.yaml', "environment: from_cronitor_yaml\n");
                $client = new Client('api_key');
                $client->readConfig();
                $this->assertSame('./cronitor.yaml', $client->config);
                $this->assertSame('from_cronitor_yaml', $client->environment);

                // Both monitorio.yaml and cronitor.yaml exist -> ./monitorio.yaml wins
                file_put_contents($dir . '/monitorio.yaml', "environment: from_monitorio_yaml\n");
                $client = new Client('api_key');
                $client->readConfig();
                $this->assertSame('./monitorio.yaml', $client->config);
                $this->assertSame('from_monitorio_yaml', $client->environment);
            } finally {
                chdir($previousDir);
                @unlink($dir . '/monitorio.yaml');
                @unlink($dir . '/cronitor.yaml');
                @rmdir($dir);
            }
        });
    }
}
