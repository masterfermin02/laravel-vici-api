<?php

declare(strict_types=1);

namespace Masterfermin02\LaravelViciApi\Tests;

use GuzzleHttp\Client;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Middleware;
use Masterfermin02\LaravelViciApi\ViciServiceProvider;
use Orchestra\Testbench\TestCase as Orchestra;
use VicidialApi\Laravel\VicidialServiceProvider;

abstract class TestCase extends Orchestra
{
    /** @var array<int, array<string, mixed>> */
    protected array $history = [];

    protected function getPackageProviders($app): array
    {
        // Same order as Laravel's package discovery: the wrapper registers last
        return [ViciServiceProvider::class, VicidialServiceProvider::class];
    }

    protected function defineEnvironment($app): void
    {
        $server = fn (string $host): array => ['host' => $host, 'user' => 'api', 'pass' => 's3cret', 'protocol' => 'https'];

        $app['config']->set('vici.connections', ['default' => $server('one.test'), 'second' => $server('two.test')]);
    }

    /** Queue real PSR-7 answers below the package, so everything but the network runs. */
    protected function mockHttp(mixed ...$queue): void
    {
        $stack = HandlerStack::create(new MockHandler($queue));
        $stack->push(Middleware::history($this->history));

        $this->app->instance('vicidial.http_client', new Client(['handler' => $stack]));
    }
}
