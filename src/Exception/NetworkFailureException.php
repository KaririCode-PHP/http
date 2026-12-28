<?php

declare(strict_types=1);

namespace KaririCode\Http\Exception;

use KaririCode\Contract\Exception\Runtime;
use Psr\Http\Client\NetworkExceptionInterface;
use Psr\Http\Message\RequestInterface;

/**
 * A network that failed the client: no connection, no answer, a read past
 * the timeout, or a body that stopped before its end, be it the length its
 * Content-Length states or its last chunk.
 *
 * One final class per failure (KaririCode Specification 4.8.1 §8.4,
 * ADR-009): a kariricode/contract Runtime failure, code HTTP_1781
 * (HttpCode::NetworkFailure), and the NetworkExceptionInterface PSR-18
 * asks for a network failure of any kind, a timeout included. The server
 * may have received the request.
 *
 * Preconditions: built only by its named constructors; the request and
 * the reason PHP gave are typed data, never part of the message (E-047).
 *
 * Thread-safety: an exception belongs to the call that threw it.
 *
 * Side effects: none.
 *
 * Example:
 *
 * ```php
 * use KaririCode\Http\Core\Client\HttpClient;
 * use KaririCode\Http\Core\Message\Request;
 * use KaririCode\Http\Exception\NetworkFailureException;
 *
 * $request = new Request('GET', 'http://127.0.0.1:1/stock');   // nothing listens on port 1
 *
 * try {
 *     (new HttpClient(timeout: 1.0))->sendRequest($request);
 * } catch (NetworkFailureException $e) {
 *     $failure = $e;   // no answer arrived: retrying an idempotent request is reasonable
 * }
 *
 * assert(isset($failure));
 * assert($failure->getCode() === 1781 && $failure->cause !== '');
 * assert($failure->getRequest() === $request);
 * ```
 *
 * References: PSR-18 §1.2; RFC 9112 §6.3, §8; KaririCode Specification 4.8.1
 * §8.4, E-047; ADR-009, ADR-013.
 *
 * @see https://www.php-fig.org/psr/psr-18/
 *
 * @api
 */
final class NetworkFailureException extends ClientException implements Runtime, NetworkExceptionInterface
{
    /** What PHP's stream layer said about a failed connection, without the URL; empty for the other failures. */
    public private(set) string $cause = '';

    private function __construct(string $message, public private(set) RequestInterface $request)
    {
        parent::__construct(HttpCode::NetworkFailure, $message);
    }

    public static function unreachable(RequestInterface $request, string $cause): self
    {
        $failure = new self('The client could not connect to the server.', $request);
        $failure->cause = $cause;

        return $failure;
    }

    public static function noAnswer(RequestInterface $request): self
    {
        return new self('The server sent no HTTP response before the connection closed or timed out.', $request);
    }

    public static function timedOut(RequestInterface $request): self
    {
        return new self('The response body did not arrive within the timeout.', $request);
    }

    public static function cutShort(RequestInterface $request): self
    {
        return new self('The connection closed before the whole response body arrived.', $request);
    }

    #[\Override]
    public function getRequest(): RequestInterface
    {
        return $this->request;
    }
}
