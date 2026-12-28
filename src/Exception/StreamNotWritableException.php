<?php

declare(strict_types=1);

namespace KaririCode\Http\Exception;

use KaririCode\Contract\Exception\Configuration;

/**
 * write() on a stream that is not writable; isWritable() tells first
 * (§8.5).
 *
 * One final class per failure (KaririCode Specification 4.8.1 §8.4,
 * ADR-009): a kariricode/contract Configuration failure, code HTTP_1733
 * (HttpCode::StreamNotWritable). Its private constructor fixes the code;
 * each named constructor states one rule. It extends StreamException, so a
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
 * use KaririCode\Http\Core\Factory\HttpFactory;
 * use KaririCode\Http\Exception\StreamNotWritableException;
 *
 * $path = (string) tempnam(sys_get_temp_dir(), 'report');
 * $report = (new HttpFactory())->createStreamFromFile($path, 'r');
 *
 * try {
 *     $report->write('total;990');
 * } catch (StreamNotWritableException $e) {
 *     $refused = $e;
 * }
 *
 * assert(isset($refused));
 * assert(! $report->isWritable());
 * assert($refused->getCode() === 1733);
 *
 * $report->close();
 * unlink($path);
 * ```
 *
 * References: PSR-7; KaririCode Specification 4.8.1 §8.4, E-047, E-073 …
 * E-076; ADR-003, ADR-009.
 *
 * @see https://github.com/KaririCode-PHP/exception/blob/main/CODE-BLOCKS.md
 *
 * @api
 */
final class StreamNotWritableException extends StreamException implements Configuration
{
    private function __construct(string $message)
    {
        parent::__construct(HttpCode::StreamNotWritable, $message);
    }

    public static function cannotWrite(): self
    {
        return new self('The stream is not writable; ask isWritable() first.');
    }
}
