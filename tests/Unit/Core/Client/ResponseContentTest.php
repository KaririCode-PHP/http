<?php

declare(strict_types=1);

namespace KaririCode\Http\Tests\Unit\Core\Client;

use KaririCode\Http\Core\Client\ResponseContent;
use KaririCode\Http\Core\Message\Request;
use KaririCode\Http\Core\Message\Response;
use KaririCode\Http\Exception\NetworkFailureException;
use KaririCode\Http\Exception\ResponseTooLargeException;
use KaririCode\Http\Exception\UnparsableResponseException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Psr\Http\Message\ResponseInterface;

/**
 * How the client finds the end of an answer (RFC 9112 §6.3, §7.1 and §8),
 * read byte for byte from one end of a socket pair. HttpClientTest reads
 * answers of the same kinds from a server.
 */
#[CoversClass(ResponseContent::class)]
final class ResponseContentTest extends TestCase
{
    private const array CHUNKED = ['Transfer-Encoding' => 'chunked'];

    /** @return iterable<string, array{string, int}> */
    public static function answersWithoutContent(): iterable
    {
        yield 'to a HEAD' => ['HEAD', 200];
        yield '101 Switching Protocols' => ['GET', 101];
        yield '199, the last interim status' => ['GET', 199];
        yield '204 No Content' => ['GET', 204];
        yield '304 Not Modified' => ['GET', 304];
    }

    #[Test]
    #[DataProvider('answersWithoutContent')]
    public function anAnswerThatNeverCarriesContentIsReturnedAsItsHead(string $method, int $status): void
    {
        $head = new Response(statusCode: $status, headers: ['Content-Length' => '10']);
        $connection = self::connection('leftover');

        self::assertSame($head, new ResponseContent($connection, new Request($method, 'http://example.test/'), 100)->of($head));
        self::assertSame('leftover', stream_get_contents($connection));
    }

    #[Test]
    public function aContentWithoutFramingEndsWhereTheServerCloses(): void
    {
        $response = self::read('hello', []);

        self::assertSame('hello', (string) $response->getBody());
        self::assertSame([], $response->getHeaders());
    }

    /** @return iterable<string, array{string|list<string>, string, string}> */
    public static function lengths(): iterable
    {
        yield 'as it is' => ['5', 'hello', '5'];
        yield 'zero' => ['0', '', '0'];
        yield 'leading zeros' => ['0005', 'hello', '5'];
        yield 'a list that repeats it' => ['5, 5', 'hello', '5'];
        yield 'two fields that repeat it' => [['5', '5'], 'hello', '5'];
    }

    /** @param string|list<string> $stated */
    #[Test]
    #[DataProvider('lengths')]
    public function aContentLengthIsReadToItsLastByteAndNoFurther(string|array $stated, string $content, string $length): void
    {
        $connection = self::connection($content . 'HTTP/1.1 200 OK');
        $response = self::reader($connection)->of(new Response(headers: ['Content-Length' => $stated]));

        self::assertSame($content, (string) $response->getBody());
        self::assertSame([$length], $response->getHeader('Content-Length'));
        self::assertSame('HTTP/1.1 200 OK', stream_get_contents($connection));
    }

    #[Test]
    public function aContentLengthThatNeedsNoCorrectionKeepsTheSpellingOfTheServer(): void
    {
        self::assertSame(['content-length' => ['5']], self::read('hello', ['content-length' => '5'])->getHeaders());
    }

    /** @return iterable<string, array{string|list<string>}> */
    public static function lengthsWithoutOneReading(): iterable
    {
        yield 'two values in a list' => ['5, 6'];
        yield 'two values in two fields' => [['5', '6']];
        yield 'one value written in two ways' => ['5, 05'];
        yield 'a word' => ['five'];
        yield 'a sign' => ['+5'];
        yield 'a negative number' => ['-5'];
        yield 'a fraction' => ['5.0'];
        yield 'a hexadecimal number' => ['0x5'];
        yield 'a number and more' => ['5 bytes'];
        yield 'an empty value' => [''];
        yield 'nineteen digits, more than PHP counts for certain' => ['1000000000000000000'];
    }

