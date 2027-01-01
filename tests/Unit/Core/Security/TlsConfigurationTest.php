<?php

declare(strict_types=1);

namespace KaririCode\Http\Tests\Unit\Core\Security;

use KaririCode\Http\Core\Security\NetworkRange;
use KaririCode\Http\Core\Security\PeerVerifyMode;
use KaririCode\Http\Core\Security\TlsConfiguration;
use KaririCode\Http\Exception\HttpCode;
use KaririCode\Http\Exception\InvalidConfigurationException;
use KaririCode\Http\Exception\InvalidFingerprintException;
use KaririCode\Http\Exception\InvalidTrustedProxyException;
use KaririCode\Http\Tests\Support\TestCertificate;
use KaririCode\Http\Tests\Support\TlsHandshake;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

#[CoversClass(TlsConfiguration::class)]
#[CoversClass(NetworkRange::class)]
#[CoversClass(PeerVerifyMode::class)]
final class TlsConfigurationTest extends TestCase
{
    /** hash('sha256', 'certificate') */
    private const string PIN = '03d66dd08835c1ca3f128cceacd1f31ac94163096b20f445ae84285bc0832d72';

    // ── Defaults ─────────────────────────────────────────────────────────

    #[Test]
    public function defaultsAreDisabled(): void
    {
        $config = new TlsConfiguration();

        self::assertNull($config->certFile);
        self::assertNull($config->keyFile);
        self::assertNull($config->caFile);
        self::assertNull($config->caPath);
        self::assertSame(PeerVerifyMode::None, $config->peerVerifyMode);
        self::assertSame(10, $config->verifyDepth);
        self::assertFalse($config->isMutualTls());
        self::assertFalse($config->hasServerCertificate());
    }

    // ── Static Factories ─────────────────────────────────────────────────

    #[Test]
    public function serverOnlyFactory(): void
    {
        $config = TlsConfiguration::serverOnly('/cert.pem', '/key.pem');

        self::assertSame('/cert.pem', $config->certFile);
        self::assertSame('/key.pem', $config->keyFile);
        self::assertNull($config->caFile);
        self::assertSame(PeerVerifyMode::None, $config->peerVerifyMode);
        self::assertTrue($config->hasServerCertificate());
        self::assertFalse($config->isMutualTls());
    }

    #[Test]
    public function mutualFactory(): void
    {
        $config = TlsConfiguration::mutual('/cert.pem', '/key.pem', '/ca.pem');

        self::assertSame('/cert.pem', $config->certFile);
        self::assertSame('/key.pem', $config->keyFile);
        self::assertSame('/ca.pem', $config->caFile);
        self::assertSame(PeerVerifyMode::Require, $config->peerVerifyMode);
        self::assertTrue($config->isMutualTls());
        self::assertTrue($config->hasServerCertificate());
    }

    #[Test]
    public function optionalClientFactory(): void
    {
        $config = TlsConfiguration::optionalClient('/cert.pem', '/key.pem', '/ca.pem');

        self::assertSame(PeerVerifyMode::Optional, $config->peerVerifyMode);
        self::assertTrue($config->isMutualTls());
    }

    // ── Wither Methods ───────────────────────────────────────────────────

    #[Test]
    public function withPeerVerifyModeReturnsNewInstance(): void
    {
        $original = new TlsConfiguration();
        $modified = $original->withPeerVerifyMode(PeerVerifyMode::Require);

        self::assertNotSame($original, $modified);
        self::assertSame(PeerVerifyMode::None, $original->peerVerifyMode);
        self::assertSame(PeerVerifyMode::Require, $modified->peerVerifyMode);
    }

    #[Test]
    public function withVerifyDepthReturnsNewInstance(): void
    {
        $original = new TlsConfiguration();
        $modified = $original->withVerifyDepth(5);

        self::assertSame(10, $original->verifyDepth);
        self::assertSame(5, $modified->verifyDepth);
    }

