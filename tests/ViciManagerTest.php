<?php

declare(strict_types=1);

namespace Masterfermin02\LaravelViciApi\Tests;

use GuzzleHttp\Exception\BadResponseException;
use GuzzleHttp\Exception\ConnectException;
use GuzzleHttp\Exception\RequestException;
use GuzzleHttp\Psr7\Request;
use GuzzleHttp\Psr7\Response;
use Illuminate\Support\Facades\Event;
use InvalidArgumentException;
use Masterfermin02\LaravelViciApi\ApiRequest;
use Masterfermin02\LaravelViciApi\Events\RequestFailed;
use Masterfermin02\LaravelViciApi\Events\RequestSent;
use Masterfermin02\LaravelViciApi\Facades\Vici;
use VicidialApi\Exceptions\TransportException;
use VicidialApi\Laravel\Facades\Vicidial;
use VicidialApi\VicidialClient;

final class ViciManagerTest extends TestCase
{
    public function test_agent_calls_reach_the_agent_api_of_the_default_connection(): void
    {
        $this->mockHttp(new Response(200, [], 'SUCCESS: external_pause function set - PAUSE|1232020456|6666'));

        $response = Vici::agent()->pauseResponse('6666', 'PAUSE');

        $this->assertTrue($response->ok());
        $this->assertSame(['PAUSE', '1232020456', '6666'], $response->fields());

        $uri = $this->history[0]['request']->getUri();
        parse_str($uri->getQuery(), $query);
        $this->assertSame('one.test', $uri->getHost());
        $this->assertSame('/agc/api.php', $uri->getPath());
        $this->assertSame('external_pause', $query['function']);
        $this->assertSame('api', $query['user']);
        $this->assertSame('s3cret', $query['pass']);
    }

    public function test_admin_calls_reach_the_non_agent_api_of_a_named_connection(): void
    {
        $this->mockHttp(new Response(200, [], 'SUCCESS: add_lead LEAD HAS BEEN ADDED - 7275551212|6666|999|193715|-4'));

        Vici::connection('second')->admin()->addLeadResponse(['phone_number' => '7275551212']);

        $uri = $this->history[0]['request']->getUri();
        $this->assertSame('two.test', $uri->getHost());
        $this->assertSame('/vicidial/non_agent_api.php', $uri->getPath());
    }

    public function test_injected_client_and_wrapper_facade_use_the_default_connection(): void
    {
        config(['vici.default' => 'second']);

        $this->assertSame(Vici::connection('second'), $this->app->make(VicidialClient::class));
        $this->assertSame(Vici::connection('second'), Vicidial::getFacadeRoot());
    }

    public function test_connections_are_cached_until_purged(): void
    {
        $first = Vici::connection();

        $this->assertSame($first, Vici::connection('default'));
        Vici::purge('default');
        $this->assertNotSame($first, Vici::connection());
    }

    public function test_unknown_connection_is_rejected(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('[nope] is not configured');

        Vici::connection('nope');
    }

    public function test_missing_credentials_are_named(): void
    {
        config(['vici.connections.default.pass' => null]);

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('has no [pass]');

        Vici::connection();
    }

    public function test_event_describes_the_call_without_passwords(): void
    {
        Event::fake([RequestSent::class]);
        $this->mockHttp(new Response(200, [], 'SUCCESS: add_user USER HAS BEEN ADDED - api|1000|hunter2|1|Ana|ADMIN'));

        $body = Vici::admin()->addUser(['agent_user' => '1000', 'agent_pass' => 'hunter2']);

        $this->assertStringContainsString('|1000|hunter2|', $body, 'the caller gets the answer unchanged');
        Event::assertDispatched(RequestSent::class, function (RequestSent $event): bool {
            $this->assertSame('default', $event->request->connection);
            $this->assertSame(ApiRequest::ADMIN, $event->request->api);
            $this->assertSame('add_user', $event->request->function);
            $this->assertSame('1000', $event->request->param('agent_user'));
            $this->assertStringNotContainsString('hunter2', serialize($event));
            $this->assertStringNotContainsString('s3cret', serialize($event));
            $this->assertSame(200, $event->status);

            return true;
        });
    }

