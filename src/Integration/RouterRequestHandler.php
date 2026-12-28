<?php

declare(strict_types=1);

namespace KaririCode\Http\Integration;

use Closure;
use KaririCode\Exception\Failure;
use KaririCode\Http\Core\Handler\MiddlewareStep;
use KaririCode\Http\Core\Message\HttpGrammar;
use KaririCode\Http\Core\Message\Response;
use KaririCode\Http\Core\Message\Stream;
use KaririCode\Http\Core\Problem\ProblemDetails;
use KaririCode\Http\Enum\StatusCode;
use KaririCode\Http\Exception\InvalidHeaderValueException;
use KaririCode\Http\Exception\UnresolvableMiddlewareException;
use KaririCode\Router\Contract\Router;
use KaririCode\Router\Exception\MethodNotAllowedException;
use KaririCode\Router\Exception\RouteNotFoundException;
use KaririCode\Router\ValueObject\MatchContext;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\MiddlewareInterface;
use Psr\Http\Server\RequestHandlerInterface;

/**
 * A PSR-15 request handler backed by kariricode/router: it matches the
 * method and path, with the URI's host and scheme as the router's
 * MatchContext, adds the route parameters and `_route` as request
 * attributes, and runs the global middleware, then the route's middleware,
 * in front of the route handler. When nothing matches it answers as the
 * rest of the pipeline does, with RFC 9457 problem details: 404, or 405
 * with Allow; an OPTIONS request for a path with no OPTIONS route is
 * answered 204 with Allow, and with Accept-Patch when the path takes PATCH
 * and the handler is given the patch formats the application reads. A
 * response to HEAD leaves the handler without content, its Content-Length
 * the size GET would send. The route's middleware names go through the
 * resolver; a name that does not resolve to a PSR-15 middleware throws
 * instead of being skipped, so a guard such as authentication cannot drop
 * out of a route. A redirect result (the router's trailing-slash policy)
 * answers 301 for GET and HEAD and 308 otherwise, with the query string
 * kept and no handler run; a fallback result runs the fallback route and
 * answers 404.
 *
 * ARFA 1.3: P2 (route → middleware → handler) and P4 (routing stays in the
 * router). Specification 4.8.1: final; pipe() is for bootstrap.
 *
 * Preconditions: $resolver turns a route handler or a middleware name into
 * a callable or a MiddlewareInterface (a container lookup, typically). The
 * URI's host and scheme are the ones the request arrived on: a proxy that
 * rewrites them must be trusted (TrustedProxyMiddleware) before routes are
 * bound to a host. Global middleware runs only for matched routes: CORS
 * preflights for paths without an OPTIONS route belong in a
 * MiddlewareDispatcher placed in front of this handler. Each Accept-Patch
 * entry is a media type the application reads as a patch document.
 *
 * Thread-safety: handle() keeps no state; pipe() changes the global queue.
 *
 * Side effects: those of the resolver, the middleware and the handler.
 *
 * Example:
 *
 * ```php
 * use KaririCode\Http\Core\Message\ServerRequest;
 * use KaririCode\Http\Integration\RouterRequestHandler;
 * use KaririCode\Router\Core\RouteRegistry;
 * use Psr\Http\Message\ServerRequestInterface;
 *
 * $routes = new RouteRegistry();
 * $routes->get('/orders/{id}', static fn (ServerRequestInterface $r): array => [
 *     'order' => $r->getAttribute('id'),
 * ]);
 * // with a container, the resolver is its lookup; closures pass through as they are
 * $handler = new RouterRequestHandler($routes, static fn (mixed $target): mixed => $target);
 *
 * $found = $handler->handle(new ServerRequest('GET', '/orders/42'));
 * $refused = $handler->handle(new ServerRequest('DELETE', '/orders/42'));
 *
 * assert((string) $found->getBody() === '{"order":"42"}');
 * assert($refused->getStatusCode() === 405);
 * assert($refused->getHeaderLine('Allow') === 'GET, HEAD, OPTIONS');
 * ```
 *
 * References: kariricode/router Router, MatchContext and MatchResult
 * (router ADR-005, ADR-006); PSR-15; RFC 9110 §8.6 (Content-Length),
 * §9.3.2 (HEAD), §9.3.7 (OPTIONS), §15.4.2 (301), §15.4.9 (308), §15.5.5
 * (404) and §15.5.6 (405, Allow); RFC 5789 §3.1 (Accept-Patch); RFC 9457;
 * ADR-002, ADR-011.
 *
 * @see https://www.rfc-editor.org/rfc/rfc9110#section-15.5.6
 *
 * @api
 */
final class RouterRequestHandler implements RequestHandlerInterface
{
    /** @var list<MiddlewareInterface> */
    private array $globalMiddleware = [];

