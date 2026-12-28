<?php

declare(strict_types=1);

namespace KaririCode\Http\Tests\Unit\Integration;

use KaririCode\Http\Core\Handler\MiddlewareStep;
use KaririCode\Http\Core\Message\Response;
use KaririCode\Http\Core\Message\ServerRequest;
use KaririCode\Http\Core\Message\Stream;
use KaririCode\Http\Exception\HttpCode;
use KaririCode\Http\Exception\InvalidConfigurationException;
use KaririCode\Http\Exception\InvalidHeaderValueException;
use KaririCode\Http\Integration\CallableHandler;
use KaririCode\Http\Integration\RouterRequestHandler;
use KaririCode\Router\Contract\Router;
use KaririCode\Router\Core\MatchResult;
use KaririCode\Router\Core\RouteEntry;
use KaririCode\Router\Core\RouteRegistry;
use KaririCode\Router\Enum\TrailingSlashPolicy;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\MiddlewareInterface;
use Psr\Http\Server\RequestHandlerInterface;

#[CoversClass(RouterRequestHandler::class)]
#[CoversClass(CallableHandler::class)]
#[CoversClass(MiddlewareStep::class)]
final class RouterRequestHandlerTest extends TestCase
{
    /** @var list<ServerRequestInterface> */
    private array $seen = [];

    // ── Matching ─────────────────────────────────────────────────────────

    #[Test]
    public function aMatchedRouteRunsItsHandler(): void
    {
        $routes = (new RouteRegistry())->get('/hello', 'hello');

        $response = $this->handler($routes)->handle(new ServerRequest('GET', '/hello'));

        self::assertSame(200, $response->getStatusCode());
        self::assertSame('hello', (string) $response->getBody());
    }

    #[Test]
    public function routeParametersAndTheRouteNameBecomeAttributes(): void
    {
        $routes = (new RouteRegistry())->get('/users/{id}/posts/{slug}', 'record', name: 'user.post');

        $this->handler($routes)->handle(new ServerRequest('GET', '/users/42/posts/hello-world'));

        $request = $this->seen[0];
        self::assertSame('42', $request->getAttribute('id'));
        self::assertSame('hello-world', $request->getAttribute('slug'));
        self::assertSame('user.post', $request->getAttribute('_route'));
    }

    #[Test]
    public function theMethodIsMatchedInUpperCaseAndAnEmptyPathAsTheRoot(): void
    {
        $routes = (new RouteRegistry())->get('/', 'record');

        $response = $this->handler($routes)->handle(new ServerRequest('get', 'https://example.com'));

        self::assertSame(200, $response->getStatusCode());
        self::assertNull($this->seen[0]->getAttribute('_route'), 'an unnamed route');
    }

    #[Test]
    public function anUnknownPathIsA404InProblemDetails(): void
    {
        $response = $this->handler(new RouteRegistry())->handle(new ServerRequest('GET', '/missing'));
        $problem = json_decode((string) $response->getBody(), true);

        self::assertSame(404, $response->getStatusCode());
        self::assertSame('application/problem+json', $response->getHeaderLine('Content-Type'));
        self::assertIsArray($problem);
        self::assertSame(['type' => 'about:blank', 'title' => 'Not Found', 'status' => 404], array_slice($problem, 0, 3));
        self::assertSame('RO_5010', $problem['code']);
        self::assertStringNotContainsString('/missing', (string) $response->getBody(), 'the detail never repeats the path the client sent');
    }

    #[Test]
    public function aKnownPathWithAnotherMethodIsA405WithAllowInProblemDetails(): void
    {
        $routes = (new RouteRegistry())->get('/users', 'record')->post('/users', 'record');

        $response = $this->handler($routes)->handle(new ServerRequest('DELETE', '/users'));
        $problem = json_decode((string) $response->getBody(), true);

        self::assertSame(405, $response->getStatusCode());
        self::assertSame('GET, HEAD, POST, OPTIONS', $response->getHeaderLine('Allow'), 'the handler answers OPTIONS itself');
        self::assertSame('application/problem+json', $response->getHeaderLine('Content-Type'));
        self::assertIsArray($problem);
        self::assertSame(['type' => 'about:blank', 'title' => 'Method Not Allowed', 'status' => 405], array_slice($problem, 0, 3));
        self::assertSame('RO_5011', $problem['code']);
        self::assertSame([], $this->seen);
    }

