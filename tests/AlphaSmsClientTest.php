<?php

declare(strict_types=1);

namespace Ezoterik\LibAlphaSms\Tests;

use Ezoterik\LibAlphaSms\AlphaSmsClient;
use Ezoterik\LibAlphaSms\Exception\ApiException;
use Ezoterik\LibAlphaSms\Exception\HttpException;
use Ezoterik\LibAlphaSms\Exception\InvalidResponseException;
use Ezoterik\LibAlphaSms\Exception\OperationException;
use Ezoterik\LibAlphaSms\Exception\TransportException;
use Nyholm\Psr7\Factory\Psr17Factory;
use Nyholm\Psr7\Response;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Psr\Http\Client\ClientExceptionInterface;

/**
 * Verifies the JSON request and response contract through the client with an in-memory transport.
 */
final class AlphaSmsClientTest extends TestCase
{
    public function testSingleOperationUsesTheSynchronousEndpoint(): void
    {
        $http = new FakeHttpClient(new Response(200, [], <<<'JSON'
            {"success":true,"data":[{"success":true,"data":{"amount":42.5,"currency":"UAH"}}]}
            JSON));
        $response = $this->client($http)->request('balance');

        self::assertCount(1, $http->requests);
        $request = $http->requests[0];
        self::assertSame('POST', $request->getMethod());
        self::assertSame('https://api.alphasms.ua/api/json.php', (string)$request->getUri());
        self::assertSame('application/json', $request->getHeaderLine('Content-Type'));
        self::assertJsonStringEqualsJsonString(
            '{"auth":"test-key","data":[{"type":"balance"}]}',
            (string)$request->getBody(),
        );
        self::assertSame(['amount' => 42.5, 'currency' => 'UAH'], $response->result()->throwOnError()->data());
    }

    public function testBatchPreservesSuccessfulAndFailedResultsWithoutRetrying(): void
    {
        $http = new FakeHttpClient(new Response(200, [], <<<'JSON'
            {
                "success": true,
                "data": [
                    {"success":true,"data":{"id":12,"msg_id":900,"status":"READ","extra":{"source":"gateway"}}},
                    {"success":false,"error":"Invalid sender","data":{"id":13},"provider_code":"sender"},
                    {"success":true,"data":[{"name":"Shop"}]}
                ]
            }
            JSON));
        $operations = [
            ['type' => 'status', 'id' => 12],
            [
                'type' => 'sms',
                'id' => 13,
                'phone' => 380971234567,
                'sms_message' => 'Тест',
                'sms_signature' => 'Shop',
            ],
            ['type' => 'sender'],
        ];

        $response = $this->client($http)->requestBatch($operations);
        [$status, $sms, $senders] = $response->results();

        self::assertCount(1, $http->requests);
        self::assertJsonStringEqualsJsonString(
            json_encode(['auth' => 'test-key', 'data' => $operations], JSON_THROW_ON_ERROR),
            (string)$http->requests[0]->getBody(),
        );
        self::assertTrue($status->isSuccessful());
        self::assertSame(
            ['id' => 12, 'msg_id' => 900, 'status' => 'READ', 'extra' => ['source' => 'gateway']],
            $status->data(),
        );
        self::assertFalse($sms->isSuccessful());
        self::assertSame('Invalid sender', $sms->error());
        self::assertSame(['id' => 13], $sms->data());
        self::assertSame('sender', $sms->raw()['provider_code']);
        self::assertSame([['name' => 'Shop']], $senders->data());

        try {
            $sms->throwOnError();
            self::fail('Expected the operation exception.');
        } catch (OperationException $exception) {
            self::assertSame($sms, $exception->result);
        }

        $this->expectException(\LogicException::class);
        $response->result();
    }

