<?php

declare(strict_types=1);

namespace KaririCode\Http\Core\Security;

use KaririCode\Http\Exception\InvalidFingerprintException;
use KaririCode\Http\Exception\InvalidTrustedProxyException;
use KaririCode\Http\Exception\InvalidVerifyDepthException;

/**
 * TLS settings for a server and its client-certificate policy: the
 * server's certificate and key, the CA that signs client certificates,
 * the verify mode and depth, the TLS 1.2 suites (`cipherList`) and those of
 * TLS 1.3 (`cipherSuites`), an optional allow-list of subject DNs, pinned
 * SHA-256 fingerprints, and the reverse proxies whose X-SSL-Client-* headers
 * may be believed. Without trusted proxies only the
 * TLS variables of the web server count (SSL_CLIENT_*), which a client
 * cannot set (ADR-007).
 *
 * ARFA 1.3: P1 (immutable; with*() returns a new configuration). Specification
 * 4.8.1: final readonly Value Object, validated on construction.
 *
 * Preconditions: $verifyDepth ≥ 1 (InvalidConfigurationException 1765);
 * each trusted proxy is an IPv4 or IPv6 address or CIDR range (1763).
 * $allowedDns use the format the web server reports (RFC 4514 for nginx,
 * the OpenSSL one-line format for Apache by default). A PHP stream takes no
 * $cipherSuites: it has no option for them, so only a server of another kind
 * that reads this configuration applies them.
 *
 * Thread-safety: immutable; safe to share.
 *
 * Side effects: none.
 *
 * Example:
 *
 * ```php
 * use KaririCode\Http\Core\Security\TlsConfiguration;
 *
 * $tls = TlsConfiguration::mutual('server.pem', 'server.key', 'clients-ca.pem')
 *     ->withTrustedProxies(['10.0.0.0/8'])
 *     ->withTrustedFingerprints([strtoupper(hash('sha256', 'the certificate'))]);
 *
 * assert($tls->isMutualTls() && $tls->isTrustedProxy('10.0.0.5'));
 * assert($tls->isFingerprintTrusted(hash('sha256', 'the certificate')));
 * assert($tls->toStreamContextOptions()['verify_peer'] === true);
 * ```
 *
 * References: PHP manual, SSL context options; RFC 8446; RFC 8996 (no TLS
 * 1.0 or 1.1); RFC 9325 §4.2 (suites); RFC 4514 (DN strings); OWASP ASVS 5.0
 * V12.1.1 and V12.1.2; ADR-007; ADR-013.
 *
 * @see https://www.php.net/manual/en/context.ssl.php
 *
 * @api
 */
