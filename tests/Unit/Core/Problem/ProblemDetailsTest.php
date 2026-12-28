<?php

declare(strict_types=1);

namespace KaririCode\Http\Tests\Unit\Core\Problem;

use Closure;
use KaririCode\Contract\Exception\ClientSafe;
use KaririCode\Contract\Exception\Configuration;
use KaririCode\Contract\Exception\Conflict;
use KaririCode\Contract\Exception\ContainerFailure;
use KaririCode\Contract\Exception\DeadlineExceeded;
use KaririCode\Contract\Exception\NotFound;
use KaririCode\Contract\Exception\PermissionDenied;
use KaririCode\Contract\Exception\Protocol;
use KaririCode\Contract\Exception\ResourceExhausted;
use KaririCode\Contract\Exception\Runtime;
use KaririCode\Contract\Exception\Unauthenticated;
use KaririCode\Contract\Exception\Validation;
use KaririCode\Contract\Resilience\CallNotPermittedException;
use KaririCode\Contract\Result\ValidationError;
use KaririCode\Contract\Result\ValidationResult;
use KaririCode\Exception\Failure;
use KaririCode\Http\Core\Problem\ProblemDetails;
use KaririCode\Http\Enum\StatusCode;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Psr\Http\Message\ResponseInterface;
use Throwable;

#[CoversClass(ProblemDetails::class)]
final class ProblemDetailsTest extends TestCase
{
    /**
     * @return iterable<string, array{Closure(): Throwable, int, string}>
     */
    public static function failures(): iterable
    {
        yield 'validation' => [static fn(): Throwable => new class ('[IV_7200] The amount cannot be negative.') extends \DomainException implements Validation {}, 422, 'Unprocessable Content'];
        yield 'protocol' => [static fn(): Throwable => new class ('[IV_7230] The payload is not JSON.') extends \UnexpectedValueException implements Protocol {}, 400, 'Bad Request'];
        yield 'not found' => [static fn(): Throwable => new class ('[IV_7210] No invoice has that number.') extends \OutOfBoundsException implements NotFound {}, 404, 'Not Found'];
        yield 'unauthenticated' => [static fn(): Throwable => new class ('token expired') extends \RuntimeException implements Unauthenticated {}, 401, 'Unauthorized'];
        yield 'permission denied' => [static fn(): Throwable => new class ('tenant suspended') extends \RuntimeException implements PermissionDenied {}, 403, 'Forbidden'];
        yield 'conflict' => [static fn(): Throwable => new class ('version 3 expected') extends \RuntimeException implements Conflict {}, 409, 'Conflict'];
        yield 'resource exhausted' => [static fn(): Throwable => self::exhausted(12), 429, 'Too Many Requests'];
        yield 'deadline exceeded' => [static fn(): Throwable => new class ('ledger took 5 s') extends \RuntimeException implements DeadlineExceeded {}, 504, 'Gateway Timeout'];
        yield 'runtime with a delay' => [static fn(): Throwable => self::openCircuit(30), 503, 'Service Unavailable'];
        yield 'runtime without a delay' => [static fn(): Throwable => new class ('redis down') extends \RuntimeException implements Runtime {}, 500, 'Internal Server Error'];
        yield 'configuration' => [static fn(): Throwable => new class ('tax rate unset') extends \InvalidArgumentException implements Configuration {}, 500, 'Internal Server Error'];
        yield 'container failure' => [static fn(): Throwable => new class ('a -> b -> a') extends \LogicException implements ContainerFailure {}, 500, 'Internal Server Error'];
        yield 'no family' => [static fn(): Throwable => new \LogicException('SELECT * FROM ledger'), 500, 'Internal Server Error'];
    }

    /**
     * @param Closure(): Throwable $build
     */
    #[Test]
    #[DataProvider('failures')]
    public function eachCategoryAnswersTheStatusOfSpecificationAdr001(Closure $build, int $status, string $title): void
    {
        $response = (new ProblemDetails())->encode(Failure::of($build()));
        $problem = self::problem($response);

        self::assertSame($status, $response->getStatusCode());
        self::assertSame('application/problem+json', $response->getHeaderLine('Content-Type'));
        self::assertSame('about:blank', $problem['type']);
        self::assertSame($title, $problem['title']);
        self::assertSame($status, $problem['status']);
    }

