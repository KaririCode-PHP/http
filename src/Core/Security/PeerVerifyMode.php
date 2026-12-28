<?php

declare(strict_types=1);

namespace KaririCode\Http\Core\Security;

/**
 * How a server treats client certificates: None never asks for one,
 * Optional asks and accepts a client without one, Require refuses a client
 * without a verified certificate. It decides PHP's verify_peer option and
 * whether ClientCertificateMiddleware answers 403 when no certificate
 * arrives.
 *
 * ARFA 1.3: P1 (immutable cases). Specification 4.8.1: pure enum.
 *
 * Preconditions: none.
 *
 * Thread-safety: enum cases are immutable.
 *
 * Side effects: none.
 *
 * Example:
 *
 * ```php
 * use KaririCode\Http\Core\Security\PeerVerifyMode;
 *
 * assert(PeerVerifyMode::Require->requireClientCert());
 * assert(PeerVerifyMode::Optional->verifyPeer());
 * assert(!PeerVerifyMode::Optional->requireClientCert());
 * ```
 *
 * References: PHP manual, SSL context options; RFC 8446 §4.3.2
 * (CertificateRequest); ADR-007.
 *
 * @see https://www.php.net/manual/en/context.ssl.php
 *
 * @api
 */
enum PeerVerifyMode
{
    case None;

    case Optional;

    case Require;

    public function verifyPeer(): bool
    {
        return $this !== self::None;
    }

    public function requireClientCert(): bool
    {
        return $this === self::Require;
    }
}
