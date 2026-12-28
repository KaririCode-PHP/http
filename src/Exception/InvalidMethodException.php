<?php

declare(strict_types=1);

namespace KaririCode\Http\Exception;

use KaririCode\Contract\Exception\Protocol;

/**
 * A request method that is not an RFC 9110 token.
 *
 * One final class per failure (KaririCode Specification 4.8.1 §8.4,
 * ADR-009): a kariricode/contract Protocol failure, code HTTP_1702
 * (HttpCode::InvalidMethod). Its private constructor fixes the code; each
 * named constructor states one rule. It extends InvalidMessageException,
 * so a catch of that name takes it with the other failures of its block.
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
 * use KaririCode\Http\Exception\InvalidMethodException;
 *
 * $request = new Request('GET', 'https://shop.example/orders');
 *
 * try {
 *     $request->withMethod('GE T');
 * } catch (InvalidMethodException $e) {
 *     $refused = $e;
 * }
 *
 * assert(isset($refused));
 * assert($refused->getCode() === 1702);
 * ```
 *
 * References: PSR-7; KaririCode Specification 4.8.1 §8.4, E-047, E-073 …
 * E-076; ADR-003, ADR-009.
 *
 * @see https://www.rfc-editor.org/rfc/rfc9110#section-9.1
 * @see https://github.com/KaririCode-PHP/exception/blob/main/CODE-BLOCKS.md
 *
 * @api
 */
final class InvalidMethodException extends InvalidMessageException implements Protocol
{
    private function __construct(string $message)
    {
        parent::__construct(HttpCode::InvalidMethod, $message);
    }

    public static function notAToken(): self
    {
        return new self('A request method must be an RFC 9110 token.');
    }
}
