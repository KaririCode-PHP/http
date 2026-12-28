<?php

declare(strict_types=1);

namespace KaririCode\Http\Tests\Unit\Core\Middleware;

use KaririCode\Http\Core\Message\ServerRequest;
use KaririCode\Http\Core\Middleware\TrustedProxyMiddleware;
use KaririCode\Http\Core\Security\ForwardedHops;
use KaririCode\Http\Core\Security\NetworkRange;
use KaririCode\Http\Exception\HttpCode;
use KaririCode\Http\Exception\InvalidTrustedProxyException;
use KaririCode\Http\Tests\Support\RecordingHandler;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Psr\Http\Message\ServerRequestInterface;

#[CoversClass(TrustedProxyMiddleware::class)]
#[CoversClass(ForwardedHops::class)]
#[CoversClass(NetworkRange::class)]
final class TrustedProxyMiddlewareTest extends TestCase
{
    // ── Who is trusted ───────────────────────────────────────────────────

    #[Test]
    #[Group('fail-closed')]
    public function aRequestFromAPeerThatIsNotTrustedKeepsItsUriAndItsPeer(): void
    {
        $seen = self::through(new TrustedProxyMiddleware(['10.0.0.0/8']), self::request(peer: '203.0.113.9', headers: ['Forwarded' => 'for=198.51.100.1;proto=https;host=evil.example']));

        self::assertSame('http://app.internal:8080/orders?page=2', (string) $seen->getUri());
        self::assertSame('203.0.113.9', $seen->getAttribute(TrustedProxyMiddleware::CLIENT_ADDRESS));
    }

    #[Test]
    public function aRequestWithoutAPeerCarriesNoClientAddress(): void
    {
        $seen = self::through(new TrustedProxyMiddleware(['10.0.0.0/8']), new ServerRequest('GET', 'http://app.internal/orders', ['Forwarded' => 'for=198.51.100.1']));

        self::assertNull($seen->getAttribute(TrustedProxyMiddleware::CLIENT_ADDRESS));
        self::assertSame('http://app.internal/orders', (string) $seen->getUri());
    }

    #[Test]
    public function aTrustedPeerWithoutForwardedFieldsIsTheClient(): void
    {
        $seen = self::through(new TrustedProxyMiddleware(['10.0.0.0/8']), self::request(peer: '10.0.0.5'));

        self::assertSame('10.0.0.5', $seen->getAttribute(TrustedProxyMiddleware::CLIENT_ADDRESS));
        self::assertSame('http://app.internal:8080/orders?page=2', (string) $seen->getUri());
    }

    #[Test]
    public function aTrustedProxyThatIsNotAnAddressOrARangeIsRefused(): void
    {
        try {
            new TrustedProxyMiddleware(['10.0.0.0/8', '10.0.0.0/33']);
            self::fail('a range out of bounds was accepted');
        } catch (InvalidTrustedProxyException $e) {
            self::assertSame(HttpCode::InvalidTrustedProxy, $e->errorCode);
            self::assertSame('10.0.0.0/33', $e->proxy);
        }
    }

    // ── Forwarded (RFC 7239) ─────────────────────────────────────────────

    #[Test]
    public function forwardedGivesTheClientTheSchemeAndTheHostItAskedFor(): void
    {
        $seen = self::through(new TrustedProxyMiddleware(['10.0.0.0/8']), self::request(peer: '10.0.0.5', headers: ['Forwarded' => 'for=203.0.113.7;proto=https;host=shop.example']));

        self::assertSame('https://shop.example/orders?page=2', (string) $seen->getUri());
        self::assertSame('shop.example', $seen->getHeaderLine('Host'));
        self::assertSame('203.0.113.7', $seen->getAttribute(TrustedProxyMiddleware::CLIENT_ADDRESS));
    }

    #[Test]
    public function theChainIsReadFromTheRightPastEveryTrustedProxy(): void
    {
        $middleware = new TrustedProxyMiddleware(['10.0.0.0/8', '192.0.2.10']);
        $field = 'for=198.51.100.66;proto=http;host=forged.example, for=203.0.113.7;proto=https;host=shop.example, for=192.0.2.10;proto=http;host=edge.internal';

        $seen = self::through($middleware, self::request(peer: '10.0.0.5', headers: ['Forwarded' => $field]));

        self::assertSame('203.0.113.7', $seen->getAttribute(TrustedProxyMiddleware::CLIENT_ADDRESS), 'what the client wrote to the left is not believed');
        self::assertSame('https://shop.example/orders?page=2', (string) $seen->getUri(), 'the scheme and host the client asked the first proxy for');
    }

