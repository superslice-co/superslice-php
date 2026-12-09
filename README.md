<p align="center">
  <a href="https://superslice.co"><img src=".github/banner.png" alt="Superslice for PHP" width="100%"></a>
</p>

<p align="center">
  <a href="https://github.com/superslice-co/superslice-php/actions/workflows/ci.yml"><img src="https://github.com/superslice-co/superslice-php/actions/workflows/ci.yml/badge.svg" alt="CI"></a>
  <img src="https://img.shields.io/badge/PHP-8.1%2B-121314" alt="PHP 8.1+">
  <img src="https://img.shields.io/badge/licence-MIT-97d9c2" alt="MIT licence">
</p>

<p align="center">
  <a href="https://docs.superslice.co">Docs</a> ·
  <a href="https://docs.superslice.co/api/post-slices">API reference</a> ·
  <a href="https://app.superslice.co/keys">Get an API key</a> ·
  <a href="https://status.superslice.co">Status</a>
</p>

# Superslice for PHP

Superslice is a slicing API for 3D print quotes: send a model and get print time, filament use and a price from the real Bambu Studio, PrusaSlicer, Creality Print, ElegooSlicer or OrcaSlicer engine.

Requires PHP 8.1 or newer with the curl and json extensions. It has no other dependencies, so it drops into WordPress and WooCommerce plugins without version conflicts.

## Install

```sh
composer require superslice-co/superslice-php
```

## Quickstart

```php
require 'vendor/autoload.php';

$client = new Superslice\Client(['api_key' => getenv('SUPERSLICE_API_KEY')]);

$slice = $client->slices->create([
    'file' => 'bracket.stl',
    'slicer' => 'bambu-studio',
    'printer' => 'Bambu Lab A1 0.4 nozzle',
    'process' => '0.20mm Standard @BBL A1',
    'filament' => 'Bambu PLA Basic @BBL A1',
    'plate_type' => 'Textured PEI Plate',
]);

$slice = $client->slices->wait($slice['id']);

if ($slice['status'] === 'failed') {
    echo $slice['error']['code'], "\n";
} else {
    echo $slice['result']['print_time_s'], " s\n";
    echo $slice['result']['filament_g'], " g\n";
    if ($slice['price'] !== null) {
        printf("%s %.2f\n", $slice['price']['currency'], $slice['price']['total_minor'] / 100);
    }
}
```

`file` can be a path, an open stream, or `['contents' => $bytes, 'filename' => 'part.stl']`. To slice a model you already uploaded, pass `'model' => ['id' => 'mdl_...']` instead of `file`. To have us download one, pass `'model' => ['source_url' => 'https://...', 'filename' => 'part.stl']`.

Responses are plain associative arrays. `price.total_minor` is an integer in the currency's minor unit; never store money as a float. The array shapes are documented with PHPDoc in `src/Types.php`, and fields the API adds later appear in the arrays without breaking anything.

`wait()` polls every 2 seconds for up to 10 minutes and returns the slice when it is `succeeded` or `failed`. A failed slice is returned, not thrown. It throws `Superslice\TimeoutError` if time runs out:

```php
$client->slices->wait($id, ['interval' => 1, 'timeout' => 120]);
```

Other slice methods:

```php
$client->slices->get($id);
$page = $client->slices->list(['limit' => 50]);   // ['data' => [...], 'next_cursor' => ...]
foreach ($client->slices->listAll() as $slice) {} // follows next_cursor for you
```

## Catalogue lookup

```php
$engines = $client->engines->list()['data'];
$release = 'bambu-studio@02.09.02.62+02.09.00.89';

$client->engines->printers($release);
$client->engines->processes($release, 'Bambu Lab A1 0.4 nozzle');
$client->engines->filaments($release, 'Bambu Lab A1 0.4 nozzle');
$client->engines->plateTypes($release, 'Bambu Lab A1 0.4 nozzle');
```

Release names contain `@` and `+`. The library URL-encodes them.

Other resources:

```php
$client->models->get('mdl_...');
$client->models->delete('mdl_...');

$client->presets->create('my-process.json', 'bambu-studio');
$client->presets->list();
$client->presets->get('pst_...');
$client->presets->update('pst_...', ['name' => 'Fine detail']);
$client->presets->delete('pst_...');

$client->pricing->get();
$client->pricing->set(['enabled' => true, 'currency' => 'USD', 'minimum' => '2.00', 'lines' => [
    ['name' => 'Filament', 'basis' => 'gram', 'amount' => '0.05'],
]]);
$client->pricing->delete();

$client->slicers->list();
$client->slicers->update('bambu-studio', ['mode' => 'pick', 'versions' => [
    ['app_version' => '02.09.01.70', 'presets' => 'latest'],      // follow new preset versions
    ['app_version' => '02.08.00.67', 'presets' => '02.08.00.60'], // stay on this preset version
]]);
$client->engines->list('all'); // also retired releases, with dates and change notes
```

