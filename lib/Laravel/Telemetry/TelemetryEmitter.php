<?php

namespace Monitorio\Laravel\Telemetry;

use Monitorio\Capture;
use Monitorio\Client;
use Monitorio\Monitor;
use Monitorio\Monolog\Handler as MonologHandler;
use Monitorio\TextScrubber;
use Illuminate\Config\Repository as Config;
use Illuminate\Container\Container;
use Illuminate\Contracts\Container\Container as ContainerContract;
use Illuminate\Contracts\Debug\ExceptionHandler;
use Psr\Log\LoggerInterface;
use Throwable;

class TelemetryEmitter
{
    /** Bytes that the scrubber reads past the length limit of a fail ping message. */
    private const SCRUB_MARGIN_BYTES = 1024;

    /** @var array<int, callable(Client): void> */
    private array $clientInitializers = [];

    private bool $internalErrorLogged = false;
    private static bool $loggingWarning = false;

    public function __construct(
        private Config $config,
        private ?LoggerInterface $logger = null,
        private ?Client $client = null,
        private ?ContainerContract $app = null
    ) {
    }

    /**
     * The text of an exception for a fail ping: without secrets (see TextScrubber::secrets), then cut
     * to $limit bytes. The scrubber reads some bytes past the limit, so it also removes a secret that
     * the cut goes through. E-mail and IP addresses stay.
     */
    public static function failureMessage(string $message, int $limit): string
    {
        try {
            if ($limit > 0 && strlen($message) > $limit + self::SCRUB_MARGIN_BYTES) {
                $message = substr($message, 0, $limit + self::SCRUB_MARGIN_BYTES);
            }
            $message = (string) TextScrubber::secrets($message);

            return $limit > 0 && strlen($message) > $limit ? substr($message, 0, $limit) : $message;
        } catch (Throwable $e) {
            return '[Filtered]';
        }
    }

    public function ping(
        string $key,
        string $state,
        string $series,
        array $metrics = [],
        ?string $message = null
    ): bool {
        if ($key === '' || !$this->config->get('monitorio.enabled', true)) {
            return false;
        }

        if (($this->apiKey() === '' && !$this->hasIngestKey()) || !$this->monitoringEnabled()) {
            return false;
        }

        $params = [
            'state' => $state,
            'series' => $series,
            // Disable retries for worker safety; we do not want blocking backoff in app runtime.
            'retryCount' => Monitor::PING_RETRY_THRESHOLD,
        ];

        if (!empty($metrics)) {
            $params['metrics'] = $metrics;
        }

        if ($message !== null && $message !== '') {
            $params['message'] = $message;
        }

        try {
            return (bool) $this->client()->monitor($key)->ping($params);
        } catch (Throwable $e) {
            $this->logWarning('Monitorio telemetry ping failed', [
                'key' => $key,
                'state' => $state,
                'error' => $e->getMessage(),
            ]);

            return false;
        }
    }

    public function captureException(
        Throwable $exception,
        string $key,
        string $series,
        string $mechanism = 'monitorio.laravel',
        array $extraOptions = []
    ): ?string {
        if ($key === '' || !$this->config->get('monitorio.enabled', true)) {
            return null;
        }

        if (!$this->config->get('monitorio.capture_exceptions', true)) {
            return null;
        }

        if (!$this->shouldReport($exception)) {
            return null;
        }

        try {
            $client = $this->client();
            if ($client->wasCaptured($exception) || $client->envelopeCredentials() === null) {
                return null;
            }

            $options = array_merge($extraOptions, [
                'monitor' => $key,
                'series' => $series,
                'env' => $client->environment,
                'mechanism' => $mechanism,
                'handled' => false,
            ]);

            return $client->captureException($exception, $options);
        } catch (Throwable $e) {
            $this->logWarning('Monitorio error capture failed', [
                'key' => $key,
                'error' => $e->getMessage(),
            ]);

            return null;
        }
    }

