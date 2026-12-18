<?php

declare(strict_types=1);

namespace KaririCode\Http\Tests\Unit\Core\Message;

use KaririCode\Http\Core\Message\Stream;
use KaririCode\Http\Core\Message\UploadedFile;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

#[CoversClass(UploadedFile::class)]
final class UploadedFileTest extends TestCase
{
    private string $tmpDir;

    protected function setUp(): void
    {
        $this->tmpDir = sys_get_temp_dir() . '/uploaded_file_test_' . uniqid();
        mkdir($this->tmpDir, 0755, true);
    }

    protected function tearDown(): void
    {
        array_map('unlink', glob("{$this->tmpDir}/*") ?: []);
        if (is_dir($this->tmpDir)) {
            rmdir($this->tmpDir);
        }
    }

    private function createUploadedFile(
        string $content = 'file content',
        int $error = UPLOAD_ERR_OK,
        ?string $clientFilename = 'test.txt',
        ?string $clientMediaType = 'text/plain',
    ): UploadedFile {
        $tmp = tempnam($this->tmpDir, 'up_');
        file_put_contents($tmp, $content);

        $stream = new Stream(fopen($tmp, 'r'));

        return new UploadedFile($stream, strlen($content), $error, $clientFilename, $clientMediaType);
    }

    // ── Getters ──────────────────────────────────────────────────────────

    #[Test]
    public function getSize(): void
    {
        $file = $this->createUploadedFile('hello');
        self::assertSame(5, $file->getSize());
    }

    #[Test]
    public function getError(): void
    {
        $file = $this->createUploadedFile(error: UPLOAD_ERR_OK);
        self::assertSame(UPLOAD_ERR_OK, $file->getError());
    }

    #[Test]
    public function getClientFilename(): void
    {
        $file = $this->createUploadedFile(clientFilename: 'photo.jpg');
        self::assertSame('photo.jpg', $file->getClientFilename());
    }

    #[Test]
    public function getClientMediaType(): void
    {
        $file = $this->createUploadedFile(clientMediaType: 'image/jpeg');
        self::assertSame('image/jpeg', $file->getClientMediaType());
    }

    #[Test]
    public function nullClientFilename(): void
    {
        $file = $this->createUploadedFile(clientFilename: null);
        self::assertNull($file->getClientFilename());
    }

    // ── getStream ────────────────────────────────────────────────────────

    #[Test]
    public function getStream(): void
    {
        $file = $this->createUploadedFile('stream data');
        $stream = $file->getStream();

        self::assertInstanceOf(\Psr\Http\Message\StreamInterface::class, $stream);
    }

    #[Test]
    public function getStreamThrowsOnError(): void
    {
        $stream = new Stream(fopen('php://memory', 'r+'));
        $file = new UploadedFile($stream, 0, UPLOAD_ERR_INI_SIZE);

        $this->expectException(\RuntimeException::class);
        $file->getStream();
    }

    // ── moveTo ───────────────────────────────────────────────────────────

    #[Test]
    public function moveTo(): void
    {
        $file = $this->createUploadedFile('move me');
        $target = $this->tmpDir . '/moved.txt';

        $file->moveTo($target);

        self::assertFileExists($target);
        self::assertSame('move me', file_get_contents($target));
    }

    #[Test]
    public function moveToThrowsOnSecondMove(): void
    {
        $file = $this->createUploadedFile('once only');
        $file->moveTo($this->tmpDir . '/first.txt');

        $this->expectException(\RuntimeException::class);
        $file->moveTo($this->tmpDir . '/second.txt');
    }

    #[Test]
    public function moveToThrowsOnError(): void
    {
        $stream = new Stream(fopen('php://memory', 'r+'));
        $file = new UploadedFile($stream, 0, UPLOAD_ERR_NO_FILE);

        $this->expectException(\RuntimeException::class);
        $file->moveTo($this->tmpDir . '/nope.txt');
    }

    #[Test]
    public function moveToThrowsOnEmptyPath(): void
    {
        $file = $this->createUploadedFile('data');

        $this->expectException(\InvalidArgumentException::class);
        $file->moveTo('');
    }

    #[Test]
    public function getStreamThrowsAfterMove(): void
    {
        $file = $this->createUploadedFile('data');
        $file->moveTo($this->tmpDir . '/moved.txt');

        $this->expectException(\RuntimeException::class);
        $file->getStream();
    }
}
