<?php

declare(strict_types=1);

namespace KaririCode\Http\Core\Security;

use Psr\Clock\ClockInterface;

/**
 * The wall clock ClientCertificateMiddleware uses by default to check a
 * certificate's validity period; tests and replay tools pass a frozen
 * PSR-20 clock instead, so no check depends on ambient time (Specification 4.8.1
 * §19.2). The instant is in UTC whatever date.timezone says, so the same
 * moment reads the same in logs from every host.
 *
 * ARFA 1.3: P4 (time arrives through PSR-20). Specification 4.8.1: stateless
 * service, final readonly.
 *
 * Preconditions: none.
 *
 * Thread-safety: stateless; safe to share.
 *
 * Side effects: reads the system clock.
 *
 * Example:
 *
 * ```php
 * use KaririCode\Http\Core\Security\SystemClock;
 *
 * $now = (new SystemClock())->now();
 *
 * // UTC whatever date.timezone says
 * assert($now->getOffset() === 0);
 * ```
 *
 * References: PSR-20 Clock; KaririCode Specification 4.8.1 §19.2.
 *
 * @see https://www.php-fig.org/psr/psr-20/
 *
 * @api
 */
final readonly class SystemClock implements ClockInterface
{
    #[\Override]
    public function now(): \DateTimeImmutable
    {
        return new \DateTimeImmutable('now', new \DateTimeZone('UTC'));
    }
}