    /** @param string|list<string> $stated */
    #[Test]
    #[DataProvider('lengthsWithoutOneReading')]
    #[Group('fail-closed')]
    public function aContentLengthWithoutOneReadingIsRefused(string|array $stated): void
    {
        self::assertRefused('[HTTP_1782] The Content-Length of the response is not one decimal length.', static fn(): ResponseInterface => self::read('hello', ['Content-Length' => $stated]));
    }

    #[Test]
    #[Group('fail-closed')]
    public function theLargestLengthPhpCountsIsStillOneTheContentMustReach(): void
    {
        self::assertCutShort(static fn(): ResponseInterface => self::read('hello', ['Content-Length' => '999999999999999999'], PHP_INT_MAX));
    }

    /** @return iterable<string, array{string, string}> */
    public static function chunkedContents(): iterable
    {
        yield 'one chunk' => ["5\r\nhello\r\n0\r\n\r\n", 'hello'];
        yield 'two chunks' => ["5\r\nhello\r\n6\r\n world\r\n0\r\n\r\n", 'hello world'];
        yield 'none but the last' => ["0\r\n\r\n", ''];
        yield 'a size in hexadecimal, in either case' => ["a\r\n0123456789\r\nA\r\n0123456789\r\n0\r\n\r\n", '01234567890123456789'];
        yield 'a size with leading zeros' => ["0000000000000000005\r\nhello\r\n000\r\n\r\n", 'hello'];
        yield 'an extension' => ["5;name=value\r\nhello\r\n0;last\r\n\r\n", 'hello'];
        yield 'white space before an extension' => ["5 \t;name\r\nhello\r\n0 \r\n\r\n", 'hello'];
        yield 'a line break inside a chunk' => ["7\r\nhe\r\nllo\r\n0\r\n\r\n", "he\r\nllo"];
        yield 'a trailer section' => ["5\r\nhello\r\n0\r\nX-Checksum: 1\r\n\r\n", 'hello'];
        yield 'nothing after the last chunk' => ["5\r\nhello\r\n0\r\n", 'hello'];
        yield 'an extension that fills the line' => ['5;' . str_repeat('x', 4091) . "\r\nhello\r\n0\r\n\r\n", 'hello'];
    }

    #[Test]
    #[DataProvider('chunkedContents')]
    public function aChunkedContentIsTakenOutOfItsChunks(string $bytes, string $content): void
    {
        self::assertSame($content, (string) self::read($bytes, self::CHUNKED)->getBody());
    }

    #[Test]
    public function theReadingStopsAtTheLastChunk(): void
    {
        $connection = self::connection("5\r\nhello\r\n0\r\nHTTP/1.1 200 OK");

        self::assertSame('hello', (string) self::reader($connection)->of(new Response(headers: self::CHUNKED))->getBody());
        self::assertSame('HTTP/1.1 200 OK', stream_get_contents($connection));
    }

    #[Test]
    public function theCodingOverridesAContentLengthAndBothLeaveTheResponse(): void
    {
        $response = self::read("5\r\nhello\r\n0\r\n\r\n", ['Transfer-Encoding' => 'Chunked', 'Content-Length' => '3', 'X-Kept' => 'yes']);

        self::assertSame('hello', (string) $response->getBody());
        self::assertSame(['X-Kept' => ['yes']], $response->getHeaders());
    }

    /** @return iterable<string, array{string|list<string>}> */
    public static function otherCodings(): iterable
    {
        yield 'gzip' => ['gzip'];
        yield 'gzip under chunked' => ['gzip, chunked'];
        yield 'chunked twice' => [['chunked', 'chunked']];
        yield 'identity, which RFC 9112 dropped' => ['identity'];
        yield 'nothing' => [''];
    }

    /** @param string|list<string> $coding */
    #[Test]
    #[DataProvider('otherCodings')]
    #[Group('fail-closed')]
    public function aCodingOtherThanChunkedIsRefused(string|array $coding): void
    {
        self::assertRefused('[HTTP_1782] The response uses a transfer coding other than chunked, which the client does not ask for.', static fn(): ResponseInterface => self::read("5\r\nhello\r\n0\r\n\r\n", ['Transfer-Encoding' => $coding]));
    }