    public function client(): Client
    {
        if ($this->client !== null) {
            return $this->client;
        }

        $options = [
            'apiVersion' => $this->config->get('monitorio.api_version') ?: null,
            'environment' => $this->config->get('monitorio.environment') ?: null,
            'ingestKey' => $this->config->get('monitorio.ingest_key') ?: null,
            'ingestUrl' => $this->config->get('monitorio.ingest_url') ?: null,
            'release' => $this->config->get('monitorio.release') ?: null,
            'captureExceptions' => (bool) $this->config->get('monitorio.capture_exceptions', true),
            'projectRoot' => $this->projectRoot(),
            'sendDefaultPii' => (bool) $this->config->get('monitorio.send_default_pii', false),
            'captureFrameVars' => (bool) $this->config->get('monitorio.capture_frame_vars', false),
            'maxBreadcrumbs' => max(0, (int) $this->config->get('monitorio.max_breadcrumbs', 100)),
        ];

        $beforeSend = $this->config->get('monitorio.before_send');
        if (is_callable($beforeSend)) {
            $options['beforeSend'] = $beforeSend;
        }

        $this->client = new Client($this->apiKey() ?: null, $options);

        foreach ($this->clientInitializers as $initializer) {
            try {
                $initializer($this->client);
            } catch (Throwable $e) {
                $this->logInternalError('Monitorio client initializer error: ' . $e->getMessage());
            }
        }

        return $this->client;
    }

    public function hasClient(): bool
    {
        return $this->client !== null;
    }

    public function hasIngestKey(): bool
    {
        if ($this->client !== null) {
            return $this->client->envelopeCredentials() !== null;
        }

        $key = $this->config->get('monitorio.ingest_key');
        if (is_string($key) && trim($key) !== '') {
            return true;
        }

        $envKey = Client::env('MONITORIO_INGEST_KEY', 'CRONITOR_INGEST_KEY');

        return is_string($envKey) && trim($envKey) !== '';
    }

    /**
     * Registers a callback invoked once the shared Client instance is created.
     *
     * @param callable(Client): void $initializer
     */
    public function addClientInitializer(callable $initializer): void
    {
        $this->clientInitializers[] = $initializer;

        if ($this->client !== null) {
            try {
                $initializer($this->client);
            } catch (Throwable $e) {
                $this->logInternalError('Monitorio client initializer error: ' . $e->getMessage());
            }
        }
    }

    public function logInternalError(string $message): void
    {
        if ($this->internalErrorLogged) {
            return;
        }

        $this->internalErrorLogged = true;
        \error_log($message, 0);
    }

    private function logWarning(string $message, array $context = []): void
    {
        $inMonitorioLogChannel = class_exists(MonologHandler::class, false) && MonologHandler::isWriting();
        if ($this->logger === null || self::$loggingWarning || Capture::isCapturing() || $inMonitorioLogChannel) {
            $detail = isset($context['error']) && is_string($context['error']) && $context['error'] !== ''
                ? ': ' . $context['error']
                : '';
            $this->logInternalError($message . $detail);

            return;
        }

        self::$loggingWarning = true;
        // Not only when the handler class is loaded: the monitorio log channel is built for the first
        // record it gets, so the first warning of a process would pass. Loading the class needs Monolog.
        $suppressMonolog = class_exists(MonologHandler::class, false)
            || class_exists(\Monolog\Handler\AbstractProcessingHandler::class);
        if ($suppressMonolog) {
            MonologHandler::beginSuppress();
        }
        try {
            $this->logger->warning($message, $context);
        } catch (Throwable $e) {
            $this->logInternalError($message . ': ' . ($context['error'] ?? $e->getMessage()));
        } finally {
            if ($suppressMonolog) {
                MonologHandler::endSuppress();
            }
            self::$loggingWarning = false;
        }
    }

    private function shouldReport(Throwable $exception): bool
    {
        $container = $this->app ?? (class_exists(Container::class) ? Container::getInstance() : null);
        if ($container === null || !$container->bound(ExceptionHandler::class)) {
            return true;
        }

        try {
            $handler = $container->make(ExceptionHandler::class);
            if (is_object($handler) && method_exists($handler, 'shouldReport')) {
                return (bool) $handler->shouldReport($exception);
            }
        } catch (Throwable $e) {
            $this->logInternalError('Monitorio shouldReport check failed: ' . $e->getMessage());
        }

        return true;
    }

    private function projectRoot(): ?string
    {
        if (!function_exists('base_path')) {
            return null;
        }

        try {
            $path = base_path();

            return is_string($path) && $path !== '' ? $path : null;
        } catch (Throwable) {
            return null;
        }
    }

    public function monitoringEnabled(): bool
    {
        $configured = $this->config->get('monitorio.monitoring');
        if ($configured !== null) {
            return filter_var($configured, FILTER_VALIDATE_BOOLEAN);
        }

        return false;
    }

    private function apiKey(): string
    {
        return (string) ($this->config->get('monitorio.api_key') ?: '');
    }
}
