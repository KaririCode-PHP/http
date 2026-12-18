<?php

declare(strict_types=1);

namespace KaririCode\Http\Core\Security;

use Closure;
use Psr\Http\Message\ServerRequestInterface;

/**
 * The hops a request took through the proxies in front of the server, as
 * the proxies reported them: from the Forwarded field (RFC 7239) or, when
 * asked, from X-Forwarded-For, -Proto, -Host and -Port. origin() walks the
 * chain from the right, past every hop whose address the caller trusts,
 * and returns the first one that is not trusted: the client, with the
 * scheme and host it asked for. A field out of the grammar, longer than
 * 8 KiB or with more than 32 hops gives no hops at all, so a malformed
 * value never moves the request.
 *
 * ARFA 1.3: P1 (immutable value). Specification 4.8.1: final readonly.
 *
 * Preconditions: the request arrived from a trusted proxy; the fields of
 * anyone else are a client's own words (TrustedProxyMiddleware checks).
 *
 * Thread-safety: immutable.
 *
 * Side effects: none.
 *
 * Example:
 *
 *     $hops = ForwardedHops::of($request, legacyHeaders: false);
 *     $origin = $hops->origin(static fn(string $address): bool => $range->contains($address));
 *
 * References: RFC 7239 §4, §5.2–§5.4, §6 and §8.1; RFC 9110 §7.2 (Host);
 * RFC 3986 §3.2.2; ADR-012.
 *
 * @see https://www.rfc-editor.org/rfc/rfc7239
 *
 * @internal
 */
