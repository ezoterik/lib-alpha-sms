<?php

declare(strict_types=1);

namespace Ezoterik\LibAlphaSms\Exception;

/**
 * Reports that AlphaSMS rejected the request envelope before returning individual results.
 */
final class ApiException extends AlphaSmsException
{
    public function __construct(public readonly string $providerError)
    {
        parent::__construct('AlphaSMS rejected the request.');
    }
}