    public function test_network_errors_dispatch_an_event_and_never_show_passwords(): void
    {
        Event::fake([RequestFailed::class]);
        $url = 'https://one.test/agc/api.php?user=api&pass=s3cret&function=version';
        $this->mockHttp(new ConnectException("cURL error 28: timed out for {$url}", new Request('GET', $url)));

        try {
            Vici::agent()->versionResponse();
            $this->fail('No exception thrown');
        } catch (TransportException $exception) {
            $this->assertStringContainsString('timed out', $exception->getMessage());
            $this->assertStringContainsString('function=version', $exception->getMessage());
            $this->assertStringNotContainsString('s3cret', $exception->getMessage());
            $this->assertStringNotContainsString('s3cret', (string) $exception->getPrevious()?->getMessage());
        }

        Event::assertDispatched(RequestFailed::class);
    }

    public function test_passwords_echoed_by_a_rejected_login_are_masked(): void
    {
        Event::fake([RequestSent::class]);
        // Answers of VICIdial 2.14 build 261220-0102 (agent) and 261214-2015 (non-agent)
        $this->mockHttp(
            new Response(200, [], "ERROR: Invalid Username/Password: |api|s3cret|0|1|BAD|0|api|SELECT count(*) from vicidial_users where user='api' and pass='s3cret' and user_level > 0;|\n"),
            new Response(200, [], "ERROR: Login incorrect, please try again: |api|s3cret|BAD|\n"),
        );

        $agent = Vici::agent()->webserverResponse();
        $admin = Vici::admin()->campaignsListResponse([]);

        $this->assertTrue($agent->failed());
        $this->assertStringContainsString('|api|********|0|1|BAD|', $agent->raw());
        $this->assertStringContainsString('|api|********|BAD|', $admin->raw());
        $this->assertStringNotContainsString('s3cret', $agent->raw().$admin->raw());
        Event::assertDispatched(RequestSent::class, fn (RequestSent $event): bool => ! str_contains($event->body, 's3cret'));
    }

    public function test_webserver_answer_is_not_mistaken_for_an_html_page(): void
    {
        $this->mockHttp(new Response(200, [], "<PRE>Webserver Data:\nset.timezone: America/New_York\nphp version: 8.2.0\n</PRE>\n"));

        $response = Vici::agent()->webserverResponse();

        $this->assertTrue($response->ok());
        $this->assertSame('8.2.0', $response->get('php version'));
    }

    public function test_other_guzzle_errors_never_show_passwords(): void
    {
        $url = 'https://one.test/agc/api.php?user=api&pass=s3cret&function=version';
        $this->mockHttp(
            new RequestException("cURL error 56 for {$url}", new Request('GET', $url)),
            new BadResponseException("500 for {$url}", new Request('GET', $url), new Response(500)),
        );

        foreach ([1, 2] as $attempt) {
            try {
                Vici::agent()->versionResponse();
                $this->fail('No exception thrown');
            } catch (TransportException $exception) {
                $this->assertStringContainsString('pass=********', $exception->getMessage());
            }
        }
    }

    public function test_events_can_be_disabled(): void
    {
        config(['vici.events' => false]);
        Event::fake([RequestSent::class]);
        $this->mockHttp(new Response(200, [], 'SUCCESS: ok'));

        $this->assertTrue(Vici::agent()->hangupResponse('1000')->ok());
        Event::assertNotDispatched(RequestSent::class);
    }

    public function test_ping_reports_the_chosen_connection(): void
    {
        $version = fn (): Response => new Response(200, [], 'VERSION: 2.14-890a|BUILD: 210303-1234|DATE: 2026-01-01|EPOCH: 1');
        $this->mockHttp(
            $version(),
            new Response(200, [], "<PRE>Webserver Data:\nset.timezone: America/New_York\nabbr.timezone: EST\n</PRE>\n"),
            $version(),
            new Response(200, [], 'ERROR: campaigns_list USER DOES NOT HAVE PERMISSION TO GET CAMPAIGN INFO - 6666|0'),
        );

        $this->artisan('vici:ping', ['connection' => 'second'])
            ->expectsOutputToContain('[FAIL] Non-Agent API credentials')
            ->assertFailed();

        $this->assertSame('two.test', $this->history[0]['request']->getUri()->getHost());
        $this->artisan('vici:ping', ['connection' => 'nope'])->expectsOutputToContain('is not configured')->assertFailed();
    }
}
