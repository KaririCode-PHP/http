<?php

declare(strict_types=1);

namespace KaririCode\Http\Tests\Unit\Core\Client;

use KaririCode\Http\Core\Client\HttpClient;
use KaririCode\Http\Core\Message\Request;
use KaririCode\Http\Core\Message\Response;
use KaririCode\Http\Core\Message\Stream;
use KaririCode\Http\Exception\ClientException;
use KaririCode\Http\Exception\HttpCode;
use KaririCode\Http\Exception\InvalidHeaderValueException;
use KaririCode\Http\Exception\InvalidResponseLimitException;
use KaririCode\Http\Exception\InvalidTimeoutException;
use KaririCode\Http\Exception\NetworkFailureException;
use KaririCode\Http\Exception\ResponseTooLargeException;
use KaririCode\Http\Exception\UnparsableResponseException;
use KaririCode\Http\Exception\UnsendableRequestException;
use KaririCode\Http\Tests\Support\LoopbackServer;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Psr\Http\Client\ClientInterface;
use Psr\Http\Client\NetworkExceptionInterface;
use Psr\Http\Client\RequestExceptionInterface;
use Psr\Http\Message\RequestInterface;
use Psr\Http\Message\UriInterface;

#[CoversClass(HttpClient::class)]
#[CoversClass(ClientException::class)]
#[CoversClass(InvalidResponseLimitException::class)]
#[CoversClass(InvalidTimeoutException::class)]
#[CoversClass(NetworkFailureException::class)]
#[CoversClass(ResponseTooLargeException::class)]
#[CoversClass(UnparsableResponseException::class)]
#[CoversClass(UnsendableRequestException::class)]
final class HttpClientTest extends TestCase
{
    private static LoopbackServer $server;

    public static function setUpBeforeClass(): void
    {
        self::$server = LoopbackServer::start();
    }

    public static function tearDownAfterClass(): void
    {
        self::$server->stop();
    }

    #[Test]
    public function isAClientWithAThirtySecondDefault(): void
    {
        self::assertInstanceOf(ClientInterface::class, new HttpClient());
        self::assertSame(30.0, HttpClient::DEFAULT_TIMEOUT);
    }

    #[Test]
    public function theRequestTargetOverridesTheUriPathAndQuery(): void
    {
        $request = new Request('GET', self::$server->url('/status/404?old=1'))->withRequestTarget('/echo');
        $echo = self::decoded((string) new HttpClient()->sendRequest($request)->getBody());
        self::assertSame('/echo', $echo['target']);
    }

    #[Test]
    public function aTargetThatTheTransportCannotSendIsRefused(): void
    {
        $request = new Request('OPTIONS', self::$server->url('/echo'))->withRequestTarget('*');
        $this->expectException(UnsendableRequestException::class);
        new HttpClient()->sendRequest($request);
    }

    #[Test]
    public function literalPlusesInUserInfoSurviveTheStreamWrapper(): void
    {
        $url = str_replace('://', '://user+tag:pass+word@', self::$server->url('/echo'));
        $echo = self::decoded((string) new HttpClient()->sendRequest(new Request('GET', $url))->getBody());
        self::assertContains('Authorization: Basic ' . base64_encode('user+tag:pass+word'), $echo['headers']);
    }

    #[Test]
    public function sendsTheMethodHeadersAndBody(): void
    {
        $body = new Stream();
        $body->write('payload');
        $request = new Request('POST', self::$server->url('/echo'), ['X-Trace' => 'abc', 'Content-Type' => 'text/plain'], $body);

        $response = new HttpClient()->sendRequest($request);
        $echo = self::decoded((string) $response->getBody());

        self::assertSame(200, $response->getStatusCode());
        self::assertSame(['yes'], $response->getHeader('X-Echo'));
        self::assertSame('POST /echo HTTP/1.1', $echo['line']);
        self::assertContains('X-Trace: abc', $echo['headers']);
        self::assertContains('Content-Type: text/plain', $echo['headers']);
        self::assertContains('Content-Length: 7', $echo['headers']);
        self::assertSame('payload', $echo['body']);
    }