    #[Test]
    #[Group('fail-closed')]
    public function traceIsRefusedAndNeverRepeatsTheRequest(): void
    {
        $routes = (new RouteRegistry())->get('/users', 'record')->post('/users', 'record');
        $request = new ServerRequest('TRACE', '/users', ['Cookie' => 'session=7f3a'], Stream::fromString('sent by the client'));

        $response = $this->handler($routes)->handle($request);
        $answer = json_encode($response->getHeaders(), JSON_THROW_ON_ERROR) . $response->getBody();

        self::assertSame([405, 'GET, HEAD, POST, OPTIONS'], [$response->getStatusCode(), $response->getHeaderLine('Allow')]);
        self::assertStringNotContainsString('7f3a', $answer);
        self::assertStringNotContainsString('sent by the client', $answer);
        self::assertSame([], $this->seen, 'no handler runs');
    }

    // ── OPTIONS and HEAD ─────────────────────────────────────────────────

    #[Test]
    public function anOptionsRequestForAPathWithoutAnOptionsRouteIs204WithAllow(): void
    {
        $routes = (new RouteRegistry())->get('/users', 'record')->post('/users', 'record');

        $response = $this->handler($routes)->handle(new ServerRequest('OPTIONS', '/users'));

        self::assertSame(204, $response->getStatusCode());
        self::assertSame('GET, HEAD, POST, OPTIONS', $response->getHeaderLine('Allow'));
        self::assertFalse($response->hasHeader('Accept-Patch'), 'no patch formats were given');
        self::assertSame('', (string) $response->getBody());
        self::assertSame(204, $this->handler($routes)->handle(new ServerRequest('options', '/users'))->getStatusCode(), 'matched in upper case like the other methods');
        self::assertSame([], $this->seen, 'no handler runs');
    }

    #[Test]
    public function anOptionsRouteOfTheApplicationAnswersInstead(): void
    {
        $routes = (new RouteRegistry())->get('/users', 'record')->route(['OPTIONS'], '/users', 'options here');

        $response = $this->handler($routes)->handle(new ServerRequest('OPTIONS', '/users'));

        self::assertSame([200, 'options here'], [$response->getStatusCode(), (string) $response->getBody()]);
        self::assertSame('GET, HEAD, OPTIONS', $this->handler($routes)->handle(new ServerRequest('PUT', '/users'))->getHeaderLine('Allow'), 'OPTIONS is listed once');
    }

    #[Test]
    public function acceptPatchIsSentForAPathThatTakesPatch(): void
    {
        $routes = (new RouteRegistry())->get('/users/{id}', 'record')->patch('/users/{id}', 'record')->get('/reports', 'record');
        $handler = new RouterRequestHandler($routes, $this->resolve(...), acceptPatch: ['application/merge-patch+json', 'application/json-patch+json']);

        $patchable = $handler->handle(new ServerRequest('OPTIONS', '/users/7'));
        $readOnly = $handler->handle(new ServerRequest('OPTIONS', '/reports'));

        self::assertSame('GET, HEAD, PATCH, OPTIONS', $patchable->getHeaderLine('Allow'));
        self::assertSame('application/merge-patch+json, application/json-patch+json', $patchable->getHeaderLine('Accept-Patch'));
        self::assertFalse($readOnly->hasHeader('Accept-Patch'), 'a path without PATCH');
    }

    #[Test]
    public function anAcceptPatchEntryOutOfTheFieldGrammarIsRefused(): void
    {
        foreach (["application/json\r\nX-Injected: 1", 'a, b', ' '] as $entry) {
            try {
                new RouterRequestHandler(new RouteRegistry(), $this->resolve(...), acceptPatch: [$entry]);
                self::fail('accepted ' . json_encode($entry));
            } catch (InvalidHeaderValueException $e) {
                self::assertSame(HttpCode::InvalidHeaderValue, $e->errorCode);
            }
        }
    }

