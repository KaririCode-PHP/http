<?php

declare(strict_types=1);

namespace KaririCode\Http\Exception;

use KaririCode\Contract\Exception\Runtime;

/**
 * A stream that could not be opened: a missing or unreadable file, a full
 * temporary disk.
 *
 * One final class per failure (KaririCode Specification 4.8.1 §8.4,
 * ADR-009): a kariricode/contract Runtime failure, code HTTP_1735
 * (HttpCode::StreamOpenFailed). Its private constructor fixes the code;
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
 * use KaririCode\Http\Exception\StreamOpenFailedException;
 *
 * $path = sys_get_temp_dir() . '/no-such-directory/invoice.pdf';
 *
 * try {
 *     (new HttpFactory())->createStreamFromFile($path);
 * } catch (StreamOpenFailedException $e) {
 *     $refused = $e;
 * }
 *
 * assert(isset($refused));
 * assert($refused->stream === $path);
 * assert($refused->getCode() === 1735);
 * ```
 *
 * References: PSR-7; KaririCode Specification 4.8.1 §8.4, E-047, E-073 …
 * E-076; ADR-003, ADR-009.
 *
 * @see https://github.com/KaririCode-PHP/exception/blob/main/CODE-BLOCKS.md
 *
 * @api
 */
final class StreamOpenFailedException extends StreamException implements Runtime
{
    /** The file name or the stream URL that did not open. */
    public private(set) string $stream = '';

    private function __construct(string $message)
    {
        parent::__construct(HttpCode::StreamOpenFailed, $message);
    }

    public static function notOpened(string $stream): self
    {
        $failure = new self('The stream could not be opened.');
        $failure->stream = $stream;

        return $failure;
    }
}