    /** @return iterable<string, array{array<string, string>}> */
    public static function framingOfTheCaller(): iterable
    {
        yield 'a stale Content-Length' => [['Content-Length' => '999']];
        yield 'a Transfer-Encoding' => [['Transfer-Encoding' => 'chunked']];
        yield 'both, in another case' => [['content-length' => '3', 'transfer-encoding' => 'chunked']];
    }

    /** @param array<string, string> $framing */
    #[Test]
    #[DataProvider('framingOfTheCaller')]
    #[Group('fail-closed')]
    public function framesTheRequestItselfAndNeverInTwoWays(array $framing): void
    {
        $body = new Stream();
        $body->write('payload');
        $request = new Request('POST', self::$server->url('/echo'), $framing + ['Content-Type' => 'text/plain'], $body);
        $echo = self::decoded((string) new HttpClient()->sendRequest($request)->getBody());

        self::assertSame(['Content-Length: 7'], array_values(preg_grep('/\A(?:Content-Length|Transfer-Encoding):/i', $echo['headers']) ?: []));
        self::assertSame('payload', $echo['body']);
    }

    #[Test]
    public function speaksTheVersionTheRequestAsksFor(): void
    {
        $request = new Request('GET', self::$server->url('/echo'), [], null, '1.0');

        self::assertSame('GET /echo HTTP/1.0', self::decoded((string) new HttpClient()->sendRequest($request)->getBody())['line']);
    }

    /** @return iterable<string, array{string, int, string}> */
    public static function answers(): iterable
    {
        yield 'a client error' => ['/status/404', 404, 'missing'];
        yield 'a server error' => ['/status/500', 500, 'broken'];
        yield 'an answer after 100 Continue' => ['/continue', 201, 'done'];
        yield 'an answer after 103 Early Hints' => ['/early-hints', 200, 'done'];
        yield 'an answer after several interim ones' => ['/interims', 200, 'done'];
        yield 'an error after several interim ones' => ['/interims-and-error', 500, 'broken'];
        yield 'interim answers that fill the bound' => ['/interims-at-the-bound', 200, 'done'];
        yield 'a chunked body' => ['/chunked', 200, 'hello world'];
        yield 'a chunked body with a Content-Length it overrides' => ['/chunked-and-length', 200, 'hello'];
        yield 'a body that ends where the server closes' => ['/unframed', 200, 'hello'];
        yield 'a body with bytes after its Content-Length' => ['/longer', 200, 'hello'];
    }

    #[Test]
    #[DataProvider('answers')]
    public function returnsTheAnswerAsTheServerGaveIt(string $path, int $status, string $body): void
    {
        $response = new HttpClient()->sendRequest(new Request('GET', self::$server->url($path)));

        self::assertSame($status, $response->getStatusCode());
        self::assertSame($body, $response->getBody()->getContents());
        self::assertSame($body, (string) $response->getBody());
        self::assertFalse($response->hasHeader('Transfer-Encoding'));
        self::assertContains($response->getHeaderLine('Content-Length'), ['', (string) strlen($body)]);
    }

    #[Test]
    public function returnsASwitchOfProtocolsBecauseNoAnswerFollowsIt(): void
    {
        $response = new HttpClient()->sendRequest(new Request('GET', self::$server->url('/interim-and-101')));

        self::assertSame(101, $response->getStatusCode());
        self::assertSame('other', $response->getHeaderLine('Upgrade'));
        self::assertFalse($response->hasHeader('Link'), 'the fields of an interim answer are not of this one');
        self::assertSame('', (string) $response->getBody());
    }

    #[Test]
    public function returnsARedirectWithoutFollowingIt(): void
    {
        $response = new HttpClient()->sendRequest(new Request('GET', self::$server->url('/redirect')));

        self::assertSame(302, $response->getStatusCode());
        self::assertSame('/echo', $response->getHeaderLine('Location'));
    }

    #[Test]
    public function keepsTheVersionAndReasonOfTheResponse(): void
    {
        $response = new HttpClient()->sendRequest(new Request('GET', self::$server->url('/http10')));

        self::assertSame('1.0', $response->getProtocolVersion());
        self::assertSame('OK', $response->getReasonPhrase());
        self::assertSame('ok', (string) $response->getBody());
    }

