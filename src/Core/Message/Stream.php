<?php

declare(strict_types=1);

namespace KaririCode\Http\Core\Message;

use KaririCode\Http\Exception\InvalidStreamResourceException;
use KaririCode\Http\Exception\StreamDetachedException;
use KaririCode\Http\Exception\StreamException;
use KaririCode\Http\Exception\StreamNotReadableException;
use KaririCode\Http\Exception\StreamNotSeekableException;
use KaririCode\Http\Exception\StreamNotWritableException;
use KaririCode\Http\Exception\StreamOpenFailedException;
use KaririCode\Http\Exception\StreamOperationFailedException;
use Psr\Http\Message\StreamInterface;

/**
 * A PHP stream behind PSR-7's StreamInterface. Readable and writable come
 * from the mode the resource was opened with, read as PHP reads it: the
 * first letter ("r" reads; "w", "a", "x" or "c" writes) and "+" for both,
 * so every mode PHP accepts is classified, "rw" (read-only) included. The stream owns its resource: close(),
 * and the destructor, close it; detach() hands it back to the caller.
 *
 * ARFA 1.3: P2 (the byte stage of a message). Specification 4.8.1: final PSR-7
 * adapter; the getX() methods and __toString() are the PSR-7 contract.
 *
 * Preconditions: pass an open stream resource or omit it for an empty stream
 * (InvalidMessageException 1710). Operations on a detached stream, or
 * ones the mode does not allow, throw StreamException (1730 to 1734).
 *
 * Thread-safety: holds a resource; use it from one fiber at a time.
 *
 * Side effects: small strings stay in memory until a resource is needed.
 * Whole reads mark EOF. Partial I/O, metadata and detach materialize a
 * php://temp stream with the same cursor. Large inputs use it immediately.
 * Reads, writes and seeks move the stream position;
 * close() and the destructor close the resource.
 *
 * Example:
 *
 * ```php
 * use KaririCode\Http\Core\Message\Stream;
 *
 * $body = Stream::fromString('{"total":1990}');
 *
 * assert($body->getSize() === 14);
 * assert($body->read(8) === '{"total"');
 * assert($body->getContents() === ':1990}');
 * assert((string) $body === '{"total":1990}');
 * ```
 *
 * References: PSR-7 StreamInterface; PHP manual, fopen() modes; ADR-001.
 *
 * @see https://www.php.net/manual/en/function.fopen.php
 *
 * @api
 */
final class Stream implements StreamInterface
{
    private const int INLINE_LIMIT = 65536;

    // null means either resource-backed or closed. Empty string is a live body.
    private ?string $inline = null;

    private bool $consumed = false;

    /** @var resource|null */
    private mixed $resource = null;

    private ?int $size = null;

    private bool $seekable;

    private bool $readable;

    private bool $writable;

    public function __construct(mixed $resource = null)
    {
        if (func_num_args() === 0) {
            $this->inline = '';
            $this->seekable = true;
            $this->readable = true;
            $this->writable = true;

            return;
        }

        if (!is_resource($resource) || get_resource_type($resource) !== 'stream') {
            throw InvalidStreamResourceException::notAnOpenStream();
        }

        $meta = stream_get_meta_data($resource);
        $both = str_contains($meta['mode'], '+');
        $access = substr($meta['mode'], 0, 1);
        $this->resource = $resource;
        $this->seekable = $meta['seekable'];
        $this->readable = $both || $access === 'r';
        $this->writable = $both || in_array($access, ['w', 'a', 'x', 'c'], true);
    }

    public static function fromString(string $content): self
    {
        $stream = new self();
        $stream->inline = $content;

        if (strlen($content) > self::INLINE_LIMIT) {
            $stream->materialize();
        }

        return $stream;
    }

    public static function empty(): self
    {
        return new self();
    }

    public function __destruct()
    {
        $this->close();
    }

    /** The whole stream from the start; '' when it cannot be read (PSR-7 §3.4). */
    #[\Override]
    public function __toString(): string
    {
        if ($this->inline !== null) {
            $this->consumed = true;

            return $this->inline;
        }

        try {
            if ($this->seekable) {
                $this->rewind();
            }

            return $this->getContents();
        } catch (StreamException) {
            return '';
        }
    }

    #[\Override]
    public function close(): void
    {
        $this->inline = null;
        $resource = $this->detach();

        if (is_resource($resource)) {
            fclose($resource);
        }
    }

