<?php

declare(strict_types=1);

namespace KaririCode\Http\Core\Middleware;

use KaririCode\Http\Core\Message\Response;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\MiddlewareInterface;
use Psr\Http\Server\RequestHandlerInterface;

/**
 * Removes trailing slashes from the path, so "/users/" and "/users" reach
 * one route. A GET or HEAD is redirected (301) to the path without them,
 * keeping the query; other methods, whose body a redirect would drop,
 * continue with the path rewritten. The Location is a path, not a URI: it
 * names no host, so a forged Host header cannot reach it, and leading
 * slashes collapse to one, so "//evil.example/" cannot become the
 * protocol-relative "//evil.example". A rewritten path keeps its extra
 * leading slashes: "//admin/" continues as "//admin", never as "/admin",
 * which a middleware in front of this one did not see.
 *
 * ARFA 1.3: P2 (a stage in front of routing). Specification 4.8.1: final,
 * stateless.
 *
 * Preconditions: placed before the router in the middleware queue.
 *
 * Thread-safety: stateless; safe to share.
 *
 * Side effects: none; the request is copied.
 *
 * Example:
 *
 * ```php
 * use KaririCode\Http\Core\Message\Response;
 * use KaririCode\Http\Core\Message\ServerRequest;
 * use KaririCode\Http\Core\Middleware\TrailingSlashMiddleware;
 * use Psr\Http\Message\ResponseInterface;
 * use Psr\Http\Message\ServerRequestInterface;
 * use Psr\Http\Server\RequestHandlerInterface;
 *
 * $controller = new class implements RequestHandlerInterface {
 *     public function handle(ServerRequestInterface $request): ResponseInterface
 *     {
 *         return new Response(200);
 *     }
 * };
 * $request = new ServerRequest('GET', 'https://shop.example.com/orders/?page=2');
 * $response = (new TrailingSlashMiddleware())->process($request, $controller);
 *
 * assert($response->getStatusCode() === 301);
 * assert($response->getHeaderLine('Location') === '/orders?page=2');
 * ```
 *
 * References: RFC 9110 §15.4.2 (301) and §10.2.2 (Location may be a
 * relative reference); RFC 3986 §4.2 and §6.2.4; OWASP Unvalidated
 * Redirects and Forwards Cheat Sheet; ADR-002.
 *
 * @see https://www.rfc-editor.org/rfc/rfc9110#section-15.4.2
 *
 * @api
 */
final class TrailingSlashMiddleware implements MiddlewareInterface
{
    public function __construct(
        private readonly bool $redirect = true,
    ) {}

    #[\Override]
    public function process(ServerRequestInterface $request, RequestHandlerInterface $handler): ResponseInterface
    {
        $uri = $request->getUri();
        $path = $uri->getPath();

        if ($path === '/' || !str_ends_with($path, '/')) {
            return $handler->handle($request);
        }

        $trimmed = rtrim($path, '/');

        if ($this->redirect && in_array($request->getMethod(), ['GET', 'HEAD'], true)) {
            $location = '/' . ltrim($trimmed, '/');
            $query = $uri->getQuery();

            return new Response(301, headers: ['Location' => $query === '' ? $location : $location . '?' . $query]);
        }

        $rewritten = str_starts_with($trimmed, '/') ? $trimmed : '/' . $trimmed;

        return $handler->handle($request->withUri($uri->withPath($rewritten), true));
    }
}
