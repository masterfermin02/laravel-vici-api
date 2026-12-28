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
 * Sits between the wrapper and the real HTTP client. It dispatches events (one per attempt,
 * so a retried call produces several), keeps passwords out of exception messages and of the
 * bodies VICIdial echoes them in, and removes the HTML around `webserver` answers.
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
        $apiRequest = ApiRequest::fromPsr($this->connection, $request)->redacted();
        $start = hrtime(true);

        try {
            $response = $this->client->sendRequest($request);
        } catch (ClientExceptionInterface $exception) {
            $exception = $this->withoutPasswords($exception);

            $this->events?->dispatch(new RequestFailed($apiRequest, $exception, $this->elapsed($start)));

            throw $exception;
        }

        $duration = $this->elapsed($start);
        $body = $this->cleanBody($apiRequest, (string) $response->getBody());

        $this->events?->dispatch(new RequestSent($apiRequest, $response->getStatusCode(), $this->withoutSentPasswords($request, $body), $duration));

        return $response->withBody(Utils::streamFor($body));
    }

    /**
     * add_user and similar functions repeat the new password in their answer. The caller gets
     * the answer as it is; listeners do not need the password.
     */
    private function withoutSentPasswords(RequestInterface $request, string $body): string
    {
        foreach (ApiRequest::fromPsr($this->connection, $request)->params as $key => $value) {
            if (is_string($value) && $value !== '' && ApiRequest::isPassword((string) $key)) {
                $body = str_replace("|{$value}|", '|********|', $body);
            }
        }

        return $body;
    }

    private function cleanBody(ApiRequest $request, string $body): string
    {
        // VICIdial answers "<PRE>Webserver Data: ...</PRE>", which the wrapper rejects as an HTML page
        if ($request->function === 'webserver' && preg_match('/^\s*<pre>(.*)<\/pre>\s*$/is', $body, $matches) === 1) {
            return $matches[1];
        }

        // A rejected login is answered with "ERROR: ...: |user|password|..." and, in the Agent API,
        // with the SQL that looked the user up
        $masked = (string) preg_replace('/^([^|\n]*: \|[^|\n]*\|)[^|\n]*/', '$1********', $body, 1, $count);

        return $count === 0 ? $body : (string) preg_replace("/(\bpass(?:_hash)?=')[^']*/", '$1********', $masked);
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

    private function elapsed(int|float $start): float
    {
        return round((hrtime(true) - $start) / 1e6, 2);
    }
}