    /**
     * @return resource|null
     */
    #[\Override]
    public function detach()
    {
        if ($this->inline !== null) {
            $this->materialize();
        }

        $resource = $this->resource;
        $this->resource = null;
        $this->size = null;
        $this->seekable = false;
        $this->readable = false;
        $this->writable = false;

        return $resource;
    }

    #[\Override]
    public function getSize(): ?int
    {
        if ($this->inline !== null) {
            return strlen($this->inline);
        }

        if ($this->resource === null) {
            return null;
        }

        if ($this->size === null) {
            $stats = fstat($this->resource);
            $this->size = $stats === false ? null : $stats['size'];
        }

        return $this->size;
    }

    #[\Override]
    public function tell(): int
    {
        if ($this->inline !== null) {
            return $this->consumed ? strlen($this->inline) : 0;
        }

        $position = ftell($this->attached());

        return $position === false ? throw StreamOperationFailedException::tellFailed() : $position;
    }

    #[\Override]
    public function eof(): bool
    {
        if ($this->inline !== null) {
            return $this->consumed;
        }

        return $this->resource === null || feof($this->resource);
    }

    #[\Override]
    public function isSeekable(): bool
    {
        return $this->seekable;
    }

    #[\Override]
    public function seek(int $offset, int $whence = SEEK_SET): void
    {
        $resource = $this->attached();

        if (!$this->seekable) {
            throw StreamNotSeekableException::cannotSeek();
        }

        if (fseek($resource, $offset, $whence) === -1) {
            throw StreamOperationFailedException::seekFailed();
        }
    }

    #[\Override]
    public function rewind(): void
    {
        if ($this->inline !== null) {
            $this->consumed = false;

            return;
        }

        $this->seek(0);
    }

    #[\Override]
    public function isWritable(): bool
    {
        return $this->writable;
    }

    #[\Override]
    public function write(string $string): int
    {
        $resource = $this->attached();

        if (!$this->writable) {
            throw StreamNotWritableException::cannotWrite();
        }

        $this->size = null;
        $written = Silently::run(static fn(): int|false => fwrite($resource, $string));

        return $written === false ? throw StreamOperationFailedException::writeFailed() : $written;
    }

    #[\Override]
    public function isReadable(): bool
    {
        return $this->readable;
    }

    /** Up to $length bytes; '' for a length of 0. */
    #[\Override]
    public function read(int $length): string
    {
        $resource = $this->attached();

        if (!$this->readable) {
            throw StreamNotReadableException::cannotRead();
        }

        if ($length < 0) {
            throw StreamOperationFailedException::readFailed();
        }

        if ($length === 0) {
            return '';
        }

        $data = Silently::run(static fn(): string|false => fread($resource, $length));

        return $data === false ? throw StreamOperationFailedException::readFailed() : $data;
    }

    #[\Override]
    public function getContents(): string
    {
        if ($this->inline !== null) {
            $contents = $this->consumed ? '' : $this->inline;
            $this->consumed = true;

            return $contents;
        }

        $resource = $this->attached();

        if (!$this->readable) {
            throw StreamNotReadableException::cannotRead();
        }

        $contents = stream_get_contents($resource);

        return $contents === false ? throw StreamOperationFailedException::contentsUnreadable() : $contents;
    }

    #[\Override]
    public function getMetadata(?string $key = null): mixed
    {
        if ($this->inline !== null) {
            $this->materialize();
        }

        if ($this->resource === null) {
            return $key === null ? [] : null;
        }

        $meta = stream_get_meta_data($this->resource);

        return $key === null ? $meta : ($meta[$key] ?? null);
    }

    private function materialize(): void
    {
        $content = $this->inline ?? '';
        $resource = fopen('php://temp', 'r+');

        if ($resource === false) {
            throw StreamOpenFailedException::notOpened('php://temp');
        }

        if ($content !== '' && Silently::run(static fn(): int|false => fwrite($resource, $content)) !== strlen($content)) {
            fclose($resource);

            throw StreamOperationFailedException::writeFailed();
        }

        if ($this->consumed) {
            // A write leaves the cursor at the end but does not set the EOF flag.
            fread($resource, 1);
        } else {
            rewind($resource);
        }

        $this->resource = $resource;
        $this->inline = null;
    }

    /**
     * @return resource
     */
    private function attached(): mixed
    {
        if ($this->inline !== null) {
            $this->materialize();
        }

        return $this->resource ?? throw StreamDetachedException::afterDetach();
    }
}
