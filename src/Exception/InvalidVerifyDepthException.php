<?php

declare(strict_types=1);

namespace KaririCode\Http\Exception;

/**
 * A certificate verify depth below one.
 *
 * One final class per failure (KaririCode Specification 4.8.1 §8.4,
 * ADR-009): a kariricode/contract Configuration failure, code HTTP_1765
 * (HttpCode::InvalidVerifyDepth). Its private constructor fixes the code;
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
 * use KaririCode\Http\Core\Security\TlsConfiguration;
 * use KaririCode\Http\Exception\InvalidVerifyDepthException;
 *
 * try {
 *     new TlsConfiguration(verifyDepth: 0);
 * } catch (InvalidVerifyDepthException $e) {
 *     $refused = $e;
 * }
 *
 * assert(isset($refused));
 * assert($refused->getCode() === 1765);
 * ```
 *
 * References: PSR-7; KaririCode Specification 4.8.1 §8.4, E-047, E-073 …
 * E-076; ADR-003, ADR-009.
 *
 * @see https://github.com/KaririCode-PHP/exception/blob/main/CODE-BLOCKS.md
 *
 * @api
 */
final class InvalidVerifyDepthException extends InvalidConfigurationException
{
    private function __construct(string $message)
    {
        parent::__construct(HttpCode::InvalidVerifyDepth, $message);
    }

    public static function belowOne(): self
    {
        return new self('The certificate verify depth must be at least 1.');
    }
}
