<?php

declare(strict_types=1);

namespace KaririCode\Http\Exception;

/**
 * A pinned fingerprint that is not a SHA-256 digest, which has 64 hexadecimal
 * digits. SHA-1 is no longer collision resistant, and a value of another
 * length matches no fingerprint this package computes.
 *
 * One final class per failure (KaririCode Specification 4.8.1 §8.4,
 * ADR-009): a kariricode/contract Configuration failure through its base,
 * code HTTP_1769 (HttpCode::InvalidFingerprint).
 *
 * Preconditions: built only by its named constructor; the value given is
 * typed data on the failure, never part of the message (E-047).
 *
 * Thread-safety: an exception belongs to the call that threw it.
 *
 * Side effects: none.
 *
 * Example:
 *
 * ```php
 * use KaririCode\Http\Core\Security\TlsConfiguration;
 * use KaririCode\Http\Exception\InvalidFingerprintException;
 *
 * try {
 *     new TlsConfiguration(trustedFingerprints: [sha1('a certificate')]);
 * } catch (InvalidFingerprintException $e) {
 *     $refused = $e;
 * }
 *
 * assert(isset($refused));
 * assert($refused->getCode() === 1769);
 * ```
 *
 * References: KaririCode Specification 4.8.1 §8.4, E-047; OWASP ASVS 5.0
 * V11.4.1; ADR-007, ADR-009.
 *
 * @see https://github.com/KaririCode-PHP/exception/blob/main/CODE-BLOCKS.md
 *
 * @api
 */
final class InvalidFingerprintException extends InvalidConfigurationException
{
    /** The value that was refused. */
    public private(set) string $fingerprint = '';

    private function __construct(string $message)
    {
        parent::__construct(HttpCode::InvalidFingerprint, $message);
    }

    public static function notSha256(string $fingerprint): self
    {
        $failure = new self('A pinned fingerprint is a SHA-256 digest: 64 hexadecimal digits, with or without colons.');
        $failure->fingerprint = $fingerprint;

        return $failure;
    }
}
