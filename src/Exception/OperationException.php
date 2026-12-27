<?php

declare(strict_types=1);

namespace Ezoterik\LibAlphaSms\Exception;

use Ezoterik\LibAlphaSms\AlphaSmsResult;

/**
 * Carries the failed operation result when the caller opts in to throwing on individual errors.
 */
final class OperationException extends AlphaSmsException
{
    public function __construct(public readonly AlphaSmsResult $result)
    {
        parent::__construct('AlphaSMS reported an operation failure.');
    }
}
