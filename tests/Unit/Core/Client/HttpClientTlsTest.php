<?php

declare(strict_types=1);

namespace KaririCode\Http\Tests\Unit\Core\Client;

use KaririCode\Http\Core\Client\HttpClient;
use KaririCode\Http\Core\Message\Request;
use KaririCode\Http\Core\Message\Stream;
use KaririCode\Http\Core\Message\Uri;
use KaririCode\Http\Exception\NetworkFailureException;
use KaririCode\Http\Tests\Support\LoopbackServer;
use KaririCode\Http\Tests\Support\TestCertificate;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

#[CoversClass(HttpClient::class)]
final class HttpClientTlsTest extends TestCase
{
    /** Lets OpenSSL speak TLS 1.0 and 1.1, which its own security level refuses on most systems. */
    private const string ANY_AGE = 'DEFAULT@SECLEVEL=0';

    /** TLS 1.2 suites a P-256 certificate can serve: one authenticates while it encrypts, the other does not. */
    private const string AEAD = 'ECDHE-ECDSA-AES256-GCM-SHA384';
    private const string CBC = 'ECDHE-ECDSA-AES128-SHA256';

    private string $bundle;
    private string $trust;
    private string $unrelatedTrust;
    private LoopbackServer $server;

    protected function setUp(): void
    {
        $certificate = TestCertificate::create(['commonName' => 'localhost']);
        $this->bundle = self::certificateFile($certificate->tlsBundle());
        $this->trust = self::certificateFile($certificate->pem);
        $this->unrelatedTrust = self::certificateFile(TestCertificate::create(['commonName' => 'unrelated'])->pem);
        $this->server = LoopbackServer::start($this->bundle);
    }

    protected function tearDown(): void
    {
        if (isset($this->server)) {
            $this->server->stop();
        }

        foreach ([$this->bundle ?? '', $this->trust ?? '', $this->unrelatedTrust ?? ''] as $path) {
            if ($path !== '') {
                unlink($path);
            }
        }
    }

    #[Test]
    public function aTrustedCertificateForTheRequestedHostIsAccepted(): void
    {
        $url = str_replace('127.0.0.1', 'localhost', $this->server->url('/http10'));

        self::assertSame('200 ok', self::probe($url, $this->trust));
    }

    #[Test]
    #[Group('fail-closed')]
    public function anUntrustedCertificateIsRefused(): void
    {
        $url = str_replace('127.0.0.1', 'localhost', $this->server->url('/http10'));

        self::assertSame('200 ok', self::probe($url, $this->trust));
        self::assertSame('refused', self::probe($url, $this->unrelatedTrust));
    }

    #[Test]
    #[Group('fail-closed')]
    public function aTrustedCertificateForAnotherHostIsRefused(): void
    {
        $url = str_replace('127.0.0.1', 'localhost', $this->server->url('/http10'));
        self::assertSame('200 ok', self::probe($url, $this->trust));
        self::assertSame('refused', self::probe($this->server->url('/http10'), $this->trust));
    }

    #[Test]
    #[Group('fail-closed')]
    public function aRefusedCertificateSaysWhyWithoutTheUrl(): void
    {
        $failure = self::refusal(new HttpClient(timeout: 3.0), $this->server->url('/private?token=secret'), $this->unrelatedTrust);

        self::assertSame('[HTTP_1781] The client could not connect to the server.', $failure->getMessage());
        self::assertStringContainsString('certificate verify failed; ', $failure->cause);
        self::assertStringEndsWith('operation failed', $failure->cause);
        self::assertDoesNotMatchRegularExpression('/[\x00-\x1F\x7F]|fopen|127\.0\.0\.1|secret/', $failure->cause);
    }

    #[Test]
    public function theLatestProtocolIsPreferred(): void
    {
        self::assertStringStartsWith('TLSv1.3 ', self::answer(new HttpClient(timeout: 3.0), $this->local('/tls'), $this->trust));
    }

    #[Test]
    #[Group('fail-closed')]
    public function aServerThatSpeaksNothingAboveTls11IsRefused(): void
    {
        $this->restart(STREAM_CRYPTO_METHOD_TLSv1_1_SERVER, self::ANY_AGE);
        $url = $this->local('/tls');
        $php = stream_context_create(['ssl' => ['cafile' => $this->trust, 'ciphers' => self::ANY_AGE]]);

        self::assertStringStartsWith('TLSv1.1 ', (string) file_get_contents($url, false, $php), 'PHP alone does connect');
        self::refusal(new HttpClient(timeout: 3.0, cipherList: self::ANY_AGE), $url, $this->trust);
    }

