<?php

declare(strict_types=1);

namespace KaririCode\Http\Exception;

use KaririCode\Contract\Exception\Configuration;
use Psr\Http\Client\RequestExceptionInterface;
use Psr\Http\Message\RequestInterface;

/**
 * A request the client would not send: its URI names no host, its scheme
 * is not http or https, or its version is not HTTP/1.0 or HTTP/1.1.
 *
 * One final class per failure (KaririCode Specification 4.8.1 §8.4,
 * ADR-009): a kariricode/contract Configuration failure, code HTTP_1780
 * (HttpCode::UnsendableRequest), and the RequestExceptionInterface PSR-18
 * asks for when a request misses what sending it needs. Nothing went out
 * on the network.
 *
 * Preconditions: built only by its named constructors; the request is
 * typed data on the failure, never part of the message (E-047).
 *
 * Thread-safety: an exception belongs to the call that threw it.
 *
 * Side effects: none.
 *
 * Example:
 *
 *     $client->sendRequest(new Request('GET', '/health'));   // UnsendableRequestException HTTP_1780
 *
 * References: PSR-18 §1.2; KaririCode Specification 4.8.1 §8.4, E-047;
 * ADR-009, ADR-013.
 *
 * @see https://www.php-fig.org/psr/psr-18/
 *
 * @api
 */
final class UnsendableRequestException extends ClientException implements Configuration, RequestExceptionInterface
{
    private function __construct(string $message, public private(set) RequestInterface $request)
    {
        parent::__construct(HttpCode::UnsendableRequest, $message);
    }

    public static function withoutHost(RequestInterface $request): self
    {
        return new self('The client sends a request only to a URI that names a host.', $request);
    }

    public static function unsupportedScheme(RequestInterface $request): self
    {
        return new self('The client sends http and https requests only.', $request);
    }

    public static function unsupportedProtocolVersion(RequestInterface $request): self
    {
        return new self('The client sends HTTP/1.0 and HTTP/1.1 requests only.', $request);
    }

    #[\Override]
    public function getRequest(): RequestInterface
    {
        return $this->request;
    }
}
