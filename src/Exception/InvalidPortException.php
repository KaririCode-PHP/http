<?php

declare(strict_types=1);

namespace KaririCode\Http\Exception;

use KaririCode\Contract\Exception\Protocol;

/**
 * A port outside 0–65535.
 *
 * One final class per failure (KaririCode Specification 4.8.1 §8.4,
 * ADR-009): a kariricode/contract Protocol failure, code HTTP_1723
 * (HttpCode::InvalidPort). Its private constructor fixes the code; each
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
 * use KaririCode\Http\Exception\InvalidPortException;
 *
 * $uri = new Uri('https://shop.example/orders');
 *
 * try {
 *     $uri->withPort(70_000);
 * } catch (InvalidPortException $e) {
 *     $refused = $e;
 * }
 *
 * assert(isset($refused));
 * assert($refused->getCode() === 1723);
 * ```
 *
 * References: PSR-7; KaririCode Specification 4.8.1 §8.4, E-047, E-073 …
 * E-076; ADR-003, ADR-009.
 *
 * @see https://www.rfc-editor.org/rfc/rfc3986#section-3.2.3
 * @see https://github.com/KaririCode-PHP/exception/blob/main/CODE-BLOCKS.md
 *
 * @api
 */
final class InvalidPortException extends InvalidUriException implements Protocol
{
    private function __construct(string $message)
    {
        parent::__construct(HttpCode::InvalidPort, $message);
    }

    public static function outOfRange(): self
    {
        return new self('A port must be between 0 and 65535.');
    }
}
