<?php

declare(strict_types=1);

namespace KaririCode\Http\Exception;

use KaririCode\Contract\Exception\Configuration;

/**
 * getStream() or moveTo() on an upload that moveTo() already moved.
 *
 * One final class per failure (KaririCode Specification 4.8.1 §8.4,
 * ADR-009): a kariricode/contract Configuration failure, code HTTP_1741
 * (HttpCode::UploadAlreadyMoved). Its private constructor fixes the code;
 * each named constructor states one rule. It extends
 * UploadedFileException, so a catch of that name takes it with the other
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
 * use KaririCode\Http\Core\Message\UploadedFile;
 * use KaririCode\Http\Exception\UploadAlreadyMovedException;
 *
 * $upload = new UploadedFile(Stream::fromString('%PDF-1.7'), size: 8);
 * $target = (string) tempnam(sys_get_temp_dir(), 'invoice');
 * $upload->moveTo($target);
 *
 * try {
 *     $upload->moveTo($target . '.copy');
 * } catch (UploadAlreadyMovedException $e) {
 *     $refused = $e;
 * }
 *
 * assert(isset($refused));
 * assert($refused->getCode() === 1741);
 * unlink($target);
 * ```
 *
 * References: PSR-7; KaririCode Specification 4.8.1 §8.4, E-047, E-073 …
 * E-076; ADR-003, ADR-009.
 *
 * @see https://github.com/KaririCode-PHP/exception/blob/main/CODE-BLOCKS.md
 *
 * @api
 */
final class UploadAlreadyMovedException extends UploadedFileException implements Configuration
{
    private function __construct(string $message)
    {
        parent::__construct(HttpCode::UploadAlreadyMoved, $message);
    }

    public static function movedBefore(): self
    {
        return new self('The uploaded file was already moved.');
    }
}
