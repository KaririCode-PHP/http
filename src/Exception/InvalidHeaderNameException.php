<?php

declare(strict_types=1);

namespace KaririCode\Http\Exception;

use KaririCode\Contract\Exception\Protocol;

/**
 * A header name that is not an RFC 9110 token.
 *
 * One final class per failure (KaririCode Specification 4.8.1 §8.4,
 * ADR-009): a kariricode/contract Protocol failure, code HTTP_1700
 * (HttpCode::InvalidHeaderName). Its private constructor fixes the code;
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
 * use KaririCode\Http\Core\Message\Request;
 * use KaririCode\Http\Exception\InvalidHeaderNameException;
 *
 * try {
 *     (new Request('GET', '/orders'))->withHeader('X Name', 'v');
 * } catch (InvalidHeaderNameException $e) {
 *     $refused = $e;
 * }
 *
 * assert(isset($refused));
 * assert($refused->getCode() === 1700);
 * ```
 *
 * References: PSR-7; KaririCode Specification 4.8.1 §8.4, E-047, E-073 …
 * E-076; ADR-003, ADR-009.
 *
 * @see https://www.rfc-editor.org/rfc/rfc9110#section-5.1
 * @see https://github.com/KaririCode-PHP/exception/blob/main/CODE-BLOCKS.md
 *
 * @api
 */
final class InvalidHeaderNameException extends InvalidMessageException implements Protocol
{
    private function __construct(string $message)
    {
        parent::__construct(HttpCode::InvalidHeaderName, $message);
    }

    public static function notAToken(): self
    {
        return new self('A header name must be an RFC 9110 token.');
    }
}
