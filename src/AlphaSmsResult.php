<?php

declare(strict_types=1);

namespace Ezoterik\LibAlphaSms;

use Ezoterik\LibAlphaSms\Exception\InvalidResponseException;
use Ezoterik\LibAlphaSms\Exception\OperationException;

/**
 * Holds an individual AlphaSMS operation outcome, including provider-defined fields and failed-operation data.
 *
 * Successful operation status describes the API call. Delivery status is operation data when available.
 *
 * @see https://docs.alphasms.ua/api/json/send_sms/#параметри-відповіді
 * @see https://docs.alphasms.ua/api/json/message_status/#параметри-відповіді
 */
final readonly class AlphaSmsResult
{
    /**
     * @param array<array-key, mixed> $fields
     */
    private function __construct(
        private bool $success,
        private ?string $error,
        private array $fields,
    ) {
    }

    /**
     * @internal Used by the response parser after it validates the envelope.
     */
    public static function fromOperation(mixed $operation, int $index): self
    {
        if (!$operation instanceof \stdClass || !is_bool($operation->success ?? null)) {
            throw new InvalidResponseException(
                sprintf('AlphaSMS result at index %d must have boolean success.', $index),
            );
        }

        $error = $operation->error ?? null;

        if (!is_string($error)) {
            if (!$operation->success || property_exists($operation, 'error')) {
                throw new InvalidResponseException(
                    sprintf('AlphaSMS result at index %d must have a string error.', $index),
                );
            }

            $error = null;
        }

        $data = $operation->data ?? null;
        $requiresData = ($operation->success || property_exists($operation, 'data'));

        if ($requiresData && !is_array($data) && !$data instanceof \stdClass) {
            throw new InvalidResponseException(
                sprintf('AlphaSMS result data at index %d must be an object or array.', $index),
            );
        }

        return new self($operation->success, $error, self::toArray(get_object_vars($operation)));
    }

    public function isSuccessful(): bool
    {
        return $this->success;
    }

    public function error(): ?string
    {
        return $this->error;
    }

    /**
     * @return array<array-key, mixed>|null Provider data, even when the operation failed.
     */
    public function data(): ?array
    {
        $data = $this->fields['data'] ?? null;

        return (is_array($data) ? $data : null);
    }

    /**
     * @return array<array-key, mixed> Provider fields represented as PHP arrays.
     */
    public function raw(): array
    {
        return $this->fields;
    }

    /**
     * @throws OperationException
     */
    public function throwOnError(): self
    {
        if (!$this->success) {
            throw new OperationException($this);
        }

        return $this;
    }

    /**
     * @param array<array-key, mixed> $fields
     * @return array<array-key, mixed>
     */
    private static function toArray(array $fields): array
    {
        foreach ($fields as $key => $value) {
            if ($value instanceof \stdClass) {
                $value = get_object_vars($value);
            }

            if (is_array($value)) {
                $fields[$key] = self::toArray($value);
            }
        }

        return $fields;
    }
}
