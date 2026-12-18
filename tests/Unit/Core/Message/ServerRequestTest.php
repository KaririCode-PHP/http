<?php

declare(strict_types=1);

namespace KaririCode\Http\Tests\Unit\Core\Message;

use KaririCode\Http\Core\Message\ServerRequest;
use KaririCode\Http\Core\Message\Uri;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

#[CoversClass(ServerRequest::class)]
final class ServerRequestTest extends TestCase
{
    /**
     * @param array<string, mixed> $serverParams
     */
    private function createRequest(
        string $method = 'GET',
        string $uri = '/',
        array $serverParams = [],
    ): ServerRequest {
        return new ServerRequest($method, new Uri($uri), serverParams: $serverParams);
    }

    // ── Constructor ──────────────────────────────────────────────────────

    #[Test]
    public function constructorDefaults(): void
    {
        $request = $this->createRequest();

        self::assertSame('GET', $request->getMethod());
        self::assertSame('/', $request->getUri()->getPath());
        self::assertSame([], $request->getServerParams());
        self::assertSame([], $request->getCookieParams());
        self::assertSame([], $request->getQueryParams());
        self::assertSame([], $request->getUploadedFiles());
        self::assertNull($request->getParsedBody());
        self::assertSame([], $request->getAttributes());
    }

    // ── Method ───────────────────────────────────────────────────────────

    #[Test]
    public function withMethodReturnsNewInstance(): void
    {
        $request = $this->createRequest('GET');
        $new = $request->withMethod('POST');

        self::assertSame('GET', $request->getMethod());
        self::assertSame('POST', $new->getMethod());
        self::assertNotSame($request, $new);
    }

    // ── URI ──────────────────────────────────────────────────────────────

    #[Test]
    public function withUriReturnsNewInstance(): void
    {
        $request = $this->createRequest('GET', '/old');
        $newUri = new Uri('http://example.com/new');
        $new = $request->withUri($newUri);

        self::assertSame('/old', $request->getUri()->getPath());
        self::assertSame('/new', $new->getUri()->getPath());
    }

    #[Test]
    public function withUriPreserveHost(): void
    {
        $request = $this->createRequest('GET', 'http://original.com/path');
        $newUri = new Uri('http://replacement.com/other');
        $new = $request->withUri($newUri, true);

        self::assertSame('original.com', $new->getHeaderLine('Host'));
    }

    // ── Cookie Params ────────────────────────────────────────────────────

    #[Test]
    public function withCookieParams(): void
    {
        $request = $this->createRequest();
        $new = $request->withCookieParams(['session' => 'abc123']);

        self::assertSame([], $request->getCookieParams());
        self::assertSame(['session' => 'abc123'], $new->getCookieParams());
    }

    // ── Query Params ─────────────────────────────────────────────────────

    #[Test]
    public function withQueryParams(): void
    {
        $request = $this->createRequest();
        $new = $request->withQueryParams(['page' => '2', 'sort' => 'name']);

        self::assertSame([], $request->getQueryParams());
        self::assertSame(['page' => '2', 'sort' => 'name'], $new->getQueryParams());
    }

    // ── Uploaded Files ───────────────────────────────────────────────────

    #[Test]
    public function withUploadedFiles(): void
    {
        $request = $this->createRequest();
        $files = ['avatar' => $this->createMock(\Psr\Http\Message\UploadedFileInterface::class)];
        $new = $request->withUploadedFiles($files);

        self::assertSame([], $request->getUploadedFiles());
        self::assertCount(1, $new->getUploadedFiles());
    }

    // ── Parsed Body ──────────────────────────────────────────────────────

    #[Test]
    public function withParsedBody(): void
    {
        $request = $this->createRequest();
        $body = ['name' => 'Alice', 'email' => 'alice@example.com'];
        $new = $request->withParsedBody($body);

        self::assertNull($request->getParsedBody());
        self::assertSame($body, $new->getParsedBody());
    }

    #[Test]
    public function withParsedBodyNull(): void
    {
        $request = $this->createRequest();
        $new = $request->withParsedBody(null);

        self::assertNull($new->getParsedBody());
    }

    // ── Attributes ───────────────────────────────────────────────────────

    #[Test]
    public function withAttribute(): void
    {
        $request = $this->createRequest();
        $new = $request->withAttribute('user_id', 42);

        self::assertSame(42, $new->getAttribute('user_id'));
        self::assertNull($request->getAttribute('user_id'));
    }

    #[Test]
    public function getAttributeDefault(): void
    {
        $request = $this->createRequest();

        self::assertSame('fallback', $request->getAttribute('missing', 'fallback'));
    }

    #[Test]
    public function withoutAttribute(): void
    {
        $request = $this->createRequest();
        $with = $request->withAttribute('role', 'admin');
        $without = $with->withoutAttribute('role');

        self::assertSame('admin', $with->getAttribute('role'));
        self::assertNull($without->getAttribute('role'));
    }

    #[Test]
    public function getAttributes(): void
    {
        $request = $this->createRequest()
            ->withAttribute('a', 1)
            ->withAttribute('b', 2);

        self::assertSame(['a' => 1, 'b' => 2], $request->getAttributes());
    }

    // ── Headers (inherited) ──────────────────────────────────────────────

    #[Test]
    public function withHeaderCaseInsensitive(): void
    {
        $request = $this->createRequest();
        $new = $request->withHeader('Content-Type', 'application/json');

        self::assertSame('application/json', $new->getHeaderLine('content-type'));
    }

    #[Test]
    public function withAddedHeader(): void
    {
        $request = $this->createRequest()
            ->withHeader('Accept', 'text/html')
            ->withAddedHeader('Accept', 'application/json');

        self::assertSame('text/html, application/json', $request->getHeaderLine('Accept'));
    }

    #[Test]
    public function withoutHeader(): void
    {
        $request = $this->createRequest()
            ->withHeader('X-Custom', 'value');
        $without = $request->withoutHeader('X-Custom');

        self::assertFalse($without->hasHeader('X-Custom'));
    }

    // ── Protocol Version ─────────────────────────────────────────────────

    #[Test]
    public function withProtocolVersion(): void
    {
        $request = $this->createRequest();
        $new = $request->withProtocolVersion('2.0');

        self::assertSame('1.1', $request->getProtocolVersion());
        self::assertSame('2.0', $new->getProtocolVersion());
    }

    // ── Request Target ───────────────────────────────────────────────────

    #[Test]
    public function getRequestTargetDefault(): void
    {
        $request = $this->createRequest('GET', '/api/users?page=1');
        self::assertSame('/api/users?page=1', $request->getRequestTarget());
    }

    #[Test]
    public function withRequestTarget(): void
    {
        $request = $this->createRequest();
        $new = $request->withRequestTarget('*');

        self::assertSame('*', $new->getRequestTarget());
    }

    // ── Server Params ────────────────────────────────────────────────────

    #[Test]
    public function serverParamsFromConstructor(): void
    {
        $params = ['SERVER_NAME' => 'example.com', 'SERVER_PORT' => '443'];
        $request = $this->createRequest(serverParams: $params);

        self::assertSame($params, $request->getServerParams());
    }
}
