<?php

declare(strict_types=1);

namespace KaririCode\Http\Exception;

use KaririCode\Contract\Exception\Configuration;

/**
 * getStream() or moveTo() on an upload that PHP reported failed;
 * getError() tells first (§8.5).
 *
 * One final class per failure (KaririCode Specification 4.8.1 §8.4,
 * ADR-009): a kariricode/contract Configuration failure, code HTTP_1740
 * (HttpCode::UploadError). Its private constructor fixes the code; each
 * named constructor states one rule. It extends UploadedFileException, so
 * a catch of that name takes it with the other failures of its block.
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
 * use KaririCode\Http\Core\Message\UploadedFile;
 * use KaririCode\Http\Exception\UploadErrorException;
 *
 * // PHP rejected the file: it was larger than upload_max_filesize
 * $upload = new UploadedFile('', size: 0, error: UPLOAD_ERR_INI_SIZE);
 *
 * try {
 *     $upload->getStream();
 * } catch (UploadErrorException $e) {
 *     $refused = $e;
 * }
 *
 * assert(isset($refused));
 * assert($refused->error === UPLOAD_ERR_INI_SIZE);
 * assert($refused->getCode() === 1740);
 * ```
 *
 * References: PSR-7; KaririCode Specification 4.8.1 §8.4, E-047, E-073 …
 * E-076; ADR-003, ADR-009.
 *
 * @see https://www.php.net/manual/en/features.file-upload.errors.php
 * @see https://github.com/KaririCode-PHP/exception/blob/main/CODE-BLOCKS.md
 *
 * @api
 */
final class UploadErrorException extends UploadedFileException implements Configuration
{
    private const array UPLOAD_ERRORS = [
        UPLOAD_ERR_INI_SIZE => 'UPLOAD_ERR_INI_SIZE',
        UPLOAD_ERR_FORM_SIZE => 'UPLOAD_ERR_FORM_SIZE',
        UPLOAD_ERR_PARTIAL => 'UPLOAD_ERR_PARTIAL',
        UPLOAD_ERR_NO_FILE => 'UPLOAD_ERR_NO_FILE',
        UPLOAD_ERR_NO_TMP_DIR => 'UPLOAD_ERR_NO_TMP_DIR',
        UPLOAD_ERR_CANT_WRITE => 'UPLOAD_ERR_CANT_WRITE',
        UPLOAD_ERR_EXTENSION => 'UPLOAD_ERR_EXTENSION',
    ];

    /** The UPLOAD_ERR_* value PHP reported. */
    public private(set) int $error = 0;

    private function __construct(string $message)
    {
        parent::__construct(HttpCode::UploadError, $message);
    }

    public static function failed(int $error): self
    {
        $failure = new self('The upload failed with ' . (self::UPLOAD_ERRORS[$error] ?? 'an unknown error') . '.');
        $failure->error = $error;

        return $failure;
    }
}
