<?php

declare(strict_types=1);

namespace KaririCode\Http\Tests\Unit\Core\Message;

use KaririCode\Http\Core\Message\Stream;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

#[CoversClass(Stream::class)]
final class StreamTest extends TestCase
{
    private string $tmpFile;

    protected function setUp(): void
    {
        $this->tmpFile = tempnam(sys_get_temp_dir(), 'stream_');
    }

    protected function tearDown(): void
    {
        @unlink($this->tmpFile);
    }

    // ── Constructor ──────────────────────────────────────────────────────

    #[Test]
    public function constructorRejectsNonResource(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        new Stream('not a resource');
    }

    #[Test]
    public function constructorAcceptsStream(): void
    {
        $resource = fopen('php://memory', 'r+');
        $stream = new Stream($resource);

        self::assertTrue($stream->isReadable());
        self::assertTrue($stream->isWritable());
    }

    // ── Read / Write ─────────────────────────────────────────────────────

    #[Test]
    public function writeAndRead(): void
    {
        $resource = fopen('php://memory', 'r+');
        $stream = new Stream($resource);

        $bytes = $stream->write('Hello World');
        self::assertSame(11, $bytes);

        $stream->rewind();
        self::assertSame('Hello World', $stream->read(11));
    }

    #[Test]
    public function getContents(): void
    {
        $resource = fopen('php://memory', 'r+');
        $stream = new Stream($resource);
        $stream->write('test data');
        $stream->rewind();

        self::assertSame('test data', $stream->getContents());
    }

    #[Test]
    public function checksToString(): void
    {
        $resource = fopen('php://memory', 'r+');
        $stream = new Stream($resource);
        $stream->write('cast to string');

        self::assertSame('cast to string', (string) $stream);
    }

    // ── Size ─────────────────────────────────────────────────────────────

    #[Test]
    public function getSize(): void
    {
        $resource = fopen('php://memory', 'r+');
        $stream = new Stream($resource);
        $stream->write('12345');

        self::assertSame(5, $stream->getSize());
    }

    #[Test]
    public function getSizeReturnsNullForDetachedStream(): void
    {
        $resource = fopen('php://memory', 'r+');
        $stream = new Stream($resource);
        $stream->detach();

        self::assertNull($stream->getSize());
    }

    // ── Position ─────────────────────────────────────────────────────────

    #[Test]
    public function tellReturnsCurrentPosition(): void
    {
        $resource = fopen('php://memory', 'r+');
        $stream = new Stream($resource);
        $stream->write('abc');

        self::assertSame(3, $stream->tell());
    }

    #[Test]
    public function seek(): void
    {
        $resource = fopen('php://memory', 'r+');
        $stream = new Stream($resource);
        $stream->write('Hello');
        $stream->seek(2);

        self::assertSame(2, $stream->tell());
        self::assertSame('llo', $stream->getContents());
    }

    #[Test]
    public function rewind(): void
    {
        $resource = fopen('php://memory', 'r+');
        $stream = new Stream($resource);
        $stream->write('abc');
        $stream->rewind();

        self::assertSame(0, $stream->tell());
    }

    #[Test]
    public function eof(): void
    {
        $resource = fopen('php://memory', 'r+');
        $stream = new Stream($resource);
        $stream->write('x');
        $stream->rewind();

        self::assertFalse($stream->eof());
        self::assertSame('x', $stream->read(8192));
        self::assertTrue($stream->eof(), 'a read that reached the end sets end-of-file');
    }

    // ── Capabilities ─────────────────────────────────────────────────────

    #[Test]
    public function readOnlyStream(): void
    {
        file_put_contents($this->tmpFile, 'readonly');
        $resource = fopen($this->tmpFile, 'r');
        $stream = new Stream($resource);

        self::assertTrue($stream->isReadable());
        self::assertFalse($stream->isWritable());
    }

    #[Test]
    public function writeOnlyStream(): void
    {
        $resource = fopen($this->tmpFile, 'w');
        $stream = new Stream($resource);

        self::assertFalse($stream->isReadable());
        self::assertTrue($stream->isWritable());
    }

    #[Test]
    public function seekableStream(): void
    {
        $resource = fopen('php://memory', 'r+');
        $stream = new Stream($resource);

        self::assertTrue($stream->isSeekable());
    }

    // ── Detach / Close ───────────────────────────────────────────────────

    #[Test]
    public function detachReturnsResourceAndNullsInternal(): void
    {
        $resource = fopen('php://memory', 'r+');
        $stream = new Stream($resource);

        $detached = $stream->detach();
        self::assertIsResource($detached);
        self::assertNull($stream->detach());
    }

    #[Test]
    public function detachedStreamIsNotReadable(): void
    {
        $resource = fopen('php://memory', 'r+');
        $stream = new Stream($resource);
        $stream->detach();

        self::assertFalse($stream->isReadable());
        self::assertFalse($stream->isWritable());
        self::assertFalse($stream->isSeekable());
    }

    #[Test]
    public function closeReleasesResource(): void
    {
        $resource = fopen('php://memory', 'r+');
        $stream = new Stream($resource);
        $stream->close();

        self::assertNull($stream->detach());
        self::assertSame('', (string) $stream);
    }

    #[Test]
    public function readAfterDetachThrows(): void
    {
        $resource = fopen('php://memory', 'r+');
        $stream = new Stream($resource);
        $stream->write('data');
        $stream->detach();

        $this->expectException(\RuntimeException::class);
        $stream->read(1);
    }

    // ── Metadata ─────────────────────────────────────────────────────────

    #[Test]
    public function getMetadataReturnsArray(): void
    {
        $resource = fopen('php://memory', 'r+');
        $stream = new Stream($resource);

        $meta = $stream->getMetadata();
        self::assertIsArray($meta);
        self::assertArrayHasKey('mode', $meta);
    }

    #[Test]
    public function getMetadataWithKey(): void
    {
        $resource = fopen(__FILE__, 'r');
        $stream = new Stream($resource);

        self::assertSame('r', $stream->getMetadata('mode'));
        self::assertSame(__FILE__, $stream->getMetadata('uri'));
    }

    #[Test]
    public function getMetadataUnknownKeyReturnsNull(): void
    {
        $resource = fopen('php://memory', 'r+');
        $stream = new Stream($resource);

        self::assertNull($stream->getMetadata('nonexistent'));
    }

    #[Test]
    public function toStringReturnsEmptyAfterDetach(): void
    {
        $resource = fopen('php://memory', 'r+');
        $stream = new Stream($resource);
        $stream->write('data');
        $stream->detach();

        self::assertSame('', (string) $stream);
    }
}
