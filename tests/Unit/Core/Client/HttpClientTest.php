<?php

declare(strict_types=1);

namespace KaririCode\Http\Tests\Unit\Core\Client;

use KaririCode\Http\Core\Client\HttpClient;
use KaririCode\Http\Core\Message\Request;
use KaririCode\Http\Core\Message\Stream;
use KaririCode\Http\Exception\ClientException;
use KaririCode\Http\Exception\HttpCode;
use KaririCode\Http\Exception\InvalidHeaderValueException;
use KaririCode\Http\Exception\InvalidTimeoutException;
use KaririCode\Http\Exception\NetworkFailureException;
use KaririCode\Http\Exception\UnparsableResponseException;
use KaririCode\Http\Exception\UnsendableRequestException;
use KaririCode\Http\Tests\Support\LoopbackServer;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Psr\Http\Client\ClientInterface;
use Psr\Http\Client\NetworkExceptionInterface;
use Psr\Http\Client\RequestExceptionInterface;

#[CoversClass(HttpClient::class)]
#[CoversClass(ClientException::class)]
#[CoversClass(InvalidTimeoutException::class)]
#[CoversClass(NetworkFailureException::class)]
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
    public function sendsTheMethodHeadersAndBodyAndDropsAStaleContentLength(): void
    {
        $body = new Stream();
        $body->write('payload');
        $request = new Request('POST', self::$server->url('/echo'), ['X-Trace' => 'abc', 'Content-Type' => 'text/plain', 'Content-Length' => '999'], $body);

        $response = new HttpClient()->sendRequest($request);
        $echo = self::decoded((string) $response->getBody());

        self::assertSame(200, $response->getStatusCode());
        self::assertSame(['yes'], $response->getHeader('X-Echo'));
        self::assertSame('POST /echo HTTP/1.1', $echo['line']);
        self::assertContains('X-Trace: abc', $echo['headers']);
        self::assertContains('Content-Length: 7', $echo['headers']);
        self::assertNotContains('Content-Length: 999', $echo['headers']);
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
        yield 'a chunked body' => ['/chunked', 200, 'hello world'];
    }

    #[Test]
    #[DataProvider('answers')]
    public function returnsTheAnswerAsTheServerGaveIt(string $path, int $status, string $body): void
    {
        $response = new HttpClient()->sendRequest(new Request('GET', self::$server->url($path)));

        self::assertSame($status, $response->getStatusCode());
        self::assertSame($body, $response->getBody()->getContents());
        self::assertSame($body, (string) $response->getBody());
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
        yield 'not HTTP' => ['/garbage', UnparsableResponseException::class, '[HTTP_1782] The response has no status line with a version and a three-digit code.'];
        yield 'a body cut short' => ['/truncated', NetworkFailureException::class, '[HTTP_1781] The connection closed before the response body reached its Content-Length.'];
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
