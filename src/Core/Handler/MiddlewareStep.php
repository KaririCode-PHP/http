<?php

declare(strict_types=1);

namespace KaririCode\Http\Core\Handler;

use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\MiddlewareInterface;
use Psr\Http\Server\RequestHandlerInterface;

/**
 * One position in a middleware queue, as the handler a middleware passes
 * the request to. handle() runs the middleware at $position with the next
 * step as its handler, or the fallback once the queue is done. Steps are
 * immutable, so a middleware may call its handler more than once (a retry)
 * and each call starts from the same place.
 *
 * ARFA 1.3: P1 (immutable step) and P2 (the chain is built per call).
 * Specification 4.8.1: final readonly; created by MiddlewareDispatcher.
 *
 * Preconditions: $position is between 0 and the queue length.
 *
 * Thread-safety: immutable; safe to share.
 *
 * Side effects: those of the middleware and the fallback.
 *
 * Example:
 *
 * ```php
 * use KaririCode\Http\Core\Handler\MiddlewareStep;
 * use KaririCode\Http\Core\Message\Response;
 * use KaririCode\Http\Core\Message\ServerRequest;
 * use KaririCode\Http\Core\Message\Stream;
 * use KaririCode\Http\Core\Middleware\TrailingSlashMiddleware;
 * use Psr\Http\Message\ResponseInterface;
 * use Psr\Http\Message\ServerRequestInterface;
 * use Psr\Http\Server\RequestHandlerInterface;
 *
 * $controller = new class implements RequestHandlerInterface {
 *     public function handle(ServerRequestInterface $request): ResponseInterface
 *     {
 *         return new Response(200, body: Stream::fromString($request->getUri()->getPath()));
 *     }
 * };
 * $step = new MiddlewareStep([new TrailingSlashMiddleware(redirect: false)], $controller);
 * $response = $step->handle(new ServerRequest('PUT', '/orders/42/'));
 *
 * assert((string) $response->getBody() === '/orders/42');
 * ```
 *
 * References: PSR-15 RequestHandlerInterface; ADR-002.
 *
 * @see https://www.php-fig.org/psr/psr-15/#21-psrhttpserverrequesthandlerinterface
 *
 * @api
 */
final readonly class MiddlewareStep implements RequestHandlerInterface
{
    /**
     * @param list<MiddlewareInterface> $queue
     */
    public function __construct(
        private array $queue,
        private RequestHandlerInterface $fallback,
        private int $position = 0,
    ) {}

    #[\Override]
    public function handle(ServerRequestInterface $request): ResponseInterface
    {
        $middleware = $this->queue[$this->position] ?? null;

        return $middleware === null
            ? $this->fallback->handle($request)
            : $middleware->process($request, new self(queue: $this->queue, fallback: $this->fallback, position: $this->position + 1));
    }
}
