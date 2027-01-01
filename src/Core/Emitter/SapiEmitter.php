<?php

declare(strict_types=1);

namespace KaririCode\Http\Core\Emitter;

use KaririCode\Http\Exception\EmitterException;
use KaririCode\Http\Exception\InvalidBufferSizeException;
use Psr\Http\Message\ResponseInterface;

/**
 * Sends a PSR-7 response through the PHP SAPI: the status line, every
 * header value (the first of each name replaces what PHP set before, so a
 * framework's default Content-Type does not linger; the rest are added, and
 * so is every Set-Cookie, since PHP may have set the session's cookie),
 * then the body in chunks of $bufferSize bytes, stopping when the client
 * disconnects. Responses built by this package cannot carry a line break in
 * a header (ADR-005); PHP's header() refuses one as well.
 *
 * ARFA 1.3: P2 (terminal stage: response → client). Specification 4.8.1: final,
 * stateless apart from its buffer size.
 *
 * Preconditions: nothing was sent before emit() (EmitterException 1750);
 * $bufferSize is at least 1 (InvalidConfigurationException 1764).
 *
 * Thread-safety: writes to the one SAPI output of the process.
 *
 * Side effects: sends headers and writes the body to the output.
 *
 * Example:
 *
 * ```php
 * use KaririCode\Http\Core\Emitter\SapiEmitter;
 * use KaririCode\Http\Core\Message\Response;
 * use KaririCode\Http\Core\Message\Stream;
 *
 * $response = new Response(201, headers: ['Content-Type' => 'application/json'])
 *     ->withBody(Stream::fromString('{"order":42}'));
 *
 * ob_start();   // only to read back what the client would receive
 * (new SapiEmitter(bufferSize: 4))->emit($response);
 * $sent = ob_get_clean();
 *
 * assert($sent === '{"order":42}');
 * ```
 *
 * References: RFC 9112 §4 (status line); PHP manual, header(); ADR-001.
 *
 * @see https://www.php.net/manual/en/function.header.php
 *
 * @api
 */
final class SapiEmitter
{
    public function __construct(
        private readonly int $bufferSize = 8192,
    ) {
        if ($bufferSize < 1) {
            throw InvalidBufferSizeException::belowOneByte();
        }
    }

    public function emit(ResponseInterface $response): void
    {
        if (headers_sent($file, $line)) {
            throw EmitterException::headersAlreadySent($file, $line);
        }

        $code = $response->getStatusCode();
        header(rtrim(sprintf('HTTP/%s %d %s', $response->getProtocolVersion(), $code, $response->getReasonPhrase())), true, $code);

        foreach ($response->getHeaders() as $name => $values) {
            // Each Set-Cookie is a cookie of its own: replacing would drop those of session_start() and setcookie()
            $replaces = strcasecmp((string) $name, 'Set-Cookie') !== 0;

            foreach (array_values($values) as $index => $value) {
                header($name . ': ' . $value, $replaces && $index === 0);
            }
        }

        $this->emitBody($response);
    }

    private function emitBody(ResponseInterface $response): void
    {
        $body = $response->getBody();

        if ($body->isSeekable()) {
            $body->rewind();
        }

        if (!$body->isReadable()) {
            echo $body;

            return;
        }

        while (!$body->eof() && connection_status() === CONNECTION_NORMAL) {
            echo $body->read($this->bufferSize);
        }
    }
}
