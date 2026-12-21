<?php

declare(strict_types=1);

namespace KaririCode\Http\Core\Client;

use KaririCode\Http\Core\Message\Response;
use KaririCode\Http\Core\Message\Stream;
use KaririCode\Http\Exception\InvalidMessageException;
use KaririCode\Http\Exception\InvalidTimeoutException;
use KaririCode\Http\Exception\NetworkFailureException;
use KaririCode\Http\Exception\UnparsableResponseException;
use KaririCode\Http\Exception\UnsendableRequestException;
use Psr\Http\Client\ClientInterface;
use Psr\Http\Message\RequestInterface;
use Psr\Http\Message\ResponseInterface;

/**
 * Sends a PSR-7 request and returns the server's answer as a PSR-7
 * response (PSR-18), through PHP's http and https stream wrappers: no
 * extension beyond ext-openssl for https, and nothing else between the
 * caller and the server.
 *
 * The answer comes back as the server gave it. A 4xx or 5xx status is a
 * response, never a failure; a redirect is returned, not followed; PHP
 * skips an interim 1xx answer, so the status is 200 or more. The body is
 * read to the end and kept in memory, so it can be read again.
 *
 * Preconditions: the request URI names a host, with http or https, and the
 * request is HTTP/1.0 or HTTP/1.1; the timeout is a positive number of
 * seconds and bounds the connection and each read. TLS verifies the peer
 * and its name, as PHP does by default.
 *
 * Thread-safety: holds only its timeout; safe to share.
 *
 * Side effects: opens one network connection per request and closes it
 * before returning.
 *
 * Example:
 *
 *     $client = new HttpClient(timeout: 5.0);
 *     $response = $client->sendRequest(new Request('GET', 'https://example.com/health'));
 *
 * References: PSR-18; RFC 9110 §15; RFC 9112 §6; SPEC-001 §16; ADR-013.
 *
 * @see https://www.php-fig.org/psr/psr-18/
 *
 * @api
 */
