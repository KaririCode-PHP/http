<?php

declare(strict_types=1);

namespace KaririCode\Http\Tests\Unit\Core\Message;

use KaririCode\Http\Core\Factory\HttpFactory;
use KaririCode\Http\Core\Message\Response;
use KaririCode\Http\Core\Message\Stream;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

#[CoversClass(Stream::class)]
#[CoversClass(Response::class)]
#[CoversClass(HttpFactory::class)]
final class DeferredStreamTest extends TestCase
{
    #[Test]
    public function wholeReadsAndDetachPreserveCursorAndEof(): void
    {
        foreach (['', "a\x00b", str_repeat('x', 65536), str_repeat('z', 65537)] as $data) {
            $stream = Stream::fromString($data);
            self::assertSame(strlen($data), $stream->getSize());
            self::assertFalse($stream->eof());
            self::assertSame(0, $stream->tell());
            self::assertSame($data, $stream->getContents());
            self::assertTrue($stream->eof());
            self::assertSame('', $stream->getContents());
            $stream->rewind();
            self::assertFalse($stream->eof());
            self::assertSame($data, (string) $stream);
            self::assertSame(strlen($data), $stream->tell());
            self::assertTrue($stream->eof());
            $resource = $stream->detach();
            self::assertIsResource($resource);
            self::assertSame(strlen($data), ftell($resource));
            self::assertTrue(feof($resource));
            rewind($resource);
            self::assertSame($data, stream_get_contents($resource));
            fclose($resource);
            self::assertNull($stream->detach());
            self::assertNull($stream->getSize());
        }
    }

    #[Test]
    public function writesBeforeAndAfterWholeReads(): void
    {
        $stream = (new HttpFactory())->createStream('abc');
        self::assertSame(1, $stream->write('x'));
        self::assertSame('bc', $stream->getContents());
        self::assertSame('xbc', (string) $stream);

        $stream = Stream::fromString('abc');
        self::assertSame('abc', (string) $stream);
        self::assertSame(1, $stream->write('d'));
        self::assertSame(4, $stream->getSize());
        self::assertSame('abcd', (string) $stream);
    }

    #[Test]
    public function metadataAndClose(): void
    {
        $stream = Stream::fromString('abc');
        self::assertSame('php://temp', $stream->getMetadata('uri'));
        self::assertSame('a', $stream->read(1));
        self::assertSame('bc', $stream->getContents());

        $stream = Stream::fromString('secret');
        $stream->close();
        self::assertNull($stream->detach());
        self::assertSame('', (string) $stream);
        self::assertFalse($stream->isReadable());
    }

    #[Test]
    public function clonesShareTheOriginalBodyUntilExplicitReplacement(): void
    {
        $original = new Response();
        $copy = $original->withHeader('X-Key', 'a')->withStatus(201);
        self::assertSame($original->getBody(), $copy->getBody());
        $copy->getBody()->write('one');
        self::assertSame('one', (string) $original->getBody());
        self::assertFalse($original->hasHeader('X-Key'));
        self::assertSame(200, $original->getStatusCode());
        self::assertSame('', (string) (new Response())->getBody());
        $changed = $copy->withBody(Stream::fromString('two'));
        self::assertSame('two', (string) $changed->getBody());
        self::assertSame('one', (string) $copy->getBody());
    }
}