    #[Test]
    #[Group('fail-closed')]
    public function aServerWithoutARecommendedSuiteIsRefusedUnlessTheCallerNamesItsSuites(): void
    {
        $this->restart(STREAM_CRYPTO_METHOD_TLSv1_2_SERVER, self::CBC);
        $url = $this->local('/tls');

        self::refusal(new HttpClient(timeout: 3.0), $url, $this->trust);
        self::refusal(new HttpClient(timeout: 3.0, cipherList: self::AEAD), $url, $this->trust);
        self::assertSame('TLSv1.2 ' . self::CBC, self::answer(new HttpClient(timeout: 3.0, cipherList: self::AEAD . ':' . self::CBC), $url, $this->trust));
        self::assertSame('TLSv1.2 ' . self::CBC, self::answer(new HttpClient(timeout: 3.0, cipherList: null), $url, $this->trust), "PHP's own list");
    }

    #[Test]
    #[Group('fail-closed')]
    public function aConnectionResetWhileTheBodyArrivesIsNeverAShorterAnswer(): void
    {
        $unread = new Stream();
        $unread->write(str_repeat('x', 200_000));
        $failure = self::refusal(new HttpClient(timeout: 3.0), $this->local('/reset'), $this->trust, new Request('POST', '/', ['Content-Type' => 'text/plain'], $unread));

        self::assertSame('[HTTP_1781] The connection closed before the whole response body arrived.', $failure->getMessage());
    }

    /** The URL of a path under the name the certificate carries. */
    private function local(string $path): string
    {
        return str_replace('127.0.0.1', 'localhost', $this->server->url($path));
    }

    private function restart(int $protocols, string $ciphers): void
    {
        $this->server->stop();
        $this->server = LoopbackServer::start($this->bundle, $protocols, $ciphers);
    }

    private static function answer(HttpClient $client, string $url, string $trust, Request $request = new Request('GET', '/')): string
    {
        return self::trusting($trust, static fn(): string => (string) $client->sendRequest($request->withUri(new Uri($url)))->getBody());
    }

    private static function refusal(HttpClient $client, string $url, string $trust, Request $request = new Request('GET', '/')): NetworkFailureException
    {
        try {
            $answer = self::answer($client, $url, $trust, $request);
        } catch (NetworkFailureException $failure) {
            return $failure;
        }

        self::fail('The client returned an answer: ' . $answer);
    }

    /**
     * Runs the request with $trust as the trust store of this process: OpenSSL reads the variable at every connection.
     *
     * @param \Closure(): string $request
     */
    private static function trusting(string $trust, \Closure $request): string
    {
        self::assertSame('', ini_get('openssl.cafile'), 'a trust store in php.ini would win over SSL_CERT_FILE');
        $before = getenv('SSL_CERT_FILE');
        putenv('SSL_CERT_FILE=' . $trust);

        try {
            return $request();
        } finally {
            putenv($before === false ? 'SSL_CERT_FILE' : 'SSL_CERT_FILE=' . $before);
        }
    }

    private static function certificateFile(string $contents): string
    {
        $path = tempnam(sys_get_temp_dir(), 'kariricode-http-tls');
        if ($path === false) {
            throw new \RuntimeException('Could not allocate a TLS fixture file.');
        }

        if (file_put_contents($path, $contents) === false) {
            unlink($path);

            throw new \RuntimeException('Could not write a TLS fixture file.');
        }

        return $path;
    }

    private static function probe(string $url, string $trust): string
    {
        $process = proc_open(
            [PHP_BINARY, '-d', 'openssl.cafile=' . $trust, dirname(__DIR__, 3) . '/Support/tls-client-probe.php', $url],
            [0 => ['file', '/dev/null', 'r'], 1 => ['pipe', 'w'], 2 => ['file', '/dev/null', 'w']],
            $pipes,
        );
        if ($process === false) {
            throw new \RuntimeException('Could not start the TLS client probe.');
        }

        $answer = stream_get_contents($pipes[1]);
        fclose($pipes[1]);
        self::assertSame(0, proc_close($process));
        self::assertIsString($answer);

        return $answer;
    }
}
