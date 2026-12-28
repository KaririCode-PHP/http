<?php

declare(strict_types=1);

namespace KaririCode\Http\Tests\Support;

/**
 * Runs loopback-server.php on a free port of 127.0.0.1 for the tests that
 * send real requests through HttpClient, and stops it after them.
 */
final class LoopbackServer
{
    /** @var resource the PHP process that serves the port */
    private $process;

    private function __construct(public readonly int $port, private readonly ?string $certificate, int $protocols, string $ciphers)
    {
        $process = proc_open(
            [PHP_BINARY, __DIR__ . '/loopback-server.php', (string) $port, $certificate ?? '', (string) $protocols, $ciphers],
            [0 => ['file', '/dev/null', 'r'], 1 => ['file', '/dev/null', 'w'], 2 => ['file', '/dev/null', 'w']],
            $pipes,
        );

        if (!is_resource($process)) {
            throw new \RuntimeException('The loopback server did not start.');
        }

        $this->process = $process;
    }

    /**
     * @param string|null $certificate the PEM file of a TLS server; null serves plain HTTP
     * @param int         $protocols   the STREAM_CRYPTO_METHOD_* a TLS server speaks; 0 is what PHP speaks by default
     * @param string      $ciphers     the cipher list of a TLS server; '' is PHP's
     */
    public static function start(?string $certificate = null, int $protocols = 0, string $ciphers = ''): self
    {
        $server = new self(self::freePort(), $certificate, $protocols, $ciphers);

        for ($attempt = 0; $attempt < 100; ++$attempt) {
            $probe = @fsockopen('127.0.0.1', $server->port, $errorCode, $errorMessage, 0.1);

            if ($probe !== false) {
                fclose($probe);

                return $server;
            }

            usleep(50_000);
        }

        $server->stop();

        throw new \RuntimeException('The loopback server did not listen in time.');
    }

    /** A port of 127.0.0.1 that nothing listens on, at the moment it is returned. */
    public static function freePort(): int
    {
        $socket = stream_socket_server('tcp://127.0.0.1:0');

        if ($socket === false) {
            throw new \RuntimeException('No free port on 127.0.0.1.');
        }

        $name = (string) stream_socket_get_name($socket, false);
        fclose($socket);

        return (int) substr($name, (int) strrpos($name, ':') + 1);
    }

    public function url(string $path): string
    {
        return ($this->certificate === null ? 'http' : 'https') . '://127.0.0.1:' . $this->port . $path;
    }

    public function stop(): void
    {
        proc_terminate($this->process);
        proc_close($this->process);
    }
}
