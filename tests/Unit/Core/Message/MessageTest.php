<?php

declare(strict_types=1);

namespace KaririCode\Http\Tests\Unit\Core\Message;

use KaririCode\Http\Core\Message\HttpGrammar;
use KaririCode\Http\Core\Message\Request;
use KaririCode\Http\Core\Message\Response;
use KaririCode\Http\Core\Message\ServerRequest;
use KaririCode\Http\Core\Message\Stream;
use KaririCode\Http\Core\Message\Uri;
use KaririCode\Http\Enum\StatusCode;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

#[CoversClass(Request::class)]
#[CoversClass(Response::class)]
#[CoversClass(Stream::class)]
#[CoversClass(Uri::class)]
#[CoversClass(HttpGrammar::class)]
#[CoversClass(StatusCode::class)]
final class MessageTest extends TestCase
{
    // ── Stream ───────────────────────────────────────────────────────────

    #[Test]
    public function streamFromString(): void
    {
        $stream = Stream::fromString('Hello World');

        self::assertSame('Hello World', (string) $stream);
        self::assertSame(11, $stream->getSize());
        self::assertTrue($stream->isReadable());
        self::assertTrue($stream->isWritable());
        self::assertTrue($stream->isSeekable());
    }

    #[Test]
    public function streamEmpty(): void
    {
        $stream = Stream::empty();

        self::assertSame('', (string) $stream);
    }

    #[Test]
    public function streamReadWrite(): void
    {
        $stream = Stream::empty();
        $stream->write('foo');
        $stream->write('bar');
        $stream->rewind();

        self::assertSame('foobar', $stream->getContents());
    }

    #[Test]
    public function streamDetachInvalidatesOperations(): void
    {
        $stream = Stream::fromString('data');
        $resource = $stream->detach();

        self::assertIsResource($resource);
        self::assertSame('', (string) $stream);

        $this->expectException(\RuntimeException::class);
        $stream->read(1);
    }

    #[Test]
    public function streamTellAndSeek(): void
    {
        $stream = Stream::fromString('abcdef');
        self::assertSame(0, $stream->tell());

        $stream->seek(3);
        self::assertSame(3, $stream->tell());
        self::assertSame('def', $stream->getContents());
    }

    // ── Uri ──────────────────────────────────────────────────────────────

    #[Test]
    public function uriParsing(): void
    {
        $uri = new Uri('https://user:pw@example.com:8080/path?query=1#frag');

        self::assertSame('https', $uri->getScheme());
        self::assertSame('user:pw', $uri->getUserInfo());
        self::assertSame('example.com', $uri->getHost());
        self::assertSame(8080, $uri->getPort());
        self::assertSame('/path', $uri->getPath());
        self::assertSame('query=1', $uri->getQuery());
        self::assertSame('frag', $uri->getFragment());
        self::assertSame('user:pw@example.com:8080', $uri->getAuthority());
    }

    #[Test]
    public function uriDefaultPortOmitted(): void
    {
        $uri = new Uri('https://example.com:443/path');

        self::assertNull($uri->getPort());
        self::assertSame('example.com', $uri->getAuthority());
    }

    #[Test]
    public function uriImmutability(): void
    {
        $original = new Uri('https://example.com/path');
        $modified = $original->withHost('other.com');

        self::assertSame('example.com', $original->getHost());
        self::assertSame('other.com', $modified->getHost());
        self::assertNotSame($original, $modified);
    }

    #[Test]
    public function uriToString(): void
    {
        $uri = new Uri('https://example.com:8080/path?q=1#f');

        self::assertSame('https://example.com:8080/path?q=1#f', (string) $uri);
    }

    #[Test]
    public function uriEmptyConstructor(): void
    {
        $uri = new Uri();

        self::assertSame('', (string) $uri);
        self::assertSame('', $uri->getScheme());
        self::assertSame('', $uri->getHost());
    }

    #[Test]
    public function uriWithMethods(): void
    {
        $uri = (new Uri('http://example.com'))
            ->withScheme('https')
            ->withUserInfo('admin', 'pw')
            ->withHost('other.com')
            ->withPort(9090)
            ->withPath('/api/v2')
            ->withQuery('page=1')
            ->withFragment('top');

        self::assertSame('https://admin:pw@other.com:9090/api/v2?page=1#top', (string) $uri);
    }

    // ── Request ──────────────────────────────────────────────────────────

    #[Test]
    public function requestDefaults(): void
    {
        $request = new Request();

        self::assertSame('GET', $request->getMethod());
        self::assertSame('/', $request->getRequestTarget());
        self::assertSame('1.1', $request->getProtocolVersion());
    }

    #[Test]
    public function requestWithMethodAndUri(): void
    {
        $request = new Request('POST', 'https://api.example.com/users?page=1');

        self::assertSame('POST', $request->getMethod());
        self::assertSame('/users?page=1', $request->getRequestTarget());
        self::assertSame('api.example.com', $request->getUri()->getHost());
        self::assertTrue($request->hasHeader('Host'));
        self::assertSame('api.example.com', $request->getHeaderLine('Host'));
    }

    #[Test]
    public function requestImmutability(): void
    {
        $original = new Request('GET', '/users');
        $modified = $original->withMethod('POST');

        self::assertSame('GET', $original->getMethod());
        self::assertSame('POST', $modified->getMethod());
    }

