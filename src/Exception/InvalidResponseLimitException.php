<?php

declare(strict_types=1);

namespace KaririCode\Http\Exception;

/**
 * A client response limit below one byte: no answer with content would
 * pass it, so it is a mistake and not a limit. Null, the default, sets no
 * limit.
 *
 * One final class per failure (KaririCode Specification 4.8.1 §8.4,
 * ADR-009): a kariricode/contract Configuration failure through its base,
 * code HTTP_1768 (HttpCode::InvalidResponseLimit).
 *
 * Preconditions: built only by its named constructor; the limit given is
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
 * use KaririCode\Http\Exception\InvalidResponseLimitException;
 *
 * try {
 *     new HttpClient(maxResponseBytes: 0);
 * } catch (InvalidResponseLimitException $e) {
 *     $refused = $e;
 * }
 *
 * assert(isset($refused));
 * assert($refused->limit === 0);
 * assert($refused->getCode() === 1768);
 * ```
 *
 * References: KaririCode Specification 4.8.1 §8.4, E-047; ADR-009,
 * ADR-013.
 *
 * @see https://github.com/KaririCode-PHP/exception/blob/main/CODE-BLOCKS.md
 *
 * @api
 */
final class InvalidResponseLimitException extends InvalidConfigurationException
{
    /** The limit the client was given, in bytes. */
    public private(set) int $limit = 0;

    private function __construct(string $message)
    {
        parent::__construct(HttpCode::InvalidResponseLimit, $message);
    }

    public static function belowOneByte(int $limit): self
    {
        $failure = new self('A client response limit must be at least one byte.');
        $failure->limit = $limit;

        return $failure;
    }
}