    /** @return iterable<string, array{string}> */
    public static function malformedChunks(): iterable
    {
        yield 'a size that is not hexadecimal' => ["ZZ\r\nhello\r\n0\r\n\r\n"];
        yield 'an empty size' => ["\r\nhello\r\n0\r\n\r\n"];
        yield 'a signed size' => ["+5\r\nhello\r\n0\r\n\r\n"];
        yield 'a prefixed size' => ["0x5\r\nhello\r\n0\r\n\r\n"];
        yield 'white space before the size' => [" 5\r\nhello\r\n0\r\n\r\n"];
        yield 'a size of sixteen digits' => ["1000000000000000\r\nhello\r\n0\r\n\r\n"];
        yield 'a line that ends in LF alone' => ["5\nhello\r\n0\r\n\r\n"];
        yield 'a CR inside an extension' => ["5;a\rb\r\nhello\r\n0\r\n\r\n"];
        yield 'a chunk longer than its size' => ["4\r\nhello\r\n0\r\n\r\n"];
        yield 'a chunk without its line break' => ["5\r\nhello0\r\n\r\n"];
        yield 'two other bytes where the line break belongs' => ["5\r\nhelloXX0\r\n\r\n"];
        yield 'a later size that is not hexadecimal' => ["5\r\nhello\r\nZZ\r\nworld\r\n0\r\n\r\n"];
        yield 'a line longer than the reader takes' => ['5;' . str_repeat('x', 4092) . "\r\nhello\r\n0\r\n\r\n"];
        yield 'a line that never ends' => ['5;' . str_repeat('x', 5000)];
    }

    #[Test]
    #[DataProvider('malformedChunks')]
    #[Group('fail-closed')]
    public function aChunkThatBreaksTheCodingIsRefused(string $bytes): void
    {
        self::assertRefused('[HTTP_1782] The response body breaks the chunked coding its header announces.', static fn(): ResponseInterface => self::read($bytes, self::CHUNKED));
    }

    /** @return iterable<string, array{string, array<string, string>}> */
    public static function contentsThatStopBeforeTheirEnd(): iterable
    {
        yield 'under the Content-Length' => ['shor', ['Content-Length' => '5']];
        yield 'nothing of the Content-Length' => ['', ['Content-Length' => '5']];
        yield 'no chunk at all' => ['', self::CHUNKED];
        yield 'inside a size' => ['5', self::CHUNKED];
        yield 'inside the line break of a size' => ["5\r", self::CHUNKED];
        yield 'inside a chunk' => ["5\r\nhel", self::CHUNKED];
        yield 'before the line break of a chunk' => ["5\r\nhello", self::CHUNKED];
        yield 'inside the line break of a chunk' => ["5\r\nhello\r", self::CHUNKED];
        yield 'before the last chunk' => ["5\r\nhello\r\n", self::CHUNKED];
        yield 'inside a long extension' => ['5;' . str_repeat('x', 4092), self::CHUNKED];
    }

    /** @param array<string, string> $headers */
    #[Test]
    #[DataProvider('contentsThatStopBeforeTheirEnd')]
    #[Group('fail-closed')]
    public function aContentThatStopsBeforeItsEndIsNeverAShorterAnswer(string $bytes, array $headers): void
    {
        self::assertCutShort(static fn(): ResponseInterface => self::read($bytes, $headers));
    }

    /** @return iterable<string, array{string, array<string, string>}> */
    public static function contentsOfFiveBytes(): iterable
    {
        yield 'with a Content-Length' => ['hello', ['Content-Length' => '5']];
        yield 'in one chunk' => ["5\r\nhello\r\n0\r\n\r\n", self::CHUNKED];
        yield 'in two chunks' => ["3\r\nhel\r\n2\r\nlo\r\n0\r\n\r\n", self::CHUNKED];
        yield 'until the server closes' => ['hello', []];
    }

    /** @param array<string, string> $headers */
    #[Test]
    #[DataProvider('contentsOfFiveBytes')]
    #[Group('fail-closed')]
    public function aContentOverTheLimitIsRefusedAndOneAtTheLimitIsKept(string $bytes, array $headers): void
    {
        self::assertSame('hello', (string) self::read($bytes, $headers, 5)->getBody());

        $failure = self::failure(static fn(): ResponseInterface => self::read($bytes, $headers, 4));

        self::assertInstanceOf(ResponseTooLargeException::class, $failure);
        self::assertSame(4, $failure->limit);
    }

