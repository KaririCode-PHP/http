<?php

declare(strict_types=1);

namespace KaririCode\Http\Exception;

use KaririCode\Contract\Exception\Runtime;

/**
 * The filesystem refused to move an uploaded file to its target path.
 *
 * One final class per failure (KaririCode Specification 4.8.1 §8.4,
 * ADR-009): a kariricode/contract Runtime failure, code HTTP_1742
 * (HttpCode::UploadMoveFailed). Its private constructor fixes the code;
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
 * use KaririCode\Http\Exception\UploadMoveFailedException;
 *
 * $upload = new UploadedFile(Stream::fromString('%PDF-1.7'), size: 8);
 * $target = sys_get_temp_dir() . '/no-such-directory/invoice.pdf';
 *
 * try {
 *     $upload->moveTo($target);
 * } catch (UploadMoveFailedException $e) {
 *     $refused = $e;
 * }
 *
 * assert(isset($refused));
 * assert($refused->getCode() === 1742);
 * ```
 *
 * References: PSR-7; KaririCode Specification 4.8.1 §8.4, E-047, E-073 …
 * E-076; ADR-003, ADR-009.
 *
 * @see https://github.com/KaririCode-PHP/exception/blob/main/CODE-BLOCKS.md
 *
 * @api
 */
final class UploadMoveFailedException extends UploadedFileException implements Runtime
{
    private function __construct(string $message)
    {
        parent::__construct(HttpCode::UploadMoveFailed, $message);
    }

    public static function notMoved(): self
    {
        return new self('The uploaded file could not be moved to the target path.');
    }
}
