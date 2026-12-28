<?php

declare(strict_types=1);

namespace KaririCode\Http\Core\Client;

use KaririCode\Http\Core\Message\Stream;
use KaririCode\Http\Exception\NetworkFailureException;
use KaririCode\Http\Exception\ResponseTooLargeException;
use KaririCode\Http\Exception\UnparsableResponseException;
use Psr\Http\Message\RequestInterface;
use Psr\Http\Message\ResponseInterface;

/**
 * Reads the content of an answer to the end HTTP/1.1 frames, and no
 * further: nothing after a HEAD, a 1xx, a 204 or a 304; the chunks up to the
 * last one when the coding is chunked, which overrides a Content-Length; the
 * bytes a Content-Length states; with neither, what arrives until the server
 * closes. A content that stops before its end is a network failure, never a
 * shorter answer, and a framing that two readers could take in two ways is
 * refused: a proxy on the way may have read it the other way.
 *
 * An answer with neither field is the one case whose end cannot be proved.
 * PHP reports no reset of a plain connection, and no TLS connection closed
 * without its closure alert, so such an answer may be shorter than what the
 * server meant to send.
 *
 * PHP's own chunked filter gives what had arrived when the connection broke,
 * and passes a malformed chunk through as content, without a word; this
 * reader replaces it (ADR-013, amendment).
 *
 * ARFA 1.3: P2 (a stage of the client). Specification 4.8.1: final readonly.
 *
 * Preconditions: the connection stands after the header section, and PHP
 * does not decode it (the `auto_decode` option of the http context is off).
 *
 * Thread-safety: belongs to the one answer it reads.
 *
 * Side effects: reads the connection; the caller closes it.
 *
 * Example:
 *
 *     $response = new ResponseContent(connection: $handle, request: $request, limit: 1_048_576)->of($head);
 *
 * References: RFC 9112 §6.3 (message body length), §7.1 (chunked), §8
 * (incomplete messages) and §9.8 (TLS closure); RFC 9110 §8.6; OWASP ASVS
 * 5.0 V4.2.1; ADR-013.
 *
 * @see https://www.rfc-editor.org/rfc/rfc9112#section-6.3
 *
 * @internal
 */
final readonly class ResponseContent
{
    /** The statuses of 200 and over that never carry content. */
    private const array WITHOUT_CONTENT = [204, 304];

    /** A decimal length PHP counts without overflow. */
    private const string LENGTH = '/\A0*\d{1,18}\z/';

    /** The bytes the line of a chunk size may take, extensions and line break included. */
    private const int SIZE_LINE = 4096;

    /** A chunk size PHP counts without overflow, extensions, which mean nothing here, and the line break. */
    private const string CHUNK_SIZE = '/\A0*([0-9A-Fa-f]{1,15})[ \t]*(?:;[^\r\n]*)?\r\n\z/';

    /** Whether the answer is to a HEAD. Known before the read, so that what a request of another package raises is no failure of it. */
    private bool $head;

    /**
     * @param resource         $connection the answer, read past its header section
     * @param RequestInterface $request    the request it answers
     * @param int              $limit      the most bytes of content to keep
     */
    public function __construct(private mixed $connection, private RequestInterface $request, private int $limit)
    {
        $this->head = $request->getMethod() === 'HEAD';
    }

    /**
     * The response with its content, and with the fields that framed it as they hold for that content.
     *
     * @throws NetworkFailureException     1781 for a content that stopped before its end, or a read past the timeout
     * @throws UnparsableResponseException 1782 for a framing that has no single reading
     * @throws ResponseTooLargeException   1783 for a content over the limit
     */
    public function of(ResponseInterface $head): ResponseInterface
    {
        $status = $head->getStatusCode();

        if ($this->head || $status < 200 || in_array($status, self::WITHOUT_CONTENT, true)) {
            return $head;
        }

        if ($head->hasHeader('Transfer-Encoding')) {
            return self::unframed($head)->withBody(Stream::fromString($this->chunks()));
        }

        if (!$head->hasHeader('Content-Length')) {
            return $head->withBody(Stream::fromString($this->untilTheServerCloses()));
        }

        $stated = $head->getHeaderLine('Content-Length');
        $length = self::length($stated);
        $head = $stated === (string) $length ? $head : $head->withHeader('Content-Length', (string) $length);

        return $head->withBody(Stream::fromString($this->bytes($length)));
    }

    /**
     * The head of a chunked answer once its content is out of the chunks:
     * the coding is gone, and so is a Content-Length, which it overrode.
     *
     * @throws UnparsableResponseException 1782 for a coding other than chunked, which the client never asks for
     */
    private static function unframed(ResponseInterface $head): ResponseInterface
    {
        if (strtolower($head->getHeaderLine('Transfer-Encoding')) !== 'chunked') {
            throw UnparsableResponseException::unknownTransferCoding();
        }

        return $head->withoutHeader('Transfer-Encoding')->withoutHeader('Content-Length');
    }

    /**
     * The one length the field states; a list may repeat it, as RFC 9110 §8.6 allows.
     *
     * @throws UnparsableResponseException 1782 for two lengths, or for one that is not a count PHP can hold
     */
    private static function length(string $stated): int
    {
        $lengths = array_unique(array_map(trim(...), explode(',', $stated)));

        if (count($lengths) !== 1 || preg_match(self::LENGTH, $lengths[0]) !== 1) {
            throw UnparsableResponseException::ambiguousLength();
        }

        return (int) $lengths[0];
    }

    /** The content of the chunks. The one of size zero ends it: the trailer section after it is not read. */
    private function chunks(): string
    {
        $content = '';

        while (($size = $this->chunkSize()) > 0) {
            $content .= $this->bytes(length: $size, before: strlen($content));

            if ($this->next(2) !== "\r\n") {
                throw UnparsableResponseException::malformedChunk();
            }
        }

        return $content;
    }

    private function chunkSize(): int
    {
        $line = (string) fgets($this->connection, self::SIZE_LINE);

        if (preg_match(self::CHUNK_SIZE, $line, $match) === 1) {
            return (int) hexdec($match[1]);
        }

        if (str_ends_with($line, "\n") || strlen($line) === self::SIZE_LINE - 1) {
            throw UnparsableResponseException::malformedChunk();
        }

        $this->interrupted();
    }

    /** The next $length bytes of content, when they fit in the limit after the $before bytes already kept. */
    private function bytes(int $length, int $before = 0): string
    {
        if ($length > $this->limit - $before) {
            throw ResponseTooLargeException::overLimit($this->limit);
        }

        return $this->next($length);
    }

    /** The next $length bytes of the connection, all of them. */
    private function next(int $length): string
    {
        $bytes = $this->read($length);

        return strlen($bytes) === $length ? $bytes : $this->interrupted();
    }

    private function untilTheServerCloses(): string
    {
        $content = $this->read($this->limit === PHP_INT_MAX ? null : $this->limit + 1);

        if (strlen($content) > $this->limit) {
            throw ResponseTooLargeException::overLimit($this->limit);
        }

        return $this->timedOut() ? $this->interrupted() : $content;
    }

    /** What arrives before the connection closes or a read takes too long: $length bytes at most, or all of it. */
    private function read(?int $length): string
    {
        return (string) stream_get_contents($this->connection, $length);
    }

    /** The content stopped before its end: a read took too long, or the connection closed. */
    private function interrupted(): never
    {
        throw $this->timedOut() ? NetworkFailureException::timedOut($this->request) : NetworkFailureException::cutShort($this->request);
    }

    private function timedOut(): bool
    {
        return stream_get_meta_data($this->connection)['timed_out'];
    }
}
