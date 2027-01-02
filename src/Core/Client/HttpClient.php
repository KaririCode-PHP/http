<?php

declare(strict_types=1);

namespace KaririCode\Http\Core\Client;

use Closure;
use KaririCode\Http\Core\Message\HttpGrammar;
use KaririCode\Http\Core\Message\Response;
use KaririCode\Http\Core\Security\TlsConfiguration;
use KaririCode\Http\Exception\InvalidMessageException;
use KaririCode\Http\Exception\InvalidResponseLimitException;
use KaririCode\Http\Exception\InvalidTimeoutException;
use KaririCode\Http\Exception\NetworkFailureException;
use KaririCode\Http\Exception\ResponseTooLargeException;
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
 * response, never a failure; a redirect is returned, not followed; interim
 * 1xx answers other than 101 are skipped. The body is read to the end its
 * header fields frame (RFC 9112 §6.3) and kept in memory, so it can be read
 * again; one that stops before that end, or whose end has two readings, is a
 * failure. The client frames the request itself, so a Content-Length or a
 * Transfer-Encoding of the caller never goes out, and it checks the method,
 * the target and the header fields of a request, which another package may
 * have built.
 *
 * Preconditions: the request URI names a host, with http or https, and the
 * request is HTTP/1.0 or HTTP/1.1; the timeout is a positive number of
 * seconds and bounds the connection and each read, not the whole call; the
 * caller trusts the destination, or bounds its content with
 * `maxResponseBytes` and its header section with `memory_limit`. TLS
 * verifies the peer and its name, as PHP does by default, and speaks TLS 1.2
 * or later, over 1.2 with the suites `TlsConfiguration::RECOMMENDED_CIPHERS`
 * names; `cipherList` changes them for a server that has none of those. PHP
 * has no option for the suites of TLS 1.3.
 *
 * Thread-safety: holds only its settings; safe to share.
 *
 * Side effects: opens one network connection per request and closes it
 * before returning.
 *
 * Example:
 *
 * ```php
 * // illustrative: needs a running HTTP server at api.example.com to answer the request
 * use KaririCode\Http\Core\Client\HttpClient;
 * use KaririCode\Http\Core\Message\Request;
 *
 * $client = new HttpClient(timeout: 5.0, maxResponseBytes: 1_048_576);
 * $response = $client->sendRequest(new Request('GET', 'https://api.example.com/orders/42'));
 *
 * assert($response->getStatusCode() === 200);
 * ```
 *
 * References: PSR-18; RFC 9110 §15; RFC 9112 §6; RFC 9325 §4.2; OWASP ASVS
 * 5.0 V1.3.3, V4.2.1, V12.1.1, V12.1.2 and V15.2.2; SPEC-001 §16; ADR-013.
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

    /** The fields that frame a message: PHP writes Content-Length from the content it sends, in no transfer coding. */
    private const array FRAMING = ['content-length', 'transfer-encoding'];

    /** The bytes the header sections after the one PHP read may take together: PHP skips one interim answer, and a server may send more. */
    private const int LATER_HEADS = 65_536;

    /** The status line PHP keeps as the first field: version, three-digit code, optional reason phrase. */
    private const string STATUS_LINE = '#\AHTTP/(\d(?:\.\d)?) (\d{3})(?: (.*))?\z#';

    /**
     * @param float       $timeout          the seconds the connection and each read may take
     * @param int|null    $maxResponseBytes the most bytes of content to keep of an answer; null sets no limit
     * @param string|null $cipherList       the TLS 1.2 suites to offer, as an OpenSSL cipher list; null offers PHP's
     *
     * @throws InvalidTimeoutException       1767 for zero, a negative number or NAN
     * @throws InvalidResponseLimitException 1768 for a limit below one byte
     */
    public function __construct(private float $timeout = self::DEFAULT_TIMEOUT, private ?int $maxResponseBytes = null, private ?string $cipherList = TlsConfiguration::RECOMMENDED_CIPHERS)
    {
        if (!($timeout > 0.0)) {
            throw InvalidTimeoutException::notPositive(timeout: $timeout);
        }

        if ($maxResponseBytes !== null && $maxResponseBytes < 1) {
            throw InvalidResponseLimitException::belowOneByte(limit: $maxResponseBytes);
        }
    }

    /**
     * @throws UnsendableRequestException  1780 for a request without a host, with a scheme other than http or https, in a version other than 1.0 or 1.1, or with a method, a target or a header field out of the grammar of HTTP
     * @throws NetworkFailureException     1781 for a connection that failed, an answer that never started, a read past the timeout or a body cut short
     * @throws UnparsableResponseException 1782 for a status line or a header field a PSR-7 response cannot hold, interim answers past 64 KiB, or a body without one readable end
     * @throws ResponseTooLargeException   1783 for a body over `maxResponseBytes`
     */
    #[\Override]
    public function sendRequest(RequestInterface $request): ResponseInterface
    {
        $context = stream_context_create(['http' => $this->options($request), 'ssl' => $this->tls()]);
        $url = self::transportUrl($request);

        http_clear_last_response_headers();
        [$handle, $warnings] = self::observed(static fn(): mixed => fopen(filename: $url, mode: 'rb', use_include_path: false, context: $context));

        /** @psalm-var list<string>|null $fields PHP keeps the status line and the header lines as strings */
        $fields = http_get_last_response_headers();

        if (!is_resource($handle)) {
            throw match ($fields) {
                null => NetworkFailureException::unreachable(request: $request, cause: self::reason($warnings)),
                [] => NetworkFailureException::noAnswer(request: $request),
                default => UnparsableResponseException::malformedHeader(),
            };
        }

        try {
            $content = new ResponseContent(connection: $handle, request: $request, limit: $this->maxResponseBytes ?? PHP_INT_MAX);
            [$response, $warnings] = self::observed(static fn(): ResponseInterface => $content->of(self::final(head: self::head($fields ?? []), connection: $handle, request: $request)));
        } finally {
            fclose($handle);
        }

        // PHP warns of a connection that broke during a read, and gives what had arrived.
        return $warnings === [] ? $response : throw NetworkFailureException::cutShort(request: $request);
    }

    /** The URL that PHP opens: it takes the target of the request from that, and reads a "+" in the credentials as a space. */
    private static function transportUrl(RequestInterface $request): string
    {
        $uri = $request->getUri();
        $target = $request->getRequestTarget();
        if (!str_starts_with($target, '/') || str_contains($target, '#') || !HttpGrammar::isRequestTarget($target)) {
            throw UnsendableRequestException::malformed(request: $request);
        }

        $credentials = $uri->getUserInfo();
        $port = $uri->getPort();
        $url = $uri->getScheme() . '://'
            . ($credentials === '' ? '' : str_replace('+', '%2B', $credentials) . '@')
            . $uri->getHost() . ($port === null ? '' : ':' . $port) . $target;

        return HttpGrammar::isRequestTarget($url) ? $url : throw UnsendableRequestException::malformed(request: $request);
    }

    /**
     * Runs an operation of PHP's stream layer, which reports its failures as warnings and notices. Other errors, such as
     * a deprecation an autoloader raises, are not its own.
     *
     * @template T
     *
     * @param Closure(): T $operation
     *
     * @return array{T, list<string>} what it returned, and the warnings in the order PHP raised them
     */
    private static function observed(Closure $operation): array
    {
        $warnings = [];
        set_error_handler(static function (int $level, string $text) use (&$warnings): bool {
            $warnings[] = $text;

            return true;
        }, E_WARNING | E_NOTICE);

        try {
            $result = $operation();
        } finally {
            restore_error_handler();
        }

        return [$result, $warnings];
    }

    /**
     * @return array<string, mixed> the options of PHP's http context for the request
     *
     * @throws UnsendableRequestException 1780 for a request the client cannot send
     */
    private function options(RequestInterface $request): array
    {
        $uri = $request->getUri();
        $method = $request->getMethod();

        if ($uri->getHost() === '') {
            throw UnsendableRequestException::withoutHost(request: $request);
        }

        if (!in_array(needle: $uri->getScheme(), haystack: ['http', 'https'], strict: true)) {
            throw UnsendableRequestException::unsupportedScheme(request: $request);
        }

        if (!in_array(needle: $request->getProtocolVersion(), haystack: ['1.0', '1.1'], strict: true)) {
            throw UnsendableRequestException::unsupportedProtocolVersion(request: $request);
        }

        if (!HttpGrammar::isToken($method) || !HttpGrammar::isRequestTarget((string) $uri)) {
            throw UnsendableRequestException::malformed(request: $request);
        }

        $header = self::fields($request);
        $body = $request->getBody();

        if ($body->isSeekable()) {
            $body->rewind();
        }

        return [
            'method' => $method,
            'header' => $header,
            'content' => $body->getContents(),
            'protocol_version' => (float) $request->getProtocolVersion(),
            'follow_location' => 0,
            'ignore_errors' => true,
            'auto_decode' => false,
            'timeout' => $this->timeout,
        ];
    }

    /**
     * What PHP leaves open: it accepts TLS 1.0 and offers suites with CBC, SHA-1 or no forward secrecy, over what openssl.cnf sets.
     *
     * @return array<string, int|string>
     */
    private function tls(): array
    {
        return ['min_proto_version' => STREAM_CRYPTO_PROTO_TLSv1_2] + ($this->cipherList === null ? [] : ['ciphers' => $this->cipherList]);
    }

    /**
     * The header lines to send, without the ones that frame the message.
     *
     * @return list<string>
     *
     * @throws UnsendableRequestException 1780 for a name or a value that could write a line of its own
     */
    private static function fields(RequestInterface $request): array
    {
        $lines = [];

        foreach ($request->getHeaders() as $name => $values) {
            $value = implode(', ', $values);

            if (!HttpGrammar::isToken((string) $name) || !HttpGrammar::isFieldValue($value)) {
                throw UnsendableRequestException::malformed(request: $request);
            }

            if (!in_array(needle: strtolower((string) $name), haystack: self::FRAMING, strict: true)) {
                $lines[] = $name . ': ' . $value;
            }
        }

        return $lines;
    }

    /**
     * The final answer: PHP skips one interim answer, and a server may send
     * more (RFC 9110 §15.2). A 101 is final: another protocol follows it.
     *
     * @param resource $connection the answer, read past the header section of $head
     *
     * @throws NetworkFailureException     1781 when no final answer follows
     * @throws UnparsableResponseException 1782 for one that is not HTTP, or for more than LATER_HEADS bytes before its end
     */
    private static function final(ResponseInterface $head, mixed $connection, RequestInterface $request): ResponseInterface
    {
        $left = self::LATER_HEADS;

        while ($head->getStatusCode() < 200 && $head->getStatusCode() !== 101) {
            $section = self::section(connection: $connection, limit: $left, request: $request);
            $left -= strlen($section);
            $head = self::head(array_map(static fn(string $line): string => rtrim($line, "\r"), explode("\n", rtrim($section, "\r\n"))));
        }

        return $head;
    }

    /**
     * The next header section, with the empty line that ends it.
     *
     * @param resource $connection
     */
    private static function section(mixed $connection, int $limit, RequestInterface $request): string
    {
        $section = '';

        do {
            $line = (string) fgets($connection, max(0, $limit - strlen($section)) + 1);
            $section .= $line;

            if (!str_ends_with($line, "\n")) {
                throw strlen($section) === $limit ? UnparsableResponseException::interimsOverLimit() : NetworkFailureException::noAnswer(request: $request);
            }
        } while (rtrim($line, "\r\n") !== '');

        return $section;
    }

    /**
     * The status line and the header fields of the answer, without its content.
     *
     * @param list<string> $fields the status line PHP received, then the header lines
     *
     * @throws UnparsableResponseException 1782 for a status line or a header field a PSR-7 response cannot hold
     */
    private static function head(array $fields): ResponseInterface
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
            return new Response(statusCode: (int) $status[2], reasonPhrase: $status[3] ?? '', headers: $headers, protocolVersion: $status[1]);
        } catch (InvalidMessageException $invalid) {
            throw UnparsableResponseException::rejected(previous: $invalid);
        }
    }

    /**
     * The reasons PHP gave for a failed open, first to last on one line, without the URL it names before the last.
     *
     * @param list<string> $warnings
     */
    private static function reason(array $warnings): string
    {
        $reasons = [];

        foreach ($warnings as $warning) {
            $at = strpos($warning, self::OPEN_FAILURE);
            $reasons[] = $at === false ? substr($warning, strlen('fopen(): ')) : substr($warning, $at + strlen(self::OPEN_FAILURE));
        }

        return (string) preg_replace('/[\x00-\x1F\x7F]+/', ' ', implode('; ', array_unique($reasons)));
    }
}