    #[Test]
    public function withCipherListReturnsNewInstance(): void
    {
        $original = new TlsConfiguration();
        $modified = $original->withCipherList('ECDHE-RSA-AES256-GCM-SHA384');

        self::assertNull($original->cipherList);
        self::assertSame('ECDHE-RSA-AES256-GCM-SHA384', $modified->cipherList);
    }

    #[Test]
    public function withCipherSuitesReturnsNewInstance(): void
    {
        $original = new TlsConfiguration();
        $modified = $original->withCipherSuites('TLS_AES_256_GCM_SHA384');

        self::assertNull($original->cipherSuites);
        self::assertSame('TLS_AES_256_GCM_SHA384', $modified->cipherSuites);
    }

    #[Test]
    public function withAllowedDnsReturnsNewInstance(): void
    {
        $original = new TlsConfiguration();
        $modified = $original->withAllowedDns(['CN=service-a,O=Acme']);

        self::assertSame([], $original->allowedDns);
        self::assertSame(['CN=service-a,O=Acme'], $modified->allowedDns);
    }

    #[Test]
    public function withTrustedFingerprintsReturnsNewInstance(): void
    {
        $original = new TlsConfiguration();
        $modified = $original->withTrustedFingerprints([self::PIN]);

        self::assertSame([], $original->trustedFingerprints);
        self::assertSame([self::PIN], $modified->trustedFingerprints);
    }

    #[Test]
    public function witherChaining(): void
    {
        $config = TlsConfiguration::mutual('/cert.pem', '/key.pem', '/ca.pem')
            ->withVerifyDepth(3)
            ->withAllowedDns(['CN=api-gw'])
            ->withTrustedFingerprints([self::PIN])
            ->withCipherList('HIGH');

        self::assertSame(3, $config->verifyDepth);
        self::assertSame(['CN=api-gw'], $config->allowedDns);
        self::assertSame([self::PIN], $config->trustedFingerprints);
        self::assertSame('HIGH', $config->cipherList);
        self::assertTrue($config->isMutualTls());
    }

    // ── Query Methods ────────────────────────────────────────────────────

    #[Test]
    public function isDnAllowedWithEmptyList(): void
    {
        $config = new TlsConfiguration();

        self::assertTrue($config->isDnAllowed('CN=anything'));
        self::assertFalse($config->hasDnRestriction());
    }

    #[Test]
    public function isDnAllowedWithRestriction(): void
    {
        $config = (new TlsConfiguration())->withAllowedDns(['CN=service-a,O=Acme', 'CN=service-b,O=Acme']);

        self::assertTrue($config->hasDnRestriction());
        self::assertTrue($config->isDnAllowed('CN=service-a,O=Acme'));
        self::assertTrue($config->isDnAllowed('CN=service-b,O=Acme'));
        self::assertFalse($config->isDnAllowed('CN=evil,O=Hacker'));
    }

    #[Test]
    public function isFingerprintTrustedWithEmptyList(): void
    {
        $config = new TlsConfiguration();

        self::assertTrue($config->isFingerprintTrusted('anything'));
        self::assertFalse($config->hasFingerprintPinning());
    }

    #[Test]
    public function isFingerprintTrustedWithPinning(): void
    {
        $config = (new TlsConfiguration())->withTrustedFingerprints([self::PIN]);

        self::assertTrue($config->hasFingerprintPinning());
        self::assertTrue($config->isFingerprintTrusted(self::PIN));
        self::assertTrue($config->isFingerprintTrusted(strtoupper(self::PIN)));
        self::assertTrue($config->isFingerprintTrusted(implode(':', str_split(self::PIN, 2))));
        self::assertFalse($config->isFingerprintTrusted(hash('sha256', 'another certificate')));
    }

    // ── Stream Context ───────────────────────────────────────────────────

    #[Test]
    public function streamContextWithServerOnly(): void
    {
        $config = TlsConfiguration::serverOnly('/cert.pem', '/key.pem');
        $options = $config->toStreamContextOptions();

        self::assertSame('/cert.pem', $options['local_cert']);
        self::assertSame('/key.pem', $options['local_pk']);
        self::assertFalse($options['verify_peer']);
        self::assertArrayNotHasKey('cafile', $options);
    }

