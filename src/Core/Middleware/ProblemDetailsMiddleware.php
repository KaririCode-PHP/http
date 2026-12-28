<?php

declare(strict_types=1);

namespace KaririCode\Http\Core\Middleware;

use Closure;
use KaririCode\Exception\Failure;
use KaririCode\Http\Core\Problem\ProblemDetails;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\MiddlewareInterface;
use Psr\Http\Server\RequestHandlerInterface;
use Throwable;

/**
 * The error boundary of an HTTP pipeline: any Throwable from the layers
 * inside becomes a kariricode/exception Failure, and ProblemDetails answers
 * it as RFC 9457. The same exception gets the same meaning here as on gRPC,
 * GraphQL or the console, because all of them classify through Failure
 * (KaririCode Specification ADR-001).
 *
 * ARFA 1.3: P4 (the protocol layer's try/catch of §4.3.2, which encodes
 * what the core could not handle). Specification 4.8.1: final, immutable.
 *
 * Preconditions: placed outside everything that can fail, so it also
 * answers what other middleware throws, with a middleware that adds
 * response headers outside it, so these answers carry them. The report closure receives each fault of the
 * server (a category that is not a client fault) before the answer is
 * built, so the application logs it with its trace; a fault the caller can
 * act on is an expected outcome and is not reported. Without that closure
 * nothing records a fault of the server: this class caught it, so PHP's own
 * error log does not see it either. The correlate closure returns the ID the
 * response quotes, usually the W3C trace ID.
 *
 * Thread-safety: immutable; it keeps no per-request state.
 *
 * Side effects: the report closure's, for a fault of the server.
 *
 * Example:
 *
 * ```php
 * use KaririCode\Http\Core\Message\ServerRequest;
 * use KaririCode\Http\Core\Middleware\ProblemDetailsMiddleware;
 * use Psr\Http\Message\ResponseInterface;
 * use Psr\Http\Message\ServerRequestInterface;
 * use Psr\Http\Server\RequestHandlerInterface;
 *
 * $failing = new class implements RequestHandlerInterface {
 *     public function handle(ServerRequestInterface $request): ResponseInterface
 *     {
 *         throw new RuntimeException('password of the database is hunter2');
 *     }
 * };
 * $reported = [];
 * $boundary = new ProblemDetailsMiddleware(report: function (Throwable $error) use (&$reported) {
 *     $reported[] = $error;
 * });
 * $response = $boundary->process(new ServerRequest('GET', '/orders'), $failing);
 *
 * assert($response->getStatusCode() === 500 && count($reported) === 1);
 * assert(!str_contains((string) $response->getBody(), 'hunter2'));
 * ```
 *
 * References: RFC 9457; KaririCode Specification ADR-001; Specification 4.8.1
 * §23.6 (generic message and correlation ID); OWASP ASVS 5.0 V16.3.4 and
 * V16.5.1; CWE-209; PSR-3 §1.3 (the exception key); ADR-008.
 *
 * @see https://www.rfc-editor.org/rfc/rfc9457
 *
 * @api
 */
final readonly class ProblemDetailsMiddleware implements MiddlewareInterface
{
    /**
     * @param (Closure(Throwable, Failure): void)|null $report receives each fault of the server; null records none
     * @param (Closure(ServerRequestInterface): ?string)|null $correlate the ID the response quotes
     */
    public function __construct(
        private ProblemDetails $problems = new ProblemDetails(),
        private ?Closure $report = null,
        private ?Closure $correlate = null,
    ) {}

    #[\Override]
    public function process(ServerRequestInterface $request, RequestHandlerInterface $handler): ResponseInterface
    {
        try {
            return $handler->handle($request);
        } catch (Throwable $error) {
            $failure = Failure::of($error);

            if (!$failure->category->isClientFault() && $this->report !== null) {
                ($this->report)($error, $failure);
            }

            return $this->problems->encode($failure, $this->correlate === null ? null : ($this->correlate)($request));
        }
    }
}
