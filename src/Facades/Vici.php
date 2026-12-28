<?php

declare(strict_types=1);

namespace Masterfermin02\LaravelViciApi\Facades;

use Illuminate\Support\Facades\Facade;
use Masterfermin02\LaravelViciApi\ViciManager;

/**
 * @method static \VicidialApi\VicidialClient connection(?string $name = null)
 * @method static \VicidialApi\Resources\Agent agent()
 * @method static \VicidialApi\Resources\Admin admin()
 * @method static \VicidialApi\Resources\RemoteAgent remoteAgent()
 * @method static string getDefaultConnection()
 * @method static void purge(?string $name = null)
 * @method static \Masterfermin02\LaravelViciApi\Testing\ViciFake fake(array<string, string|\Throwable|\Closure|list<string|\Throwable|\Closure>> $responses = [])
 * @method static void assertSent(string $function, ?\Closure $callback = null)
 * @method static void assertNotSent(string $function, ?\Closure $callback = null)
 * @method static void assertSentCount(int $count)
 * @method static void assertNothingSent()
 *
 * @see ViciManager
 */
final class Vici extends Facade
{
    protected static function getFacadeAccessor(): string
    {
        return ViciManager::class;
    }
}
