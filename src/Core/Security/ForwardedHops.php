<?php

declare(strict_types=1);

namespace KaririCode\Http\Core\Security;

use Closure;
use KaririCode\Http\Core\Message\HttpGrammar;
use Psr\Http\Message\ServerRequestInterface;

/**
 * The hops a request took through the proxies in front of the server, as
 * the proxies reported them: from the Forwarded field (RFC 7239) or, when
 * asked, from X-Forwarded-For, -Proto, -Host and -Port. origin() walks the
 * chain from the right, past every hop whose address the caller trusts,
 * and returns the first one that is not trusted: the client, with the
 * scheme and host it asked for. Only the last 8 KiB and the last 32 members
 * of a field are read, from its end, where the proxies write: nothing a
 * client sent before them changes how they read. A member out of the
 * grammar, what a limit left unread, or a whole field with a character none
 * may hold, is a hop nobody can name.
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
 *     $hops = ForwardedHops::of(request: $request, legacyHeaders: false, forwarded: true);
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

    /** One member and the comma in front of it, in a field read backwards: a quote with an odd run of backslashes in front of it is escaped. */
    private const string LAST_MEMBER = '/\G((?:[^,"]++|"(?:[^"]++|"(?=\\\\(?:\\\\\\\\)*+(?!\\\\)))*+")*+),/';

    /** One parameter and what ends it: a token, or a quoted string with its escapes; or nothing, between two semicolons. */
    private const string PARAMETER = '/\G\s*+(?:([!#$%&\'*+\-.^_`|~0-9A-Za-z]++)\s*+=\s*+("(?:[^"\\\\]++|\\\\.)*+"|[!#$%&\'*+\-.^_`|~0-9A-Za-z:\[\]]++)\s*+)?(?:;|\z)/s';

    /** A host as RFC 3986 writes it, with an optional port: a name, an IPv4 address or a bracketed IPv6 one. */
    private const string HOST = '/\A(?<host>[A-Za-z0-9](?:[A-Za-z0-9\-.]*[A-Za-z0-9])?|\[[0-9A-Fa-f:.]+\])(?::(?<port>\d{1,5}))?\z/';

    /**
     * @param list<array{for: ?string, proto: ?string, host: ?string, port: ?int}> $hops rightmost (nearest the server) first
     */
    private function __construct(private array $hops) {}

    /** The hops of the request: Forwarded when it has a member and $forwarded allows it, else the X-Forwarded fields when $legacyHeaders does. */
    public static function of(ServerRequestInterface $request, bool $legacyHeaders, bool $forwarded): self
    {
        $hops = $forwarded ? self::forwarded(self::field($request, 'Forwarded')) : [];

        return new self($hops === [] && $legacyHeaders ? self::legacy($request) : $hops);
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
        $origin = null;

        foreach ($this->hops as $origin) {
            if ($origin['for'] === null || !$trusted($origin['for'])) {
                return $origin;
            }
        }

        return $origin;
    }

    /**
     * The field of the request; empty when there is none. ServerRequest
     * leaves out a field with a character none may hold. That it came is
     * known from the server parameters, but its text is never read there:
     * the application may have removed the field itself.
     *
     * @return string|null null for a field that came and cannot be read
     */
    private static function field(ServerRequestInterface $request, string $name): ?string
    {
        $line = $request->getHeaderLine($name);
        $server = $request->getServerParams();
        $key = 'HTTP_' . strtoupper(strtr($name, '-', '_'));
        $received = isset($server[$key]) && is_string($server[$key]) ? $server[$key] : '';

        return $line === '' && !HttpGrammar::isFieldValue($received) ? null : $line;
    }

    /** @return list<array{for: ?string, proto: ?string, host: ?string, port: ?int}> */
    private static function forwarded(?string $field): array
    {
        $hops = [];

        foreach (self::members($field) as $member) {
            $pairs = $member === null ? [] : self::pairs($member);
            $hops[] = self::hop(for: $pairs['for'] ?? null, proto: $pairs['proto'] ?? null, host: $pairs['host'] ?? null);
        }

        return $hops;
    }

    /** @return list<array{for: ?string, proto: ?string, host: ?string, port: ?int}> */
    private static function legacy(ServerRequestInterface $request): array
    {
        $line = self::field($request, 'X-Forwarded-For');

        if ($line === '') {
            return [];
        }

        $protos = self::values(self::field($request, 'X-Forwarded-Proto'));
        $hosts = self::values(self::field($request, 'X-Forwarded-Host'));
        $ports = self::values(self::field($request, 'X-Forwarded-Port'));
        $hops = [];

        foreach (self::values($line) as $place => $address) {
            $host = self::at($hosts, $place);
            $port = self::at($ports, $place);
            $hops[] = self::hop(for: $address, proto: self::at($protos, $place), host: $host === null || $port === null ? $host : $host . ':' . $port);
        }

        return $hops;
    }

    /**
     * The values of a list field without quoted strings, the last one first.
     *
     * @return list<string|null> with a null in the place of what a limit left unread, or of a field that cannot be read
     */
    private static function values(?string $line): array
    {
        if ($line === null) {
            return [null];
        }

        $values = array_reverse(array_map(trim(...), explode(',', substr($line, -self::MAX_LENGTH))));

        return self::bounded(strlen($line) > self::MAX_LENGTH ? [...array_slice($values, 0, -1), null] : $values);
    }

    /**
     * The value in the same place from the end as the address: a proxy that
     * adds to one field adds to the others. One that overwrites leaves a
     * single value, which holds for every hop. Without a value in that place
     * there is none: the others are of another hop, or the client's.
     *
     * @param list<string|null> $values
     */
    private static function at(array $values, int $place): ?string
    {
        $value = $values[count($values) === 1 ? 0 : $place] ?? null;

        return $value === '' ? null : $value;
    }

    /**
     * The members of a Forwarded field, the last one first, empty ones left
     * out. The field is read from its last byte: a proxy adds its own there,
     * so an open quote a client sent does not reach it.
     *
     * @return list<string|null> with a null in the place of what a limit, or a quote without its pair, left unread, or of a field that cannot be read
     */
    private static function members(?string $field): array
    {
        if ($field === null) {
            return [null];
        }

        $cut = strlen($field) > self::MAX_LENGTH;
        $backwards = strrev($cut ? substr($field, -self::MAX_LENGTH) : ',' . $field);
        preg_match_all(self::LAST_MEMBER, $backwards, $matches);
        $members = array_values(array_filter(array_map(static fn(string $member): string => trim(strrev($member)), $matches[1]), static fn(string $member): bool => $member !== ''));

        return self::bounded($cut || implode('', $matches[0]) !== $backwards ? [...$members, null] : $members);
    }

    /**
     * The MAX_HOPS members nearest the server, and a null in the place of the others.
     *
     * @param list<string|null> $members
     *
     * @return list<string|null>
     */
    private static function bounded(array $members): array
    {
        return count($members) > self::MAX_HOPS ? [...array_slice($members, 0, self::MAX_HOPS), null] : $members;
    }

    /**
     * The parameters of one member, names in lower case, quoted values
     * unescaped; none for a member out of the grammar or with a name twice.
     *
     * @return array<string, string>
     */
    private static function pairs(string $member): array
    {
        preg_match_all(self::PARAMETER, $member, $matches);
        $names = array_filter(array_map(strtolower(...), $matches[1]), static fn(string $name): bool => $name !== '');

        if (implode('', $matches[0]) !== $member || count(array_unique($names)) !== count($names)) {
            return [];
        }

        return array_map(self::unquoted(...), array_combine($names, array_intersect_key($matches[2], $names)));
    }

    private static function unquoted(string $value): string
    {
        return str_starts_with($value, '"') ? (string) preg_replace('/\\\\(.)/s', '$1', substr($value, 1, -1)) : $value;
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
}