    #[Test]
    public function quotedIpv6NodesWithPortsAndAHostWithAPortAreRead(): void
    {
        $seen = self::through(new TrustedProxyMiddleware(['10.0.0.0/8']), self::request(peer: '10.0.0.5', headers: ['Forwarded' => 'For="[2001:db8:cafe::17]:4711";Proto=HTTPS;Host="Shop.Example:8443"']));

        self::assertSame('2001:db8:cafe::17', $seen->getAttribute(TrustedProxyMiddleware::CLIENT_ADDRESS));
        self::assertSame('https://shop.example:8443/orders?page=2', (string) $seen->getUri());
    }

    #[Test]
    public function anUnknownOrObfuscatedClientIsNullAndStillMovesTheUri(): void
    {
        $middleware = new TrustedProxyMiddleware(['10.0.0.0/8']);

        $unknown = self::through($middleware, self::request(peer: '10.0.0.5', headers: ['Forwarded' => 'for=unknown;proto=https']));
        $hidden = self::through($middleware, self::request(peer: '10.0.0.5', headers: ['Forwarded' => 'for=_hidden, for=10.0.0.9;proto=https']));

        self::assertNull($unknown->getAttribute(TrustedProxyMiddleware::CLIENT_ADDRESS));
        self::assertSame('https://app.internal/orders?page=2', (string) $unknown->getUri(), 'the internal port does not hold for the client');
        self::assertNull($hidden->getAttribute(TrustedProxyMiddleware::CLIENT_ADDRESS), 'the walk stops at a node it cannot check');
    }

    #[Test]
    #[Group('fail-closed')]
    public function aFieldOutOfTheGrammarMovesNothing(): void
    {
        $middleware = new TrustedProxyMiddleware(['10.0.0.0/8']);
        $broken = [
            'for=203.0.113.7;proto=https;proto=http',
            'for=203.0.113.7;proto',
            'for=203.0.113.7;=https',
            'for="203.0.113.7;proto=https',
            str_repeat('for=203.0.113.7, ', 33) . 'for=203.0.113.7',
            'for=203.0.113.7;host=' . str_repeat('a', 8200),
        ];

        foreach ($broken as $field) {
            $seen = self::through($middleware, self::request(peer: '10.0.0.5', headers: ['Forwarded' => $field]));

            self::assertSame('10.0.0.5', $seen->getAttribute(TrustedProxyMiddleware::CLIENT_ADDRESS), substr($field, 0, 60));
            self::assertSame('http://app.internal:8080/orders?page=2', (string) $seen->getUri());
        }
    }

    #[Test]
    public function aSchemeOtherThanHttpOrHttpsAndAHostOutOfTheGrammarAreLeftOut(): void
    {
        $middleware = new TrustedProxyMiddleware(['10.0.0.0/8']);

        $scheme = self::through($middleware, self::request(peer: '10.0.0.5', headers: ['Forwarded' => 'for=203.0.113.7;proto=gopher;host=shop.example']));
        $host = self::through($middleware, self::request(peer: '10.0.0.5', headers: ['Forwarded' => 'for=203.0.113.7;proto=https;host="shop.example:99999"']));
        $literal = self::through($middleware, self::request(peer: '10.0.0.5', headers: ['Forwarded' => 'for=203.0.113.7;host="[::1::2]"']));

        self::assertSame('http://shop.example/orders?page=2', (string) $scheme->getUri());
        self::assertSame('https://app.internal/orders?page=2', (string) $host->getUri());
        self::assertSame('http://app.internal:8080/orders?page=2', (string) $literal->getUri());
        self::assertSame('203.0.113.7', $literal->getAttribute(TrustedProxyMiddleware::CLIENT_ADDRESS));
    }

