<?php

declare(strict_types=1);

namespace KaririCode\Http\Tests\Support;

/**
 * A TLS handshake between two ends of one loopback connection in this
 * process: what a client with these `ssl` context options offers, and what a
 * server and a client agree on, or null when they do not agree.
 */
final readonly class TlsHandshake
{
    private const int TURNS = 2_000;

    private function __construct(public string $protocol, public string $cipher) {}

    /**
     * @param array<string, bool|int|string> $server
     * @param array<string, bool|int|string> $client
     */
    public static function between(array $server, array $client): ?self
    {
        [$caller, $answerer] = self::connected($server, $client);

        try {
            return self::agree($caller, $answerer) ? self::agreedBy($answerer) : null;
        } finally {
            fclose($caller);
            fclose($answerer);
        }
    }

    /**
     * The suites in the ClientHello, in its order, as the four hexadecimal
     * digits IANA registers; the signal of RFC 5746 (00ff) is not a suite.
     *
     * @param array<string, bool|int|string> $client
     *
     * @return list<string>
     */
    public static function offeredBy(array $client): array
    {
        [$caller, $answerer] = self::connected([], $client);
        stream_set_blocking($caller, false);
        @stream_socket_enable_crypto($caller, true, STREAM_CRYPTO_METHOD_TLS_CLIENT);

        // RFC 8446 §4.1.2 after a record header of 5 bytes and a message header of 4: version, random, session, suites.
        $hello = (string) fread($answerer, 8_192);
        $suites = 44 + ord($hello[43]);
        $length = 256 * ord($hello[$suites]) + ord($hello[$suites + 1]);
        fclose($caller);
        fclose($answerer);

        return array_values(array_diff(str_split(bin2hex(substr($hello, $suites + 2, $length)), 4), ['00ff']));
    }

    /**
     * @param array<string, bool|int|string> $server
     * @param array<string, bool|int|string> $client
     *
     * @return array{resource, resource} the end that calls and the one that answers
     */
    private static function connected(array $server, array $client): array
    {
        $listener = stream_socket_server('tcp://127.0.0.1:0', $code, $error, STREAM_SERVER_BIND | STREAM_SERVER_LISTEN, stream_context_create(['ssl' => $server]));
        $address = $listener === false ? false : stream_socket_get_name($listener, false);
        $caller = $address === false ? false : stream_socket_client('tcp://' . $address, $code, $error, 5.0, STREAM_CLIENT_CONNECT, stream_context_create(['ssl' => $client]));
        $answerer = $listener === false || $caller === false ? false : stream_socket_accept($listener, 5.0);

        if ($caller === false || $answerer === false) {
            throw new \RuntimeException('The two ends did not connect: ' . $error);
        }

        return [$caller, $answerer];
    }

    /**
     * Lets both ends take turns until each is done, or one gives up.
     *
     * @param resource $caller
     * @param resource $answerer
     */
    private static function agree($caller, $answerer): bool
    {
        stream_set_blocking($caller, false);
        stream_set_blocking($answerer, false);
        $called = $answered = 0;

        for ($turn = 0; $turn < self::TURNS; ++$turn) {
            $called = $called === true ? true : @stream_socket_enable_crypto($caller, true, STREAM_CRYPTO_METHOD_TLS_CLIENT);
            $answered = $answered === true ? true : @stream_socket_enable_crypto($answerer, true, STREAM_CRYPTO_METHOD_TLS_SERVER);

            if ($called === false || $answered === false || ($called === true && $answered === true)) {
                return $called === true && $answered === true;
            }

            usleep(500);
        }

        throw new \RuntimeException('The handshake did not end.');
    }

    /** @param resource $answerer */
    private static function agreedBy($answerer): self
    {
        $crypto = stream_get_meta_data($answerer)['crypto'] ?? throw new \RuntimeException('PHP does not say what the two ends agreed on.');

        return new self($crypto['protocol'], $crypto['cipher_name']);
    }
}