    /** @return iterable<string, array{string, string, int}> */
    public static function answersWithoutABody(): iterable
    {
        yield 'HEAD' => ['HEAD', '/truncated', 200];
        yield '204 No Content' => ['GET', '/no-content', 204];
        yield '304 Not Modified' => ['GET', '/not-modified', 304];
    }

    #[Test]
    #[DataProvider('answersWithoutABody')]
    public function acceptsAMissingBodyWhereHttpSaysThereIsNone(string $method, string $path, int $status): void
    {
        self::assertSame($status, new HttpClient()->sendRequest(new Request($method, self::$server->url($path)))->getStatusCode());
    }

    /** @return iterable<string, array{string, class-string<ClientException>, string}> */
    public static function brokenAnswers(): iterable
    {
        yield 'no answer' => ['/silent', NetworkFailureException::class, '[HTTP_1781] The server sent no HTTP response before the connection closed or timed out.'];
        yield 'interim answers and no final one' => ['/interims-only', NetworkFailureException::class, '[HTTP_1781] The server sent no HTTP response before the connection closed or timed out.'];
        yield 'a header section cut after interim answers' => ['/interims-and-a-cut-head', NetworkFailureException::class, '[HTTP_1781] The server sent no HTTP response before the connection closed or timed out.'];
        yield 'a line cut after interim answers' => ['/interims-and-a-cut-line', NetworkFailureException::class, '[HTTP_1781] The server sent no HTTP response before the connection closed or timed out.'];
        yield 'interim answers past the bound' => ['/interims-past-the-bound', UnparsableResponseException::class, '[HTTP_1782] The interim answers before the response are longer than the client reads.'];
        yield 'not HTTP after interim answers' => ['/interims-and-garbage', UnparsableResponseException::class, '[HTTP_1782] The response has no status line with a version and a three-digit code.'];
        yield 'not HTTP' => ['/garbage', UnparsableResponseException::class, '[HTTP_1782] The response has no status line with a version and a three-digit code.'];
        yield 'a body cut short' => ['/truncated', NetworkFailureException::class, '[HTTP_1781] The connection closed before the whole response body arrived.'];
        yield 'a chunked body without its last chunk' => ['/chunked-cut', NetworkFailureException::class, '[HTTP_1781] The connection closed before the whole response body arrived.'];
        yield 'a chunk that breaks the coding' => ['/chunked-garbage', UnparsableResponseException::class, '[HTTP_1782] The response body breaks the chunked coding its header announces.'];
        yield 'a coding the client did not ask for' => ['/gzip', UnparsableResponseException::class, '[HTTP_1782] The response uses a transfer coding other than chunked, which the client does not ask for.'];
        yield 'two lengths' => ['/two-lengths', UnparsableResponseException::class, '[HTTP_1782] The Content-Length of the response is not one decimal length.'];
        yield 'a header without colon' => ['/no-colon', UnparsableResponseException::class, '[HTTP_1782] A response header line has no colon.'];
        yield 'a two-digit status' => ['/short-status', UnparsableResponseException::class, '[HTTP_1782] The response has no status line with a version and a three-digit code.'];
        yield 'a control character in a field' => ['/bad-header', UnparsableResponseException::class, '[HTTP_1782] The response carries a status or a header field a PSR-7 message cannot hold.'];
    }

    /** @param class-string<ClientException> $type */
    #[Test]
    #[DataProvider('brokenAnswers')]
    #[Group('fail-closed')]
    public function reportsAnAnswerItCannotUse(string $path, string $type, string $message): void
    {
        $request = new Request('GET', self::$server->url($path));
        $failure = self::failure(static fn(): mixed => new HttpClient()->sendRequest($request));

        self::assertInstanceOf($type, $failure);
        self::assertInstanceOf(\RuntimeException::class, $failure);
        self::assertSame($message, $failure->getMessage());

        if ($failure instanceof NetworkFailureException) {
            self::assertSame($request, $failure->getRequest());
            self::assertSame('', $failure->cause);
        }
    }

