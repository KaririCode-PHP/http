<?php

declare(strict_types=1);

namespace KaririCode\Http\Tests\Unit\Core\Middleware;

use KaririCode\Contract\Exception\NotFound;
use KaririCode\Exception\Category;
use KaririCode\Exception\Failure;
use KaririCode\Http\Core\Message\Response;
use KaririCode\Http\Core\Message\ServerRequest;
use KaririCode\Http\Core\Middleware\ProblemDetailsMiddleware;
use KaririCode\Http\Core\Problem\ProblemDetails;
use KaririCode\Http\Tests\Support\RecordingHandler;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\RequestHandlerInterface;
use Throwable;

#[CoversClass(ProblemDetailsMiddleware::class)]
final class ProblemDetailsMiddlewareTest extends TestCase
{
    #[Test]
    public function aResponseFromInsidePassesUnchanged(): void
    {
        $response = new Response(201);

        self::assertSame($response, (new ProblemDetailsMiddleware())->process(new ServerRequest('GET', '/invoices'), new RecordingHandler($response)));
    }

    #[Test]
    public function aThrowableFromInsideIsAnsweredAsProblemDetails(): void
    {
        $response = (new ProblemDetailsMiddleware())->process(new ServerRequest('GET', '/invoices/7'), self::throwing(new class ('[IV_7210] No invoice has that number.') extends \OutOfBoundsException implements NotFound {}));

        self::assertSame(404, $response->getStatusCode());
        self::assertSame('application/problem+json', $response->getHeaderLine('Content-Type'));
        self::assertStringContainsString('"detail":"No invoice has that number."', (string) $response->getBody());
    }

    #[Test]
    public function onlyAFaultOfTheServerIsReported(): void
    {
        /** @var list<array{Throwable, Failure}> $reported */
        $reported = [];
        $middleware = new ProblemDetailsMiddleware(report: static function (Throwable $error, Failure $failure) use (&$reported): void {
            $reported[] = [$error, $failure];
        });
        $fault = new \LogicException('SELECT * FROM ledger');

        $middleware->process(new ServerRequest('GET', '/invoices/7'), self::throwing(new class ('[IV_7210] gone') extends \OutOfBoundsException implements NotFound {}));
        $response = $middleware->process(new ServerRequest('GET', '/invoices'), self::throwing($fault));

        self::assertSame(500, $response->getStatusCode());
        self::assertCount(1, $reported);
        self::assertSame($fault, $reported[0][0]);
        self::assertSame(Category::Internal, $reported[0][1]->category);
    }

    #[Test]
    public function theResponseQuotesTheCorrelationIdOfTheRequest(): void
    {
        $middleware = new ProblemDetailsMiddleware(correlate: static fn(ServerRequestInterface $request): string => $request->getHeaderLine('X-Request-Id'));
        $request = (new ServerRequest('GET', '/invoices'))->withHeader('X-Request-Id', 'req-42');

        $response = $middleware->process($request, self::throwing(new \LogicException('boom')));

        self::assertStringContainsString('"correlationId":"req-42"', (string) $response->getBody());
    }

    #[Test]
    public function theEncoderIsTheOneGiven(): void
    {
        $middleware = new ProblemDetailsMiddleware(problems: new ProblemDetails(debug: true));

        $response = $middleware->process(new ServerRequest('GET', '/invoices'), self::throwing(new \LogicException('SELECT * FROM ledger')));

        self::assertStringContainsString('"message":"SELECT * FROM ledger"', (string) $response->getBody());
    }

    private static function throwing(Throwable $error): RequestHandlerInterface
    {
        return new readonly class ($error) implements RequestHandlerInterface {
            public function __construct(private Throwable $error) {}

            #[\Override]
            public function handle(ServerRequestInterface $request): ResponseInterface
            {
                throw $this->error;
            }
        };
    }
}
