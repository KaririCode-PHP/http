<?php

declare(strict_types=1);

namespace KaririCode\Http\Exception;

use KaririCode\Contract\Exception\Configuration;

/**
 * A parsed body that is neither an array, an object nor null.
 *
 * One final class per failure (KaririCode Specification 4.8.1 §8.4,
 * ADR-009): a kariricode/contract Configuration failure, code HTTP_1708
 * (HttpCode::InvalidParsedBody). Its private constructor fixes the code;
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
 * use KaririCode\Http\Core\Message\ServerRequest;
 * use KaririCode\Http\Exception\InvalidParsedBodyException;
 *
 * $request = new ServerRequest('POST', '/customers');
 *
 * try {
 *     $request->withParsedBody('name=Ana');   // decode the form into an array first
 * } catch (InvalidParsedBodyException $e) {
 *     $refused = $e;
 * }
 *
 * assert(isset($refused));
 * assert($refused->getCode() === 1708);
 * ```
 *
 * References: PSR-7; KaririCode Specification 4.8.1 §8.4, E-047, E-073 …
 * E-076; ADR-003, ADR-009.
 *
 * @see https://github.com/KaririCode-PHP/exception/blob/main/CODE-BLOCKS.md
 *
 * @api
 */
final class InvalidParsedBodyException extends InvalidMessageException implements Configuration
{
    private function __construct(string $message)
    {
        parent::__construct(HttpCode::InvalidParsedBody, $message);
    }

    public static function notArrayObjectOrNull(): self
    {
        return new self('A parsed body must be an array, an object or null.');
    }
}
