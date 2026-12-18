<?php

declare(strict_types=1);

namespace KaririCode\Http\Core\Middleware;

use KaririCode\Http\Core\Security\ForwardedHops;
use KaririCode\Http\Core\Security\NetworkRange;
use KaririCode\Http\Exception\InvalidTrustedProxyException;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\MiddlewareInterface;
use Psr\Http\Server\RequestHandlerInterface;

/**
 * Restores what the proxies in front of the application saw, so routing,
 * links and rate limits see the client instead of the last proxy: the
 * client's address goes to the `client_address` attribute, and the scheme,
 * host and port the client asked for go to the URI (and so to Host). They
 * come from the Forwarded field (RFC 7239) or, with `legacyHeaders`, from
 * X-Forwarded-For, -Proto, -Host and -Port, and only when the peer that
 * connected (REMOTE_ADDR) is a trusted proxy: from anyone else those fields
 * are a client's own words and are ignored. The chain of addresses is read
 * from the right, past every trusted proxy, so the first address that is
 * not one is the client, and entries a client adds stay to its left. A field
 * out of the grammar moves nothing.
 *
 * ARFA 1.3: P2 (a transport stage in front of routing). Specification
 * 4.8.1: final readonly, stateless.
 *
 * Preconditions: placed before anything that reads the client address or
 * the URI's host and scheme (rate limits, routes bound to a host, absolute
 * links). The proxies listed rewrite or append the fields they forward. With
 * `legacyHeaders`, the edge proxy overwrites X-Forwarded-Proto, -Host and
 * -Port, whose first value is read.
 *
 * Thread-safety: immutable; safe to share.
 *
 * Side effects: none; the request is copied.
 *
 * Example:
 *
 *     $app->pipe(new TrustedProxyMiddleware(['10.0.0.0/8']));
 *     $client = $request->getAttribute(TrustedProxyMiddleware::CLIENT_ADDRESS); // "203.0.113.7"
 *
 * References: RFC 7239 §4, §5.2–§5.4 and §8.1; RFC 9110 §7.2 (Host);
 * OWASP ASVS 5.0 V4.1.3 (headers set by intermediaries); ADR-012.
 *
 * @see https://www.rfc-editor.org/rfc/rfc7239
 *
 * @api
 */
final readonly class TrustedProxyMiddleware implements MiddlewareInterface
{
    /** The attribute that carries the client's address, or null when the proxies did not know it. */
    public const string CLIENT_ADDRESS = 'client_address';

    /** @var list<NetworkRange> */
    private array $trusted;

    /**
     * @param list<string> $trustedProxies the addresses or CIDR ranges of the proxies in front of the application
     * @param bool         $legacyHeaders  also read X-Forwarded-For, -Proto, -Host and -Port, which proxies older than RFC 7239 send
     *
     * @throws InvalidTrustedProxyException 1763 for an entry that is neither an address nor a range
     */
    public function __construct(array $trustedProxies, private bool $legacyHeaders = false)
    {
        $trusted = [];

        foreach ($trustedProxies as $proxy) {
            $trusted[] = NetworkRange::parse($proxy) ?? throw InvalidTrustedProxyException::malformed($proxy);
        }

        $this->trusted = $trusted;
    }

    #[\Override]
    public function process(ServerRequestInterface $request, RequestHandlerInterface $handler): ResponseInterface
    {
        $server = $request->getServerParams();
        $peer = isset($server['REMOTE_ADDR']) && is_string($server['REMOTE_ADDR']) ? $server['REMOTE_ADDR'] : null;
        $origin = $peer !== null && $this->trusts($peer) ? ForwardedHops::of($request, $this->legacyHeaders)->origin($this->trusts(...)) : null;

        if ($origin === null) {
            return $handler->handle($request->withAttribute(self::CLIENT_ADDRESS, $peer));
        }

        $uri = $request->getUri();
        $uri = $origin['proto'] === null ? $uri : $uri->withScheme($origin['proto']);
        $uri = $origin['host'] === null ? $uri : $uri->withHost($origin['host']);
        $uri = $origin['proto'] === null && $origin['host'] === null ? $uri : $uri->withPort($origin['port']);

        return $handler->handle($request->withUri($uri)->withAttribute(self::CLIENT_ADDRESS, $origin['for']));
    }

    private function trusts(string $address): bool
    {
        return array_any($this->trusted, static fn(NetworkRange $range): bool => $range->contains($address));
    }
}
