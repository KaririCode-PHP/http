<?php

declare(strict_types=1);

namespace KaririCode\Http\Exception;

use KaririCode\Contract\Exception\Configuration;
use KaririCode\Exception\CarriesErrorCode;

/**
 * A setting of the package is refused: CORS, trusted proxies, the emitter
 * buffer, TLS, a route middleware. A Configuration failure: only a change
 * of the configuration fixes it. Like ConfigurationException of
 * kariricode/exception it extends \InvalidArgumentException, and it
 * carries its code through CarriesErrorCode so that its failures stay
 * within two levels of inheritance (§18; ADR-006, ADR-007, ADR-009).
 *
 * Since 6.0.0 the base of the final failures
 * CorsWildcardWithCredentialsException, InvalidBufferSizeException,
 * InvalidCorsOriginException, InvalidTrustedProxyException,
 * InvalidVerifyDepthException, NegativeMaxAgeException,
 * UnresolvableMiddlewareException: each code is its own class (ADR-009),
 * and a catch of this name keeps working.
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
 * use KaririCode\Http\Core\Middleware\TrustedProxyMiddleware;
 * use KaririCode\Http\Exception\HttpCode;
 * use KaririCode\Http\Exception\InvalidConfigurationException;
 *
 * try {
 *     new TrustedProxyMiddleware(['10.0.0.0/33']);
 * } catch (InvalidConfigurationException $e) {
 *     $refused = $e;   // only a change of the configuration fixes it
 * }
 *
 * assert(isset($refused));
 * assert($refused->errorCode === HttpCode::InvalidTrustedProxy);
 * ```
 *
 * References: PSR-7; KaririCode Specification 4.8.1 §8.4; ADR-003, ADR-009.
 *
 * @see https://github.com/KaririCode-PHP/exception/blob/main/CODE-BLOCKS.md
 *
 * @api
 */
abstract class InvalidConfigurationException extends \InvalidArgumentException implements Configuration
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