    #[Test]
    public function aFaultTheCallerCanActOnShowsItsTextAndItsCode(): void
    {
        $problem = self::problem((new ProblemDetails())->encode(Failure::of(new class ('[IV_7210] No invoice has that number.') extends \OutOfBoundsException implements NotFound {})));

        self::assertSame('No invoice has that number.', $problem['detail']);
        self::assertSame('IV_7210', $problem['code']);
        self::assertArrayNotHasKey('errors', $problem);
        self::assertArrayNotHasKey('correlationId', $problem);
        self::assertArrayNotHasKey('debug', $problem);
    }

    #[Test]
    #[Group('fail-closed')]
    public function aFaultOfTheServerShowsNeitherItsMessageNorItsCode(): void
    {
        $problem = self::problem((new ProblemDetails())->encode(Failure::of(new \LogicException('[IV_7250] SELECT * FROM ledger'))));

        self::assertSame('The server could not complete the request.', $problem['detail']);
        self::assertArrayNotHasKey('code', $problem);
    }

    #[Test]
    public function aClientSafeTextIsTheDetail(): void
    {
        $failure = Failure::of(new class ('signed with retired key k1') extends \RuntimeException implements Unauthenticated, ClientSafe {
            #[\Override]
            public function clientMessage(): string
            {
                return 'The access token was rejected.';
            }
        });

        self::assertSame('The access token was rejected.', self::problem((new ProblemDetails())->encode($failure))['detail']);
    }

    #[Test]
    public function everyFieldErrorBecomesAnEntryWithAJsonPointer(): void
    {
        $failure = Failure::invalid(self::validationResult([
            self::error('email', 'required', 'The email is required.'),
            self::error('address.zip', 'format', 'The ZIP code has 8 digits.'),
            self::error('a/b.c~d', 'odd', 'Slashes and tildes are escaped.'),
            self::error('first name', 'odd', 'Spaces are percent-encoded.'),
        ]));

        $problem = self::problem((new ProblemDetails())->encode($failure));

        self::assertSame('The request content is invalid.', $problem['detail']);
        self::assertSame([
            ['detail' => 'The email is required.', 'pointer' => '#/email', 'code' => 'required'],
            ['detail' => 'The ZIP code has 8 digits.', 'pointer' => '#/address/zip', 'code' => 'format'],
            ['detail' => 'Slashes and tildes are escaped.', 'pointer' => '#/a~1b/c~0d', 'code' => 'odd'],
            ['detail' => 'Spaces are percent-encoded.', 'pointer' => '#/first%20name', 'code' => 'odd'],
        ], $problem['errors']);
    }

    #[Test]
    public function retryAfterGoesWithA429OrA503ThatKnowsItsDelay(): void
    {
        $problems = new ProblemDetails();

        self::assertSame('12', $problems->encode(Failure::of(self::exhausted(12)))->getHeaderLine('Retry-After'));
        self::assertSame('30', $problems->encode(Failure::of(self::openCircuit(30)))->getHeaderLine('Retry-After'));
        self::assertFalse($problems->encode(Failure::of(self::exhausted(null)))->hasHeader('Retry-After'));
        self::assertFalse($problems->encode(Failure::of(self::openCircuit(null)))->hasHeader('Retry-After'));
        self::assertFalse($problems->encode(Failure::of(new class ('[IV_7210] gone') extends \OutOfBoundsException implements NotFound {}))->hasHeader('Retry-After'));
    }

    #[Test]
    public function a401CarriesTheConfiguredChallengeAndNoOtherStatusDoes(): void
    {
        $problems = new ProblemDetails(challenge: 'Bearer realm="api"');

        self::assertSame('Bearer realm="api"', $problems->encode(Failure::of(new class ('expired') extends \RuntimeException implements Unauthenticated {}))->getHeaderLine('WWW-Authenticate'));
        self::assertSame('Bearer', (new ProblemDetails())->encode(Failure::of(new class ('expired') extends \RuntimeException implements Unauthenticated {}))->getHeaderLine('WWW-Authenticate'));
        self::assertFalse($problems->encode(Failure::of(new class ('denied') extends \RuntimeException implements PermissionDenied {}))->hasHeader('WWW-Authenticate'));
    }

