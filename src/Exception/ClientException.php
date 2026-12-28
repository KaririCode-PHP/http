<?php

declare(strict_types=1);

namespace KaririCode\Http\Exception;

use KaririCode\Contract\Exception\ExceptionInterface;
use KaririCode\Exception\CarriesErrorCode;
use Psr\Http\Client\ClientExceptionInterface;

/**
 * The base of the client's failures, codes 1780–1783: a request the client
 * would not send, a network that failed, an answer it could not read or one
 * larger than it was told to keep.
 *
 * PSR-18 asks every failure of a client for ClientExceptionInterface, so a
 * catch of that interface, or of this class, takes all four;
 * UnsendableRequestException adds RequestExceptionInterface and
 * NetworkFailureException NetworkExceptionInterface. Like the other bases
 * of the package it extends an SPL type, \RuntimeException, and carries its
 * code through CarriesErrorCode (ADR-009).
 *
 * Preconditions: built only by the named constructors of its final
 * subclasses.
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
 * use KaririCode\Http\Exception\ClientException;
 * use KaririCode\Http\Exception\HttpCode;
 *
 * try {
 *     (new HttpClient())->sendRequest(new Request('GET', '/orders'));   // no host to send it to
 * } catch (ClientException $e) {
 *     $refused = $e;
 * }
 *
 * assert(isset($refused));
 * assert($refused->errorCode === HttpCode::UnsendableRequest && $refused->getCode() === 1780);
 * ```
 *
 * References: PSR-18; KaririCode Specification 4.8.1 §8.4; ADR-003,
 * ADR-009, ADR-013.
 *
 * @see https://www.php-fig.org/psr/psr-18/
 *
 * @api
 */
abstract class ClientException extends \RuntimeException implements ExceptionInterface, ClientExceptionInterface
{
    use CarriesErrorCode {
        CarriesErrorCode::__construct as private carry;
    }

    /** The code is fixed by each final subclass, whose named constructors are the only way to build one. */
    protected function __construct(HttpCode $errorCode, string $message, ?\Throwable $previous = null)
    {
        $this->carry(errorCode: $errorCode, message: $message, previous: $previous);
    }
}
