<?php

declare(strict_types=1);

namespace KaririCode\Http\Exception;

use KaririCode\Contract\Exception\Runtime;

/**
 * The resource under a stream failed an operation: the disk, the pipe or
 * the socket refused it, and a later call may succeed.
 *
 * One final class per failure (KaririCode Specification 4.8.1 §8.4,
 * ADR-009): a kariricode/contract Runtime failure, code HTTP_1734
 * (HttpCode::StreamOperationFailed). Its private constructor fixes the
 * code; each named constructor states one rule. It extends
 * StreamException, so a catch of that name takes it with the other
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
 * use KaririCode\Http\Core\Message\Stream;
 * use KaririCode\Http\Exception\StreamOperationFailedException;
 *
 * $body = Stream::fromString('order 42');
 *
 * try {
 *     $body->seek(-100, SEEK_END);   // before the first byte: the resource refuses
 * } catch (StreamOperationFailedException $e) {
 *     $refused = $e;
 * }
 *
 * assert(isset($refused));
 * assert($refused->getCode() === 1734);
 * ```
 *
 * References: PSR-7; KaririCode Specification 4.8.1 §8.4, E-047, E-073 …
 * E-076; ADR-003, ADR-009.
 *
 * @see https://github.com/KaririCode-PHP/exception/blob/main/CODE-BLOCKS.md
 *
 * @api
 */
final class StreamOperationFailedException extends StreamException implements Runtime
{
    private function __construct(string $message)
    {
        parent::__construct(HttpCode::StreamOperationFailed, $message);
    }

    public static function tellFailed(): self
    {
        return new self('The position of the stream cannot be told.');
    }

    public static function seekFailed(): self
    {
        return new self('The stream cannot seek to that position.');
    }

    public static function writeFailed(): self
    {
        return new self('Writing to the stream failed.');
    }

    public static function readFailed(): self
    {
        return new self('Reading from the stream failed.');
    }

    public static function contentsUnreadable(): self
    {
        return new self('Reading the rest of the stream failed.');
    }
}