    #[Test]
    public function theCorrelationIdIsQuotedWhenGiven(): void
    {
        $problem = self::problem((new ProblemDetails())->encode(Failure::of(new \LogicException('boom')), '4bf92f3577b34da6a3ce929d0e0e4736'));

        self::assertSame('4bf92f3577b34da6a3ce929d0e0e4736', $problem['correlationId']);
    }

    #[Test]
    public function debugAddsTheCauseAndOnlyWhenThereIsOne(): void
    {
        $debug = new ProblemDetails(debug: true);

        self::assertSame(['exception' => \LogicException::class, 'message' => 'SELECT * FROM ledger'], self::problem($debug->encode(Failure::of(new \LogicException('SELECT * FROM ledger'))))['debug']);
        self::assertArrayNotHasKey('debug', self::problem($debug->encode(Failure::invalid(self::validationResult([self::error('email', 'required', 'Required.')])))));
        self::assertArrayNotHasKey('debug', self::problem((new ProblemDetails())->encode(Failure::of(new \LogicException('SELECT * FROM ledger')))));
    }

    #[Test]
    public function theBodyKeepsSlashesAndAccentsAndReplacesInvalidUtf8(): void
    {
        $body = (string) (new ProblemDetails())->encode(Failure::of(new class ("Configuração / inválida \xC3\x28") extends \DomainException implements Validation {}))->getBody();

        self::assertStringContainsString('Configuração / inválida', $body);
        self::assertStringContainsString("\u{FFFD}(", $body);
    }

    #[Test]
    public function encodeAsWritesTheSameBodyWithTheStatusTheEdgeChose(): void
    {
        $failure = Failure::of(new class ('[RO_5011] The path takes GET and HEAD.') extends \OutOfBoundsException implements NotFound {});
        $problems = new ProblemDetails(challenge: 'Bearer realm="api"');

        $refused = $problems->encodeAs(status: StatusCode::MethodNotAllowed, failure: $failure, correlationId: 'trace-7');
        $unauthorized = $problems->encodeAs(status: StatusCode::Unauthorized, failure: $failure);

        self::assertSame([405, 'application/problem+json'], [$refused->getStatusCode(), $refused->getHeaderLine('Content-Type')]);
        self::assertSame(
            ['type' => 'about:blank', 'title' => 'Method Not Allowed', 'status' => 405, 'detail' => 'The path takes GET and HEAD.', 'code' => 'RO_5011', 'correlationId' => 'trace-7'],
            self::problem($refused),
        );
        self::assertFalse($refused->hasHeader('WWW-Authenticate'));
        self::assertSame('Bearer realm="api"', $unauthorized->getHeaderLine('WWW-Authenticate'), 'a 401 carries its challenge whoever chose it');
        self::assertSame(404, $problems->encode($failure)->getStatusCode(), 'encode() still answers by category');
    }

    /**
     * @return array<string, mixed>
     */
    private static function problem(ResponseInterface $response): array
    {
        $problem = json_decode((string) $response->getBody(), true, 512, JSON_THROW_ON_ERROR);
        self::assertIsArray($problem);

        /** @var array<string, mixed> $problem */
        return $problem;
    }

    private static function exhausted(?int $delay): ResourceExhausted
    {
        return new class ($delay) extends \RuntimeException implements ResourceExhausted {
            public function __construct(public readonly ?int $retryAfterSeconds)
            {
                parent::__construct('quota used up');
            }
        };
    }

    private static function openCircuit(?int $delay): CallNotPermittedException
    {
        return new class ($delay) extends \RuntimeException implements CallNotPermittedException {
            public function __construct(public readonly ?int $retryAfterSeconds)
            {
                parent::__construct('circuit open');
            }
        };
    }

    private static function error(string $field, string $code, string $message): ValidationError
    {
        return new readonly class ($field, $code, $message) implements ValidationError {
            public function __construct(public string $field, public string $code, public string $message) {}
        };
    }

    /**
     * @param list<ValidationError> $errors
     */
    private static function validationResult(array $errors): ValidationResult
    {
        return new readonly class ($errors) implements ValidationResult {
            public bool $isValid;

            /** @param list<ValidationError> $errors */
            public function __construct(public array $errors)
            {
                $this->isValid = $errors === [];
            }
        };
    }
}
