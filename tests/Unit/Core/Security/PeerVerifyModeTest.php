<?php

declare(strict_types=1);

namespace KaririCode\Http\Tests\Unit\Core\Security;

use KaririCode\Http\Core\Security\PeerVerifyMode;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

#[CoversClass(PeerVerifyMode::class)]
final class PeerVerifyModeTest extends TestCase
{
    #[Test]
    public function noneDoesNotVerifyPeer(): void
    {
        self::assertFalse(PeerVerifyMode::None->verifyPeer());
        self::assertFalse(PeerVerifyMode::None->requireClientCert());
    }

    #[Test]
    public function optionalVerifiesPeerButDoesNotRequire(): void
    {
        self::assertTrue(PeerVerifyMode::Optional->verifyPeer());
        self::assertFalse(PeerVerifyMode::Optional->requireClientCert());
    }

    #[Test]
    public function requireVerifiesAndRequires(): void
    {
        self::assertTrue(PeerVerifyMode::Require->verifyPeer());
        self::assertTrue(PeerVerifyMode::Require->requireClientCert());
    }

    #[Test]
    public function allCasesExist(): void
    {
        $cases = PeerVerifyMode::cases();

        self::assertCount(3, $cases);
        self::assertContains(PeerVerifyMode::None, $cases);
        self::assertContains(PeerVerifyMode::Optional, $cases);
        self::assertContains(PeerVerifyMode::Require, $cases);
    }
}
