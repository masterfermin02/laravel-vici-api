<?php

declare(strict_types=1);

namespace Masterfermin02\LaravelViciApi\Testing;

use Closure;
use GuzzleHttp\Exception\ConnectException;
use GuzzleHttp\Psr7\Request;
use GuzzleHttp\Psr7\Response;
use Masterfermin02\LaravelViciApi\ApiRequest;
use OutOfBoundsException;
use PHPUnit\Framework\Assert as PHPUnit;
use Psr\Http\Client\ClientInterface;
use Psr\Http\Message\RequestInterface;
use Psr\Http\Message\ResponseInterface;
use Throwable;

final class ViciFake
{
    /** @var list<ApiRequest> */
    private array $recorded = [];

    /**
     * @param  array<string, string|Throwable|Closure|list<string|Throwable|Closure>>  $responses
     */
    public function __construct(private array $responses = []) {}

    /** A network error as the real HTTP client raises it, to use as a fake response. */
    public static function connectionError(string $message = 'Connection timed out'): ConnectException
    {
        return new ConnectException($message, new Request('GET', 'https://vicidial.fake'));
    }

    /** @internal */
    public function client(string $connection): ClientInterface
    {
        return new class($connection, $this) implements ClientInterface
        {
            public function __construct(private readonly string $connection, private readonly ViciFake $fake) {}

            public function sendRequest(RequestInterface $request): ResponseInterface
            {
                return new Response(200, ['Content-Type' => 'text/plain'], $this->fake->handle(ApiRequest::fromPsr($this->connection, $request)));
            }
        };
    }

    /** @internal */
    public function handle(ApiRequest $request): string
    {
        $this->recorded[] = $request;

        $key = array_key_exists($request->function, $this->responses) ? $request->function : '*';
        $response = $this->responses[$key] ?? "SUCCESS: {$request->function} function faked";

        if (is_array($response)) {
            if ($response === []) {
                throw new OutOfBoundsException("No fake VICIdial responses left for [{$request->function}].");
            }

            $next = array_shift($response);
            $this->responses[$key] = $response;
            $response = $next;
        }

        if ($response instanceof Closure) {
            $response = $response($request);
        }

        if ($response instanceof Throwable) {
            throw $response;
        }

        return $response;
    }

    /**
     * @param  (Closure(ApiRequest): bool)|null  $callback
     * @return list<ApiRequest>
     */
    public function recorded(?string $function = null, ?Closure $callback = null): array
    {
        return array_values(array_filter(
            $this->recorded,
            fn (ApiRequest $request): bool => ($function === null || $request->function === $function)
                && ($callback === null || $callback($request)),
        ));
    }

    /** @param  (Closure(ApiRequest): bool)|null  $callback */
    public function assertSent(string $function, ?Closure $callback = null): void
    {
        PHPUnit::assertNotEmpty($this->recorded($function, $callback), "The expected VICIdial function [{$function}] was not called.");
    }

    /** @param  (Closure(ApiRequest): bool)|null  $callback */
    public function assertNotSent(string $function, ?Closure $callback = null): void
    {
        PHPUnit::assertEmpty($this->recorded($function, $callback), "The unexpected VICIdial function [{$function}] was called.");
    }

    public function assertSentCount(int $count): void
    {
        PHPUnit::assertCount($count, $this->recorded, 'Unexpected number of VICIdial calls.');
    }

    public function assertNothingSent(): void
    {
        $this->assertSentCount(0);
    }
}
