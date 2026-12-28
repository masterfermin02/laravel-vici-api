<?php

declare(strict_types=1);

namespace Masterfermin02\LaravelViciApi\Console;

use Illuminate\Console\Command;
use InvalidArgumentException;
use Masterfermin02\LaravelViciApi\ViciManager;
use VicidialApi\Diagnostics\Ping;

final class PingCommand extends Command
{
    /** @var string */
    protected $signature = 'vici:ping {connection? : Connection of config/vici.php, the default one when omitted}';

    /** @var string */
    protected $description = 'Check connectivity, credentials and permissions of a VICIdial connection';

    public function handle(ViciManager $vici): int
    {
        $name = $this->argument('connection');

        try {
            $client = $vici->connection(is_string($name) ? $name : null);
        } catch (InvalidArgumentException $exception) {
            $this->error($exception->getMessage());

            return self::FAILURE;
        }

        $report = (new Ping($client))->run();

        foreach ($report->checks() as $check) {
            $line = "{$check->name} ({$check->function}): {$check->summary}";

            if ($check->ok) {
                $this->info("[OK]   {$line}");
            } else {
                $this->error("[FAIL] {$line}");
                $this->line("       {$check->explanation}");
            }
        }

        return $report->ok() ? self::SUCCESS : self::FAILURE;
    }
}