    #[Test]
    public function keepsThePsr7RuleAFieldBroke(): void
    {
        $failure = self::failure(static fn(): mixed => new HttpClient()->sendRequest(new Request('GET', self::$server->url('/bad-header'))));

        self::assertInstanceOf(InvalidHeaderValueException::class, $failure->getPrevious());
    }

    #[Test]
    #[Group('fail-closed')]
    public function reportsAReadPastTheTimeout(): void
    {
        $request = new Request('GET', self::$server->url('/slow'));
        $failure = self::failure(static fn(): mixed => new HttpClient(timeout: 0.3)->sendRequest($request));

        self::assertInstanceOf(NetworkFailureException::class, $failure);
        self::assertSame('[HTTP_1781] The response body did not arrive within the timeout.', $failure->getMessage());
        self::assertSame($request, $failure->getRequest());
    }

    #[Test]
    #[Group('fail-closed')]
    public function reportsAFinalAnswerThatDoesNotFollowTheInterimOnesInTime(): void
    {
        $server = LoopbackServer::start(); // its own: it is still silent when the next test runs

        try {
            $failure = self::failure(static fn(): mixed => new HttpClient(timeout: 0.3)->sendRequest(new Request('GET', $server->url('/interims-and-silence'))));
        } finally {
            $server->stop();
        }

        self::assertInstanceOf(NetworkFailureException::class, $failure);
        self::assertSame('[HTTP_1781] The server sent no HTTP response before the connection closed or timed out.', $failure->getMessage());
    }

    #[Test]
    public function aNoticeOfTheRequestDoesNotSpoilACompleteAnswer(): void
    {
        $raised = [];
        $request = $this->foreignRequest(url: self::$server->url('/status/404'), notice: 'The method moves in the next major.');
        set_error_handler(static function (int $level, string $text) use (&$raised): bool {
            $raised[] = $text;

            return true;
        });

        try {
            $response = new HttpClient()->sendRequest($request);
        } finally {
            restore_error_handler();
        }

        self::assertSame('missing', (string) $response->getBody());
        self::assertSame(['The method moves in the next major.'], array_values(array_unique($raised)), 'it reaches the handler of the application');
    }

    #[Test]
    #[RunInSeparateProcess]
    public function aDeprecationDuringTheReadDoesNotSpoilACompleteAnswer(): void
    {
        ini_set('display_errors', '0');
        ini_set('log_errors', '0');
        $raised = 0;
        spl_autoload_register(static function (string $class) use (&$raised): void {
            if ($class === Response::class) {
                ++$raised;
                trigger_error('This autoloader is deprecated.', E_USER_DEPRECATED);
            }
        }, prepend: true);

        $response = new HttpClient()->sendRequest(new Request('GET', self::$server->url('/status/404')));

        self::assertSame('missing', (string) $response->getBody());
        self::assertSame(1, $raised, 'the class of the answer is loaded while the client reads it');
    }

    #[Test]
    #[Group('fail-closed')]
    public function reportsAServerItCannotReachWithoutTheUrl(): void
    {
        $request = new Request('GET', 'http://127.0.0.1:' . LoopbackServer::freePort() . '/private?token=secret');
        $failure = self::failure(static fn(): mixed => new HttpClient()->sendRequest($request));

        self::assertInstanceOf(NetworkFailureException::class, $failure);
        self::assertInstanceOf(NetworkExceptionInterface::class, $failure);
        self::assertSame('[HTTP_1781] The client could not connect to the server.', $failure->getMessage());
        self::assertSame(HttpCode::NetworkFailure, $failure->errorCode);
        self::assertSame($request, $failure->getRequest());
        self::assertNotSame('', $failure->cause);
        self::assertStringNotContainsString('127.0.0.1', $failure->cause);
        self::assertStringNotContainsString('secret', $failure->cause);
    }

