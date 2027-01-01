<?php

declare(strict_types=1);

namespace KaririCode\Http\Enum;

/**
 * The family of fields in which the proxies in front of the application say
 * who the client is. A field that no proxy writes is the client's own words,
 * so TrustedProxyMiddleware reads the family the proxies write, and no other.
 *
 * Preconditions: none.
 *
 * Thread-safety: an enum; immutable.
 *
 * Side effects: none.
 *
 * Example:
 *
 * ```php
 * use KaririCode\Http\Core\Middleware\TrustedProxyMiddleware;
 * use KaririCode\Http\Enum\ForwardingFields;
 *
 * // nginx writes X-Forwarded-For, and passes a Forwarded on as the client sent it
 * $middleware = new TrustedProxyMiddleware(['10.0.0.0/8'], ForwardingFields::XForwarded);
 *
 * assert($middleware instanceof TrustedProxyMiddleware);
 * ```
 *
 * References: RFC 7239; OWASP ASVS 5.0 V4.1.3; ADR-012, amendments.
 *
 * @see https://www.rfc-editor.org/rfc/rfc7239
 *
 * @api
 */
enum ForwardingFields
{
    /** Forwarded, the field of RFC 7239 */
    case Forwarded;

    /** X-Forwarded-For with X-Forwarded-Proto, -Host and -Port, as most proxies write */
    case XForwarded;
}
