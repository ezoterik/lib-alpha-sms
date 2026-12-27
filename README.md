# AlphaSMS PHP client

`ezoterik/lib-alpha-sms` is a Composer library for the synchronous
[AlphaSMS JSON API](https://docs.alphasms.ua/api/json/). It requires PHP `^8.2`, the JSON extension, a PSR-18 HTTP
client, and PSR-17 request and stream factories.

## Usage

```php
use Ezoterik\LibAlphaSms\AlphaSmsClient;

$alphaSms = new AlphaSmsClient($apiKey, $httpClient, $requestFactory, $streamFactory);

$sms = $alphaSms->request('sms', [
    'id' => $messageId,
    'phone' => $recipientNumber,
    'sms_signature' => $senderId,
    'sms_message' => $messageText,
])->result();

$smsData = $sms->throwOnError()->data();
```

`throwOnError()` is optional and throws `OperationException` on an individual failure.

Use `requestBatch()` to send multiple operations in one HTTP request. A batch can contain both successful and failed
results. Inspect each result with `isSuccessful()`, `data()`, and `error()`.

```php
[$balance, $status] = $alphaSms->requestBatch([
    ['type' => 'balance'],
    ['type' => 'status', 'id' => $messageId],
])->results();
```

For operation parameters and response fields, see the AlphaSMS docs for
[sending SMS](https://docs.alphasms.ua/api/json/send_sms/),
[checking the balance](https://docs.alphasms.ua/api/json/balance/), and
[checking message status](https://docs.alphasms.ua/api/json/message_status/).

## Failures and retries

Transport failures, non-2xx HTTP responses, API rejections, and invalid responses throw subclasses of
`Ezoterik\LibAlphaSms\Exception\AlphaSmsException`. Keep API keys and sensitive payload details out of logs.

The library leaves retries to the caller. If the outcome is unknown, check the original message status before resending.
AlphaSMS documents that a repeated `id` skips the second send. The guide specifies neither a retention period nor a
duplicate response format. See the
[AlphaSMS integration guide](https://alphasms.ua/uk/integration/marketing/customer-io/).

## Development

Clone the repository to use the development tools, which are excluded from release archives. On a POSIX host with GNU
Make, Docker Compose v2, and Python 3.10+, run:

```sh
make setup
make qa
```

The matrix covers PHP 8.2 through 8.6 plus PHP 8.2 with `psr/http-message` 1.1. Run `make test-php86` or
`make test-php82-psr7v1` for focused PHPUnit checks. Use `make help` for other targets.

`make setup` preserves existing dependency locks. To resolve fresh dependencies for a lane, run its update target (for
example, `make update-php86`), then rerun the corresponding tests. `make shell` opens a shell in disposable `/work`.
Edit source files on the host.

QA logs are in `var/qa/latest/`. `make clean` removes these artifacts and uses the same lock as the QA runner.

## License

[MIT](LICENSE)
