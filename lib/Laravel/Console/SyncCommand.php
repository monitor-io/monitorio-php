<?php

namespace Monitorio\Laravel\Console;

use Monitorio\Laravel\Scheduler\ScheduleProvisioner;
use Monitorio\Laravel\Telemetry\TelemetryEmitter;
use Illuminate\Console\Command;
use Illuminate\Console\Scheduling\Schedule;
use Throwable;

class SyncCommand extends Command
{
    protected $signature = 'monitorio:sync
        {--dry-run : Show synced monitors without applying changes to Monitor.io}';

    protected $description = 'Sync Monitor.io monitors from Laravel scheduled tasks';

    public function __construct(private ScheduleProvisioner $provisioner)
    {
        parent::__construct();
    }

    public function handle(): int
    {
        /** @var Schedule $schedule */
        $schedule = $this->laravel->make(Schedule::class);
        $monitors = $this->provisioner->buildMonitors($schedule);

        if (empty($monitors)) {
            $this->info('No scheduled tasks found to sync.');

            return self::SUCCESS;
        }

        if (!(bool) $this->option('dry-run') && !$this->laravel->make(TelemetryEmitter::class)->monitoringEnabled()) {
            $this->warn('Monitorio monitoring is off. Set monitorio.monitoring to true to sync scheduled tasks.');

            return self::SUCCESS;
        }

        if ((bool) $this->option('dry-run')) {
            $rows = array_map(function (array $monitor): array {
                return [
                    $monitor['key'],
                    $monitor['schedule'] ?? '',
                ];
            }, $monitors);

            $this->table(['Monitor Key', 'Schedule'], $rows);
            $this->info(sprintf('Dry run complete. %d monitor(s) would be synced.', count($monitors)));

            return self::SUCCESS;
        }

        try {
            $count = $this->provisioner->provision($monitors);
        } catch (Throwable $e) {
            $this->error('Sync failed: ' . $e->getMessage());

            return self::FAILURE;
        }

        $this->info(sprintf('Synced %d monitor(s) from scheduled tasks.', $count));

        return self::SUCCESS;
    }
}
