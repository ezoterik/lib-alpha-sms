<?php

declare(strict_types=1);

namespace Ezoterik\LibAlphaSms\Tests;

use Psr\Http\Client\ClientExceptionInterface;
use Psr\Http\Client\ClientInterface;
use Psr\Http\Message\RequestInterface;
use Psr\Http\Message\ResponseInterface;

/**
 * Records outbound requests and supplies a fixed response or transport failure in memory.
 */
final class FakeHttpClient implements ClientInterface
{
    /**
     * @var list<RequestInterface>
     */
    public array $requests = [];

    public function __construct(private readonly ResponseInterface|ClientExceptionInterface $outcome)
    {
    }

    public function sendRequest(RequestInterface $request): ResponseInterface
    {
        $this->requests[] = $request;

        if ($this->outcome instanceof ClientExceptionInterface) {
            throw $this->outcome;
        }

        return $this->outcome;
    }
}