    #[Test]
    #[Group('fail-closed')]
    public function anAnnouncedContentOverTheLimitIsRefusedBeforeItIsRead(): void
    {
        $stated = self::connection('hello');
        $chunked = self::connection("5\r\nhello\r\n0\r\n\r\n");

        self::assertInstanceOf(ResponseTooLargeException::class, self::failure(static fn(): ResponseInterface => self::reader($stated, 4)->of(new Response(headers: ['Content-Length' => '5']))));
        self::assertInstanceOf(ResponseTooLargeException::class, self::failure(static fn(): ResponseInterface => self::reader($chunked, 4)->of(new Response(headers: self::CHUNKED))));
        self::assertSame(0, ftell($stated));
        self::assertSame(3, ftell($chunked));
    }

    #[Test]
    #[Group('fail-closed')]
    public function anEndlessContentIsReadNoFurtherThanOneByteOverTheLimit(): void
    {
        $connection = self::connection(str_repeat('x', 20_000));

        self::assertInstanceOf(ResponseTooLargeException::class, self::failure(static fn(): ResponseInterface => self::reader($connection, 10)->of(new Response())));
        self::assertSame(11, ftell($connection));
    }

    /** @return iterable<string, array{string, array<string, string>}> */
    public static function contentsThatStall(): iterable
    {
        yield 'under the Content-Length' => ['hel', ['Content-Length' => '5']];
        yield 'inside a size' => ['5', self::CHUNKED];
        yield 'inside a chunk' => ["5\r\nhel", self::CHUNKED];
        yield 'before the line break of a chunk' => ["5\r\nhello", self::CHUNKED];
        yield 'before the server closes' => ['hello', []];
    }

    /** @param array<string, string> $headers */
    #[Test]
    #[DataProvider('contentsThatStall')]
    #[Group('fail-closed')]
    public function aContentThatStallsIsATimeout(string $bytes, array $headers): void
    {
        [$connection, $server] = self::pair($bytes);
        stream_set_timeout($connection, 0, 20_000);

        $failure = self::failure(static fn(): ResponseInterface => self::reader($connection)->of(new Response(headers: $headers)));
        fclose($server);

        self::assertInstanceOf(NetworkFailureException::class, $failure);
        self::assertSame('[HTTP_1781] The response body did not arrive within the timeout.', $failure->getMessage());
    }

    /** @param array<string, string|list<string>> $headers */
    private static function read(string $bytes, array $headers, int $limit = 1_000): ResponseInterface
    {
        return self::reader(self::connection($bytes), $limit)->of(new Response(headers: $headers));
    }

    /** @param resource $connection */
    private static function reader($connection, int $limit = 1_000): ResponseContent
    {
        return new ResponseContent($connection, new Request('GET', 'http://example.test/'), $limit);
    }

    /** @return resource a connection past its header section, that the server closed after these bytes */
    private static function connection(string $bytes)
    {
        [$connection, $server] = self::pair($bytes);
        fclose($server);

        return $connection;
    }

    /** @return array{resource, resource} the client's end, with these bytes to read, and the server's */
    private static function pair(string $bytes): array
    {
        $pair = stream_socket_pair(STREAM_PF_UNIX, STREAM_SOCK_STREAM, 0);
        self::assertIsArray($pair);
        [$connection, $server] = $pair;
        self::assertSame(strlen($bytes), fwrite($server, $bytes));

        return [$connection, $server];
    }

    private static function assertRefused(string $message, \Closure $operation): void
    {
        $failure = self::failure($operation);

        self::assertInstanceOf(UnparsableResponseException::class, $failure);
        self::assertSame($message, $failure->getMessage());
    }

    private static function assertCutShort(\Closure $operation): void
    {
        $failure = self::failure($operation);

        self::assertInstanceOf(NetworkFailureException::class, $failure);
        self::assertSame('[HTTP_1781] The connection closed before the whole response body arrived.', $failure->getMessage());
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
}