final readonly class HttpClient implements ClientInterface
{
    /** The seconds the connection and each read may take when the caller sets none. */
    public const float DEFAULT_TIMEOUT = 30.0;

    /** What PHP writes before the reason of a failed open; the URL it names before that stays out of the failure. */
    private const string OPEN_FAILURE = 'Failed to open stream: ';

    /** The status line PHP keeps as the first field: version, three-digit code, optional reason phrase. */
    private const string STATUS_LINE = '#\AHTTP/(\d(?:\.\d)?) (\d{3})(?: (.*))?\z#';

    /**
     * @param float $timeout the seconds the connection and each read may take
     *
     * @throws InvalidTimeoutException 1767 for zero, a negative number or NAN
     */
    public function __construct(private float $timeout = self::DEFAULT_TIMEOUT)
    {
        if (!($timeout > 0.0)) {
            throw InvalidTimeoutException::notPositive(timeout: $timeout);
        }
    }

    /**
     * @throws UnsendableRequestException  1780 for a request without a host, with a scheme other than http or https, or in a version other than 1.0 or 1.1
     * @throws NetworkFailureException     1781 for a connection that failed, an answer that never started, a read past the timeout or a body cut short
     * @throws UnparsableResponseException 1782 for a status line or a header field a PSR-7 response cannot hold
     */
    #[\Override]
    public function sendRequest(RequestInterface $request): ResponseInterface
    {
        $context = stream_context_create(['http' => $this->options($request)]);
        $warning = '';

        http_clear_last_response_headers();
        set_error_handler(static function (int $level, string $text) use (&$warning): bool {
            $warning = $text;

            return true;
        });

        try {
            $handle = fopen(filename: (string) $request->getUri(), mode: 'rb', use_include_path: false, context: $context);
        } finally {
            restore_error_handler();
        }

        /** @psalm-var list<string>|null $fields PHP keeps the status line and the header lines as strings */
        $fields = http_get_last_response_headers();

        if ($handle === false) {
            throw match ($fields) {
                null => NetworkFailureException::unreachable(request: $request, cause: self::reason($warning)),
                [] => NetworkFailureException::noAnswer(request: $request),
                default => UnparsableResponseException::malformedHeader(),
            };
        }

        $connection = new Stream($handle);
        $content = $connection->getContents();
        $timedOut = $connection->getMetadata('timed_out') === true;
        $connection->close();

        if ($timedOut) {
            throw NetworkFailureException::timedOut(request: $request);
        }

        $body = new Stream();
        $body->write($content);
        $body->rewind();

        return $this->response(request: $request, fields: $fields ?? [], body: $body);
    }

    /**
     * @return array<string, mixed> the options of PHP's http context for the request
     *
     * @throws UnsendableRequestException 1780 for a request the client cannot send
     */
    private function options(RequestInterface $request): array
    {
        $uri = $request->getUri();

        if ($uri->getHost() === '') {
            throw UnsendableRequestException::withoutHost(request: $request);
        }

        if (!in_array(needle: $uri->getScheme(), haystack: ['http', 'https'], strict: true)) {
            throw UnsendableRequestException::unsupportedScheme(request: $request);
        }

        if (!in_array(needle: $request->getProtocolVersion(), haystack: ['1.0', '1.1'], strict: true)) {
            throw UnsendableRequestException::unsupportedProtocolVersion(request: $request);
        }

        // PHP writes Content-Length from the content it sends, so a stale one never goes out.
        $header = [];

        foreach ($request->withoutHeader('Content-Length')->getHeaders() as $name => $values) {
            $header[] = $name . ': ' . implode(', ', $values);
        }

        $body = $request->getBody();

        if ($body->isSeekable()) {
            $body->rewind();
        }

        return [
            'method' => $request->getMethod(),
            'header' => $header,
            'content' => $body->getContents(),
            'protocol_version' => (float) $request->getProtocolVersion(),
            'follow_location' => 0,
            'ignore_errors' => true,
            'timeout' => $this->timeout,
        ];
    }

    /**
     * @param list<string> $fields the status line PHP received, then the header lines
     *
     * @throws NetworkFailureException     1781 for a body shorter than its Content-Length
     * @throws UnparsableResponseException 1782 for a status line or a header field a PSR-7 response cannot hold
     */
    private function response(RequestInterface $request, array $fields, Stream $body): ResponseInterface
    {
        if (preg_match(pattern: self::STATUS_LINE, subject: array_shift($fields) ?? '', matches: $status) !== 1) {
            throw UnparsableResponseException::withoutStatusLine();
        }

        $headers = [];

        foreach ($fields as $field) {
            $colon = (int) strpos($field, ':');
            $headers[substr(string: $field, offset: 0, length: $colon)][] = trim(substr($field, $colon + 1), " \t");
        }

        try {
            $response = new Response(
                statusCode: (int) $status[2],
                reasonPhrase: $status[3] ?? '',
                headers: $headers,
                body: $body,
                protocolVersion: $status[1],
            );
        } catch (InvalidMessageException $invalid) {
            throw UnparsableResponseException::rejected(previous: $invalid);
        }

        if (self::isCutShort(request: $request, response: $response, body: $body)) {
            throw NetworkFailureException::cutShort(request: $request);
        }

        return $response;
    }

    /** Whether the body stopped before the Content-Length of an answer that carries a body (RFC 9112 §6.3). */
    private static function isCutShort(RequestInterface $request, ResponseInterface $response, Stream $body): bool
    {
        $declared = $response->getHeaderLine('Content-Length');

        return ctype_digit($declared)
            && $request->getMethod() !== 'HEAD'
            && !in_array(needle: $response->getStatusCode(), haystack: [204, 304], strict: true)
            && ($body->getSize() ?? 0) < (int) $declared;
    }

    /** The reason PHP gave for a failed open, without the URL it names before it. */
    private static function reason(string $warning): string
    {
        $at = strpos($warning, self::OPEN_FAILURE);

        return $at === false ? '' : substr($warning, $at + strlen(self::OPEN_FAILURE));
    }
}
