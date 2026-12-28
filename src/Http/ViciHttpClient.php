<?php

declare(strict_types=1);

namespace Masterfermin02\LaravelViciApi\Http;

use GuzzleHttp\Exception\ConnectException;
use GuzzleHttp\Exception\RequestException;
use GuzzleHttp\Psr7\Utils;
use Illuminate\Contracts\Events\Dispatcher;
use Masterfermin02\LaravelViciApi\ApiRequest;
use Masterfermin02\LaravelViciApi\Events\RequestFailed;
use Masterfermin02\LaravelViciApi\Events\RequestSent;
use Psr\Http\Client\ClientExceptionInterface;
use Psr\Http\Client\ClientInterface;
use Psr\Http\Message\RequestInterface;
use Psr\Http\Message\ResponseInterface;

/**
 * Adds two things to the real HTTP client: events (one per attempt, so a retried call
 * produces several) and exception messages without passwords.
 *
 * @internal
 */
final class ViciHttpClient implements ClientInterface
{
    public function __construct(
        private readonly string $connection,
        private readonly ClientInterface $client,
        private readonly ?Dispatcher $events = null,
    ) {}

    public function sendRequest(RequestInterface $request): ResponseInterface
    {
        $start = hrtime(true);

        try {
            $response = $this->client->sendRequest($request);
        } catch (ClientExceptionInterface $exception) {
            $exception = $this->withoutPasswords($exception);

            $this->events?->dispatch(new RequestFailed($this->describe($request), $exception, $this->elapsed($start)));

            throw $exception;
        }

        if ($this->events === null) {
            return $response;
        }

        $duration = $this->elapsed($start);
        $body = (string) $response->getBody();

        $this->events->dispatch(new RequestSent($this->describe($request), $response->getStatusCode(), $body, $duration));

        // The body was consumed above; hand the wrapper a fresh one
        return $response->withBody(Utils::streamFor($body));
    }

    /**
     * VICIdial takes the credentials in the query string and Guzzle puts the full URL in its
     * messages, which would end up in logs and error trackers.
     */
    private function withoutPasswords(ClientExceptionInterface $exception): ClientExceptionInterface
    {
        $message = (string) preg_replace('/([?&][^=&\s]*pass[^=&\s]*=)[^&\s]*/i', '$1********', $exception->getMessage());

        return match (true) {
            $exception instanceof ConnectException => new ConnectException($message, $exception->getRequest()),
            $exception instanceof RequestException => new RequestException($message, $exception->getRequest(), $exception->getResponse()),
            default => $exception,
        };
    }

    private function describe(RequestInterface $request): ApiRequest
    {
        return ApiRequest::fromPsr($this->connection, $request)->redacted();
    }

    private function elapsed(int|float $start): float
    {
        return round((hrtime(true) - $start) / 1e6, 2);
    }
}
