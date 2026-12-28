<?php

declare(strict_types=1);

namespace KaririCode\Http\Tests\Unit\Core\Client;

use KaririCode\Http\Core\Client\HttpClient;
use KaririCode\Http\Tests\Support\LoopbackServer;
use KaririCode\Http\Tests\Support\TestCertificate;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

#[CoversClass(HttpClient::class)]
final class HttpClientTlsTest extends TestCase
{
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
