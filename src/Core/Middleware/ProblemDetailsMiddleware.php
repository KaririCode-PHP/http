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
 * Preconditions: placed outermost, so it also answers what other
 * middleware throws. The report closure receives each fault of the
 * server (a category that is not a client fault) before the answer is
 * built, so the application logs it with its trace; a fault the caller can
 * act on is an expected outcome and is not reported. The correlate closure
 * returns the ID the response quotes, usually the W3C trace ID.
 *
 * Thread-safety: immutable; it keeps no per-request state.
 *
 * Side effects: the report closure's, for a fault of the server.
 *
 * Example:
 *
 *     $app->pipe(new ProblemDetailsMiddleware(
 *         problems: new ProblemDetails(challenge: 'Bearer realm="api"'),
 *         report: static fn(\Throwable $error) => $logger->error('Request failed', ['exception' => $error]),
 *         correlate: static fn(ServerRequestInterface $request): ?string => $request->getAttribute('traceId'),
 *     ));
 *
 * References: RFC 9457; KaririCode Specification ADR-001; Specification 4.8.1
 * §23.6 (generic message and correlation ID); OWASP ASVS 5.0 V16.5.1;
 * CWE-209; PSR-3 §1.3 (the exception key); ADR-008.
 *
 * @see https://www.rfc-editor.org/rfc/rfc9457
 *
 * @api
 */
final readonly class ProblemDetailsMiddleware implements MiddlewareInterface
{
    /**
     * @param (Closure(Throwable, Failure): void)|null $report receives each fault of the server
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
