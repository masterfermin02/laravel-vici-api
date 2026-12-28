# Laravel VICIdial API

Laravel package for the two VICIdial APIs:

- **Agent API** (`/agc/api.php`): control a logged-in agent (dial, pause, hang up, set the status, transfer...)
- **Non-Agent API** (`/vicidial/non_agent_api.php`): administration (leads, lists, users, phones, DIDs, reports...)

It builds on [vicidial-api-wrapper](https://github.com/masterfermin02/vicidial-api-wrapper), which implements the API functions, and adds what a Laravel application needs: several VICIdial servers, events, test fakes and a connection check.

VICIdial is a registered trademark of the Vicidial Group, which is not related to this package.

## Install

Requires PHP 8.2+ and Laravel 11, 12 or 13. Laravel 11 has open security advisories, so recent Composer versions refuse to install it by default: prefer 12 or 13.

```sh
composer require masterfermin02/laravel-vici-api -W
php artisan vendor:publish --tag=vici-config
```

`-W` lets Composer move Guzzle 8, which new Laravel 13 applications install, to Guzzle 7: the wrapper does not support Guzzle 8 yet.

```dotenv
VICIDIAL_HOST=vicidial.example.com
VICIDIAL_USER=api_user
VICIDIAL_PASS=api_pass
```

Check the server, the credentials and the permissions:

```sh
php artisan vici:ping
```

The API user needs a high enough `user_level` and API access enabled in VICIdial. Since September 2026 the Non-Agent API also requires `vdc_agent_api_access` for every function.

## Agent API

```php
use Masterfermin02\LaravelViciApi\Facades\Vici;

$call = Vici::agent()->dialResponse('1000', [
    'phone_number' => '7275551212',
    'phone_code' => '1',
    'search' => 'YES',
    'preview' => 'NO',
    'focus' => 'YES',
]);

if ($call->failed()) {
    return back()->withErrors($call->message()); // "agent_user is not logged in - 1000"
}

Vici::agent()->pauseResponse('1000', 'PAUSE');
Vici::agent()->hangupResponse('1000');
Vici::agent()->dispoResponse('1000', ['value' => 'SALE']);
```

`1000` is the user logged in to the agent screen, not the API user.

## Admin (Non-Agent) API

```php
$lead = Vici::admin()->addLeadResponse([
    'phone_number' => '7275551212',
    'phone_code' => '1',
    'list_id' => '101',
    'first_name' => 'Ana',
    'duplicate_check' => 'DUPLIST',
]);

$campaigns = Vici::admin()->campaignsListResponse([])->rows();
```

Every function has a method that returns the raw text. Methods ending in `Response` return a `VicidialResponse` with `ok()`, `failed()`, `message()`, `fields()` and `rows()`. Version 4.3 of the wrapper lacks the `Response` variant of 23 admin methods, such as `addUser` and `updateList`. Parse those yourself:

```php
use VicidialApi\Responses\VicidialResponse;

$user = VicidialResponse::from(Vici::admin()->addUser([...]));
```

See the full method lists for [agent](https://github.com/masterfermin02/vicidial-api-wrapper/blob/main/docs/agent.md) and [admin](https://github.com/masterfermin02/vicidial-api-wrapper/blob/main/docs/admin.md).

VICIdial removes accented letters (`José` is stored as `Jos`) unless "Use Non-Latin" (`use_non_latin`) is enabled in its System Settings. It also removes some symbols, such as `&`, from lead fields.

## Several servers

Add entries under `connections` in `config/vici.php` and choose one by name:

```php
Vici::connection('sales')->agent()->hangupResponse('1000');
```

`Vici::agent()`, `Vici::admin()` and an injected `VicidialApi\VicidialClient` use the `default` connection. This package also takes over the client behind the wrapper's own `Vicidial` facade, so `config/vicidial.php` is no longer read: move its values to `config/vici.php`.

## Events

| Event | When | Data |
|---|---|---|
| `Events\RequestSent` | VICIdial answered, even with an `ERROR:` text | `request`, `status`, `body`, `durationMs` |
| `Events\RequestFailed` | No answer: timeout, DNS, TLS | `request`, `exception`, `durationMs` |

`request` has `connection`, `api`, `function` and `params`. API credentials are left out and passwords are masked, but `params` and `body` can hold customer data. A retried call dispatches one event per attempt. Set `VICIDIAL_EVENTS=false` to turn events off.

## Testing your application

```php
use Masterfermin02\LaravelViciApi\ApiRequest;
use Masterfermin02\LaravelViciApi\Testing\ViciFake;

Vici::fake([
    'external_dial' => 'ERROR: agent_user is not logged in - 1000',
    'agent_status' => ['first answer', 'second answer'],
    'add_lead' => fn (ApiRequest $request) => 'SUCCESS: add_lead LEAD HAS BEEN ADDED - '.$request->param('phone_number'),
    'campaigns_list' => ViciFake::connectionError(),
]);

// ... run your code ...

Vici::assertSent('add_lead', fn (ApiRequest $request) => $request->param('list_id') === '101');
Vici::assertNotSent('external_hangup');
Vici::assertSentCount(1);
```

Keys are VICIdial function names, or `*` for the rest. Functions you do not list answer `SUCCESS`. No credentials are needed.

## Retries

`VICIDIAL_RETRY=true` retries HTTP 429 and 5xx answers. Retries after a network error are off because VICIdial cannot detect a repeated request: `add_lead` could insert the lead twice. Enable them with `VICIDIAL_RETRY_ON_NETWORK_ERRORS=true` only on a connection used for reading.

## Development

```sh
composer test
composer lint
composer analyse
```

## License

BSD-3-Clause