    #[Test]
    public function streamContextWithMutualTls(): void
    {
        $config = TlsConfiguration::mutual('/cert.pem', '/key.pem', '/ca.pem');
        $options = $config->toStreamContextOptions();

        self::assertTrue($options['verify_peer']);
        self::assertSame('/ca.pem', $options['cafile']);
        self::assertSame('/cert.pem', $options['local_cert']);
        self::assertSame(10, $options['verify_depth']);
        self::assertTrue($options['capture_peer_cert']);
    }

    #[Test]
    public function streamContextWithCiphers(): void
    {
        $config = (new TlsConfiguration())->withCipherList('HIGH:!aNULL');
        $options = $config->toStreamContextOptions();

        self::assertSame('HIGH:!aNULL', $options['ciphers']);
    }

    #[Test]
    public function streamContextWithCaPath(): void
    {
        $config = new TlsConfiguration(caPath: '/etc/ssl/certs');
        $options = $config->toStreamContextOptions();

        self::assertSame('/etc/ssl/certs', $options['capath']);
    }

    #[Test]
    public function streamContextOmitsNullFields(): void
    {
        $config = new TlsConfiguration();
        $options = $config->toStreamContextOptions();

        self::assertArrayNotHasKey('local_cert', $options);
        self::assertArrayNotHasKey('local_pk', $options);
        self::assertArrayNotHasKey('cafile', $options);
        self::assertArrayNotHasKey('capath', $options);
        self::assertSame(TlsConfiguration::RECOMMENDED_CIPHERS, $options['ciphers']);
    }

    // ── The handshake of a server with these options ─────────────────────

    #[Test]
    public function aServerPrefersTheLatestProtocol(): void
    {
        self::assertSame('TLSv1.3', self::handshake([])?->protocol);
    }

    #[Test]
    #[Group('fail-closed')]
    public function aServerRefusesAClientBelowTls12(): void
    {
        $old = ['max_proto_version' => STREAM_CRYPTO_PROTO_TLSv1_1, 'ciphers' => 'DEFAULT@SECLEVEL=0'];
        $server = new TlsConfiguration(cipherList: 'DEFAULT@SECLEVEL=0');

        self::assertSame('TLSv1.1', self::handshake($old, $server, floor: false)?->protocol, 'the two ends do speak TLS 1.1 without the floor');
        self::assertNull(self::handshake($old, $server));
        self::assertSame('TLSv1.2', self::handshake(['max_proto_version' => STREAM_CRYPTO_PROTO_TLSv1_2], $server)?->protocol);
    }

    #[Test]
    #[Group('fail-closed')]
    public function theRecommendedSuitesHaveForwardSecrecyAndAuthenticatedEncryptionStrongestFirst(): void
    {
        $tls13 = ['1302', '1303', '1301'];             // AES-256-GCM, ChaCha20-Poly1305, AES-128-GCM
        $aes256 = ['c02c', 'c030'];                    // ECDHE with ECDSA or RSA, AES-256-GCM
        $chacha = ['cca9', 'cca8'];                    // ECDHE with ECDSA or RSA, ChaCha20-Poly1305
        $aes128 = ['c02b', 'c02f'];                    // ECDHE with ECDSA or RSA, AES-128-GCM

        self::assertSame([...$tls13, ...$aes256, ...$chacha, ...$aes128], TlsHandshake::offeredBy(['ciphers' => TlsConfiguration::RECOMMENDED_CIPHERS]));
    }

    #[Test]
    #[Group('fail-closed')]
    public function aServerTakesOtherSuitesOnlyWhenItsConfigurationNamesThem(): void
    {
        $cbc = ['ciphers' => 'ECDHE-ECDSA-AES128-SHA256', 'max_proto_version' => STREAM_CRYPTO_PROTO_TLSv1_2];

        self::assertNull(self::handshake($cbc));
        self::assertSame('ECDHE-ECDSA-AES128-SHA256', self::handshake($cbc, new TlsConfiguration()->withCipherList('HIGH'))?->cipher);
    }

