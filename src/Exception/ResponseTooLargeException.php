<?php

declare(strict_types=1);

namespace KaririCode\Http\Exception;

use KaririCode\Contract\Exception\Runtime;

/**
 * An answer with more content than the client was told to keep: its
 * Content-Length says so, or its bytes went past the limit. The client
 * stops there, so a server cannot fill the memory of the process.
 *
 * One final class per failure (KaririCode Specification 4.8.1 §8.4,
 * ADR-009): a kariricode/contract Runtime failure, code HTTP_1783
 * (HttpCode::ResponseTooLarge), and through its base the
 * ClientExceptionInterface of PSR-18. Only a client with
 * `maxResponseBytes` raises it.
 *
 * Preconditions: built only by its named constructor; the limit is typed
 * data on the failure, never part of the message (E-047).
 *
 * Thread-safety: an exception belongs to the call that threw it.
 *
 * Side effects: none.
 *
 * Example:
 *
 * ```php
 * use KaririCode\Http\Exception\ResponseTooLargeException;
 * use Psr\Http\Client\ClientExceptionInterface;
 *
 * // Built by hand: HttpClient throws it when a server answers with more than maxResponseBytes.
 * $failure = ResponseTooLargeException::overLimit(1_048_576);
 *
 * assert($failure->limit === 1_048_576 && $failure->getCode() === 1783);
 * assert($failure instanceof ClientExceptionInterface);
 * ```
 *
 * References: PSR-18 §1.2; OWASP ASVS 5.0 V15.2.2; KaririCode
 * Specification 4.8.1 §8.4, E-047; ADR-009, ADR-013.
 *
 * @see https://www.php-fig.org/psr/psr-18/
 *
 * @api
 */
final class ResponseTooLargeException extends ClientException implements Runtime
{
    /** The most bytes of content the client was told to keep. */
    public private(set) int $limit = 0;

    private function __construct(string $message)
    {
        parent::__construct(HttpCode::ResponseTooLarge, $message);
    }

    public static function overLimit(int $limit): self
    {
        $failure = new self('The response content is larger than the client was told to keep.');
        $failure->limit = $limit;

        return $failure;
    }
}