    #[Test]
    #[Group('fail-closed')]
    public function keepsAnAnswerAtTheLimitAndRefusesOneOverIt(): void
    {
        $request = new Request('GET', self::$server->url('/chunked'));

        self::assertSame('hello world', (string) new HttpClient(maxResponseBytes: 11)->sendRequest($request)->getBody());

        $failure = self::failure(static fn(): mixed => new HttpClient(maxResponseBytes: 10)->sendRequest($request));

        self::assertInstanceOf(ResponseTooLargeException::class, $failure);
        self::assertInstanceOf(ClientException::class, $failure);
        self::assertSame('[HTTP_1783] The response content is larger than the client was told to keep.', $failure->getMessage());
        self::assertSame(10, $failure->limit);
    }

    #[Test]
    #[Group('fail-closed')]
    public function refusesALimitBelowOneByte(): void
    {
        foreach ([0, -1] as $limit) {
            $failure = self::failure(static fn(): mixed => new HttpClient(maxResponseBytes: $limit));

            self::assertInstanceOf(InvalidResponseLimitException::class, $failure);
            self::assertSame($limit, $failure->limit);
        }

        $failure = self::failure(static fn(): mixed => new HttpClient(maxResponseBytes: 1)->sendRequest(new Request('GET', self::$server->url('/http10'))));

        self::assertInstanceOf(ResponseTooLargeException::class, $failure);
    }

    #[Test]
    public function closesTheConnectionWhetherItReturnsTheAnswerOrRefusesIt(): void
    {
        $client = new HttpClient(maxResponseBytes: 5);
        $open = count(get_resources('stream'));
        $setting = (string) ini_set('zend.exception_ignore_args', '0'); // the traces of the failures hold their arguments, as PHP does without a php.ini

        try {
            $kept = [$client->sendRequest(new Request('GET', self::$server->url('/unframed')))];

            foreach (['/silent', '/chunked', '/chunked-garbage', '/truncated', '/short-status'] as $path) {
                $kept[] = self::failure(static fn(): mixed => $client->sendRequest(new Request('GET', self::$server->url($path))));
            }

            self::assertCount(6, $kept);
            self::assertCount($open, get_resources('stream'));
        } finally {
            ini_set('zend.exception_ignore_args', $setting);
        }
    }

    /** @return iterable<string, array{Request, string}> */
    public static function unsendableRequests(): iterable
    {
        yield 'no host' => [new Request('GET', '/health'), '[HTTP_1780] The client sends a request only to a URI that names a host.'];
        yield 'ftp' => [new Request('GET', 'ftp://example.com/file'), '[HTTP_1780] The client sends http and https requests only.'];
        yield 'HTTP/2' => [new Request('GET', 'https://example.com/', [], null, '2.0'), '[HTTP_1780] The client sends HTTP/1.0 and HTTP/1.1 requests only.'];
    }

    #[Test]
    #[DataProvider('unsendableRequests')]
    #[Group('fail-closed')]
    public function refusesARequestItCannotSend(Request $request, string $message): void
    {
        $failure = self::failure(static fn(): mixed => new HttpClient()->sendRequest($request));

        self::assertInstanceOf(UnsendableRequestException::class, $failure);
        self::assertInstanceOf(RequestExceptionInterface::class, $failure);
        self::assertSame($message, $failure->getMessage());
        self::assertSame($request, $failure->getRequest());
    }

    /** @return iterable<string, array{array{method?: string, path?: string, headers?: array<string, list<string>>}}> */
    public static function requestsOutOfTheGrammar(): iterable
    {
        yield 'a line break in a header value' => [['headers' => ['X-Note' => ["a\r\nX-Other: b"]]]];
        yield 'a line feed in the second value of a header' => [['headers' => ['X-Note' => ['a', "b\nc"]]]];
        yield 'a NUL in a header value' => [['headers' => ['X-Note' => ["a\0b"]]]];
        yield 'a line break in a header name' => [['headers' => ["X-Note: a\r\nX-Other" => ['b']]]];
        yield 'a space after a header name' => [['headers' => ['Transfer-Encoding ' => ['chunked']]]];
        yield 'an empty header name' => [['headers' => ['' => ['a']]]];
        yield 'a line break in the method' => [['method' => "GET / HTTP/1.1\r\nX-Other: b\r\nX-Rest:"]];
        yield 'a space in the method' => [['method' => 'GET /other']];
        yield 'an empty method' => [['method' => '']];
        yield 'a space in the target' => [['path' => '/a HTTP/1.1']];
    }