    #[Test]
    public function aServerPrefersTheStrongestSuiteOverTheOrderOfTheClient(): void
    {
        $weakestFirst = ['ciphers' => 'ECDHE-ECDSA-AES128-GCM-SHA256:ECDHE-ECDSA-AES256-GCM-SHA384', 'max_proto_version' => STREAM_CRYPTO_PROTO_TLSv1_2];

        self::assertSame('ECDHE-ECDSA-AES256-GCM-SHA384', self::handshake($weakestFirst)?->cipher);
    }

    /** @param array<string, bool|int|string> $client */
    private static function handshake(array $client, TlsConfiguration $server = new TlsConfiguration(), bool $floor = true): ?TlsHandshake
    {
        $bundle = (string) tempnam(sys_get_temp_dir(), 'kariricode-http-tls');

        try {
            file_put_contents($bundle, TestCertificate::create()->tlsBundle());
            $options = ['local_cert' => $bundle] + $server->toStreamContextOptions();

            return TlsHandshake::between($floor ? $options : array_diff_key($options, ['min_proto_version' => null]), ['verify_peer' => false, 'verify_peer_name' => false] + $client);
        } finally {
            unlink($bundle);
        }
    }

    // ── Validation ───────────────────────────────────────────────────────

    #[Test]
    public function aVerifyDepthBelowOneIsRefused(): void
    {
        self::assertSame(1, (new TlsConfiguration(verifyDepth: 1))->verifyDepth);

        foreach ([static fn(): TlsConfiguration => new TlsConfiguration(verifyDepth: 0), static fn(): TlsConfiguration => (new TlsConfiguration())->withVerifyDepth(-1)] as $build) {
            try {
                $build();
                self::fail('a depth below 1 was accepted');
            } catch (InvalidConfigurationException $e) {
                self::assertSame(HttpCode::InvalidVerifyDepth, $e->errorCode);
            }
        }
    }

    #[Test]
    public function aTrustedProxyMustBeAnAddressOrRange(): void
    {
        try {
            (new TlsConfiguration())->withTrustedProxies(['10.0.0.0/8', 'proxy.internal']);
            self::fail('a host name was accepted as a trusted proxy');
        } catch (InvalidTrustedProxyException $e) {
            self::assertSame(HttpCode::InvalidTrustedProxy, $e->errorCode);
            self::assertSame('proxy.internal', $e->proxy, 'the rejected entry is data, not text of the message (E-047)');
            self::assertStringNotContainsString('proxy.internal', $e->getMessage());
        }
    }

    // ── Trusted proxies ──────────────────────────────────────────────────

    #[Test]
    public function onlyListedPeersAreTrustedProxies(): void
    {
        $config = (new TlsConfiguration())->withTrustedProxies(['10.0.0.0/8', '2001:db8::1']);

        self::assertSame(['10.0.0.0/8', '2001:db8::1'], $config->trustedProxies);
        self::assertTrue($config->isTrustedProxy('10.20.30.40'));
        self::assertTrue($config->isTrustedProxy('2001:db8::1'));
        self::assertFalse($config->isTrustedProxy('11.0.0.1'));
        self::assertFalse($config->isTrustedProxy(''));
        self::assertFalse((new TlsConfiguration())->isTrustedProxy('10.0.0.1'), 'no proxies, no trust');
    }

    #[Test]
    public function everyWitherKeepsTheTrustedProxies(): void
    {
        $config = (new TlsConfiguration())->withTrustedProxies(['10.0.0.1'])
            ->withPeerVerifyMode(PeerVerifyMode::Require)
            ->withVerifyDepth(3)
            ->withCipherList('HIGH')
            ->withCipherSuites('TLS_AES_256_GCM_SHA384')
            ->withAllowedDns(['CN=a'])
            ->withTrustedFingerprints([self::PIN]);

        self::assertSame(['10.0.0.1'], $config->trustedProxies);
        self::assertSame(PeerVerifyMode::Require, $config->peerVerifyMode);
        self::assertSame(3, $config->verifyDepth);
        self::assertSame('HIGH', $config->cipherList);
        self::assertSame('TLS_AES_256_GCM_SHA384', $config->cipherSuites);
        self::assertSame(['CN=a'], $config->allowedDns);
        self::assertSame([self::PIN], $config->trustedFingerprints);
    }