## Idempotency

Pass an idempotency key so a repeated request returns the same slice instead of slicing twice:

```php
$client->slices->create($params, ['idempotency_key' => 'order-1042-line-1']);
```

Use one key per quote request, such as the order id plus the line item id, or a UUID you save with the line. A second file in the same order, or a shopper who changes the file or settings, needs a new key. The same key with a different file or settings raises `ConflictError` (`idempotency_conflict`).

## Errors

The API answers errors as `application/problem+json`. Each family has its own class, all extending `Superslice\SupersliceError`:

| Class | When |
|---|---|
| `AuthenticationError` | 401 |
| `PermissionError` | 403 |
| `NotFoundError` | 404 |
| `ConflictError` | 409 |
| `RateLimitError` | 429 |
| `InvalidRequestError` | 400, 413 |
| `PlanLimitError` | 402 |
| `RetiredError` | 410 |
| `ServerError` | 5xx |
| `ConnectionError`, `TimeoutError` | the request never got an answer |
| `SignatureError` | a callback failed verification |

```php
try {
    $client->slices->get('job_missing');
} catch (Superslice\NotFoundError $e) {
    echo $e->status;      // 404
    echo $e->errorCode;   // not_found
    echo $e->title;
    print_r($e->errors);  // field errors of an invalid_request: [['path' => ..., 'message' => ...]]
    echo $e->retryAfter;  // seconds, when the API sent Retry-After
    print_r($e->body);    // the decoded problem body
}
```

PHP reserves `getCode()` for an integer, so it returns the HTTP status. The API's string code is `$e->errorCode`. Every code is listed at https://docs.superslice.co/errors.

## Retries

On 429 the client waits for `Retry-After` seconds (1 second if the header is missing). On 5xx and network errors it backs off 0.5, 1 and 2 seconds. It makes up to `max_retries` retries (default 2). GET, PUT, PATCH and DELETE retry freely. `POST /v1/slices` retries only when you pass an idempotency key, because a blind retry could slice twice. Preset uploads are not retried.

## Callbacks

The library calls them webhooks, so the code is in `$client->webhooks`.

Superslice sends `slice.completed` and `slice.failed` callbacks signed in the `Superslice-Signature` header. Verify the raw body before you parse it:

```php
$raw = file_get_contents('php://input');
$header = $_SERVER['HTTP_SUPERSLICE_SIGNATURE'] ?? null;

try {
    $event = $client->webhooks->verify(getenv('SUPERSLICE_SIGNING_SECRET'), $header, $raw);
} catch (Superslice\SignatureError $e) {
    http_response_code(400);
    exit('invalid signature');
}

if ($event['event'] === 'slice.completed') {
    echo $event['data']['id'], ' ', $event['data']['result']['print_time_s'], " s\n";
}
```

`verify` checks the HMAC-SHA256 of `{t}.{rawBody}` against every `v1` value in constant time and rejects timestamps more than 300 seconds old. Change that with `['toleranceSeconds' => 600]`. An event can arrive more than once, so store `event_id` and skip repeats. `verify` makes no network calls. Without an API key, use `(new Superslice\Resources\Webhooks())->verify(...)`.

## Configuration

```php
$client = new Superslice\Client([
    'api_key' => 'sk_...',                       // default: SUPERSLICE_API_KEY
    'base_url' => 'https://api.superslice.co',   // default
    'timeout' => 60,                             // seconds
    'max_retries' => 2,
]);
```

A missing key throws `InvalidArgumentException` at construction. Every request sends `Authorization: Bearer <key>` and `User-Agent: superslice-php/1.1.4`.

## Development

PHP is not required on your machine. With Docker:

```sh
docker run --rm -v "$PWD":/app -w /app composer:2 sh -c "composer install && vendor/bin/phpunit --testsuite unit"
```

The live smoke test runs against a real API when `SUPERSLICE_API_KEY` and `SUPERSLICE_BASE_URL` are set:

```sh
SUPERSLICE_API_KEY=... SUPERSLICE_BASE_URL=... vendor/bin/phpunit --testsuite live
```

## Links

- Docs: https://docs.superslice.co
- API reference: https://docs.superslice.co/api/post-slices
- Status: https://status.superslice.co
- Support: hello@superslice.co

MIT licence.