    public function testEnvelopeRejectionReportsTheProviderError(): void
    {
        $http = new FakeHttpClient(new Response(200, [], '{"success":false,"error":"Access denied"}'));

        try {
            $this->client($http)->request('balance');
            self::fail('Expected the request rejection.');
        } catch (ApiException $exception) {
            self::assertSame('Access denied', $exception->providerError);
        }

        self::assertCount(1, $http->requests);
    }

    public function testTransportFailurePreservesCauseAndDoesNotRetry(): void
    {
        $cause = new class ('Test transport failure') extends \RuntimeException implements ClientExceptionInterface {
        };
        $http = new FakeHttpClient($cause);

        try {
            $this->client($http)->request('status', ['id' => 42]);
            self::fail('Expected the transport exception.');
        } catch (TransportException $exception) {
            self::assertSame($cause, $exception->getPrevious());
        }

        self::assertCount(1, $http->requests);
    }

    public function testHttpFailureTakesPrecedenceOverBodyParsing(): void
    {
        $http = new FakeHttpClient(new Response(503, [], '<html>Unavailable</html>'));

        try {
            $this->client($http)->request('balance');
            self::fail('Expected the HTTP exception.');
        } catch (HttpException $exception) {
            self::assertSame(503, $exception->statusCode);
        }

        self::assertCount(1, $http->requests);
    }

    #[DataProvider('invalidBodies')]
    public function testUnusableResponsesCannotAppearAccepted(string $body): void
    {
        $http = new FakeHttpClient(new Response(200, [], $body));

        $this->expectException(InvalidResponseException::class);
        $this->client($http)->request('balance');
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function invalidBodies(): iterable
    {
        yield 'invalid JSON' => ['{'];
        yield 'non-object envelope' => ['[]'];
        yield 'non-boolean envelope marker' => ['{"success":"true","data":[]}'];
        yield 'rejection has no error' => ['{"success":false}'];
        yield 'missing results' => ['{"success":true}'];
        yield 'numeric-keyed object' => ['{"success":true,"data":{"0":{"success":true,"data":{}}}}'];
        yield 'fewer results than operations' => ['{"success":true,"data":[]}'];
        yield 'more results than operations' => [
            '{"success":true,"data":[{"success":true,"data":{}},{"success":true,"data":{}}]}',
        ];
        yield 'non-boolean operation marker' => ['{"success":true,"data":[{"success":1,"data":{}}]}'];
        yield 'success has no operation data' => ['{"success":true,"data":[{"success":true}]}'];
        yield 'failure has no error' => ['{"success":true,"data":[{"success":false}]}'];
    }

    /**
     * @param array<array-key, mixed> $operations
     */
    #[DataProvider('invalidBatches')]
    public function testInvalidBatchesAreRejectedBeforeSending(array $operations): void
    {
        $http = new FakeHttpClient(new Response(200));

        try {
            $this->client($http)->requestBatch($operations);
            self::fail('Expected invalid operations to be rejected.');
        } catch (\InvalidArgumentException) {
            self::assertSame([], $http->requests);
        }
    }

    /**
     * @return iterable<string, array{array<array-key, mixed>}>
     */
    public static function invalidBatches(): iterable
    {
        yield 'empty list' => [[]];
        yield 'not a list' => [['first' => ['type' => 'sms']]];
        yield 'not an operation array' => [['sms']];
        yield 'missing type' => [[['id' => 12]]];
        yield 'blank type' => [[['type' => ' ']]];
    }

    public function testSingleOperationTypeCannotBeOverridden(): void
    {
        $http = new FakeHttpClient(new Response(200));

        try {
            $this->client($http)->request('balance', ['type' => 'sms']);
            self::fail('Expected the reserved field to be rejected.');
        } catch (\InvalidArgumentException) {
            self::assertSame([], $http->requests);
        }
    }

    private function client(FakeHttpClient $http): AlphaSmsClient
    {
        $factory = new Psr17Factory();

        return new AlphaSmsClient('test-key', $http, $factory, $factory);
    }
}
