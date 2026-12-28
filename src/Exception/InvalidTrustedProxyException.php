<?php

declare(strict_types=1);

namespace KaririCode\Http\Exception;

/**
 * A trusted proxy that is not an IP address or a CIDR range.
 *
 * One final class per failure (KaririCode Specification 4.8.1 §8.4,
 * ADR-009): a kariricode/contract Configuration failure, code HTTP_1763
 * (HttpCode::InvalidTrustedProxy). Its private constructor fixes the code;
 * each named constructor states one rule. It extends
 * InvalidConfigurationException, so a catch of that name takes it with the
 * other failures of its block.
 *
 * Preconditions: built only by its named constructors; a message names
 * the rule and never the rejected value, which may come from a client:
 * that is typed data on the failure (E-047).
 *
 * Thread-safety: an exception belongs to the call that threw it.
 *
 * Side effects: none.
 *
 * Example:
 *
 * ```php
 * use KaririCode\Http\Core\Security\TlsConfiguration;
 * use KaririCode\Http\Exception\InvalidTrustedProxyException;
 *
 * try {
 *     new TlsConfiguration(trustedProxies: ['10.0.0.0/33']);
 * } catch (InvalidTrustedProxyException $e) {
 *     $refused = $e;
 * }
 *
 * assert(isset($refused));
 * assert($refused->proxy === '10.0.0.0/33');
 * assert($refused->getCode() === 1763);
 * ```
 *
 * References: PSR-7; KaririCode Specification 4.8.1 §8.4, E-047, E-073 …
 * E-076; ADR-003, ADR-009.
 *
 * @see https://github.com/KaririCode-PHP/exception/blob/main/CODE-BLOCKS.md
 *
 * @api
 */
final class InvalidTrustedProxyException extends InvalidConfigurationException
{
    /** The entry that was refused. */
    public private(set) string $proxy = '';

    private function __construct(string $message)
    {
        parent::__construct(HttpCode::InvalidTrustedProxy, $message);
    }

    public static function malformed(string $proxy): self
    {
        $failure = new self('A trusted proxy is an IP address or a CIDR range.');
        $failure->proxy = $proxy;

        return $failure;
    }
}
