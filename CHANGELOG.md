# Changelog

## 1.0.0

First release, for Laravel 11, 12 and 13.

- `Vici` facade for the VICIdial Agent API and Non-Agent (admin) API, built on `vicidial-api-wrapper`
- Several VICIdial connections
- `RequestSent` and `RequestFailed` events, with passwords masked
- `Vici::fake()` and assertions for tests
- `php artisan vici:ping`
