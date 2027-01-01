<?php

declare(strict_types=1);

namespace KaririCode\Http\Tests\Unit\Core\Middleware;

use KaririCode\Http\Core\Message\ServerRequest;
use KaririCode\Http\Core\Middleware\TrustedProxyMiddleware;
use KaririCode\Http\Core\Security\ForwardedHops;
use KaririCode\Http\Core\Security\NetworkRange;
use KaririCode\Http\Enum\ForwardingFields;
use KaririCode\Http\Exception\HttpCode;
use KaririCode\Http\Exception\InvalidTrustedProxyException;
use KaririCode\Http\Tests\Support\RecordingHandler;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Psr\Http\Message\ServerRequestInterface;
use Random\Engine\Mt19937;
use Random\Randomizer;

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
    #[Group('fail-closed')]
    public function anEntryTheClientForgedStaysLeftOfTheOneTheProxyAppended(): void
    {
        $forwarded = self::through(new TrustedProxyMiddleware(['10.0.0.0/8']), self::request(peer: '10.0.0.5', headers: ['Forwarded' => 'for=198.51.100.66;proto=http;host=forged.example, for=203.0.113.7;proto=https;host=shop.example']));
        $legacy = self::through(new TrustedProxyMiddleware(['10.0.0.0/8'], ForwardingFields::XForwarded), self::request(peer: '10.0.0.5', headers: ['X-Forwarded-For' => '198.51.100.66, 203.0.113.7']));

        self::assertSame('203.0.113.7', $forwarded->getAttribute(TrustedProxyMiddleware::CLIENT_ADDRESS));
        self::assertSame('https://shop.example/orders?page=2', (string) $forwarded->getUri());
        self::assertSame('203.0.113.7', $legacy->getAttribute(TrustedProxyMiddleware::CLIENT_ADDRESS));
    }

    #[Test]
    public function anEmptyListMemberIsNotAHop(): void
    {
        $seen = self::through(new TrustedProxyMiddleware(['10.0.0.0/8']), self::request(peer: '10.0.0.5', headers: ['Forwarded' => 'for=203.0.113.7, , for=10.0.0.9']));

        self::assertSame('203.0.113.7', $seen->getAttribute(TrustedProxyMiddleware::CLIENT_ADDRESS));
    }

    #[Test]
    #[Group('fail-closed')]
    public function onlyTheEndOfAFieldIsReadAndWhatIsLeftUnreadNamesNobody(): void
    {
        $client = static fn(string $name, string $field): mixed => self::through(new TrustedProxyMiddleware(['10.0.0.0/8'], $name === 'Forwarded' ? ForwardingFields::Forwarded : ForwardingFields::XForwarded), self::request(peer: '10.0.0.5', headers: [$name => $field]))->getAttribute(TrustedProxyMiddleware::CLIENT_ADDRESS);
        $padded = static fn(int $length): string => str_pad('for=203.0.113.7;note=', $length, 'x');

        self::assertSame('203.0.113.7', $client('Forwarded', $padded(8192)));
        self::assertNull($client('Forwarded', $padded(8193)), 'the member itself is past the limit');
        self::assertSame('10.0.0.8', $client('X-Forwarded-For', str_pad('10.0.0.8', 8183) . ',10.0.0.9'));
        self::assertNull($client('X-Forwarded-For', str_pad('110.0.0.8', 8184) . ',10.0.0.9'), 'an address the limit cuts is not another address');
        self::assertNull($client('X-Forwarded-For', '203.0.113.6,203.0.113.7' . str_repeat(' ', 8192) . ',10.0.0.9'), 'nor is one in front of the limit read');
        self::assertNull($client('Forwarded', 'for=203.0.113.6,for=203.0.113.7' . str_repeat(' ', 8192) . ',for=10.0.0.9'), 'in either field');
        self::assertNull($client('Forwarded', 'xfor=10.0.0.8' . str_repeat(' ', 8167) . ',for=10.0.0.9'), 'nor is a parameter');
        self::assertSame('10.0.0.9', $client('Forwarded', self::list('for=10.0.0.9', 32)), 'every hop is a proxy: the leftmost one');
        self::assertNull($client('Forwarded', self::list('for=10.0.0.9', 33)));
        self::assertSame('10.0.0.9', $client('X-Forwarded-For', self::list('10.0.0.9', 32)));
        self::assertNull($client('X-Forwarded-For', self::list('10.0.0.9', 33)));
        self::assertSame('203.0.113.7', $client('Forwarded', 'for=203.0.113.7, ' . self::list('for=10.0.0.9', 31)));
        self::assertNull($client('Forwarded', 'for=203.0.113.7, ' . self::list('for=10.0.0.9', 32)));
    }

    // ── What the client sends in front of the proxies ────────────────────

    /** @return iterable<string, array{string}> */
    public static function whatAClientSends(): iterable
    {
        yield 'nothing' => [''];
        yield 'an address' => ['1.1.1.1'];
        yield 'a trusted address' => ['10.0.0.9'];
        yield 'a member' => ['for=1.1.1.1;proto=http;host=forged.example'];
        yield 'as many addresses as are read' => [self::list('1.1.1.1', 32)];
        yield 'fewer addresses than are read' => [self::list('1.1.1.1', 31)];
        yield 'more addresses than are read' => [self::list('1.1.1.1', 40)];
        yield 'as many members as are read' => [self::list('for=1.1.1.1', 32)];
        yield 'empty members' => [str_repeat(',', 32)];
        yield 'empty members past the length that is read' => [str_repeat(',', 9000)];
        yield 'a value past the length that is read' => [str_repeat('a', 9000)];
        yield 'a parameter past the length that is read' => ['for=' . str_repeat('a', 9000)];
        yield 'text' => ['not an address'];
        yield 'a token' => ['x'];
        yield 'a parameter twice' => ['for=1.1.1.1;for=2.2.2.2'];
        yield 'an open quote' => ['for="'];
        yield 'an open quote with text' => ['for="a'];
        yield 'an open quote that ends in an escape' => ['for="a\\'];
        yield 'an open quote, separators and a token' => ['for=", x;;='];
        yield 'quotes past the length that is read' => [str_repeat('"', 9001)];
        yield 'escaped quotes past the length that is read' => [str_repeat('\\"', 4600)];
    }

    #[Test]
    #[DataProvider('whatAClientSends')]
    #[Group('fail-closed')]
    public function nothingAClientSendsMovesTheClientTheProxiesName(string $sent): void
    {
        $chains = [
            'for=203.0.113.7;proto=https;host=shop.example' => 'https://shop.example/orders?page=2',
            'for=203.0.113.7;host="shop.example";proto=https' => 'https://shop.example/orders?page=2',
            'for=203.0.113.7;host="shop.example:8443";proto=https, for=10.0.0.9;proto=http;host=edge.internal' => 'https://shop.example:8443/orders?page=2',
            'for=203.0.113.7;note="a, \\"for=2.2.2.2";proto=https;host=shop.example' => 'https://shop.example/orders?page=2',
        ];

        foreach ($chains as $written => $uri) {
            self::assertSame(['203.0.113.7', $uri], self::seen(['Forwarded' => self::after($sent, $written)]), $written);
        }

        foreach (['203.0.113.7', '203.0.113.7, 10.0.0.9', '203.0.113.7:4711,10.0.0.8 , 10.0.0.9'] as $written) {
            $headers = ['X-Forwarded-For' => self::after($sent, $written), 'X-Forwarded-Proto' => 'https', 'X-Forwarded-Host' => 'shop.example'];

            self::assertSame(['203.0.113.7', 'https://shop.example/orders?page=2'], self::seen($headers), $written);
        }
    }

    #[Test]
    #[Group('fail-closed')]
    public function randomTextInFrontOfTheProxiesNamesNobodyElse(): void
    {
        $random = new Randomizer(new Mt19937(20261228));
        $pieces = ['"', '\\', '\\"', ',', ', ', ';', '=', 'for=', 'for=1.1.1.1', 'for=10.0.0.9', 'host=forged.example', 'proto=http', 'x', ' ', "\t", '"a"', '10.0.0.9', '1.1.1.1', '[', ']', "\xE9", "\x01", "\x7F"];
        $forwarded = 'for="[2001:db8::7]:4711";host="shop.example";note="a, \\"b\\\\";proto=https, for=10.0.0.9;host="edge.internal"';

        for ($round = 0; $round < 1500; ++$round) {
            $sent = '';

            for ($left = $random->getInt(1, 12); $left > 0; --$left) {
                $sent .= $pieces[$random->getInt(0, count($pieces) - 1)];
            }

            $sent = trim(str_repeat($sent, $round % 40 === 0 ? 700 : 1));
            $readable = strpbrk($sent, "\x01\x7F") === false;
            $legacy = ['X-Forwarded-For' => self::after($sent, '2001:db8::7, 10.0.0.9'), 'X-Forwarded-Proto' => 'https', 'X-Forwarded-Host' => 'shop.example'];

            self::assertSame($readable ? ['2001:db8::7', 'https://shop.example/orders?page=2'] : [null, 'http://app.internal:8080/orders?page=2'], self::seen(['Forwarded' => self::after($sent, $forwarded)]), 'round ' . $round);
            self::assertSame([$readable ? '2001:db8::7' : null, 'https://shop.example/orders?page=2'], self::seen($legacy), 'round ' . $round);
        }
    }

    /** @return iterable<string, array{string, string, array{string|null, string}}> */
    public static function fieldsTheApplicationRemoves(): iterable
    {
        $internal = 'http://app.internal:8080/orders?page=2';
        $shop = 'https://shop.example/orders?page=2';

        yield 'Forwarded' => ['Forwarded', 'for=198.51.100.66;proto=http;host=forged.example', ['10.0.0.5', $internal]];
        yield 'X-Forwarded-For' => ['X-Forwarded-For', '198.51.100.66', ['10.0.0.5', $internal]];

        foreach (["\x01", "\x7F"] as $character) {
            $named = ' with ' . bin2hex($character);

            yield 'Forwarded' . $named => ['Forwarded', $character . ', for=198.51.100.66;proto=http;host=forged.example', [null, $internal]];
            yield 'X-Forwarded-For' . $named => ['X-Forwarded-For', $character . ', 198.51.100.66', [null, $shop]];
        }

        foreach (['', "\x01, ", "\x7F, "] as $sent) {
            $named = ' after ' . bin2hex($sent);

            yield 'X-Forwarded-Host' . $named => ['X-Forwarded-Host', $sent . 'forged.example', ['203.0.113.7', 'https://app.internal/orders?page=2']];
            yield 'X-Forwarded-Proto' . $named => ['X-Forwarded-Proto', $sent . 'https', ['203.0.113.7', 'http://shop.example/orders?page=2']];
            yield 'X-Forwarded-Port' . $named => ['X-Forwarded-Port', $sent . '4443', ['203.0.113.7', $shop]];
        }
    }

    /** @param array{string|null, string} $expected the client's address and the URI */
    #[Test]
    #[DataProvider('fieldsTheApplicationRemoves')]
    #[Group('fail-closed')]
    public function aFieldTheApplicationRemovedIsNotReadAgain(string $name, string $value, array $expected): void
    {
        $server = [
            'REMOTE_ADDR' => '10.0.0.5',
            'REQUEST_URI' => '/orders?page=2',
            'HTTP_HOST' => 'app.internal:8080',
            'HTTP_X_FORWARDED_FOR' => '203.0.113.7',
            'HTTP_X_FORWARDED_PROTO' => 'https',
            'HTTP_X_FORWARDED_HOST' => 'shop.example',
        ];
        $server['HTTP_' . strtoupper(strtr($name, '-', '_'))] = $value;

        $fields = $name === 'Forwarded' ? ForwardingFields::Forwarded : ForwardingFields::XForwarded;
        $seen = self::through(new TrustedProxyMiddleware(['10.0.0.0/8'], $fields), ServerRequest::fromServer($server)->withoutHeader($name));

        self::assertSame($expected, [$seen->getAttribute(TrustedProxyMiddleware::CLIENT_ADDRESS), (string) $seen->getUri()]);
    }

    /** @return iterable<string, array{array<string, string>, string}> */
    public static function chainsWithoutAReadableClient(): iterable
    {
        $internal = 'http://app.internal:8080/orders?page=2';
        $shop = 'https://shop.example/orders?page=2';
        $legacy = ['X-Forwarded-Proto' => 'https', 'X-Forwarded-Host' => 'shop.example'];

        yield 'only text in front of the proxies' => [['Forwarded' => 'x, for=10.0.0.9;proto=https;host=shop.example'], $internal];
        yield 'a member with a parameter twice' => [['Forwarded' => 'for=203.0.113.7;proto=https;proto=http'], $internal];
        yield 'a member with a name alone' => [['Forwarded' => 'for=203.0.113.7;proto'], $internal];
        yield 'a member with a value alone' => [['Forwarded' => 'for=203.0.113.7;=https'], $internal];
        yield 'a member with an open quote' => [['Forwarded' => 'for="203.0.113.7;proto=https'], $internal];
        yield 'a member with an open quote after another' => [['Forwarded' => 'for=1.1.1.1, for="203.0.113.7;proto=https'], $internal];
        yield 'a member past the length that is read' => [['Forwarded' => 'for=203.0.113.7;host=' . str_repeat('a', 8200)], $internal];
        yield 'no address in the member' => [['Forwarded' => 'proto=https;host=shop.example'], $shop];
        yield 'an empty entry between the addresses' => [['X-Forwarded-For' => '1.1.1.1, , 10.0.0.9'] + $legacy, $shop];
        yield 'an entry that is not an address' => [['X-Forwarded-For' => '1.1.1.1, client, 10.0.0.9'] + $legacy, $shop];
        yield 'a character no field may hold in front of the member' => [['Forwarded' => "\x01, for=203.0.113.7;proto=https;host=shop.example"], $internal];
        yield 'a character no field may hold inside a member' => [['Forwarded' => "for=203.0.113.7;proto=https;host=shop.example;note=\"\x7F\""], $internal];
        yield 'a character no field may hold in front of the address' => [['X-Forwarded-For' => "\x01, 203.0.113.7"] + $legacy, $shop];
        yield 'more proxies than are read' => [['X-Forwarded-For' => self::list('10.0.0.9', 33)] + $legacy, $shop];
    }

    /** @param array<string, string> $headers */
    #[Test]
    #[DataProvider('chainsWithoutAReadableClient')]
    #[Group('fail-closed')]
    public function aChainThatCannotBeReadHasAnUnknownClientNeverAProxy(array $headers, string $uri): void
    {
        self::assertSame([null, $uri], self::seen($headers));
    }

    #[Test]
    public function aFieldWithoutMembersForwardsNothing(): void
    {
        $internal = 'http://app.internal:8080/orders?page=2';

        foreach (['', ',', ' , ,'] as $empty) {
            self::assertSame(['10.0.0.5', $internal], self::seen(['Forwarded' => $empty]));
        }

        self::assertSame(['10.0.0.5', $internal], self::seen(['X-Forwarded-For' => '']));
        self::assertSame(['10.0.0.5', $internal], self::seen(['Forwarded' => ',', 'X-Forwarded-For' => '203.0.113.7']), 'the other family is not read instead');
    }

    #[Test]
    public function aRequestThatDoesNotMoveKeepsItsHost(): void
    {
        $request = self::request(peer: '10.0.0.5', headers: ['Forwarded' => 'for=203.0.113.7'])->withHeader('Host', 'app.example');

        self::assertSame('app.example', self::through(new TrustedProxyMiddleware(['10.0.0.0/8']), $request)->getHeaderLine('Host'));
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
        self::assertSame('https://[::1]/orders?page=2', $uri('for=203.0.113.7;proto=https;host="[::1]"'));
        self::assertSame('https://[2001:db8::]/orders?page=2', $uri('for=203.0.113.7;proto=https;host="[2001:db8::]"'));
    }

    #[Test]
    public function aSeparatorInsideAQuotedValueSeparatesNothing(): void
    {
        self::assertSame(['203.0.113.7', 'https://shop.example/orders?page=2'], self::seen(['Forwarded' => 'for=203.0.113.7;note="a;b, c";proto=https;host=shop.example']));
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
        $read = self::through(new TrustedProxyMiddleware(['10.0.0.0/8'], ForwardingFields::XForwarded), self::request(peer: '10.0.0.5', headers: $headers));

        self::assertSame('10.0.0.5', $ignored->getAttribute(TrustedProxyMiddleware::CLIENT_ADDRESS));
        self::assertSame('203.0.113.7', $read->getAttribute(TrustedProxyMiddleware::CLIENT_ADDRESS));
        self::assertSame('https://shop.example:8443/orders?page=2', (string) $read->getUri());
    }

    #[Test]
    #[Group('fail-closed')]
    public function onlyTheFamilyTheProxiesWriteIsRead(): void
    {
        $request = self::request(peer: '10.0.0.5', headers: ['Forwarded' => 'for=203.0.113.7;host=shop.example', 'X-Forwarded-For' => '198.51.100.66', 'X-Forwarded-Host' => 'other.example']);
        $seen = static function (ForwardingFields $fields) use ($request): array {
            $read = self::through(new TrustedProxyMiddleware(['10.0.0.0/8'], $fields), $request);

            return [$read->getAttribute(TrustedProxyMiddleware::CLIENT_ADDRESS), $read->getUri()->getHost()];
        };

        self::assertSame(['203.0.113.7', 'shop.example'], $seen(ForwardingFields::Forwarded));
        self::assertSame(['198.51.100.66', 'other.example'], $seen(ForwardingFields::XForwarded));
    }

    #[Test]
    public function aProxyThatTheServerReportsInTheMappedFormIsTrusted(): void
    {
        $seen = self::through(new TrustedProxyMiddleware(['10.0.0.0/8']), self::request(peer: '::ffff:10.0.0.5', headers: ['Forwarded' => 'for=203.0.113.7, for="[::ffff:10.0.0.9]"']));

        self::assertSame('203.0.113.7', $seen->getAttribute(TrustedProxyMiddleware::CLIENT_ADDRESS));
    }

    #[Test]
    #[Group('fail-closed')]
    public function aForwardedFieldTheProxyDoesNotWriteIsTheClientsAndIsIgnored(): void
    {
        $headers = ['Forwarded' => 'for=198.51.100.66;proto=http;host=forged.example', 'X-Forwarded-For' => '203.0.113.7', 'X-Forwarded-Proto' => 'https', 'X-Forwarded-Host' => 'shop.example'];
        $request = self::request(peer: '10.0.0.5', headers: $headers);

        $legacy = self::through(new TrustedProxyMiddleware(['10.0.0.0/8'], ForwardingFields::XForwarded), $request);

        self::assertSame('203.0.113.7', $legacy->getAttribute(TrustedProxyMiddleware::CLIENT_ADDRESS));
        self::assertSame('https://shop.example/orders?page=2', (string) $legacy->getUri());
    }

    #[Test]
    public function legacyAddressesWithPortsAndTheValuesInTheSamePlaceAreRead(): void
    {
        $headers = ['X-Forwarded-For' => '[2001:db8::7]:4711, 203.0.113.9:5000', 'X-Forwarded-Proto' => ' https , http', 'X-Forwarded-Host' => ' shop.example, edge.internal'];

        $seen = self::through(new TrustedProxyMiddleware(['10.0.0.0/8', '203.0.113.9'], ForwardingFields::XForwarded), self::request(peer: '10.0.0.5', headers: $headers));

        self::assertSame('2001:db8::7', $seen->getAttribute(TrustedProxyMiddleware::CLIENT_ADDRESS));
        self::assertSame('https://shop.example/orders?page=2', (string) $seen->getUri());
    }

    /** @return iterable<string, array{array<string, string>, string}> */
    public static function hostsSchemesAndPortsInTheSamePlace(): iterable
    {
        yield 'one proxy adds to each field' => [['X-Forwarded-For' => '1.1.1.1, 203.0.113.7', 'X-Forwarded-Proto' => 'http, https', 'X-Forwarded-Host' => 'forged.example, shop.example', 'X-Forwarded-Port' => '1, 8443'], 'https://shop.example:8443/'];
        yield 'one proxy adds, and the client sent no address' => [['X-Forwarded-For' => '203.0.113.7', 'X-Forwarded-Proto' => 'http, https', 'X-Forwarded-Host' => 'forged.example, shop.example'], 'https://shop.example/'];
        yield 'two proxies add to each field' => [['X-Forwarded-For' => '1.1.1.1, 203.0.113.7, 10.0.0.9', 'X-Forwarded-Proto' => 'http, https, http', 'X-Forwarded-Host' => 'forged.example, shop.example, edge.internal'], 'https://shop.example/'];
        yield 'the edge overwrites and the next one adds' => [['X-Forwarded-For' => '1.1.1.1, 203.0.113.7, 10.0.0.9', 'X-Forwarded-Proto' => 'https, http', 'X-Forwarded-Host' => 'shop.example, edge.internal'], 'https://shop.example/'];
        yield 'one value holds for every hop' => [['X-Forwarded-For' => '203.0.113.7, 10.0.0.8, 10.0.0.9', 'X-Forwarded-Proto' => 'https', 'X-Forwarded-Host' => 'shop.example'], 'https://shop.example/'];
        yield 'more values than are read' => [['X-Forwarded-For' => '203.0.113.7', 'X-Forwarded-Proto' => self::list('http', 40) . ', https', 'X-Forwarded-Host' => self::list('forged.example', 40) . ', shop.example'], 'https://shop.example/'];
        yield 'no value in the place' => [['X-Forwarded-For' => '203.0.113.7, 10.0.0.8, 10.0.0.9', 'X-Forwarded-Proto' => 'https, http', 'X-Forwarded-Host' => 'forged.example, edge.internal'], 'http://app.internal:8080/'];
        yield 'an empty value in the place' => [['X-Forwarded-For' => '203.0.113.7', 'X-Forwarded-Host' => 'forged.example,'], 'http://app.internal:8080/'];
        yield 'a character no field may hold' => [['X-Forwarded-For' => '203.0.113.7', 'X-Forwarded-Host' => "\x01, forged.example"], 'http://app.internal:8080/'];
        yield 'a value cut by the limit' => [['X-Forwarded-For' => '203.0.113.7', 'X-Forwarded-Host' => str_repeat('a.', 5000) . 'shop.example'], 'http://app.internal:8080/'];
    }

    /** @param array<string, string> $headers */
    #[Test]
    #[DataProvider('hostsSchemesAndPortsInTheSamePlace')]
    #[Group('fail-closed')]
    public function theHostTheSchemeAndThePortStandInThePlaceOfTheAddress(array $headers, string $origin): void
    {
        self::assertSame(['203.0.113.7', $origin . 'orders?page=2'], self::seen($headers));
    }

    // ── Helpers ──────────────────────────────────────────────────────────

    /** A list field that holds one value $count times. */
    private static function list(string $value, int $count): string
    {
        return implode(', ', array_fill(0, $count, $value));
    }

    /** What the proxies get when a client sent a field and they add to it. */
    private static function after(string $sent, string $written): string
    {
        return $sent === '' ? $written : $sent . ', ' . $written;
    }

    /**
     * What the application sees behind the trusted proxy 10.0.0.5, which writes the family of fields in $headers.
     *
     * @param array<string, string> $headers
     *
     * @return array{mixed, string} the client's address and the URI
     */
    private static function seen(array $headers): array
    {
        $fields = isset($headers['Forwarded']) ? ForwardingFields::Forwarded : ForwardingFields::XForwarded;
        $server = ['REMOTE_ADDR' => '10.0.0.5', 'HTTP_HOST' => 'app.internal:8080', 'REQUEST_URI' => '/orders?page=2'];

        foreach ($headers as $name => $value) {
            $server['HTTP_' . strtoupper(strtr($name, '-', '_'))] = $value;
        }

        $seen = self::through(new TrustedProxyMiddleware(['10.0.0.0/8'], $fields), ServerRequest::fromServer($server));

        return [$seen->getAttribute(TrustedProxyMiddleware::CLIENT_ADDRESS), (string) $seen->getUri()];
    }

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
