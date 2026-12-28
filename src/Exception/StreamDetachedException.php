<?php

declare(strict_types=1);

namespace KaririCode\Http\Exception;

use KaririCode\Contract\Exception\Configuration;

/**
 * A stream used after detach().
 *
 * One final class per failure (KaririCode Specification 4.8.1 §8.4,
 * ADR-009): a kariricode/contract Configuration failure, code HTTP_1730
 * (HttpCode::StreamDetached). Its private constructor fixes the code; each
 * named constructor states one rule. It extends StreamException, so a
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
 * use KaririCode\Http\Core\Message\Stream;
 * use KaririCode\Http\Exception\StreamDetachedException;
 *
 * $body = Stream::fromString('order 42');
 * $resource = $body->detach();   // the resource is now the caller's
 *
 * try {
 *     $body->read(5);
 * } catch (StreamDetachedException $e) {
 *     $refused = $e;
 * }
 *
 * assert(isset($refused));
 * assert($refused->getCode() === 1730);
 * ```
 *
 * References: PSR-7; KaririCode Specification 4.8.1 §8.4, E-047, E-073 …
 * E-076; ADR-003, ADR-009.
 *
 * @see https://github.com/KaririCode-PHP/exception/blob/main/CODE-BLOCKS.md
 *
 * @api
 */
final class StreamDetachedException extends StreamException implements Configuration
{
    private function __construct(string $message)
    {
        parent::__construct(HttpCode::StreamDetached, $message);
    }

    public static function afterDetach(): self
    {
        return new self('The stream is detached.');
    }
}
