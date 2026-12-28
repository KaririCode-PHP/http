<?php

declare(strict_types=1);

namespace KaririCode\Http\Exception;

use KaririCode\Contract\Exception\Protocol;

/**
 * A header value that is not a string, or holds CR, LF or another control
 * character, which would let it start a header of its own.
 *
 * One final class per failure (KaririCode Specification 4.8.1 §8.4,
 * ADR-009): a kariricode/contract Protocol failure, code HTTP_1701
 * (HttpCode::InvalidHeaderValue). Its private constructor fixes the code;
 * each named constructor states one rule. It extends
 * InvalidMessageException, so a catch of that name takes it with the other
 * failures of its block.
 *
 * Preconditions: built only by its named constructors; a message names
 * the rule and never the rejected value, which may come from a client:
 * that is typed data on the failure (E-047).
 *
 * Thread-safety: an exception belongs to the call that threw it.
 *
 * Side effects: none.
 *
 * Example:
 *
 * ```php
 * use KaririCode\Http\Core\Message\Response;
 * use KaririCode\Http\Exception\InvalidHeaderValueException;
 *
 * try {
 *     (new Response())->withHeader('Location', "/orders\r\nSet-Cookie: admin=1");
 * } catch (InvalidHeaderValueException $e) {
 *     $refused = $e;
 * }
 *
 * assert(isset($refused));
 * assert($refused->headerName === 'Location' && $refused->getCode() === 1701);
 * ```
 *
 * References: PSR-7; KaririCode Specification 4.8.1 §8.4, E-047, E-073 …
 * E-076; ADR-003, ADR-009.
 *
 * @see https://www.rfc-editor.org/rfc/rfc9110#section-5.5
 * @see https://github.com/KaririCode-PHP/exception/blob/main/CODE-BLOCKS.md
 *
 * @api
 */
final class InvalidHeaderValueException extends InvalidMessageException implements Protocol
{
    /** The name of the header whose value was refused. */
    public private(set) string $headerName = '';

    private function __construct(string $message)
    {
        parent::__construct(HttpCode::InvalidHeaderValue, $message);
    }

    public static function notFieldContent(string $headerName): self
    {
        $failure = new self('Header ' . self::quote($headerName) . ' needs a string value without CR, LF or other control characters.');
        $failure->headerName = $headerName;

        return $failure;
    }
}
