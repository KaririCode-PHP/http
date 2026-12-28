<?php

declare(strict_types=1);

namespace KaririCode\Http\Exception;

/**
 * An emitter buffer smaller than one byte.
 *
 * One final class per failure (KaririCode Specification 4.8.1 §8.4,
 * ADR-009): a kariricode/contract Configuration failure, code HTTP_1764
 * (HttpCode::InvalidBufferSize). Its private constructor fixes the code;
 * each named constructor states one rule. It extends
 * InvalidConfigurationException, so a catch of that name takes it with the
 * other failures of its block.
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
 * use KaririCode\Http\Core\Emitter\SapiEmitter;
 * use KaririCode\Http\Exception\InvalidBufferSizeException;
 *
 * try {
 *     new SapiEmitter(bufferSize: 0);
 * } catch (InvalidBufferSizeException $e) {
 *     $refused = $e;
 * }
 *
 * assert(isset($refused));
 * assert($refused->getCode() === 1764);
 * ```
 *
 * References: PSR-7; KaririCode Specification 4.8.1 §8.4, E-047, E-073 …
 * E-076; ADR-003, ADR-009.
 *
 * @see https://github.com/KaririCode-PHP/exception/blob/main/CODE-BLOCKS.md
 *
 * @api
 */
final class InvalidBufferSizeException extends InvalidConfigurationException
{
    private function __construct(string $message)
    {
        parent::__construct(HttpCode::InvalidBufferSize, $message);
    }

    public static function belowOneByte(): self
    {
        return new self('The emitter buffer size must be at least 1 byte.');
    }
}
