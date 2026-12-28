<?php

declare(strict_types=1);

namespace Masterfermin02\LaravelViciApi;

use Psr\Http\Message\RequestInterface;
use VicidialApi\Resources\Agent;
use VicidialApi\Resources\RemoteAgent;

/**
 * One call to VICIdial, without the API credentials.
 */
final class ApiRequest
{
    public const AGENT = 'agent';

    public const ADMIN = 'admin';

    public const REMOTE_AGENT = 'remote_agent';

    /**
     * @param  self::*  $api
     * @param  string  $function  VICIdial function name; empty for remote agent status changes
     * @param  array<array-key, mixed>  $params
     */
    public function __construct(
        public readonly string $connection,
        public readonly string $api,
        public readonly string $function,
        public readonly array $params,
    ) {}

    public static function fromPsr(string $connection, RequestInterface $request): self
    {
        parse_str($request->getUri()->getQuery(), $params);

        $function = is_string($params['function'] ?? null) ? $params['function'] : '';
        unset($params['user'], $params['pass'], $params['source'], $params['function']);

        $api = match ($request->getUri()->getPath()) {
            Agent::AGENT_URL => self::AGENT,
            RemoteAgent::REMOTE_AGENT_END_POINT => self::REMOTE_AGENT,
            default => self::ADMIN,
        };

        return new self($connection, $api, $function, $params);
    }

    public function param(string $key, mixed $default = null): mixed
    {
        return $this->params[$key] ?? $default;
    }

    /**
     * Copy with password parameters (agent_pass, phone_pass, ...) masked.
     */
    public function redacted(): self
    {
        $params = $this->params;

        foreach (array_keys($params) as $key) {
            if (self::isPassword((string) $key)) {
                $params[$key] = '********';
            }
        }

        return new self($this->connection, $this->api, $this->function, $params);
    }

    /** @internal */
    public static function isPassword(string $key): bool
    {
        return str_contains(strtolower($key), 'pass');
    }
}
