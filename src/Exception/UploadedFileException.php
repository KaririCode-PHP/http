<?php

declare(strict_types=1);

namespace KaririCode\Http\Exception;

use KaririCode\Contract\Exception\ExceptionInterface;
use KaririCode\Exception\CarriesErrorCode;

/**
 * An uploaded file refused getStream() or moveTo(): PHP reported the
 * upload failed or the file was moved already (Configuration: getError()
 * and a single moveTo() avoid both), or the filesystem refused the move
 * (Runtime). PSR-7 asks for \RuntimeException here, so the base extends it
 * and carries its code through CarriesErrorCode (ADR-003, ADR-009).
 *
 * Since 6.0.0 the base of the final failures UploadAlreadyMovedException,
 * UploadErrorException, UploadMoveFailedException: each code is its own
 * class (ADR-009), and a catch of this name keeps working.
 *
 * Preconditions: extended only by the final exceptions of this namespace.
 *
 * Thread-safety: an exception belongs to the call that threw it.
 *
 * Side effects: none.
 *
 * Example:
 *
 * ```php
 * use KaririCode\Http\Core\Message\UploadedFile;
 * use KaririCode\Http\Exception\HttpCode;
 * use KaririCode\Http\Exception\UploadedFileException;
 *
 * $upload = new UploadedFile('', size: 0, error: UPLOAD_ERR_PARTIAL);
 *
 * try {
 *     $upload->moveTo(sys_get_temp_dir() . '/avatar.png');
 * } catch (UploadedFileException $e) {
 *     $refused = $e;   // one catch for a failed, moved or unmovable upload
 * }
 *
 * assert(isset($refused));
 * assert($refused->errorCode === HttpCode::UploadError);
 * assert($refused instanceof RuntimeException);
 * ```
 *
 * References: PSR-7; KaririCode Specification 4.8.1 §8.4; ADR-003, ADR-009.
 *
 * @see https://github.com/KaririCode-PHP/exception/blob/main/CODE-BLOCKS.md
 *
 * @api
 */
abstract class UploadedFileException extends \RuntimeException implements ExceptionInterface
{
    use CarriesErrorCode {
        CarriesErrorCode::__construct as private carry;
    }

    /** The code is fixed by each final subclass, whose named constructors are the only way to build one. */
    protected function __construct(HttpCode $errorCode, string $message)
    {
        $this->carry($errorCode, $message);
    }
}
