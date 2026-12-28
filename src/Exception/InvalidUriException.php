<?php

declare(strict_types=1);

namespace KaririCode\Http\Exception;

use KaririCode\Contract\Exception\ExceptionInterface;
use KaririCode\Exception\CarriesErrorCode;

/**
 * A URI, or a component of one, breaks RFC 3986: it cannot be parsed, or
 * its scheme, host or port is malformed. A Protocol failure: the URI of a
 * request comes from the client. PSR-7 asks for \InvalidArgumentException
 * here, so the base extends it and carries its code through
 * CarriesErrorCode (ADR-003, ADR-009).
 *
 * Since 6.0.0 the base of the final failures InvalidHostException,
 * InvalidPortException, InvalidSchemeException, UnparsableUriException:
 * each code is its own class (ADR-009), and a catch of this name keeps
 * working.
 *
 * Preconditions: extended only by the final exceptions of this namespace.
 *
 * Thread-safety: an exception belongs to the call that threw it.
 *
 * Side effects: none.
 *
 * Example:
 *
 * ```php
 * use KaririCode\Http\Core\Message\Uri;
 * use KaririCode\Http\Exception\InvalidHostException;
 * use KaririCode\Http\Exception\InvalidUriException;
 *
 * $uri = new Uri('https://shop.example/orders');
 *
 * try {
 *     $uri->withHost('shop example');   // a host taken from user input
 * } catch (InvalidUriException $e) {
 *     $refused = $e;   // one catch for a malformed scheme, host, port or URI
 * }
 *
 * assert(isset($refused));
 * assert($refused instanceof InvalidHostException);
 * assert($refused instanceof InvalidArgumentException);
 * ```
 *
 * References: PSR-7; KaririCode Specification 4.8.1 §8.4; ADR-003, ADR-009.
 *
 * @see https://github.com/KaririCode-PHP/exception/blob/main/CODE-BLOCKS.md
 *
 * @api
 */
abstract class InvalidUriException extends \InvalidArgumentException implements ExceptionInterface
{
    use CarriesErrorCode {
        CarriesErrorCode::__construct as private carry;
    }

    /** The code is fixed by each final subclass, whose named constructors are the only way to build one. */
    protected function __construct(HttpCode $errorCode, string $message)
    {
        $this->carry($errorCode, $message);
    }
}
