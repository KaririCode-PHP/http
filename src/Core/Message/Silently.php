<?php

declare(strict_types=1);

namespace KaririCode\Http\Core\Message;

/**
 * Runs a filesystem or output call with PHP's warnings silenced, so the
 * caller acts on the call's return value (false) and throws a coded
 * exception instead of leaving a warning in the log; the `@` operator is not
 * used (Specification 4.8.1 §29.2).
 *
 * ARFA 1.3: P2 (wraps one I/O step). Specification 4.8.1: stateless, final.
 *
 * Preconditions: the closure reports failure through its return value.
 *
 * Thread-safety: installs a handler for the duration of the call and
 * restores the previous one, even when the closure throws.
 *
 * Side effects: those of the closure.
 *
 * Example:
 *
 * ```php
 * use KaririCode\Http\Core\Message\Silently;
 *
 * $missing = sys_get_temp_dir() . '/no-such-directory/invoice.pdf';
 *
 * // no warning is raised: the caller decides what false means
 * $handle = Silently::run(static fn(): mixed => fopen($missing, 'r'));
 *
 * assert($handle === false);
 * ```
 *
 * References: PHP manual, set_error_handler(); KaririCode Specification 4.8.1
 * §29.2.
 *
 * @see https://www.php.net/manual/en/function.set-error-handler.php
 *
 * @api
 */
final class Silently
{
    /**
     * @template T
     *
     * @param \Closure(): T $operation
     *
     * @return T
     */
    public static function run(\Closure $operation): mixed
    {
        set_error_handler(static fn(): bool => true);

        try {
            return $operation();
        } finally {
            restore_error_handler();
        }
    }
}