    /** @param array{method?: string, path?: string, headers?: array<string, list<string>>} $parts */
    #[Test]
    #[DataProvider('requestsOutOfTheGrammar')]
    #[Group('fail-closed')]
    public function refusesARequestOfAnotherPackageThatIsOutOfTheGrammar(array $parts): void
    {
        $request = $this->foreignRequest(url: self::$server->url($parts['path'] ?? '/echo'), method: $parts['method'] ?? 'GET', headers: $parts['headers'] ?? []);
        $failure = self::failure(static fn(): mixed => new HttpClient()->sendRequest($request));

        self::assertInstanceOf(UnsendableRequestException::class, $failure);
        self::assertSame('[HTTP_1780] The client sends a method, a target and header fields in the grammar of HTTP only.', $failure->getMessage());
        self::assertSame($request, $failure->getRequest());
    }

    #[Test]
    #[Group('fail-closed')]
    public function framesARequestOfAnotherPackageOnlyOnce(): void
    {
        $request = $this->foreignRequest(url: self::$server->url('/echo'), method: 'POST', headers: ['content-LENGTH' => ['999'], 'transfer-Encoding' => ['chunked'], '7' => ['kept']], body: 'payload');
        $echo = self::decoded((string) new HttpClient()->sendRequest($request)->getBody());

        self::assertSame(['Content-Length: 7'], array_values(preg_grep('/\A(?:Content-Length|Transfer-Encoding):/i', $echo['headers']) ?: []));
        self::assertContains('7: kept', $echo['headers']);
        self::assertSame('payload', $echo['body']);
    }

    /** @return iterable<string, array{float}> */
    public static function timeoutsThatAreNotPositive(): iterable
    {
        yield 'zero' => [0.0];
        yield 'negative' => [-1.0];
        yield 'NAN' => [NAN];
    }

    #[Test]
    #[DataProvider('timeoutsThatAreNotPositive')]
    public function refusesATimeoutThatIsNotPositive(float $timeout): void
    {
        $failure = self::failure(static fn(): mixed => new HttpClient(timeout: $timeout));

        self::assertInstanceOf(InvalidTimeoutException::class, $failure);
        self::assertSame(HttpCode::InvalidTimeout, $failure->errorCode);
    }

    /**
     * A PSR-7 request of a package that checks nothing and removes no header.
     *
     * @param array<array<string>> $headers
     * @param string               $notice  what reading the method warns of; '' for nothing
     */
    private function foreignRequest(string $url, string $method = 'GET', array $headers = [], string $body = '', string $notice = ''): RequestInterface
    {
        $uri = self::createStub(UriInterface::class);
        $uri->method('getScheme')->willReturn('http');
        $uri->method('getHost')->willReturn('127.0.0.1');
        $uri->method('getPort')->willReturn(parse_url($url, PHP_URL_PORT));
        $uri->method('__toString')->willReturn($url);
        $request = self::createStub(RequestInterface::class);
        $request->method('getUri')->willReturn($uri);
        $request->method('getRequestTarget')->willReturn(parse_url($url, PHP_URL_PATH));
        $request->method('getProtocolVersion')->willReturn('1.1');
        $request->method('getHeaders')->willReturn($headers);
        $request->method('withoutHeader')->willReturnSelf();
        $request->method('getBody')->willReturn(Stream::fromString($body));
        $request->method('getMethod')->willReturnCallback(static function () use ($method, $notice): string {
            if ($notice !== '') {
                trigger_error($notice, E_USER_NOTICE);
            }

            return $method;
        });

        return $request;
    }

    private static function failure(\Closure $operation): \Throwable
    {
        try {
            $operation();
        } catch (\Throwable $failure) {
            return $failure;
        }

        self::fail('The operation returned instead of failing.');
    }

    /** @return array{line: string, method: string, target: string, headers: list<string>, body: string} */
    private static function decoded(string $json): array
    {
        /** @var array{line: string, method: string, target: string, headers: list<string>, body: string} $echo */
        $echo = json_decode($json, true, flags: JSON_THROW_ON_ERROR);

        return $echo;
    }
}
