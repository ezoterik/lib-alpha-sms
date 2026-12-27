<?php

declare(strict_types=1);

namespace Ezoterik\LibAlphaSms;

use Ezoterik\LibAlphaSms\Exception\ApiException;
use Ezoterik\LibAlphaSms\Exception\InvalidResponseException;

/**
 * Represents a valid, accepted AlphaSMS response with a result for each submitted operation.
 *
 * An accepted request can contain failed operations. Inspect each result to decide how to proceed.
 *
 * @see https://docs.alphasms.ua/api/json/send_sms/#параметри-відповіді
 */
final readonly class AlphaSmsResponse
{
    /**
     * @param non-empty-list<AlphaSmsResult> $results
     */
    private function __construct(private array $results)
    {
    }

    /**
     * @internal Used by the client to validate the wire format before exposing any results.
     */
    public static function fromBody(string $body, int $operationCount): self
    {
        try {
            $envelope = json_decode($body, false, 512, JSON_THROW_ON_ERROR | JSON_BIGINT_AS_STRING);
        } catch (\JsonException $exception) {
            throw new InvalidResponseException('AlphaSMS returned malformed JSON.', previous: $exception);
        }

        if (!$envelope instanceof \stdClass || !is_bool($envelope->success ?? null)) {
            throw new InvalidResponseException('AlphaSMS response must be an object with a boolean success field.');
        }

        if (!$envelope->success) {
            $error = $envelope->error ?? null;

            if (!is_string($error)) {
                throw new InvalidResponseException('A rejected AlphaSMS request must contain a string error.');
            }

            throw new ApiException($error);
        }

        // Decode objects distinctly from arrays so a numeric-keyed object cannot pass as a result list.
        $data = $envelope->data ?? null;

        if (!is_array($data) || $data === [] || count($data) !== $operationCount) {
            throw new InvalidResponseException('AlphaSMS response must contain one result per submitted operation.');
        }

        $results = [];

        foreach ($data as $index => $operation) {
            $results[] = AlphaSmsResult::fromOperation($operation, $index);
        }

        return new self($results);
    }

    /**
     * @throws \LogicException If the response contains multiple results.
     */
    public function result(): AlphaSmsResult
    {
        if (count($this->results) !== 1) {
            throw new \LogicException('The AlphaSMS response contains multiple results. Use results().');
        }

        return $this->results[0];
    }

    /**
     * @return non-empty-list<AlphaSmsResult>
     */
    public function results(): array
    {
        return $this->results;
    }
}
