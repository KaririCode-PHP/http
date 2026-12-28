<?php

declare(strict_types=1);

namespace KaririCode\Http\Exception;

use KaririCode\Exception\ConfigurationException;

/**
 * The SAPI emitter found output already sent, so the response headers can
 * no longer be: code printed something before the response (E-076).
 *
 * One final class per failure (KaririCode Specification 4.8.1 §8.4,
 * ADR-009): a kariricode/contract Configuration failure, code HTTP_1750
 * (HttpCode::HeadersAlreadySent). Its private constructor fixes the code;
 * each named constructor states one rule.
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
 * use KaririCode\Http\Exception\EmitterException;
 *
 * // what SapiEmitter::emit() throws when a script printed something before the response
 * $refused = EmitterException::headersAlreadySent('public/index.php', 3);
 *
 * assert($refused->getCode() === 1750);
 * assert($refused->outputFile === 'public/index.php' && $refused->outputLine === 3);
 * ```
 *
 * References: PSR-7; KaririCode Specification 4.8.1 §8.4, E-047, E-073 …
 * E-076; ADR-003, ADR-009.
 *
 * @see https://www.php.net/manual/en/function.headers-sent.php
 * @see https://github.com/KaririCode-PHP/exception/blob/main/CODE-BLOCKS.md
 *
 * @api
 */
final class EmitterException extends ConfigurationException
{
    /** The file where output started; not $file, which names the line that threw. */
    public private(set) string $outputFile = '';

    /** The line where output started. */
    public private(set) int $outputLine = 0;

    private function __construct(string $message)
    {
        parent::__construct(errorCode: HttpCode::HeadersAlreadySent, message: $message);
    }

    public static function headersAlreadySent(string $outputFile, int $outputLine): self
    {
        $failure = new self('Output started at ' . self::quote($outputFile) . ' line ' . $outputLine . ', so the response headers cannot be sent.');
        $failure->outputFile = $outputFile;
        $failure->outputLine = $outputLine;

        return $failure;
    }
}