final readonly class TlsConfiguration
{
    /**
     * The TLS 1.2 suites RFC 9325 §4.2 recommends, and the same with
     * ChaCha20-Poly1305: forward secrecy and authenticated encryption in all
     * of them, the strongest first.
     */
    public const string RECOMMENDED_CIPHERS = 'ECDHE+AESGCM:ECDHE+CHACHA20:@STRENGTH';

    /**
     * @param list<string> $allowedDns          subject DNs allowed; empty allows any verified one
     * @param list<string> $trustedFingerprints pinned SHA-256 fingerprints, with or without colons (1769 for anything else)
     * @param list<string> $trustedProxies      addresses or CIDR ranges whose X-SSL-Client-* headers count
     */
    public function __construct(
        public ?string $certFile = null,
        public ?string $keyFile = null,
        public ?string $caFile = null,
        public ?string $caPath = null,
        public PeerVerifyMode $peerVerifyMode = PeerVerifyMode::None,
        public int $verifyDepth = 10,
        public ?string $cipherList = null,
        public ?string $cipherSuites = null,
        public array $allowedDns = [],
        public array $trustedFingerprints = [],
        public array $trustedProxies = [],
    ) {
        if ($verifyDepth < 1) {
            throw InvalidVerifyDepthException::belowOne();
        }

        foreach ($trustedProxies as $proxy) {
            if (NetworkRange::parse($proxy) === null) {
                throw InvalidTrustedProxyException::malformed($proxy);
            }
        }

        foreach ($trustedFingerprints as $fingerprint) {
            if (preg_match('/\A(?:[0-9A-Fa-f]{2}[: ]?){32}\z/', $fingerprint) !== 1) {
                throw InvalidFingerprintException::notSha256($fingerprint);
            }
        }
    }

    public static function serverOnly(string $certFile, string $keyFile): self
    {
        return new self(certFile: $certFile, keyFile: $keyFile);
    }

    public static function mutual(string $certFile, string $keyFile, string $caFile): self
    {
        return new self(certFile: $certFile, keyFile: $keyFile, caFile: $caFile, peerVerifyMode: PeerVerifyMode::Require);
    }

    public static function optionalClient(string $certFile, string $keyFile, string $caFile): self
    {
        return new self(certFile: $certFile, keyFile: $keyFile, caFile: $caFile, peerVerifyMode: PeerVerifyMode::Optional);
    }

    public function withPeerVerifyMode(PeerVerifyMode $mode): self
    {
        return new self(certFile: $this->certFile, keyFile: $this->keyFile, caFile: $this->caFile, caPath: $this->caPath, peerVerifyMode: $mode, verifyDepth: $this->verifyDepth, cipherList: $this->cipherList, cipherSuites: $this->cipherSuites, allowedDns: $this->allowedDns, trustedFingerprints: $this->trustedFingerprints, trustedProxies: $this->trustedProxies);
    }

    public function withVerifyDepth(int $depth): self
    {
        return new self(certFile: $this->certFile, keyFile: $this->keyFile, caFile: $this->caFile, caPath: $this->caPath, peerVerifyMode: $this->peerVerifyMode, verifyDepth: $depth, cipherList: $this->cipherList, cipherSuites: $this->cipherSuites, allowedDns: $this->allowedDns, trustedFingerprints: $this->trustedFingerprints, trustedProxies: $this->trustedProxies);
    }

    public function withCipherList(string $cipherList): self
    {
        return new self(certFile: $this->certFile, keyFile: $this->keyFile, caFile: $this->caFile, caPath: $this->caPath, peerVerifyMode: $this->peerVerifyMode, verifyDepth: $this->verifyDepth, cipherList: $cipherList, cipherSuites: $this->cipherSuites, allowedDns: $this->allowedDns, trustedFingerprints: $this->trustedFingerprints, trustedProxies: $this->trustedProxies);
    }

    public function withCipherSuites(string $cipherSuites): self
    {
        return new self(certFile: $this->certFile, keyFile: $this->keyFile, caFile: $this->caFile, caPath: $this->caPath, peerVerifyMode: $this->peerVerifyMode, verifyDepth: $this->verifyDepth, cipherList: $this->cipherList, cipherSuites: $cipherSuites, allowedDns: $this->allowedDns, trustedFingerprints: $this->trustedFingerprints, trustedProxies: $this->trustedProxies);
    }

    /**
     * @param list<string> $dns
     */
    public function withAllowedDns(array $dns): self
    {
        return new self(certFile: $this->certFile, keyFile: $this->keyFile, caFile: $this->caFile, caPath: $this->caPath, peerVerifyMode: $this->peerVerifyMode, verifyDepth: $this->verifyDepth, cipherList: $this->cipherList, cipherSuites: $this->cipherSuites, allowedDns: $dns, trustedFingerprints: $this->trustedFingerprints, trustedProxies: $this->trustedProxies);
    }

    /**
     * @param list<string> $fingerprints
     */
    public function withTrustedFingerprints(array $fingerprints): self
    {
        return new self(certFile: $this->certFile, keyFile: $this->keyFile, caFile: $this->caFile, caPath: $this->caPath, peerVerifyMode: $this->peerVerifyMode, verifyDepth: $this->verifyDepth, cipherList: $this->cipherList, cipherSuites: $this->cipherSuites, allowedDns: $this->allowedDns, trustedFingerprints: $fingerprints, trustedProxies: $this->trustedProxies);
    }

    /**
     * @param list<string> $proxies
     */
    public function withTrustedProxies(array $proxies): self
    {
        return new self(certFile: $this->certFile, keyFile: $this->keyFile, caFile: $this->caFile, caPath: $this->caPath, peerVerifyMode: $this->peerVerifyMode, verifyDepth: $this->verifyDepth, cipherList: $this->cipherList, cipherSuites: $this->cipherSuites, allowedDns: $this->allowedDns, trustedFingerprints: $this->trustedFingerprints, trustedProxies: $proxies);
    }

    public function isMutualTls(): bool
    {
        return $this->peerVerifyMode !== PeerVerifyMode::None && $this->caFile !== null;
    }

    public function hasServerCertificate(): bool
    {
        return $this->certFile !== null && $this->keyFile !== null;
    }

    public function hasDnRestriction(): bool
    {
        return $this->allowedDns !== [];
    }

    public function hasFingerprintPinning(): bool
    {
        return $this->trustedFingerprints !== [];
    }

    public function isDnAllowed(string $subjectDn): bool
    {
        return $this->allowedDns === [] || in_array($subjectDn, $this->allowedDns, true);
    }

    /** Compares hex digits only, case-insensitively; colons and spaces are layout. */
    public function isFingerprintTrusted(string $sha256Fingerprint): bool
    {
        if ($this->trustedFingerprints === []) {
            return true;
        }

        $candidate = self::hexOnly($sha256Fingerprint);

        foreach ($this->trustedFingerprints as $trusted) {
            if ($candidate !== '' && hash_equals(self::hexOnly($trusted), $candidate)) {
                return true;
            }
        }

        return false;
    }

    /** True when $address, the peer of the TCP connection, is one of the trusted proxies. */
    public function isTrustedProxy(string $address): bool
    {
        foreach ($this->trustedProxies as $proxy) {
            if (NetworkRange::parse($proxy)?->contains($address) === true) {
                return true;
            }
        }

        return false;
    }

    /**
     * Options for stream_context_create(['ssl' => ...]) on a server socket,
     * which then speaks TLS 1.2 or later, over 1.2 with the recommended suites
     * unless $cipherList names others; PHP alone would take TLS 1.0 and more.
     *
     * @return array<string, bool|int|string>
     */
    public function toStreamContextOptions(): array
    {
        $options = [
            'min_proto_version' => STREAM_CRYPTO_PROTO_TLSv1_2,
            'ciphers' => $this->cipherList ?? self::RECOMMENDED_CIPHERS,
            'verify_peer' => $this->peerVerifyMode->verifyPeer(),
            'verify_depth' => $this->verifyDepth,
            'allow_self_signed' => false,
            'capture_peer_cert' => $this->peerVerifyMode->verifyPeer(),
        ];

        $optional = [
            'local_cert' => $this->certFile,
            'local_pk' => $this->keyFile,
            'cafile' => $this->caFile,
            'capath' => $this->caPath,
        ];

        return $options + array_filter($optional, static fn(?string $value): bool => $value !== null);
    }

    private static function hexOnly(string $fingerprint): string
    {
        return strtolower((string) preg_replace('/[^0-9A-Fa-f]/', '', $fingerprint));
    }
}
