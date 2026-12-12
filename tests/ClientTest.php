<?php

namespace Monitorio\Tests;

use PHPUnit\Framework\TestCase;
use AspectMock\Test as test;

final class ClientTest extends TestBase
{
    private $client;
    private $configPath = './monitorio.yaml';
    private $apiKey = '1234';
    private $apiVersion = '2020-01-01';
    private $environment = 'staging';

    protected function setUp(): void
    {
        $this->client = new \Monitorio\Client($this->apiKey, $this->apiVersion, $this->environment);
    }

    public function testIsInitializable()
    {
        $this->assertEquals($this->apiKey, $this->client->apiKey);
        $this->assertEquals($this->apiVersion, $this->client->apiVersion);
        $this->assertEquals($this->environment, $this->client->environment);
        $this->assertInstanceOf(\Monitorio\Monitors::class, $this->client->monitors);
    }

    public function testMonitor()
    {
        $monitorKey = '1234';
        $monitor = $this->client->monitor($monitorKey);
        $this->assertInstanceOf(\Monitorio\Monitor::class, $monitor);
    }

    public function testReadConfig()
    {
        $dataConfig = [
            "jobs" => [
                "replenishment-report" => [
                    "schedule" => "0 * * * *"
                ],
                'data-warehouse-exports' => [
                    'schedule' => '0 0 * * *'
                ],
                'welcome-email' => [
                    'schedule' => 'every 10 minutes'
                ]
            ],
            'checks' => [
                'monitorio-homepage' => [
                    'request' => [
                        'url' => 'https://monitor.io'
                    ],
                    'assertions' => ['response.time < 2s']
                ]
            ],
            'heartbeats' => [
                'production-deploy' => [
                    'notify' => [
                        'alerts' => ['default'],
                        'events' => [
                            'complete' => true
                        ]
                    ]
                ]
            ],
            'monitors' => [
                [
                    'key' => 'replenishment-report',
                    'schedule' => '0 * * * *',
                    'type' => 'job'
                ],
                [
                    'key' => 'data-warehouse-exports',
                    'schedule' => '0 0 * * *',
                    'type' => 'job'
                ],
                [
                    'key' => 'welcome-email',
                    'schedule' => 'every 10 minutes',
                    'type' => 'job'
                ],
                [
                    'key' => 'production-deploy',
                    'type' => 'heartbeat',
                    "notify" => [
                        "alerts" => ["default"],
                        "events" => ["complete" => true]
                    ]
                ],
                [
                    'key' => 'monitorio-homepage',
                    'type' => 'check',
                    'request' => ['url' => 'https://monitor.io'],
                    'assertions' => ['response.time < 2s']
                ]
            ]
        ];
        $returnedConfig = $this->client->readConfig('tests/data/config.yml', true);
        $this->assertEquals($dataConfig, $returnedConfig);
    }

    public function testGenerateConfig()
    {
        $content = 'yaml';
        test::double('\Monitorio\Monitor', ['getYaml' => $content]);

        // The default path is relative to the working directory: run in a scratch directory
        // so the test does not leave a monitorio.yaml in the repository.
        $directory = sys_get_temp_dir() . '/monitorio-php-test-' . bin2hex(random_bytes(6));
        mkdir($directory);
        $previousDirectory = getcwd();
        chdir($directory);
        try {
            $this->client->generateConfig();
            $this->assertEquals($content, trim(file_get_contents($this->configPath)));
        } finally {
            chdir($previousDirectory);
            @unlink($directory . '/monitorio.yaml');
            @rmdir($directory);
        }
    }

    public function testApplyConfig()
    {
        test::double('\Monitorio\Monitor', ['put' => []]);
        $this->client->readConfig('tests/data/config.yml');
        $this->assertTrue($this->client->applyConfig());
    }

    public function testValidateConfig()
    {
        test::double('\Monitorio\Monitor', ['put' => []]);
        $this->client->readConfig('tests/data/config.yml');
        $this->assertTrue($this->client->validateConfig());
    }

    public function testJob()
    {
        $http = test::double('Monitorio\HttpClient', ['get' => ['code' => 200, 'content' => '']]);
        $callback = function () {
            return 'success';
        };
        $jobResult = $this->client->job('1234', $callback);
        $this->assertEquals('success', $jobResult);
        $this->assertSame(['run', 'complete'], $this->pingedStates($http));
    }

    public function testJobException()
    {
        $http = test::double('Monitorio\HttpClient', ['get' => ['code' => 200, 'content' => '']]);
        $callback = function () {
            throw new \Exception('This job Exception');
        };

        try {
            $this->client->job('1234', $callback);
            $this->fail('job() must rethrow the exception of the callback');
        } catch (\Exception $e) {
            $this->assertSame('This job Exception', $e->getMessage());
        }
        $this->assertSame(['run', 'fail'], $this->pingedStates($http));
    }

    private function pingedStates($http)
    {
        $states = [];
        foreach ($http->getCallsForMethod('get') as $call) {
            parse_str(ltrim($call[0], '?'), $query);
            $states[] = $query['state'];
        }
        return $states;
    }
}
