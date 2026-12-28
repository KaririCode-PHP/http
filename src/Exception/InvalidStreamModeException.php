<?php

declare(strict_types=1);

namespace KaririCode\Http\Exception;

use KaririCode\Contract\Exception\Configuration;

/**
 * A file mode PHP would misread: not r, w, a, x or c followed by "+", "b",
 * "t", "e" or "n".
 *
 * One final class per failure (KaririCode Specification 4.8.1 §8.4,
 * ADR-009): a kariricode/contract Configuration failure, code HTTP_1712
 * (HttpCode::InvalidStreamMode). Its private constructor fixes the code;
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
 * use KaririCode\Http\Core\Factory\HttpFactory;
 * use KaririCode\Http\Exception\InvalidStreamModeException;
 *
 * $factory = new HttpFactory();
 * $path = sys_get_temp_dir() . '/orders.csv';
 *
 * try {
 *     $factory->createStreamFromFile($path, 'rw');   // to read and write, the mode is r+
 * } catch (InvalidStreamModeException $e) {
 *     $refused = $e;
 * }
 *
 * assert(isset($refused));
 * assert($refused->mode === 'rw');
 * assert($refused->getCode() === 1712);
 * ```
 *
 * References: PSR-7; KaririCode Specification 4.8.1 §8.4, E-047, E-073 …
 * E-076; ADR-003, ADR-009.
 *
 * @see https://github.com/KaririCode-PHP/exception/blob/main/CODE-BLOCKS.md
 *
 * @api
 */
final class InvalidStreamModeException extends InvalidMessageException implements Configuration
{
    /** The mode that was refused. */
    public private(set) string $mode = '';

    private function __construct(string $message)
    {
        parent::__construct(HttpCode::InvalidStreamMode, $message);
    }

    public static function unknown(string $mode): self
    {
        $failure = new self('A stream mode is r, w, a, x or c followed by "+", "b", "t", "e" or "n".');
        $failure->mode = $mode;

        return $failure;
    }
}
