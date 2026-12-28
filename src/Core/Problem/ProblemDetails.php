<?php

declare(strict_types=1);

namespace KaririCode\Http\Core\Problem;

use KaririCode\Contract\Result\ValidationError;
use KaririCode\Exception\Category;
use KaririCode\Exception\Failure;
use KaririCode\Http\Core\Message\Response;
use KaririCode\Http\Core\Message\Stream;
use KaririCode\Http\Enum\StatusCode;
use Psr\Http\Message\ResponseInterface;

/**
 * Encodes a kariricode/exception Failure as an RFC 9457 response: the
 * status Specification ADR-001 sets for its category, `type: about:blank`
 * with the status phrase as title, the failure's text as detail, and the
 * extension members `code`, `errors` (one entry per field error, with a
 * JSON Pointer) and `correlationId`. 429 and 503 carry Retry-After when the
 * failure knows its delay; 401 carries the configured WWW-Authenticate
 * challenge, which RFC 9110 requires. `encodeAs()` writes the same body
 * with a status the protocol edge knows and the category cannot say, such
 * as the 405 of a path that does not take the method (ADR-011).
 *
 * ARFA 1.3: P4 (the HTTP encoding of a protocol-neutral failure, §7.2 and
 * step 13). Specification 4.8.1: final, immutable.
 *
 * Preconditions: the challenge is a valid WWW-Authenticate value; debug is
 * false in production builds (Spec §23.6), since it adds the cause's class
 * and message to the body.
 *
 * Thread-safety: immutable; safe to share.
 *
 * Side effects: none; each call builds a new response.
 *
 * Example:
 *
 * ```php
 * use KaririCode\Contract\Result\ValidationError;
 * use KaririCode\Contract\Result\ValidationResult;
 * use KaririCode\Exception\Failure;
 * use KaririCode\Http\Core\Problem\ProblemDetails;
 *
 * $error = new class implements ValidationError {
 *     public string $field = 'address.zip';
 *     public string $code = 'required';
 *     public string $message = 'The zip code is required.';
 * };
 * $result = new class ($error) implements ValidationResult {
 *     public bool $isValid = false;
 *     public array $errors;
 *
 *     public function __construct(ValidationError $error)
 *     {
 *         $this->errors = [$error];
 *     }
 * };
 * $response = (new ProblemDetails())->encode(Failure::invalid($result), 'req-42');
 * $problem = json_decode((string) $response->getBody(), true);
 *
 * assert($response->getStatusCode() === 422);
 * assert($problem['errors'][0]['pointer'] === '#/address/zip');
 * ```
 *
 * References: RFC 9457 §3, §3.2 and §4.2.1; RFC 9110 §10.2.3, §11.6.1 and
 * §15; RFC 6901 (JSON Pointer); KaririCode Specification ADR-001; ADR-008,
 * ADR-011.
 *
 * @see https://www.rfc-editor.org/rfc/rfc9457#section-3
 *
 * @api
 */
final readonly class ProblemDetails
{
    private const int JSON_FLAGS = JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE;

    public function __construct(
        private string $challenge = 'Bearer',
        private bool $debug = false,
    ) {}

    public function encode(Failure $failure, ?string $correlationId = null): ResponseInterface
    {
        return $this->encodeAs(status: self::statusOf($failure), failure: $failure, correlationId: $correlationId);
    }

    /**
     * The failure with a status the edge chose, for one its category cannot
     * name: a 405 from routing, a 412 or a 415 from the conventions of a
     * REST API. The body, and the headers a 401, 429 or 503 needs, are those
     * of encode().
     */
    public function encodeAs(StatusCode $status, Failure $failure, ?string $correlationId = null): ResponseInterface
    {
        $headers = ['Content-Type' => 'application/problem+json'];

        if ($status === StatusCode::Unauthorized) {
            $headers['WWW-Authenticate'] = $this->challenge;
        }

        if ($failure->retryAfterSeconds !== null && ($status === StatusCode::TooManyRequests || $status === StatusCode::ServiceUnavailable)) {
            $headers['Retry-After'] = (string) $failure->retryAfterSeconds;
        }

        return new Response(
            statusCode: $status->code(),
            headers: $headers,
            body: Stream::fromString(json_encode($this->problem(failure: $failure, status: $status, correlationId: $correlationId), self::JSON_FLAGS)),
        );
    }

    /** @return array<string, mixed> */
    private function problem(Failure $failure, StatusCode $status, ?string $correlationId): array
    {
        $problem = [
            'type' => 'about:blank',
            'title' => $status->reasonPhrase(),
            'status' => $status->code(),
            'detail' => $failure->message,
        ];

        if ($failure->code !== null) {
            $problem['code'] = $failure->code;
        }

        if ($failure->violations !== []) {
            $problem['errors'] = array_map(self::violation(...), $failure->violations);
        }

        if ($correlationId !== null) {
            $problem['correlationId'] = $correlationId;
        }

        if ($this->debug && $failure->cause !== null) {
            $problem['debug'] = ['exception' => $failure->cause::class, 'message' => $failure->cause->getMessage()];
        }

        return $problem;
    }

    /** @return array{detail: string, pointer: string, code: string} */
    private static function violation(ValidationError $error): array
    {
        return ['detail' => $error->message, 'pointer' => self::pointer($error->field), 'code' => $error->code];
    }

    /** A dotted field path as a JSON Pointer fragment (RFC 6901): `address.zip` is `#/address/zip`. */
    private static function pointer(string $field): string
    {
        $segments = array_map(
            static fn(string $segment): string => rawurlencode(str_replace(['~', '/'], ['~0', '~1'], $segment)),
            explode('.', $field),
        );

        return '#/' . implode('/', $segments);
    }

    /** The status Specification ADR-001 sets for each category. */
    private static function statusOf(Failure $failure): StatusCode
    {
        return match ($failure->category) {
            Category::Validation => StatusCode::UnprocessableContent,
            Category::Protocol => StatusCode::BadRequest,
            Category::NotFound => StatusCode::NotFound,
            Category::Unauthenticated => StatusCode::Unauthorized,
            Category::PermissionDenied => StatusCode::Forbidden,
            Category::Conflict => StatusCode::Conflict,
            Category::ResourceExhausted => StatusCode::TooManyRequests,
            Category::DeadlineExceeded => StatusCode::GatewayTimeout,
            Category::Runtime => $failure->retryAfterSeconds === null ? StatusCode::InternalServerError : StatusCode::ServiceUnavailable,
            Category::Configuration, Category::ContainerFailure, Category::Internal => StatusCode::InternalServerError,
        };
    }
}
