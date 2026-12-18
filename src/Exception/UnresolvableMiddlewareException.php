<?php

declare(strict_types=1);

namespace KaririCode\Http\Exception;

/**
 * A route middleware whose name the container does not resolve to a PSR-15
 * middleware.
 *
 * One final class per failure (KaririCode Specification 4.8.1 §8.4,
 * ADR-009): a kariricode/contract Configuration failure, code HTTP_1766
 * (HttpCode::UnresolvableMiddleware). Its private constructor fixes the
 * code; each named constructor states one rule. It extends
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
 *     $routes->get('/admin', $action)->middleware('auth.jwt');   // nothing bound to auth.jwt: UnresolvableMiddlewareException HTTP_1766
 *
 * References: PSR-7; KaririCode Specification 4.8.1 §8.4, E-047, E-073 …
 * E-076; ADR-003, ADR-009.
 *
 * @see https://github.com/KaririCode-PHP/exception/blob/main/CODE-BLOCKS.md
 *
 * @api
 */
final class UnresolvableMiddlewareException extends InvalidConfigurationException
{
    /** The middleware name of the route. */
    public private(set) string $middleware = '';

    private function __construct(string $message)
    {
        parent::__construct(HttpCode::UnresolvableMiddleware, $message);
    }

    public static function notPsr15(string $middleware): self
    {
        $failure = new self('The route middleware ' . self::quote($middleware) . ' does not resolve to a PSR-15 middleware.');
        $failure->middleware = $middleware;

        return $failure;
    }
}
