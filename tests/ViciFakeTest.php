<?php

declare(strict_types=1);

namespace Masterfermin02\LaravelViciApi\Tests;

use LogicException;
use Masterfermin02\LaravelViciApi\ApiRequest;
use Masterfermin02\LaravelViciApi\Facades\Vici;
use Masterfermin02\LaravelViciApi\Testing\ViciFake;
use OutOfBoundsException;
use PHPUnit\Framework\AssertionFailedError;
use VicidialApi\Exceptions\TransportException;
use VicidialApi\VicidialClient;

final class ViciFakeTest extends TestCase
{
    public function test_it_answers_and_records_without_credentials(): void
    {
        config(['vici.connections.default' => ['host' => null]]);
        Vici::fake(['external_dial' => 'ERROR: agent_user is not logged in - 1000']);

        $this->assertTrue(Vici::agent()->dialResponse('1000', ['phone_number' => '7275551212', 'phone_code' => '1'])->failed());
        $this->assertTrue(Vici::admin()->addLeadResponse(['phone_number' => '7275551212'])->ok(), 'unlisted functions succeed');

        Vici::assertSentCount(2);
        Vici::assertSent('add_lead');
        Vici::assertSent('external_dial', fn (ApiRequest $request): bool => $request->api === ApiRequest::AGENT
            && $request->param('agent_user') === '1000');
        Vici::assertNotSent('external_hangup');
    }

    public function test_it_replaces_clients_resolved_earlier_and_injected_ones(): void
    {
        Vici::connection();
        Vici::fake();

        $this->app->make(VicidialClient::class)->agent()->hangup('1000');
        Vici::connection('second')->agent()->hangup('2000');

        Vici::assertSent('external_hangup', fn (ApiRequest $request): bool => $request->connection === 'default');
        Vici::assertSent('external_hangup', fn (ApiRequest $request): bool => $request->connection === 'second');
    }

    public function test_responses_can_be_sequences_closures_and_exceptions(): void
    {
        Vici::fake([
            'agent_status' => ['ERROR: first', ViciFake::connectionError()],
            '*' => fn (ApiRequest $request): string => "SUCCESS: {$request->function} - {$request->param('agent_user')}|x",
        ]);

        $this->assertSame('SUCCESS: external_hangup - 1000|x', Vici::agent()->hangup('1000'));
        $this->assertSame('ERROR: first', Vici::admin()->agentStatus(['agent_user' => '1000']));

        try {
            Vici::admin()->agentStatus(['agent_user' => '1000']);
            $this->fail('No exception thrown');
        } catch (TransportException) {
        }

        $this->expectException(OutOfBoundsException::class);
        Vici::admin()->agentStatus(['agent_user' => '1000']);
    }

    public function test_failed_assertions_fail_the_test(): void
    {
        Vici::fake();
        Vici::assertNothingSent();

        $this->expectException(AssertionFailedError::class);
        Vici::assertSent('add_lead');
    }

    public function test_assertions_need_a_fake(): void
    {
        $this->expectException(LogicException::class);

        Vici::assertNothingSent();
    }
}