final readonly class ForwardedHops
{
    private const int MAX_LENGTH = 8192;

    private const int MAX_HOPS = 32;

    /** A list member or a parameter: a token, or a quoted string with its escapes. */
    private const string ITEM = '/\G\s*([!#$%&\'*+\-.^_`|~0-9A-Za-z]+)\s*=\s*("(?:[^"\\\\]|\\\\.)*"|[!#$%&\'*+\-.^_`|~0-9A-Za-z:\[\]]+)\s*/';

    /** A host as RFC 3986 writes it, with an optional port: a name, an IPv4 address or a bracketed IPv6 one. */
    private const string HOST = '/\A(?<host>[A-Za-z0-9](?:[A-Za-z0-9\-.]*[A-Za-z0-9])?|\[[0-9A-Fa-f:.]+\])(?::(?<port>\d{1,5}))?\z/';

    /**
     * @param list<array{for: ?string, proto: ?string, host: ?string, port: ?int}> $hops leftmost (nearest the client) first
     */
    private function __construct(private array $hops) {}

    /** The hops of the request: Forwarded when it carries one, else the X-Forwarded fields when $legacyHeaders allows them. */
    public static function of(ServerRequestInterface $request, bool $legacyHeaders): self
    {
        if ($request->hasHeader('Forwarded')) {
            return new self(self::forwarded($request->getHeaderLine('Forwarded')));
        }

        return new self($legacyHeaders ? self::legacy($request) : []);
    }

    /**
     * The first hop from the right whose address $trusted refuses: the
     * client; the leftmost hop when every one is trusted; null without hops.
     *
     * @param Closure(string): bool $trusted
     *
     * @return array{for: ?string, proto: ?string, host: ?string, port: ?int}|null
     */
    public function origin(Closure $trusted): ?array
    {
        for ($index = count($this->hops) - 1; $index > 0; --$index) {
            $address = $this->hops[$index]['for'];

            if ($address === null || !$trusted($address)) {
                return $this->hops[$index];
            }
        }

        return $this->hops[0] ?? null;
    }

    /** @return list<array{for: ?string, proto: ?string, host: ?string, port: ?int}> */
    private static function forwarded(string $field): array
    {
        $hops = [];

        foreach (strlen($field) > self::MAX_LENGTH ? [] : self::members($field) as $member) {
            $pairs = self::pairs($member);

            if ($pairs === null) {
                return [];
            }

            $hops[] = self::hop(for: $pairs['for'] ?? null, proto: $pairs['proto'] ?? null, host: $pairs['host'] ?? null);
        }

        return count($hops) > self::MAX_HOPS ? [] : $hops;
    }

    /** @return list<array{for: ?string, proto: ?string, host: ?string, port: ?int}> */
    private static function legacy(ServerRequestInterface $request): array
    {
        $line = $request->getHeaderLine('X-Forwarded-For');
        $addresses = strlen($line) > self::MAX_LENGTH ? [] : array_map(trim(...), explode(',', $line));

        if ($line === '' || count($addresses) > self::MAX_HOPS) {
            return [];
        }

        $proto = self::first($request->getHeaderLine('X-Forwarded-Proto'));
        $host = self::first($request->getHeaderLine('X-Forwarded-Host'));
        $port = self::first($request->getHeaderLine('X-Forwarded-Port'));
        $hops = [];

        foreach ($addresses as $address) {
            $hops[] = self::hop(for: $address, proto: $proto, host: $host === null || $port === null ? $host : $host . ':' . $port);
        }

        return $hops;
    }

    /**
     * The members of the list, split at the commas outside quoted strings.
     *
     * @return list<string>
     */
    private static function members(string $field): array
    {
        preg_match_all('/(?:[^,"]|"(?:[^"\\\\]|\\\\.)*")+/', $field, $matches);

        return array_values(array_filter(array_map(trim(...), $matches[0]), static fn(string $member): bool => $member !== ''));
    }

    /**
     * The parameters of one member, names in lower case, quoted values
     * unescaped; null for a member out of the grammar or with a name twice.
     *
     * @return array<string, string>|null
     */
    private static function pairs(string $member): ?array
    {
        $pairs = [];

        foreach (explode(';', $member) as $part) {
            if (trim($part) === '') {
                continue;
            }

            if (preg_match(self::ITEM, $part, $match) !== 1 || strlen($match[0]) !== strlen($part)) {
                return null;
            }

            $name = strtolower($match[1]);
            $value = str_starts_with($match[2], '"') ? (string) preg_replace('/\\\\(.)/s', '$1', substr($match[2], 1, -1)) : $match[2];

            if (array_key_exists($name, $pairs)) {
                return null;
            }

            $pairs[$name] = $value;
        }

        return $pairs;
    }

    /**
     * One hop: the address of the node it came from, null for "unknown" or
     * an obfuscated node; the scheme when it is http or https; the host and
     * port when they are in the grammar of a host.
     *
     * @return array{for: ?string, proto: ?string, host: ?string, port: ?int}
     */
    private static function hop(?string $for, ?string $proto, ?string $host): array
    {
        $scheme = strtolower((string) $proto);
        $authority = self::authority($host);

        return [
            'for' => $for === null ? null : self::address($for),
            'proto' => $scheme === 'http' || $scheme === 'https' ? $scheme : null,
            'host' => $authority[0] ?? null,
            'port' => $authority[1] ?? null,
        ];
    }

    /**
     * The host and its port; null for a host out of the grammar, a
     * bracketed literal that is not IPv6, or a port out of 1–65535. The URI
     * writes the host in lower case.
     *
     * @return array{0: string, 1: ?int}|null
     */
    private static function authority(?string $host): ?array
    {
        if ($host === null || preg_match(self::HOST, $host, $match) !== 1) {
            return null;
        }

        if (str_starts_with($match['host'], '[') && filter_var(substr($match['host'], 1, -1), FILTER_VALIDATE_IP, FILTER_FLAG_IPV6) === false) {
            return null;
        }

        $port = ($match['port'] ?? '') === '' ? null : (int) $match['port'];

        return $port !== null && ($port < 1 || $port > 65535) ? null : [$match['host'], $port];
    }

    /** The IP address of a node: bare, "a.b.c.d:port", or "[v6]" with an optional port; null otherwise. */
    private static function address(string $node): ?string
    {
        $candidate = match (true) {
            str_starts_with($node, '[') => strstr(substr($node, 1), ']', true),
            substr_count($node, ':') === 1 => strstr($node, ':', true),
            default => $node,
        };

        return is_string($candidate) && filter_var($candidate, FILTER_VALIDATE_IP) !== false ? $candidate : null;
    }

    /** The first member of a comma-separated field, trimmed; null when there is none. */
    private static function first(string $line): ?string
    {
        $first = trim(explode(',', $line, 2)[0]);

        return $first === '' ? null : $first;
    }
}