    #[Test]
    public function portsAreReadFromOneTo65535AndAnIpv6LiteralIsAHost(): void
    {
        $middleware = new TrustedProxyMiddleware(['10.0.0.0/8']);
        $uri = static fn(string $field): string => (string) self::through($middleware, self::request(peer: '10.0.0.5', headers: ['Forwarded' => $field]))->getUri();

        self::assertSame('https://shop.example:1/orders?page=2', $uri('for=203.0.113.7;proto=https;host="shop.example:1"'));
        self::assertSame('https://shop.example:65535/orders?page=2', $uri('for=203.0.113.7;proto=https;host="shop.example:65535"'));
        self::assertSame('https://app.internal/orders?page=2', $uri('for=203.0.113.7;proto=https;host="shop.example:0"'), 'port 0 leaves the host out');
        self::assertSame('https://[2001:db8::1]:8443/orders?page=2', $uri('for=203.0.113.7;proto=https;host="[2001:db8::1]:8443"'));
    }

    #[Test]
    public function emptyParametersAndSpacesAroundThemAreSkipped(): void
    {
        $seen = self::through(new TrustedProxyMiddleware(['10.0.0.0/8']), self::request(peer: '10.0.0.5', headers: ['Forwarded' => 'for=203.0.113.7; ;proto = https ;']));

        self::assertSame('203.0.113.7', $seen->getAttribute(TrustedProxyMiddleware::CLIENT_ADDRESS));
        self::assertSame('https', $seen->getUri()->getScheme());
    }

    // ── X-Forwarded-* ────────────────────────────────────────────────────

    #[Test]
    public function theLegacyFieldsAreReadOnlyWhenAskedFor(): void
    {
        $headers = ['X-Forwarded-For' => '198.51.100.66, 203.0.113.7, 10.0.0.9', 'X-Forwarded-Proto' => 'https', 'X-Forwarded-Host' => 'shop.example', 'X-Forwarded-Port' => '8443'];

        $ignored = self::through(new TrustedProxyMiddleware(['10.0.0.0/8']), self::request(peer: '10.0.0.5', headers: $headers));
        $read = self::through(new TrustedProxyMiddleware(['10.0.0.0/8'], legacyHeaders: true), self::request(peer: '10.0.0.5', headers: $headers));

        self::assertSame('10.0.0.5', $ignored->getAttribute(TrustedProxyMiddleware::CLIENT_ADDRESS));
        self::assertSame('203.0.113.7', $read->getAttribute(TrustedProxyMiddleware::CLIENT_ADDRESS));
        self::assertSame('https://shop.example:8443/orders?page=2', (string) $read->getUri());
    }

    #[Test]
    public function forwardedWinsOverTheLegacyFields(): void
    {
        $headers = ['Forwarded' => 'for=203.0.113.7;proto=https;host=shop.example', 'X-Forwarded-For' => '198.51.100.66', 'X-Forwarded-Host' => 'other.example'];

        $seen = self::through(new TrustedProxyMiddleware(['10.0.0.0/8'], legacyHeaders: true), self::request(peer: '10.0.0.5', headers: $headers));

        self::assertSame(['203.0.113.7', 'shop.example'], [$seen->getAttribute(TrustedProxyMiddleware::CLIENT_ADDRESS), $seen->getUri()->getHost()]);
    }

    #[Test]
    public function legacyAddressesWithPortsAndTheFirstValueOfEachOtherFieldAreRead(): void
    {
        $headers = ['X-Forwarded-For' => '[2001:db8::7]:4711, 203.0.113.9:5000', 'X-Forwarded-Proto' => ' https , http', 'X-Forwarded-Host' => ' shop.example, edge.internal'];

        $seen = self::through(new TrustedProxyMiddleware(['10.0.0.0/8', '203.0.113.9'], legacyHeaders: true), self::request(peer: '10.0.0.5', headers: $headers));

        self::assertSame('2001:db8::7', $seen->getAttribute(TrustedProxyMiddleware::CLIENT_ADDRESS));
        self::assertSame('https://shop.example/orders?page=2', (string) $seen->getUri());
    }

    // ── Helpers ──────────────────────────────────────────────────────────

    /**
     * @param array<string, string> $headers
     */
    private static function request(string $peer, array $headers = []): ServerRequest
    {
        return new ServerRequest(method: 'GET', uri: 'http://app.internal:8080/orders?page=2', headers: $headers, serverParams: ['REMOTE_ADDR' => $peer]);
    }

    private static function through(TrustedProxyMiddleware $middleware, ServerRequestInterface $request): ServerRequestInterface
    {
        $handler = new RecordingHandler();
        $middleware->process($request, $handler);

        self::assertCount(1, $handler->requests);

        return $handler->requests[0];
    }
}
