<?php

declare(strict_types=1);

namespace KaririCode\Http\Tests\Unit\Exception;

use KaririCode\Exception\CodeBlock;
use KaririCode\Http\Exception\HttpCode;
use KaririCode\Http\Exception\InvalidConfigurationException;
use KaririCode\Http\Exception\InvalidHeaderNameException;
use KaririCode\Http\Exception\InvalidHostException;
use KaririCode\Http\Exception\InvalidMessageException;
use KaririCode\Http\Exception\InvalidStatusCodeException;
use KaririCode\Http\Exception\InvalidUriException;
use KaririCode\Http\Exception\StreamException;
use KaririCode\Http\Exception\StreamNotSeekableException;
use KaririCode\Http\Exception\StreamOperationFailedException;
use KaririCode\Http\Exception\UnresolvableMiddlewareException;
use KaririCode\Http\Exception\UploadedFileException;
use KaririCode\Http\Exception\UploadMoveFailedException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * The catalogue as a whole (ADR-009): every code sits in the block of the
 * registry, the bases keep the SPL types PSR-7 asks for, so a catch of the
 * 5.x names and of the PSR-7 types keeps working, and a quoted identifier
 * cannot break a log line.
 */
#[CoversClass(InvalidConfigurationException::class)]
#[CoversClass(InvalidMessageException::class)]
#[CoversClass(InvalidUriException::class)]
#[CoversClass(StreamException::class)]
#[CoversClass(UploadedFileException::class)]
final class ExceptionCatalogueTest extends TestCase
{
    #[Test]
    public function everyCodeSitsInTheHttpBlock(): void
    {
        self::assertSame('HTTP', HttpCode::prefix());
        self::assertEquals(new CodeBlock(1700, 1799), HttpCode::block());

        foreach (HttpCode::cases() as $code) {
            self::assertTrue(HttpCode::block()->contains($code->value), $code->name);
        }
    }

    #[Test]
    public function theBasesKeepTheSplTypesOfPsr7(): void
    {
        $header = InvalidHeaderNameException::notAToken();
        $status = InvalidStatusCodeException::outOfRange();
        $host   = InvalidHostException::malformed();
        $seek   = StreamNotSeekableException::cannotSeek();
        $read   = StreamOperationFailedException::readFailed();
        $move   = UploadMoveFailedException::notMoved();

        self::assertInstanceOf(InvalidMessageException::class, $header);
        self::assertInstanceOf(\InvalidArgumentException::class, $header);
        self::assertInstanceOf(InvalidMessageException::class, $status);
        self::assertInstanceOf(\InvalidArgumentException::class, $status);
        self::assertInstanceOf(InvalidUriException::class, $host);
        self::assertInstanceOf(\InvalidArgumentException::class, $host);
        self::assertInstanceOf(StreamException::class, $seek);
        self::assertInstanceOf(\RuntimeException::class, $seek);
        self::assertInstanceOf(StreamException::class, $read);
        self::assertInstanceOf(\RuntimeException::class, $read);
        self::assertInstanceOf(UploadedFileException::class, $move);
        self::assertInstanceOf(\RuntimeException::class, $move);
    }

    #[Test]
    public function controlCharactersInAQuotedIdentifierAreEscaped(): void
    {
        $exception = UnresolvableMiddlewareException::notPsr15("auth\r\nX-Injected: 1");

        self::assertStringNotContainsString("\n", $exception->getMessage());
        self::assertStringContainsString('"auth\r\nX-Injected: 1"', $exception->getMessage());
        self::assertInstanceOf(InvalidConfigurationException::class, $exception);
    }
}
