<?php

declare(strict_types=1);

namespace KaririCode\Http\Exception;

use KaririCode\Contract\Exception\ExceptionInterface;
use KaririCode\Exception\CarriesErrorCode;

/**
 * A stream refused an operation: the calling code used it against its
 * state (detached, not seekable, readable or writable; Configuration), or
 * its resource failed (Runtime). PSR-7 asks for \RuntimeException here, so
 * the base extends it and carries its code through CarriesErrorCode; each
 * failure implements its own family (ADR-003, ADR-009).
 *
 * Since 6.0.0 the base of the final failures StreamDetachedException,
 * StreamNotReadableException, StreamNotSeekableException,
 * StreamNotWritableException, StreamOpenFailedException,
 * StreamOperationFailedException: each code is its own class (ADR-009),
 * and a catch of this name keeps working.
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
 * use KaririCode\Http\Core\Message\Stream;
 * use KaririCode\Http\Exception\HttpCode;
 * use KaririCode\Http\Exception\StreamException;
 *
 * $body = Stream::fromString('order 42');
 * $body->close();
 *
 * try {
 *     $body->write(' paid');
 * } catch (StreamException $e) {
 *     $refused = $e;   // one catch for every refusal of a stream
 * }
 *
 * assert(isset($refused));
 * assert($refused->errorCode === HttpCode::StreamDetached);
 * assert($refused instanceof RuntimeException);
 * ```
 *
 * References: PSR-7; KaririCode Specification 4.8.1 §8.4; ADR-003, ADR-009.
 *
 * @see https://github.com/KaririCode-PHP/exception/blob/main/CODE-BLOCKS.md
 *
 * @api
 */
abstract class StreamException extends \RuntimeException implements ExceptionInterface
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
