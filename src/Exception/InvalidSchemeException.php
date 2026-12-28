<?php

declare(strict_types=1);

namespace KaririCode\Http\Exception;

use KaririCode\Contract\Exception\Protocol;

/**
 * A scheme that does not start with a letter followed by letters, digits,
 * "+", "-" or ".".
 *
 * One final class per failure (KaririCode Specification 4.8.1 §8.4,
 * ADR-009): a kariricode/contract Protocol failure, code HTTP_1721
 * (HttpCode::InvalidScheme). Its private constructor fixes the code; each
 * named constructor states one rule. It extends InvalidUriException, so a
 * catch of that name takes it with the other failures of its block.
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
 * use KaririCode\Http\Core\Message\Uri;
 * use KaririCode\Http\Exception\InvalidSchemeException;
 *
 * $uri = new Uri('https://shop.example/orders');
 *
 * try {
 *     $uri->withScheme('1http');
 * } catch (InvalidSchemeException $e) {
 *     $refused = $e;
 * }
 *
 * assert(isset($refused));
 * assert($refused->getCode() === 1721);
 * ```
 *
 * References: PSR-7; KaririCode Specification 4.8.1 §8.4, E-047, E-073 …
 * E-076; ADR-003, ADR-009.
 *
 * @see https://www.rfc-editor.org/rfc/rfc3986#section-3.1
 * @see https://github.com/KaririCode-PHP/exception/blob/main/CODE-BLOCKS.md
 *
 * @api
 */
final class InvalidSchemeException extends InvalidUriException implements Protocol
{
    private function __construct(string $message)
    {
        parent::__construct(HttpCode::InvalidScheme, $message);
    }

    public static function malformed(): self
    {
        return new self('A scheme starts with a letter followed by letters, digits, "+", "-" or ".".');
    }
}
