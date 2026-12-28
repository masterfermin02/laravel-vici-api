<?php

declare(strict_types=1);

namespace Masterfermin02\LaravelViciApi;

use Closure;
use GuzzleHttp\Client as GuzzleClient;
use Illuminate\Contracts\Config\Repository;
use Illuminate\Contracts\Events\Dispatcher;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Log\LogManager;
use InvalidArgumentException;
use LogicException;
use Masterfermin02\LaravelViciApi\Http\ViciHttpClient;
use Masterfermin02\LaravelViciApi\Testing\ViciFake;
use Psr\Http\Client\ClientInterface;
use Throwable;
use VicidialApi\Resources\Admin;
use VicidialApi\Resources\Agent;
use VicidialApi\Resources\RemoteAgent;
use VicidialApi\VicidialClient;
use VicidialApi\VicidialConfig;

/**
 * Resolves one VicidialClient per connection of config/vici.php.
 */
class ViciManager
{
    /** @var array<string, VicidialClient> */
    private array $clients = [];

    private ?ViciFake $fake = null;

    public function __construct(private readonly Application $app) {}

    public function connection(?string $name = null): VicidialClient
    {
        $name ??= $this->getDefaultConnection();

        return $this->clients[$name] ??= $this->resolve($name);
    }

    /** Agent API (/agc/api.php) of the default connection. */
    public function agent(): Agent
    {
        return $this->connection()->agent();
    }

    /** Non-Agent API (/vicidial/non_agent_api.php) of the default connection. */
    public function admin(): Admin
    {
        return $this->connection()->admin();
    }

    /** Remote agents (/vicidial/vdremote.php) of the default connection. */
    public function remoteAgent(): RemoteAgent
    {
        return $this->connection()->remoteAgent();
    }

    public function getDefaultConnection(): string
    {
        $name = $this->config()->get('vici.default');

        return is_string($name) && $name !== '' ? $name : 'default';
    }

    /**
     * Forget the resolved client(s), so the next call reads the configuration again.
     */
    public function purge(?string $name = null): void
    {
        if ($name === null) {
            $this->clients = [];
        } else {
            unset($this->clients[$name]);
        }
    }

    /**
     * Answer every call from memory instead of the network and record it for assertions.
     *
     * Keys are VICIdial function names (`external_dial`, `add_lead`) or `*`. A value is a response
     * body, a Throwable, a Closure receiving the ApiRequest, or a list of those used in order.
     *
     * @param  array<string, string|Throwable|Closure|list<string|Throwable|Closure>>  $responses
     */
    public function fake(array $responses = []): ViciFake
    {
        $this->purge();

        return $this->fake = new ViciFake($responses);
    }

    /** @param  (Closure(ApiRequest): bool)|null  $callback */
    public function assertSent(string $function, ?Closure $callback = null): void
    {
        $this->activeFake()->assertSent($function, $callback);
    }

    /** @param  (Closure(ApiRequest): bool)|null  $callback */
    public function assertNotSent(string $function, ?Closure $callback = null): void
    {
        $this->activeFake()->assertNotSent($function, $callback);
    }

    public function assertSentCount(int $count): void
    {
        $this->activeFake()->assertSentCount($count);
    }

    public function assertNothingSent(): void
    {
        $this->activeFake()->assertNothingSent();
    }

    private function activeFake(): ViciFake
    {
        return $this->fake ?? throw new LogicException('Call Vici::fake() before making assertions.');
    }

    private function resolve(string $name): VicidialClient
    {
        $settings = $this->config()->get("vici.connections.{$name}");

        if (! is_array($settings)) {
            throw new InvalidArgumentException("VICIdial connection [{$name}] is not configured in config/vici.php.");
        }

        if ($this->fake !== null) {
            // Tests should not need credentials, nor wait for retry delays
            $settings = ['host' => 'vicidial.fake', 'user' => 'fake', 'pass' => 'fake', 'retry' => []] + $settings;
        }

        foreach (['host', 'user', 'pass'] as $key) {
            if (blank($settings[$key] ?? null)) {
                throw new InvalidArgumentException("VICIdial connection [{$name}] has no [{$key}]. Set it in config/vici.php or in your .env file.");
            }
        }

        $channel = $settings['log_channel'] ?? null;
        $logger = is_string($channel) && $channel !== ''
            ? $this->app->make(LogManager::class)->channel($channel)
            : null;

        /** @var array<string, mixed> $settings */
        $config = VicidialConfig::fromArray($settings, $logger);

        $http = $this->fake?->client($name) ?? $this->httpClient($config);

        $events = $this->config()->get('vici.events', true) ? $this->app->make(Dispatcher::class) : null;

        return VicidialClient::make($config, new ViciHttpClient($name, $http, $events));
    }

    private function httpClient(VicidialConfig $config): ClientInterface
    {
        // Same override key as vicidial-api-wrapper, e.g. for a client with a proxy
        if ($this->app->bound('vicidial.http_client')) {
            /** @var ClientInterface */
            return $this->app->make('vicidial.http_client');
        }

        return new GuzzleClient([
            'timeout' => $config->getTimeout(),
            'connect_timeout' => $config->getConnectTimeout(),
            'verify' => $config->isVerifyTls(),
        ]);
    }

    private function config(): Repository
    {
        return $this->app->make(Repository::class);
    }
}
