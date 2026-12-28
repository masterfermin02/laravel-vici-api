<?php

declare(strict_types=1);

namespace Masterfermin02\LaravelViciApi\Events;

use Masterfermin02\LaravelViciApi\ApiRequest;
use Throwable;

/**
 * No answer was received (timeout, DNS, TLS, connection refused).
 */
final class RequestFailed
{
    public function __construct(
        public readonly ApiRequest $request,
        public readonly Throwable $exception,
        public readonly float $durationMs,
    ) {}
}