    #[Test]
    public function aResponseToHeadLeavesWithoutContentAndWithTheLengthOfGet(): void
    {
        $routes = (new RouteRegistry())->get('/hello', 'hello')->get('/sized', 'sized')->get('/empty', 'empty');
        $handler = new RouterRequestHandler($routes, static fn(mixed $target): \Closure => match ($target) {
            'sized' => static fn(): ResponseInterface => new Response(200, headers: ['Content-Length' => '99'], body: Stream::fromString('hello')),
            'empty' => static fn(): ResponseInterface => new Response(204),
            default => static fn(): string => 'hello',
        });

        $head = $handler->handle(new ServerRequest('HEAD', '/hello'));
        $get = $handler->handle(new ServerRequest('GET', '/hello'));

        self::assertSame(['', '5'], [(string) $head->getBody(), $head->getHeaderLine('Content-Length')]);
        self::assertSame($get->getHeaderLine('Content-Type'), $head->getHeaderLine('Content-Type'), 'the headers of GET');
        self::assertSame(['hello', ''], [(string) $get->getBody(), $get->getHeaderLine('Content-Length')], 'GET is left alone');
        self::assertSame('99', $handler->handle(new ServerRequest('head', '/sized'))->getHeaderLine('Content-Length'), 'a length the handler set stays');
        self::assertFalse($handler->handle(new ServerRequest('HEAD', '/empty'))->hasHeader('Content-Length'), 'nothing to count, no length');
    }

    #[Test]
    public function routesBoundToAHostAndSchemeMatchTheRequestUri(): void
    {
        $routes = (new RouteRegistry())->route(['GET'], '/dashboard', 'record', host: '{tenant}.app.com', scheme: 'https');
        $handler = $this->handler($routes);

        self::assertSame(200, $handler->handle(new ServerRequest('GET', 'https://Acme.App.com:8443/dashboard'))->getStatusCode());
        self::assertSame('acme', $this->seen[0]->getAttribute('tenant'));
        self::assertSame(404, $handler->handle(new ServerRequest('GET', 'http://acme.app.com/dashboard'))->getStatusCode(), 'another scheme');
        self::assertSame(404, $handler->handle(new ServerRequest('GET', 'https://other.example/dashboard'))->getStatusCode(), 'another host');
        self::assertSame(404, $handler->handle(new ServerRequest('GET', '/dashboard'))->getStatusCode(), 'no host at all');
        self::assertCount(1, $this->seen);
    }

    #[Test]
    public function aRedirectResultAnswers301Or308WithTheQueryAndRunsNoHandler(): void
    {
        $routes = (new RouteRegistry(trailingSlash: TrailingSlashPolicy::Redirect))->get('/users', 'record')->post('/orders/', 'record');
        $handler = $this->handler($routes)->pipe(self::tagging('global'));

        $get = $handler->handle(new ServerRequest('GET', '/users/?page=2&sort=name'));
        $head = $handler->handle(new ServerRequest('head', '/users/'));
        $post = $handler->handle(new ServerRequest('POST', '/orders'));

        self::assertSame([301, '/users?page=2&sort=name'], [$get->getStatusCode(), $get->getHeaderLine('Location')]);
        self::assertSame([301, '/users'], [$head->getStatusCode(), $head->getHeaderLine('Location')]);
        self::assertSame([308, '/orders/'], [$post->getStatusCode(), $post->getHeaderLine('Location')]);
        self::assertSame('', (string) $get->getBody());
        self::assertFalse($get->hasHeader('X-Trail'), 'middleware does not run for a redirect');
        self::assertSame([], $this->seen);
    }

    #[Test]
    #[Group('fail-closed')]
    public function aRedirectNeverNamesAnotherHost(): void
    {
        $routes = (new RouteRegistry(trailingSlash: TrailingSlashPolicy::Redirect))->get('/{slug}', 'record');
        $handler = $this->handler($routes);

        foreach (['//evil.example/', '///evil.example//'] as $path) {
            $location = $handler->handle(new ServerRequest('GET', 'https://example.com' . $path))->getHeaderLine('Location');

            self::assertContains($location, ['', '/evil.example'], $path . ': no redirect (router after 6.0.2) or a path with one leading "/" (up to 6.0.2)');
        }

        self::assertSame('/%5Cevil.example', $handler->handle(new ServerRequest('GET', 'https://example.com/\\evil.example/'))->getHeaderLine('Location'));
    }

