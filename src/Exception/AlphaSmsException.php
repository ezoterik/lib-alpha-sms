<?php

declare(strict_types=1);

namespace Ezoterik\LibAlphaSms\Exception;

/**
 * Groups AlphaSMS integration failures for callers that handle them at a shared boundary.
 */
abstract class AlphaSmsException extends \RuntimeException
{
}
