<?php

declare(strict_types=1);

namespace KaririCode\Http\Exception;

use KaririCode\Contract\Exception\Configuration;

/**
 * HttpNormalizer::normalize() given something that canNormalize() refuses:
 * the router asks canNormalize() first, so this marks a caller that
 * skipped that step (E-076).
 *
 * One final class per failure (KaririCode Specification 4.8.1 §8.4,
 * ADR-009): a kariricode/contract Configuration failure, code HTTP_1711
 * (HttpCode::NotAServerRequest). Its private constructor fixes the code;
 * each named constructor states one rule. It extends
 * InvalidMessageException, so a catch of that name takes it with the other
 * failures of its block.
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
 * use KaririCode\Http\Exception\UnsupportedRequestException;
 * use KaririCode\Http\Integration\HttpNormalizer;
 *
 * $normalizer = new HttpNormalizer();
 * assert(! $normalizer->canNormalize(new stdClass()));   // ask this first
 *
 * try {
 *     $normalizer->normalize(new stdClass());
 * } catch (UnsupportedRequestException $e) {
 *     $refused = $e;
 * }
 *
 * assert(isset($refused));
 * assert($refused->getCode() === 1711);
 * ```
 *
 * References: PSR-7; KaririCode Specification 4.8.1 §8.4, E-047, E-073 …
 * E-076; ADR-003, ADR-009.
 *
 * @see https://github.com/KaririCode-PHP/exception/blob/main/CODE-BLOCKS.md
 *
 * @api
 */
final class UnsupportedRequestException extends InvalidMessageException implements Configuration
{
    private function __construct(string $message)
    {
        parent::__construct(HttpCode::NotAServerRequest, $message);
    }

    public static function notAServerRequest(): self
    {
        return new self('HttpNormalizer::normalize() needs a PSR-7 server request; call canNormalize() first.');
    }
}