    /**
     * @param Closure(mixed): mixed $resolver    route handler or middleware name => callable or MiddlewareInterface
     * @param list<string>          $acceptPatch the media types of the patch documents the application reads, for Accept-Patch
     * @param ProblemDetails        $problems    the encoder of the 404 and the 405
     *
     * @throws InvalidHeaderValueException 1701 for an Accept-Patch entry that is not field content
     */
    public function __construct(
        private readonly Router $router,
        private readonly Closure $resolver,
        private readonly array $acceptPatch = [],
        private readonly ProblemDetails $problems = new ProblemDetails(),
    ) {
        foreach ($acceptPatch as $type) {
            if (!HttpGrammar::isFieldValue($type) || str_contains($type, ',') || trim($type) === '') {
                throw InvalidHeaderValueException::notFieldContent('Accept-Patch');
            }
        }
    }

    public function pipe(MiddlewareInterface $middleware): self
    {
        $this->globalMiddleware[] = $middleware;

        return $this;
    }

    #[\Override]
    public function handle(ServerRequestInterface $request): ResponseInterface
    {
        $uri = $request->getUri();
        $path = $uri->getPath();
        $method = strtoupper($request->getMethod());

        try {
            $result = $this->router->match(method: $request->getMethod(), uri: $path === '' ? '/' : $path, context: new MatchContext($uri->getHost(), $uri->getScheme()));
        } catch (RouteNotFoundException $missing) {
            return $this->problems->encodeAs(status: StatusCode::NotFound, failure: Failure::of($missing));
        } catch (MethodNotAllowedException $refused) {
            return $method === 'OPTIONS'
                ? $this->options($refused->allowedMethods)
                : $this->problems->encodeAs(status: StatusCode::MethodNotAllowed, failure: Failure::of($refused))->withHeader('Allow', self::allow($refused->allowedMethods));
        }

        if ($result->redirectTo !== null) {
            return self::redirect($request, $result->redirectTo);
        }

        foreach ($result->parameters->all() as $name => $value) {
            $request = $request->withAttribute($name, $value);
        }

        $request = $request->withAttribute('_route', $result->routeName());
        $handler = new CallableHandler(($this->resolver)($result->handler()));
        $middleware = [...$this->globalMiddleware, ...$this->resolveAll($result->middleware)];
        $response = (new MiddlewareStep($middleware, $handler))->handle($request);
        $response = $result->isFallback ? $response->withStatus(404) : $response;

        return $method === 'HEAD' ? self::withoutContent($response) : $response;
    }

    /**
     * @param list<string> $names
     *
     * @return list<MiddlewareInterface>
     */
    private function resolveAll(array $names): array
    {
        $resolved = [];

        foreach ($names as $name) {
            $resolved[] = self::middleware(($this->resolver)($name), $name);
        }

        return $resolved;
    }

    private static function middleware(mixed $resolved, string $name): MiddlewareInterface
    {
        return $resolved instanceof MiddlewareInterface ? $resolved : throw UnresolvableMiddlewareException::notPsr15($name);
    }

    /** 301 for GET and HEAD, 308 for the rest, which keeps the method and the body; the query string is kept. */
    private static function redirect(ServerRequestInterface $request, string $path): ResponseInterface
    {
        $query = $request->getUri()->getQuery();
        $status = in_array(strtoupper($request->getMethod()), ['GET', 'HEAD'], true) ? 301 : 308;

        return new Response($status, headers: ['Location' => $query === '' ? $path : $path . '?' . $query]);
    }

    /**
     * 204 with what the path takes, OPTIONS included, and Accept-Patch when it takes PATCH (RFC 9110 §9.3.7, RFC 5789 §3.1).
     *
     * @param list<string> $allowed
     */
    private function options(array $allowed): ResponseInterface
    {
        $response = new Response(204, headers: ['Allow' => self::allow($allowed)]);

        return $this->acceptPatch !== [] && in_array('PATCH', $allowed, true) ? $response->withHeader('Accept-Patch', implode(', ', $this->acceptPatch)) : $response;
    }

    /**
     * The methods the path takes, OPTIONS last unless it is there already: this handler answers it.
     *
     * @param list<string> $allowed
     */
    private static function allow(array $allowed): string
    {
        return implode(', ', in_array('OPTIONS', $allowed, true) ? $allowed : [...$allowed, 'OPTIONS']);
    }

    /** RFC 9110 §9.3.2 and §8.6: the headers GET would carry, no content, and the length GET would send when it is known. */
    private static function withoutContent(ResponseInterface $response): ResponseInterface
    {
        $size = $response->getBody()->getSize();
        $empty = $response->withBody(Stream::fromString(''));

        return $size === null || $size === 0 || $response->hasHeader('Content-Length') ? $empty : $empty->withHeader('Content-Length', (string) $size);
    }
}
