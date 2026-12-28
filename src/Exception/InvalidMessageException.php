<?php

declare(strict_types=1);

namespace KaririCode\Http\Exception;

use KaririCode\Contract\Exception\ExceptionInterface;
use KaririCode\Exception\CarriesErrorCode;

/**
 * A message object refused an argument: the grammar of a request (a
 * header, a method, a version, a request target; Protocol) or what PSR-7
 * lets the calling code pass (a status, a reason phrase, uploaded files, a
 * parsed body, a move target, a stream, a file mode; Configuration). PSR-7
 * asks for \InvalidArgumentException here, so the base extends it and
 * carries its code through CarriesErrorCode; each failure implements its
 * own family (ADR-003, ADR-009).
 *
 * Since 6.0.0 the base of the final failures InvalidHeaderNameException,
 * InvalidHeaderValueException, InvalidMethodException,
 * InvalidParsedBodyException, InvalidProtocolVersionException,
 * InvalidReasonPhraseException, InvalidRequestTargetException,
 * InvalidStatusCodeException, InvalidStreamModeException,
 * InvalidStreamResourceException, InvalidTargetPathException,
 * InvalidUploadedFilesException, UnsupportedRequestException: each code is
 * its own class (ADR-009), and a catch of this name keeps working.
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
 * use KaririCode\Http\Core\Message\Response;
 * use KaririCode\Http\Exception\HttpCode;
 * use KaririCode\Http\Exception\InvalidMessageException;
 *
 * try {
 *     (new Response())->withStatus(99);
 * } catch (InvalidMessageException $e) {
 *     $refused = $e;   // PSR-7 callers may catch it as InvalidArgumentException
 * }
 *
 * assert(isset($refused));
 * assert($refused->errorCode === HttpCode::InvalidStatusCode);
 * assert($refused instanceof InvalidArgumentException);
 * ```
 *
 * References: PSR-7; KaririCode Specification 4.8.1 §8.4; ADR-003, ADR-009.
 *
 * @see https://github.com/KaririCode-PHP/exception/blob/main/CODE-BLOCKS.md
 *
 * @api
 */
abstract class InvalidMessageException extends \InvalidArgumentException implements ExceptionInterface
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
