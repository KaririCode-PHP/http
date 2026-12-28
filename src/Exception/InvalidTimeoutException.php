<?php

declare(strict_types=1);

namespace KaririCode\Http\Exception;

/**
 * A client timeout that is not a positive number of seconds: zero, a
 * negative number or NAN would leave PHP's stream layer either waiting
 * forever or giving up at once.
 *
 * One final class per failure (KaririCode Specification 4.8.1 §8.4,
 * ADR-009): a kariricode/contract Configuration failure through its base,
 * code HTTP_1767 (HttpCode::InvalidTimeout).
 *
 * Preconditions: built only by its named constructor; the timeout given is
 * typed data on the failure, never part of the message (E-047).
 *
 * Thread-safety: an exception belongs to the call that threw it.
 *
 * Side effects: none.
 *
 * Example:
 *
 * ```php
 * use KaririCode\Http\Core\Client\HttpClient;
 * use KaririCode\Http\Exception\InvalidTimeoutException;
 *
 * try {
 *     new HttpClient(timeout: 0.0);
 * } catch (InvalidTimeoutException $e) {
 *     $refused = $e;
 * }
 *
 * assert(isset($refused));
 * assert($refused->timeout === 0.0);
 * assert($refused->getCode() === 1767);
 * ```
 *
 * References: KaririCode Specification 4.8.1 §8.4, E-047; ADR-009,
 * ADR-013.
 *
 * @see https://github.com/KaririCode-PHP/exception/blob/main/CODE-BLOCKS.md
 *
 * @api
 */
final class InvalidTimeoutException extends InvalidConfigurationException
{
    /** The timeout the client was given, in seconds. */
    public private(set) float $timeout = 0.0;

    private function __construct(string $message)
    {
        parent::__construct(HttpCode::InvalidTimeout, $message);
    }

    public static function notPositive(float $timeout): self
    {
        $failure = new self('A client timeout must be a positive number of seconds.');
        $failure->timeout = $timeout;

        return $failure;
    }
}
