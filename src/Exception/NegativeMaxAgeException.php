<?php

declare(strict_types=1);

namespace KaririCode\Http\Exception;

/**
 * A CORS max-age below zero.
 *
 * One final class per failure (KaririCode Specification 4.8.1 §8.4,
 * ADR-009): a kariricode/contract Configuration failure, code HTTP_1762
 * (HttpCode::NegativeMaxAge). Its private constructor fixes the code; each
 * named constructor states one rule. It extends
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
 * use KaririCode\Http\Core\Middleware\CorsConfiguration;
 * use KaririCode\Http\Exception\NegativeMaxAgeException;
 *
 * try {
 *     new CorsConfiguration(maxAge: -1);
 * } catch (NegativeMaxAgeException $e) {
 *     $refused = $e;
 * }
 *
 * assert(isset($refused));
 * assert($refused->getCode() === 1762);
 * ```
 *
 * References: PSR-7; KaririCode Specification 4.8.1 §8.4, E-047, E-073 …
 * E-076; ADR-003, ADR-009.
 *
 * @see https://github.com/KaririCode-PHP/exception/blob/main/CODE-BLOCKS.md
 *
 * @api
 */
final class NegativeMaxAgeException extends InvalidConfigurationException
{
    private function __construct(string $message)
    {
        parent::__construct(HttpCode::NegativeMaxAge, $message);
    }

    public static function belowZero(): self
    {
        return new self('The CORS max-age must be zero or more seconds.');
    }
}
