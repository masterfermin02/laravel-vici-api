<?php

declare(strict_types=1);

namespace Masterfermin02\LaravelViciApi\Events;

use Masterfermin02\LaravelViciApi\ApiRequest;

/**
 * VICIdial answered. The answer can still be an "ERROR: ..." body: VICIdial reports most failures with HTTP 200.
 */
final class RequestSent
{
    public function __construct(
        public readonly ApiRequest $request,
        public readonly int $status,
        public readonly string $body,
        public readonly float $durationMs,
    ) {}
}
