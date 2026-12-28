<?php

declare(strict_types=1);

namespace KaririCode\Http\Exception;

use KaririCode\Contract\Exception\Protocol;

/**
 * An answer the client could not read as an HTTP response: no status line
 * it understands, a header line without a colon, a field a PSR-7 response
 * refuses to hold, interim answers without an end in sight, or a body whose
 * end the header fields leave open to more than one reading.
 *
 * One final class per failure (KaririCode Specification 4.8.1 §8.4,
 * ADR-009): a kariricode/contract Protocol failure, code HTTP_1782
 * (HttpCode::UnparsableResponse), and the ClientExceptionInterface PSR-18
 * asks for when a response cannot be parsed into a PSR-7 object. When a
 * PSR-7 rule refused the field, that failure is the previous one.
 *
 * Preconditions: built only by its named constructors; nothing the server
 * sent is part of the message (E-047).
 *
 * Thread-safety: an exception belongs to the call that threw it.
 *
 * Side effects: none.
 *
 * Example:
 *
 * ```php
 * use KaririCode\Http\Exception\HttpCode;
 * use KaririCode\Http\Exception\UnparsableResponseException;
 * use Psr\Http\Client\ClientExceptionInterface;
 *
 * // Built by hand: HttpClient throws it when a server's answer is not readable HTTP.
 * $failure = UnparsableResponseException::ambiguousLength();   // two different Content-Length
 *
 * assert($failure->errorCode === HttpCode::UnparsableResponse && $failure->getCode() === 1782);
 * assert($failure instanceof ClientExceptionInterface);
 * ```
 *
 * References: PSR-18 §1.2; RFC 9112 §4, §5, §6.3; KaririCode Specification 4.8.1
 * §8.4, E-047; ADR-009, ADR-013.
 *
 * @see https://www.php-fig.org/psr/psr-18/
 *
 * @api
 */
final class UnparsableResponseException extends ClientException implements Protocol
{
    private function __construct(string $message, ?\Throwable $previous = null)
    {
        parent::__construct(errorCode: HttpCode::UnparsableResponse, message: $message, previous: $previous);
    }

    public static function withoutStatusLine(): self
    {
        return new self('The response has no status line with a version and a three-digit code.');
    }

    public static function malformedHeader(): self
    {
        return new self('A response header line has no colon.');
    }

    public static function rejected(InvalidMessageException $previous): self
    {
        return new self('The response carries a status or a header field a PSR-7 message cannot hold.', $previous);
    }

    public static function interimsOverLimit(): self
    {
        return new self('The interim answers before the response are longer than the client reads.');
    }

    public static function ambiguousLength(): self
    {
        return new self('The Content-Length of the response is not one decimal length.');
    }

    public static function unknownTransferCoding(): self
    {
        return new self('The response uses a transfer coding other than chunked, which the client does not ask for.');
    }

    public static function malformedChunk(): self
    {
        return new self('The response body breaks the chunked coding its header announces.');
    }
}
