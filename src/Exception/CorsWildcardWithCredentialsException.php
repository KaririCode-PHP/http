<?php

declare(strict_types=1);

namespace KaririCode\Http\Exception;

/**
 * A CORS configuration that allows credentials for the origin "*", which
 * would let any site read credentialed responses.
 *
 * One final class per failure (KaririCode Specification 4.8.1 §8.4,
 * ADR-009): a kariricode/contract Configuration failure, code HTTP_1760
 * (HttpCode::CorsWildcardWithCredentials). Its private constructor fixes
 * the code; each named constructor states one rule. It extends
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
 * use KaririCode\Http\Exception\CorsWildcardWithCredentialsException;
 *
 * try {
 *     new CorsConfiguration(allowedOrigins: ['*'], allowCredentials: true);
 * } catch (CorsWildcardWithCredentialsException $e) {
 *     $refused = $e;
 * }
 *
 * assert(isset($refused));
 * assert($refused->getCode() === 1760);
 * ```
 *
 * References: PSR-7; KaririCode Specification 4.8.1 §8.4, E-047, E-073 …
 * E-076; ADR-003, ADR-009.
 *
 * @see https://fetch.spec.whatwg.org/#cors-protocol-and-credentials
 * @see https://github.com/KaririCode-PHP/exception/blob/main/CODE-BLOCKS.md
 *
 * @api
 */
final class CorsWildcardWithCredentialsException extends InvalidConfigurationException
{
    private function __construct(string $message)
    {
        parent::__construct(HttpCode::CorsWildcardWithCredentials, $message);
    }

    public static function withCredentials(): self
    {
        return new self('CORS with credentials needs explicit origins; "*" would let any site read credentialed responses.');
    }
}
