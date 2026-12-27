<?php

declare(strict_types=1);

namespace Ezoterik\LibAlphaSms;

use Ezoterik\LibAlphaSms\Exception\ApiException;
use Ezoterik\LibAlphaSms\Exception\HttpException;
use Ezoterik\LibAlphaSms\Exception\InvalidResponseException;
use Ezoterik\LibAlphaSms\Exception\TransportException;
use Psr\Http\Client\ClientExceptionInterface;
use Psr\Http\Client\ClientInterface;
use Psr\Http\Message\RequestFactoryInterface;
use Psr\Http\Message\StreamFactoryInterface;

/**
 * Sends synchronous JSON operations through the caller's PSR-18 client.
 *
 * Each call sends one HTTP request. The caller supplies operation IDs and controls any retries.
 *
 * @see https://docs.alphasms.ua/api/json/send_sms/
 * @see https://docs.alphasms.ua/api/json/message_status/
 */
final readonly class AlphaSmsClient
{
    private const ENDPOINT = 'https://api.alphasms.ua/api/json.php';

    public function __construct(
        #[\SensitiveParameter]
        private string $apiKey,
        private ClientInterface $httpClient,
        private RequestFactoryInterface $requestFactory,
        private StreamFactoryInterface $streamFactory,
    ) {
        if (trim($apiKey) === '') {
            throw new \InvalidArgumentException('AlphaSMS API key must be non-empty.');
        }
    }

    /**
     * @param array<array-key, mixed> $parameters Provider fields for the operation.
     *
     * @throws \InvalidArgumentException
     * @throws \JsonException
     * @throws ApiException
     * @throws HttpException
     * @throws InvalidResponseException
     * @throws TransportException
     */
    public function request(string $type, array $parameters = []): AlphaSmsResponse
    {
        if (array_key_exists('type', $parameters)) {
            throw new \InvalidArgumentException('AlphaSMS operation parameters must not contain type.');
        }

        return $this->requestBatch([['type' => $type] + $parameters]);
    }

    /**
     * Submits the operations in a single request and returns their results, including individual failures.
     *
     * @param array<array-key, mixed> $operations A non-empty list of operation arrays with a non-empty type.
     *
     * @throws \InvalidArgumentException
     * @throws \JsonException
     * @throws ApiException
     * @throws HttpException
     * @throws InvalidResponseException
     * @throws TransportException
     *
     * @see https://docs.alphasms.ua/api/json/send_sms/#параметри-запиту
     */
    public function requestBatch(array $operations): AlphaSmsResponse
    {
        if ($operations === [] || !array_is_list($operations)) {
            throw new \InvalidArgumentException('AlphaSMS operations must be a non-empty list.');
        }

        foreach ($operations as $operation) {
            $type = (is_array($operation) ? ($operation['type'] ?? null) : null);

            if (!is_string($type) || trim($type) === '') {
                throw new \InvalidArgumentException('Each AlphaSMS operation must have a non-empty string type.');
            }
        }

        $json = json_encode(['auth' => $this->apiKey, 'data' => $operations], JSON_THROW_ON_ERROR);
        $request = $this->requestFactory->createRequest('POST', self::ENDPOINT)
            ->withHeader('Content-Type', 'application/json')
            ->withHeader('Accept', 'application/json')
            ->withBody($this->streamFactory->createStream($json));

        try {
            $httpResponse = $this->httpClient->sendRequest($request);
        } catch (ClientExceptionInterface $exception) {
            throw new TransportException(
                'AlphaSMS transport failed. The operation outcome is unknown.',
                previous: $exception,
            );
        }

        $statusCode = $httpResponse->getStatusCode();

        if ($statusCode < 200 || $statusCode >= 300) {
            throw new HttpException($statusCode);
        }

        try {
            $stream = $httpResponse->getBody();

            if ($stream->isSeekable()) {
                $stream->rewind();
            }

            $body = $stream->getContents();
        } catch (\RuntimeException $exception) {
            throw new InvalidResponseException('Could not read the AlphaSMS response body.', previous: $exception);
        }

        return AlphaSmsResponse::fromBody($body, count($operations));
    }
}