    // ── Fingerprints ─────────────────────────────────────────────────────

    #[Test]
    public function fingerprintsCompareHexDigitsOnly(): void
    {
        $other = hash('sha256', 'another certificate');
        $config = (new TlsConfiguration())->withTrustedFingerprints([strtoupper(implode(':', str_split(self::PIN, 2))), implode(' ', str_split($other, 2))]);

        self::assertTrue($config->isFingerprintTrusted(self::PIN));
        self::assertTrue($config->isFingerprintTrusted($other));
        self::assertFalse($config->isFingerprintTrusted(substr(self::PIN, 0, -1)), 'a prefix is not a match');
        self::assertFalse($config->isFingerprintTrusted(self::PIN . 'aa'), 'a longer value is not a match');
        self::assertFalse($config->isFingerprintTrusted(''), 'a missing fingerprint never matches');
        self::assertFalse($config->isFingerprintTrusted('::'), 'separators alone are not a fingerprint');
    }

    #[Test]
    public function capturingThePeerCertificateFollowsPeerVerification(): void
    {
        self::assertTrue(TlsConfiguration::mutual('/c', '/k', '/ca')->toStreamContextOptions()['capture_peer_cert']);
        self::assertTrue(TlsConfiguration::optionalClient('/c', '/k', '/ca')->toStreamContextOptions()['capture_peer_cert']);
        self::assertFalse(TlsConfiguration::serverOnly('/c', '/k')->toStreamContextOptions()['capture_peer_cert']);
        self::assertFalse(TlsConfiguration::serverOnly('/c', '/k')->toStreamContextOptions()['allow_self_signed']);
    }

    #[Test]
    public function mutualTlsNeedsBothAVerifyModeAndAClientCa(): void
    {
        self::assertFalse((new TlsConfiguration(peerVerifyMode: PeerVerifyMode::Require))->isMutualTls(), 'no CA');
        self::assertFalse((new TlsConfiguration(caFile: '/ca.pem'))->isMutualTls(), 'no verification');
        self::assertTrue((new TlsConfiguration(caFile: '/ca.pem', peerVerifyMode: PeerVerifyMode::Optional))->isMutualTls());
    }

    #[Test]
    public function aServerCertificateNeedsBothCertificateAndKey(): void
    {
        self::assertFalse((new TlsConfiguration(certFile: '/c.pem'))->hasServerCertificate());
        self::assertFalse((new TlsConfiguration(keyFile: '/k.pem'))->hasServerCertificate());
        self::assertTrue((new TlsConfiguration(certFile: '/c.pem', keyFile: '/k.pem'))->hasServerCertificate());
    }

    /** @return iterable<string, array{string}> */
    public static function valuesThatAreNoSha256Digest(): iterable
    {
        yield 'SHA-1, which nginx writes' => [sha1('certificate')];
        yield 'SHA-512' => [hash('sha512', 'certificate')];
        yield 'one digit short' => [substr(self::PIN, 1)];
        yield 'one digit too many' => [self::PIN . 'a'];
        yield 'not hexadecimal' => ['g' . substr(self::PIN, 1)];
        yield 'two separators' => [substr(self::PIN, 0, 2) . '::' . substr(self::PIN, 2)];
        yield 'a line break' => [self::PIN . "\n"];
        yield 'nothing' => [''];
    }

    #[Test]
    #[Group('fail-closed')]
    #[DataProvider('valuesThatAreNoSha256Digest')]
    public function aPinIsASha256Digest(string $pin): void
    {
        try {
            (new TlsConfiguration())->withTrustedFingerprints([self::PIN, $pin]);
            self::fail('the pin was accepted');
        } catch (InvalidFingerprintException $refused) {
            self::assertSame([1769, $pin], [$refused->getCode(), $refused->fingerprint]);
        }
    }
}
