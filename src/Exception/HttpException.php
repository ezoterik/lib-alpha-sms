<?php

declare(strict_types=1);

namespace Ezoterik\LibAlphaSms\Exception;

/**
 * Reports an unsuccessful HTTP status. The operation outcome may be unknown.
 */
final class HttpException extends AlphaSmsException
{
    public function __construct(public readonly int $statusCode)
    {
        parent::__construct(sprintf('AlphaSMS returned HTTP %d. The operation outcome is unknown.', $statusCode));
    }
}
