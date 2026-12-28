<?php

declare(strict_types=1);

namespace KaririCode\Http\Exception;

use KaririCode\Contract\Exception\Configuration;

/**
 * An uploaded-file tree with something else than UploadedFileInterface
 * instances in it.
 *
 * One final class per failure (KaririCode Specification 4.8.1 §8.4,
 * ADR-009): a kariricode/contract Configuration failure, code HTTP_1707
 * (HttpCode::InvalidUploadedFiles). Its private constructor fixes the
 * code; each named constructor states one rule. It extends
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
 * use KaririCode\Http\Exception\InvalidUploadedFilesException;
 *
 * $request = new ServerRequest('POST', '/avatars');
 *
 * try {
 *     $request->withUploadedFiles(['avatar' => 'ana.png']);   // a path, not an UploadedFile
 * } catch (InvalidUploadedFilesException $e) {
 *     $refused = $e;
 * }
 *
 * assert(isset($refused));
 * assert($refused->getCode() === 1707);
 * ```
 *
 * References: PSR-7; KaririCode Specification 4.8.1 §8.4, E-047, E-073 …
 * E-076; ADR-003, ADR-009.
 *
 * @see https://github.com/KaririCode-PHP/exception/blob/main/CODE-BLOCKS.md
 *
 * @api
 */
final class InvalidUploadedFilesException extends InvalidMessageException implements Configuration
{
    private function __construct(string $message)
    {
        parent::__construct(HttpCode::InvalidUploadedFiles, $message);
    }

    public static function notATree(): self
    {
        return new self('Uploaded files must be a tree of UploadedFileInterface instances.');
    }
}
