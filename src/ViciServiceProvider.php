<?php

declare(strict_types=1);

namespace Masterfermin02\LaravelViciApi;

use Illuminate\Contracts\Foundation\Application;
use Illuminate\Support\ServiceProvider;
use Masterfermin02\LaravelViciApi\Console\PingCommand;
use VicidialApi\VicidialClient;

final class ViciServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->mergeConfigFrom(__DIR__.'/../config/vici.php', 'vici');

        $this->app->singleton(ViciManager::class, fn (Application $app): ViciManager => new ViciManager($app));
    }

    public function boot(): void
    {
        // The wrapper's own provider also binds VicidialClient. Rebinding here, after every
        // register() has run, makes an injected client use the default connection (and the fake).
        $this->app->bind(VicidialClient::class, fn (Application $app): VicidialClient => $app->make(ViciManager::class)->connection());

        if ($this->app->runningInConsole()) {
            $this->publishes([__DIR__.'/../config/vici.php' => $this->app->configPath('vici.php')], 'vici-config');
            $this->commands([PingCommand::class]);
        }
    }
}