    #[Test]
    public function aFallbackRouteRunsWithItsMiddlewareAndAnswers404(): void
    {
        $routes = (new RouteRegistry())->get('/users', 'record')->fallback('record', ['route-a']);
        $handler = $this->handler($routes, ['route-a' => self::tagging('route-a')]);

        $response = $handler->handle(new ServerRequest('GET', '/missing'));

        self::assertSame([404, 'Not Found'], [$response->getStatusCode(), $response->getReasonPhrase()]);
        self::assertSame(['route-a'], $response->getHeader('X-Trail'));
        self::assertCount(1, $this->seen);
        self::assertSame(200, $handler->handle(new ServerRequest('GET', '/users'))->getStatusCode(), 'a match is not a fallback');
    }

    // ── Middleware ───────────────────────────────────────────────────────

    #[Test]
    public function globalMiddlewareRunsOutsideRouteMiddlewareInOrder(): void
    {
        $routes = (new RouteRegistry())->get('/test', 'record', middleware: ['route-a', 'route-b']);
        $handler = $this->handler($routes, ['route-a' => self::tagging('route-a'), 'route-b' => self::tagging('route-b')]);

        $response = $handler->pipe(self::tagging('global-1'))->pipe(self::tagging('global-2'))->handle(new ServerRequest('GET', '/test'));

        self::assertSame(['route-b', 'route-a', 'global-2', 'global-1'], $response->getHeader('X-Trail'), 'the first piped wraps the rest');
    }

    #[Test]
    public function globalMiddlewareDoesNotRunForUnmatchedRequests(): void
    {
        $handler = $this->handler(new RouteRegistry())->pipe(self::tagging('global'));

        $response = $handler->handle(new ServerRequest('GET', '/missing'));

        self::assertSame(404, $response->getStatusCode());
        self::assertFalse($response->hasHeader('X-Trail'));
    }

    #[Test]
    public function theMiddlewareOfTheMatchResultIsWhatRuns(): void
    {
        $route = new RouteEntry(['GET'], '/x', 'record');
        $router = $this->createStub(Router::class);
        $router->method('match')->willReturn(new MatchResult($route, [], ['named']));
        $handler = new RouterRequestHandler($router, fn(mixed $target): mixed => $target === 'named' ? self::tagging('named') : $this->resolve($target));

        $response = $handler->handle(new ServerRequest('GET', '/x'));

        self::assertSame(['named'], $response->getHeader('X-Trail'));
    }

    #[Test]
    #[Group('fail-closed')]
    public function middlewareThatDoesNotResolveFailsInsteadOfBeingSkipped(): void
    {
        $routes = (new RouteRegistry())->get('/admin', 'record', middleware: ['auth']);
        $handler = new RouterRequestHandler($routes, fn(mixed $target): mixed => $target === 'auth' ? 'not middleware' : $this->resolve($target));

        try {
            $handler->handle(new ServerRequest('GET', '/admin'));
            self::fail('an unresolvable middleware was skipped');
        } catch (InvalidConfigurationException $e) {
            self::assertSame(HttpCode::UnresolvableMiddleware, $e->errorCode);
            self::assertStringContainsString('"auth"', $e->getMessage());
        }

        self::assertSame([], $this->seen, 'the handler never ran');
    }

    // ── Helpers ──────────────────────────────────────────────────────────

    /**
     * @param array<string, MiddlewareInterface> $middleware middleware by name
     */
    private function handler(Router $routes, array $middleware = []): RouterRequestHandler
    {
        return new RouterRequestHandler($routes, fn(mixed $target): mixed => is_string($target) && isset($middleware[$target]) ? $middleware[$target] : $this->resolve($target));
    }

    /** Route handlers by name: "record" keeps the request, anything else answers its own name. */
    private function resolve(mixed $target): \Closure
    {
        if ($target === 'record') {
            return function (ServerRequestInterface $request): ResponseInterface {
                $this->seen[] = $request;

                return new Response(200);
            };
        }

        return static fn(): string => is_string($target) ? $target : '';
    }

    /** Adds its tag to X-Trail on the way out. */
    private static function tagging(string $tag): MiddlewareInterface
    {
        return new readonly class ($tag) implements MiddlewareInterface {
            public function __construct(private string $tag) {}

            public function process(ServerRequestInterface $request, RequestHandlerInterface $handler): ResponseInterface
            {
                return $handler->handle($request)->withAddedHeader('X-Trail', $this->tag);
            }
        };
    }
}
