<?php

declare(strict_types=1);

namespace KaririCode\Http\Tests\Unit\Core\Message;

use KaririCode\Http\Core\Message\Uri;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

#[CoversClass(Uri::class)]
final class UriTest extends TestCase
{
    // ── Parsing ──────────────────────────────────────────────────────────

    #[Test]
    public function parseFullUri(): void
    {
        $uri = new Uri('https://user:pw@example.com:8443/path?query=1#frag');

        self::assertSame('https', $uri->getScheme());
        self::assertSame('user:pw', $uri->getUserInfo());
        self::assertSame('example.com', $uri->getHost());
        self::assertSame(8443, $uri->getPort());
        self::assertSame('/path', $uri->getPath());
        self::assertSame('query=1', $uri->getQuery());
        self::assertSame('frag', $uri->getFragment());
    }

    #[Test]
    public function emptyUri(): void
    {
        $uri = new Uri('');

        self::assertSame('', $uri->getScheme());
        self::assertSame('', $uri->getHost());
        self::assertNull($uri->getPort());
        self::assertSame('', $uri->getPath());
        self::assertSame('', $uri->getQuery());
        self::assertSame('', $uri->getFragment());
    }

    #[Test]
    public function invalidUriThrows(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        new Uri('http:///invalid');
    }

    // ── RFC 3986 §6.2.2 — Normalization ──────────────────────────────────

    #[Test]
    public function schemeIsLowercased(): void
    {
        $uri = new Uri('HTTPS://example.com');
        self::assertSame('https', $uri->getScheme());
    }

    #[Test]
    public function hostIsLowercased(): void
    {
        $uri = new Uri('http://EXAMPLE.COM');
        self::assertSame('example.com', $uri->getHost());
    }

    #[Test]
    public function defaultPortIsOmitted(): void
    {
        $uri = new Uri('http://example.com:80');
        self::assertNull($uri->getPort());
        self::assertSame('example.com', $uri->getAuthority());
    }

    #[Test]
    public function nonDefaultPortIsPreserved(): void
    {
        $uri = new Uri('http://example.com:8080');
        self::assertSame(8080, $uri->getPort());
    }

    // ── Authority ────────────────────────────────────────────────────────

    #[Test]
    public function authorityWithUserInfo(): void
    {
        $uri = new Uri('http://user:pw@host.com');
        self::assertSame('user:pw@host.com', $uri->getAuthority());
    }

    #[Test]
    public function authorityWithPort(): void
    {
        $uri = new Uri('http://host.com:9090');
        self::assertSame('host.com:9090', $uri->getAuthority());
    }

    #[Test]
    public function emptyAuthority(): void
    {
        $uri = new Uri('/relative/path');
        self::assertSame('', $uri->getAuthority());
    }

    // ── Immutability (with* methods) ─────────────────────────────────────

    #[Test]
    public function withSchemeReturnsNewInstance(): void
    {
        $uri = new Uri('http://example.com');
        $new = $uri->withScheme('https');

        self::assertSame('http', $uri->getScheme());
        self::assertSame('https', $new->getScheme());
        self::assertNotSame($uri, $new);
    }

    #[Test]
    public function withHostReturnsNewInstance(): void
    {
        $uri = new Uri('http://old.com');
        $new = $uri->withHost('new.com');

        self::assertSame('old.com', $uri->getHost());
        self::assertSame('new.com', $new->getHost());
    }

    #[Test]
    public function withPortReturnsNewInstance(): void
    {
        $uri = new Uri('http://example.com');
        $new = $uri->withPort(8080);

        self::assertNull($uri->getPort());
        self::assertSame(8080, $new->getPort());
    }

    #[Test]
    public function withPortNull(): void
    {
        $uri = new Uri('http://example.com:9090');
        $new = $uri->withPort(null);

        self::assertNull($new->getPort());
    }

    #[Test]
    public function withPath(): void
    {
        $uri = new Uri('http://example.com/old');
        $new = $uri->withPath('/new');

        self::assertSame('/old', $uri->getPath());
        self::assertSame('/new', $new->getPath());
    }

    #[Test]
    public function withQuery(): void
    {
        $uri = new Uri('http://example.com?old=1');
        $new = $uri->withQuery('new=2');

        self::assertSame('old=1', $uri->getQuery());
        self::assertSame('new=2', $new->getQuery());
    }

    #[Test]
    public function withFragment(): void
    {
        $uri = new Uri('http://example.com#old');
        $new = $uri->withFragment('new');

        self::assertSame('old', $uri->getFragment());
        self::assertSame('new', $new->getFragment());
    }

    #[Test]
    public function withUserInfo(): void
    {
        $uri = new Uri('http://example.com');
        $new = $uri->withUserInfo('alice', 'secret');

        self::assertSame('', $uri->getUserInfo());
        self::assertSame('alice:secret', $new->getUserInfo());
    }

    // ── __toString ───────────────────────────────────────────────────────

    #[Test]
    public function toStringFullUri(): void
    {
        $uri = new Uri('https://user:pw@example.com:8443/path?q=1#f');
        self::assertSame('https://user:pw@example.com:8443/path?q=1#f', (string) $uri);
    }

    #[Test]
    public function toStringRelativePath(): void
    {
        $uri = new Uri('/path/to/resource');
        self::assertSame('/path/to/resource', (string) $uri);
    }

    #[Test]
    public function toStringQueryOnly(): void
    {
        $uri = new Uri('http://example.com?key=val');
        self::assertSame('http://example.com?key=val', (string) $uri);
    }

    #[Test]
    public function roundTripPreservesUri(): void
    {
        $original = 'https://example.com:8080/api/v1?page=2&sort=name#results';
        $uri = new Uri($original);
        self::assertSame($original, (string) $uri);
    }

    // ── Edge Cases ───────────────────────────────────────────────────────

    #[Test]
    public function pathOnlyUri(): void
    {
        $uri = new Uri('/');
        self::assertSame('/', $uri->getPath());
        self::assertSame('/', (string) $uri);
    }

    #[Test]
    public function schemeRemoval(): void
    {
        $uri = new Uri('https://example.com');
        $new = $uri->withScheme('');
        self::assertSame('', $new->getScheme());
    }
}