    #[Test]
    public function requestHeaders(): void
    {
        $request = (new Request('GET', '/'))
            ->withHeader('Content-Type', 'application/json')
            ->withHeader('Accept', 'text/html')
            ->withAddedHeader('Accept', 'application/json');

        self::assertSame('application/json', $request->getHeaderLine('Content-Type'));
        self::assertSame('text/html, application/json', $request->getHeaderLine('Accept'));
        self::assertTrue($request->hasHeader('content-type')); // case-insensitive
    }

    #[Test]
    public function requestBody(): void
    {
        $body = Stream::fromString('{"name":"test"}');
        $request = (new Request('POST', '/'))->withBody($body);

        self::assertSame('{"name":"test"}', (string) $request->getBody());
    }

    // ── Response ─────────────────────────────────────────────────────────

    #[Test]
    public function responseDefaults(): void
    {
        $response = new Response();

        self::assertSame(200, $response->getStatusCode());
        self::assertSame('OK', $response->getReasonPhrase());
    }

    #[Test]
    public function responseWithStatus(): void
    {
        $response = new Response(404);

        self::assertSame(404, $response->getStatusCode());
        self::assertSame('Not Found', $response->getReasonPhrase());
    }

    #[Test]
    public function responseCustomReasonPhrase(): void
    {
        $response = new Response(200, 'All Good');

        self::assertSame('All Good', $response->getReasonPhrase());
    }

    #[Test]
    public function responseImmutability(): void
    {
        $original = new Response(200);
        $modified = $original->withStatus(301);

        self::assertSame(200, $original->getStatusCode());
        self::assertSame(301, $modified->getStatusCode());
        self::assertSame('Moved Permanently', $modified->getReasonPhrase());
    }

    #[Test]
    public function responseAutoReasonFromEnum(): void
    {
        $response = new Response(418);

        self::assertSame("I'm a teapot", $response->getReasonPhrase());
    }

    // ── ServerRequest ────────────────────────────────────────────────────

    #[Test]
    public function serverRequestDefaults(): void
    {
        $request = new ServerRequest('GET', '/users');

        self::assertSame('GET', $request->getMethod());
        self::assertSame([], $request->getQueryParams());
        self::assertSame([], $request->getCookieParams());
        self::assertSame([], $request->getUploadedFiles());
        self::assertNull($request->getParsedBody());
        self::assertSame([], $request->getAttributes());
    }

    #[Test]
    public function serverRequestAttributes(): void
    {
        $request = (new ServerRequest('GET', '/users/42'))
            ->withAttribute('id', '42')
            ->withAttribute('_route', 'user.show');

        self::assertSame('42', $request->getAttribute('id'));
        self::assertSame('user.show', $request->getAttribute('_route'));
        self::assertNull($request->getAttribute('missing'));
        self::assertSame('default', $request->getAttribute('missing', 'default'));
    }

    #[Test]
    public function serverRequestWithoutAttribute(): void
    {
        $request = (new ServerRequest('GET', '/'))
            ->withAttribute('foo', 'bar')
            ->withAttribute('baz', 'qux');

        $modified = $request->withoutAttribute('foo');

        self::assertNull($modified->getAttribute('foo'));
        self::assertSame('qux', $modified->getAttribute('baz'));
        self::assertSame('bar', $request->getAttribute('foo')); // original unchanged
    }

    #[Test]
    public function serverRequestQueryAndCookieParams(): void
    {
        $request = (new ServerRequest('GET', '/search'))
            ->withQueryParams(['q' => 'php', 'page' => '1'])
            ->withCookieParams(['session' => 'abc123']);

        self::assertSame(['q' => 'php', 'page' => '1'], $request->getQueryParams());
        self::assertSame(['session' => 'abc123'], $request->getCookieParams());
    }

    #[Test]
    public function serverRequestParsedBody(): void
    {
        $request = (new ServerRequest('POST', '/users'))
            ->withParsedBody(['name' => 'Walmir', 'email' => 'w@k.org']);

        self::assertSame(['name' => 'Walmir', 'email' => 'w@k.org'], $request->getParsedBody());
    }

    // ── StatusCode Enum ──────────────────────────────────────────────────

    #[Test]
    public function statusCodePureEnum(): void
    {
        self::assertSame(200, StatusCode::Ok->code());
        self::assertSame('OK', StatusCode::Ok->reasonPhrase());
        self::assertTrue(StatusCode::Ok->isSuccess());
        self::assertFalse(StatusCode::Ok->isClientError());
    }

    #[Test]
    public function statusCodeCategories(): void
    {
        self::assertTrue(StatusCode::Continue->isInformational());
        self::assertTrue(StatusCode::Created->isSuccess());
        self::assertTrue(StatusCode::MovedPermanently->isRedirection());
        self::assertTrue(StatusCode::NotFound->isClientError());
        self::assertTrue(StatusCode::InternalServerError->isServerError());
    }

    #[Test]
    public function statusCodeTryFromCode(): void
    {
        self::assertSame(StatusCode::NotFound, StatusCode::tryFromCode(404));
        self::assertNull(StatusCode::tryFromCode(999));
    }
}
