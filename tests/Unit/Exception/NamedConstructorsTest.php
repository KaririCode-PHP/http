<?php

declare(strict_types=1);

namespace KaririCode\Http\Tests\Unit\Exception;

use KaririCode\Contract\Exception\ExceptionInterface;
use KaririCode\Exception\Category;
use KaririCode\Http\Core\Message\Request;
use KaririCode\Http\Exception\CorsWildcardWithCredentialsException;
use KaririCode\Http\Exception\EmitterException;
use KaririCode\Http\Exception\HttpCode;
use KaririCode\Http\Exception\InvalidBufferSizeException;
use KaririCode\Http\Exception\InvalidCorsOriginException;
use KaririCode\Http\Exception\InvalidFingerprintException;
use KaririCode\Http\Exception\InvalidHeaderNameException;
use KaririCode\Http\Exception\InvalidHeaderValueException;
use KaririCode\Http\Exception\InvalidHostException;
use KaririCode\Http\Exception\InvalidMethodException;
use KaririCode\Http\Exception\InvalidParsedBodyException;
use KaririCode\Http\Exception\InvalidPortException;
use KaririCode\Http\Exception\InvalidProtocolVersionException;
use KaririCode\Http\Exception\InvalidReasonPhraseException;
use KaririCode\Http\Exception\InvalidRequestTargetException;
use KaririCode\Http\Exception\InvalidResponseLimitException;
use KaririCode\Http\Exception\InvalidSchemeException;
use KaririCode\Http\Exception\InvalidStatusCodeException;
use KaririCode\Http\Exception\InvalidStreamModeException;
use KaririCode\Http\Exception\InvalidStreamResourceException;
use KaririCode\Http\Exception\InvalidTargetPathException;
use KaririCode\Http\Exception\InvalidTimeoutException;
use KaririCode\Http\Exception\InvalidTrustedProxyException;
use KaririCode\Http\Exception\InvalidUploadedFilesException;
use KaririCode\Http\Exception\InvalidVerifyDepthException;
use KaririCode\Http\Exception\NegativeMaxAgeException;
use KaririCode\Http\Exception\NetworkFailureException;
use KaririCode\Http\Exception\ResponseTooLargeException;
use KaririCode\Http\Exception\StreamDetachedException;
use KaririCode\Http\Exception\StreamNotReadableException;
use KaririCode\Http\Exception\StreamNotSeekableException;
use KaririCode\Http\Exception\StreamNotWritableException;
use KaririCode\Http\Exception\StreamOpenFailedException;
use KaririCode\Http\Exception\StreamOperationFailedException;
use KaririCode\Http\Exception\UnparsableResponseException;
use KaririCode\Http\Exception\UnparsableUriException;
use KaririCode\Http\Exception\UnresolvableMiddlewareException;
use KaririCode\Http\Exception\UnsendableRequestException;
use KaririCode\Http\Exception\UnsupportedRequestException;
use KaririCode\Http\Exception\UploadAlreadyMovedException;
use KaririCode\Http\Exception\UploadErrorException;
use KaririCode\Http\Exception\UploadMoveFailedException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use ReflectionClass;
use ReflectionMethod;

/**
 * Every named constructor of every failure (ADR-009): the code it carries,
 * the family it answers with, the message it writes and the data it keeps.
 * The arguments are distinct, so a datum written to the wrong property, or
 * not written, fails its case.
 */
#[CoversClass(CorsWildcardWithCredentialsException::class)]
#[CoversClass(EmitterException::class)]
#[CoversClass(InvalidBufferSizeException::class)]
#[CoversClass(InvalidCorsOriginException::class)]
#[CoversClass(InvalidHeaderNameException::class)]
#[CoversClass(InvalidHeaderValueException::class)]
#[CoversClass(InvalidHostException::class)]
#[CoversClass(InvalidMethodException::class)]
#[CoversClass(InvalidParsedBodyException::class)]
#[CoversClass(InvalidPortException::class)]
#[CoversClass(InvalidProtocolVersionException::class)]
#[CoversClass(InvalidReasonPhraseException::class)]
#[CoversClass(InvalidRequestTargetException::class)]
#[CoversClass(InvalidSchemeException::class)]
#[CoversClass(InvalidStatusCodeException::class)]
#[CoversClass(InvalidStreamModeException::class)]
#[CoversClass(InvalidStreamResourceException::class)]
#[CoversClass(InvalidTargetPathException::class)]
#[CoversClass(InvalidTrustedProxyException::class)]
#[CoversClass(InvalidUploadedFilesException::class)]
#[CoversClass(InvalidVerifyDepthException::class)]
#[CoversClass(NegativeMaxAgeException::class)]
#[CoversClass(StreamDetachedException::class)]
#[CoversClass(StreamNotReadableException::class)]
#[CoversClass(StreamNotSeekableException::class)]
#[CoversClass(StreamNotWritableException::class)]
#[CoversClass(StreamOpenFailedException::class)]
#[CoversClass(StreamOperationFailedException::class)]
#[CoversClass(UnparsableUriException::class)]
#[CoversClass(UnresolvableMiddlewareException::class)]
#[CoversClass(UnsupportedRequestException::class)]
#[CoversClass(UploadAlreadyMovedException::class)]
#[CoversClass(UploadErrorException::class)]
#[CoversClass(UploadMoveFailedException::class)]
#[CoversClass(InvalidFingerprintException::class)]
#[CoversClass(InvalidResponseLimitException::class)]
#[CoversClass(InvalidTimeoutException::class)]
#[CoversClass(NetworkFailureException::class)]
#[CoversClass(ResponseTooLargeException::class)]
#[CoversClass(UnparsableResponseException::class)]
#[CoversClass(UnsendableRequestException::class)]
final class NamedConstructorsTest extends TestCase
{
    /** @return array<string, array{\Closure(): ExceptionInterface, HttpCode, Category, string, array<string, mixed>}> */
    public static function namedConstructors(): array
    {
        $request = new Request('GET', 'https://example.com/');

        return [
            'InvalidTimeoutException::notPositive' => [
                static fn(): ExceptionInterface => InvalidTimeoutException::notPositive(timeout: -1.0),
                HttpCode::InvalidTimeout,
                Category::Configuration,
                '[HTTP_1767] A client timeout must be a positive number of seconds.',
                ['timeout' => -1.0],
            ],
            'InvalidResponseLimitException::belowOneByte' => [
                static fn(): ExceptionInterface => InvalidResponseLimitException::belowOneByte(limit: 0),
                HttpCode::InvalidResponseLimit,
                Category::Configuration,
                '[HTTP_1768] A client response limit must be at least one byte.',
                ['limit' => 0],
            ],
            'UnsendableRequestException::withoutHost' => [
                static fn(): ExceptionInterface => UnsendableRequestException::withoutHost(request: $request),
                HttpCode::UnsendableRequest,
                Category::Configuration,
                '[HTTP_1780] The client sends a request only to a URI that names a host.',
                ['request' => $request],
            ],
            'UnsendableRequestException::unsupportedScheme' => [
                static fn(): ExceptionInterface => UnsendableRequestException::unsupportedScheme(request: $request),
                HttpCode::UnsendableRequest,
                Category::Configuration,
                '[HTTP_1780] The client sends http and https requests only.',
                ['request' => $request],
            ],
            'UnsendableRequestException::unsupportedProtocolVersion' => [
                static fn(): ExceptionInterface => UnsendableRequestException::unsupportedProtocolVersion(request: $request),
                HttpCode::UnsendableRequest,
                Category::Configuration,
                '[HTTP_1780] The client sends HTTP/1.0 and HTTP/1.1 requests only.',
                ['request' => $request],
            ],
            'UnsendableRequestException::malformed' => [
                static fn(): ExceptionInterface => UnsendableRequestException::malformed(request: $request),
                HttpCode::UnsendableRequest,
                Category::Configuration,
                '[HTTP_1780] The client sends a method, a target and header fields in the grammar of HTTP only.',
                ['request' => $request],
            ],
            'NetworkFailureException::unreachable' => [
                static fn(): ExceptionInterface => NetworkFailureException::unreachable(request: $request, cause: 'Connection refused'),
                HttpCode::NetworkFailure,
                Category::Runtime,
                '[HTTP_1781] The client could not connect to the server.',
                ['request' => $request, 'cause' => 'Connection refused'],
            ],
            'NetworkFailureException::noAnswer' => [
                static fn(): ExceptionInterface => NetworkFailureException::noAnswer(request: $request),
                HttpCode::NetworkFailure,
                Category::Runtime,
                '[HTTP_1781] The server sent no HTTP response before the connection closed or timed out.',
                ['request' => $request, 'cause' => ''],
            ],
            'NetworkFailureException::timedOut' => [
                static fn(): ExceptionInterface => NetworkFailureException::timedOut(request: $request),
                HttpCode::NetworkFailure,
                Category::Runtime,
                '[HTTP_1781] The response body did not arrive within the timeout.',
                ['request' => $request, 'cause' => ''],
            ],
            'NetworkFailureException::cutShort' => [
                static fn(): ExceptionInterface => NetworkFailureException::cutShort(request: $request),
                HttpCode::NetworkFailure,
                Category::Runtime,
                '[HTTP_1781] The connection closed before the whole response body arrived.',
                ['request' => $request, 'cause' => ''],
            ],
            'UnparsableResponseException::withoutStatusLine' => [
                static fn(): ExceptionInterface => UnparsableResponseException::withoutStatusLine(),
                HttpCode::UnparsableResponse,
                Category::Protocol,
                '[HTTP_1782] The response has no status line with a version and a three-digit code.',
                [],
            ],
            'UnparsableResponseException::malformedHeader' => [
                static fn(): ExceptionInterface => UnparsableResponseException::malformedHeader(),
                HttpCode::UnparsableResponse,
                Category::Protocol,
                '[HTTP_1782] A response header line has no colon.',
                [],
            ],
            'UnparsableResponseException::rejected' => [
                static fn(): ExceptionInterface => UnparsableResponseException::rejected(previous: InvalidHeaderValueException::notFieldContent(headerName: 'X-Bad')),
                HttpCode::UnparsableResponse,
                Category::Protocol,
                '[HTTP_1782] The response carries a status or a header field a PSR-7 message cannot hold.',
                [],
            ],
            'UnparsableResponseException::interimsOverLimit' => [
                static fn(): ExceptionInterface => UnparsableResponseException::interimsOverLimit(),
                HttpCode::UnparsableResponse,
                Category::Protocol,
                '[HTTP_1782] The interim answers before the response are longer than the client reads.',
                [],
            ],
            'UnparsableResponseException::ambiguousLength' => [
                static fn(): ExceptionInterface => UnparsableResponseException::ambiguousLength(),
                HttpCode::UnparsableResponse,
                Category::Protocol,
                '[HTTP_1782] The Content-Length of the response is not one decimal length.',
                [],
            ],
            'UnparsableResponseException::unknownTransferCoding' => [
                static fn(): ExceptionInterface => UnparsableResponseException::unknownTransferCoding(),
                HttpCode::UnparsableResponse,
                Category::Protocol,
                '[HTTP_1782] The response uses a transfer coding other than chunked, which the client does not ask for.',
                [],
            ],
            'UnparsableResponseException::malformedChunk' => [
                static fn(): ExceptionInterface => UnparsableResponseException::malformedChunk(),
                HttpCode::UnparsableResponse,
                Category::Protocol,
                '[HTTP_1782] The response body breaks the chunked coding its header announces.',
                [],
            ],
            'ResponseTooLargeException::overLimit' => [
                static fn(): ExceptionInterface => ResponseTooLargeException::overLimit(limit: 1024),
                HttpCode::ResponseTooLarge,
                Category::Runtime,
                '[HTTP_1783] The response content is larger than the client was told to keep.',
                ['limit' => 1024],
            ],
            'InvalidHeaderNameException::notAToken' => [
                static fn(): ExceptionInterface => InvalidHeaderNameException::notAToken(),
                HttpCode::InvalidHeaderName,
                Category::Protocol,
                '[HTTP_1700] A header name must be an RFC 9110 token.',
                [],
            ],
            'InvalidHeaderValueException::notFieldContent' => [
                static fn(): ExceptionInterface => InvalidHeaderValueException::notFieldContent(headerName: 'X-Trace'),
                HttpCode::InvalidHeaderValue,
                Category::Protocol,
                '[HTTP_1701] Header "X-Trace" needs a string value without CR, LF or other control characters.',
                ['headerName' => 'X-Trace'],
            ],
            'InvalidMethodException::notAToken' => [
                static fn(): ExceptionInterface => InvalidMethodException::notAToken(),
                HttpCode::InvalidMethod,
                Category::Protocol,
                '[HTTP_1702] A request method must be an RFC 9110 token.',
                [],
            ],
            'InvalidProtocolVersionException::malformed' => [
                static fn(): ExceptionInterface => InvalidProtocolVersionException::malformed(),
                HttpCode::InvalidProtocolVersion,
                Category::Protocol,
                '[HTTP_1703] A protocol version is a digit, optionally followed by a dot and a digit.',
                [],
            ],
            'InvalidRequestTargetException::malformed' => [
                static fn(): ExceptionInterface => InvalidRequestTargetException::malformed(),
                HttpCode::InvalidRequestTarget,
                Category::Protocol,
                '[HTTP_1704] A request target must not be empty or contain whitespace or control characters.',
                [],
            ],
            'InvalidStatusCodeException::outOfRange' => [
                static fn(): ExceptionInterface => InvalidStatusCodeException::outOfRange(),
                HttpCode::InvalidStatusCode,
                Category::Configuration,
                '[HTTP_1705] A status code must be between 100 and 599.',
                [],
            ],
            'InvalidReasonPhraseException::withControlCharacters' => [
                static fn(): ExceptionInterface => InvalidReasonPhraseException::withControlCharacters(),
                HttpCode::InvalidReasonPhrase,
                Category::Configuration,
                '[HTTP_1706] A reason phrase must not contain CR, LF or other control characters.',
                [],
            ],
            'InvalidUploadedFilesException::notATree' => [
                static fn(): ExceptionInterface => InvalidUploadedFilesException::notATree(),
                HttpCode::InvalidUploadedFiles,
                Category::Configuration,
                '[HTTP_1707] Uploaded files must be a tree of UploadedFileInterface instances.',
                [],
            ],
            'InvalidParsedBodyException::notArrayObjectOrNull' => [
                static fn(): ExceptionInterface => InvalidParsedBodyException::notArrayObjectOrNull(),
                HttpCode::InvalidParsedBody,
                Category::Configuration,
                '[HTTP_1708] A parsed body must be an array, an object or null.',
                [],
            ],
            'InvalidTargetPathException::emptyOrNul' => [
                static fn(): ExceptionInterface => InvalidTargetPathException::emptyOrNul(),
                HttpCode::InvalidTargetPath,
                Category::Configuration,
                '[HTTP_1709] The target path of an uploaded file must not be empty or contain a NUL byte.',
                [],
            ],
            'InvalidStreamResourceException::notAnOpenStream' => [
                static fn(): ExceptionInterface => InvalidStreamResourceException::notAnOpenStream(),
                HttpCode::NotAStreamResource,
                Category::Configuration,
                '[HTTP_1710] A stream needs an open stream resource.',
                [],
            ],
            'UnsupportedRequestException::notAServerRequest' => [
                static fn(): ExceptionInterface => UnsupportedRequestException::notAServerRequest(),
                HttpCode::NotAServerRequest,
                Category::Configuration,
                '[HTTP_1711] HttpNormalizer::normalize() needs a PSR-7 server request; call canNormalize() first.',
                [],
            ],
            'InvalidStreamModeException::unknown' => [
                static fn(): ExceptionInterface => InvalidStreamModeException::unknown(mode: 'rw'),
                HttpCode::InvalidStreamMode,
                Category::Configuration,
                '[HTTP_1712] A stream mode is r, w, a, x or c followed by "+", "b", "t", "e" or "n".',
                ['mode' => 'rw'],
            ],
            'UnparsableUriException::notAUri' => [
                static fn(): ExceptionInterface => UnparsableUriException::notAUri(),
                HttpCode::UnparsableUri,
                Category::Protocol,
                '[HTTP_1720] The URI cannot be parsed.',
                [],
            ],
            'InvalidSchemeException::malformed' => [
                static fn(): ExceptionInterface => InvalidSchemeException::malformed(),
                HttpCode::InvalidScheme,
                Category::Protocol,
                '[HTTP_1721] A scheme starts with a letter followed by letters, digits, "+", "-" or ".".',
                [],
            ],
            'InvalidHostException::malformed' => [
                static fn(): ExceptionInterface => InvalidHostException::malformed(),
                HttpCode::InvalidHost,
                Category::Protocol,
                '[HTTP_1722] A host holds a registered name, an IPv4 address or a bracketed IPv6 literal.',
                [],
            ],
            'InvalidPortException::outOfRange' => [
                static fn(): ExceptionInterface => InvalidPortException::outOfRange(),
                HttpCode::InvalidPort,
                Category::Protocol,
                '[HTTP_1723] A port must be between 0 and 65535.',
                [],
            ],
            'StreamDetachedException::afterDetach' => [
                static fn(): ExceptionInterface => StreamDetachedException::afterDetach(),
                HttpCode::StreamDetached,
                Category::Configuration,
                '[HTTP_1730] The stream is detached.',
                [],
            ],
            'StreamNotSeekableException::cannotSeek' => [
                static fn(): ExceptionInterface => StreamNotSeekableException::cannotSeek(),
                HttpCode::StreamNotSeekable,
                Category::Configuration,
                '[HTTP_1731] The stream is not seekable; ask isSeekable() first.',
                [],
            ],
            'StreamNotReadableException::cannotRead' => [
                static fn(): ExceptionInterface => StreamNotReadableException::cannotRead(),
                HttpCode::StreamNotReadable,
                Category::Configuration,
                '[HTTP_1732] The stream is not readable; ask isReadable() first.',
                [],
            ],
            'StreamNotWritableException::cannotWrite' => [
                static fn(): ExceptionInterface => StreamNotWritableException::cannotWrite(),
                HttpCode::StreamNotWritable,
                Category::Configuration,
                '[HTTP_1733] The stream is not writable; ask isWritable() first.',
                [],
            ],
            'StreamOperationFailedException::tellFailed' => [
                static fn(): ExceptionInterface => StreamOperationFailedException::tellFailed(),
                HttpCode::StreamOperationFailed,
                Category::Runtime,
                '[HTTP_1734] The position of the stream cannot be told.',
                [],
            ],
            'StreamOperationFailedException::seekFailed' => [
                static fn(): ExceptionInterface => StreamOperationFailedException::seekFailed(),
                HttpCode::StreamOperationFailed,
                Category::Runtime,
                '[HTTP_1734] The stream cannot seek to that position.',
                [],
            ],
            'StreamOperationFailedException::writeFailed' => [
                static fn(): ExceptionInterface => StreamOperationFailedException::writeFailed(),
                HttpCode::StreamOperationFailed,
                Category::Runtime,
                '[HTTP_1734] Writing to the stream failed.',
                [],
            ],
            'StreamOperationFailedException::readFailed' => [
                static fn(): ExceptionInterface => StreamOperationFailedException::readFailed(),
                HttpCode::StreamOperationFailed,
                Category::Runtime,
                '[HTTP_1734] Reading from the stream failed.',
                [],
            ],
            'StreamOperationFailedException::contentsUnreadable' => [
                static fn(): ExceptionInterface => StreamOperationFailedException::contentsUnreadable(),
                HttpCode::StreamOperationFailed,
                Category::Runtime,
                '[HTTP_1734] Reading the rest of the stream failed.',
                [],
            ],
            'StreamOpenFailedException::notOpened' => [
                static fn(): ExceptionInterface => StreamOpenFailedException::notOpened(stream: 'php://temp'),
                HttpCode::StreamOpenFailed,
                Category::Runtime,
                '[HTTP_1735] The stream could not be opened.',
                ['stream' => 'php://temp'],
            ],
            'UploadErrorException::failed' => [
                static fn(): ExceptionInterface => UploadErrorException::failed(error: 1),
                HttpCode::UploadError,
                Category::Configuration,
                '[HTTP_1740] The upload failed with UPLOAD_ERR_INI_SIZE.',
                ['error' => 1],
            ],
            'UploadAlreadyMovedException::movedBefore' => [
                static fn(): ExceptionInterface => UploadAlreadyMovedException::movedBefore(),
                HttpCode::UploadAlreadyMoved,
                Category::Configuration,
                '[HTTP_1741] The uploaded file was already moved.',
                [],
            ],
            'UploadMoveFailedException::notMoved' => [
                static fn(): ExceptionInterface => UploadMoveFailedException::notMoved(),
                HttpCode::UploadMoveFailed,
                Category::Runtime,
                '[HTTP_1742] The uploaded file could not be moved to the target path.',
                [],
            ],
            'EmitterException::headersAlreadySent' => [
                static fn(): ExceptionInterface => EmitterException::headersAlreadySent(outputFile: '/srv/app/index.php', outputLine: 12),
                HttpCode::HeadersAlreadySent,
                Category::Configuration,
                '[HTTP_1750] Output started at "/srv/app/index.php" line 12, so the response headers cannot be sent.',
                ['outputFile' => '/srv/app/index.php', 'outputLine' => 12],
            ],
            'CorsWildcardWithCredentialsException::withCredentials' => [
                static fn(): ExceptionInterface => CorsWildcardWithCredentialsException::withCredentials(),
                HttpCode::CorsWildcardWithCredentials,
                Category::Configuration,
                '[HTTP_1760] CORS with credentials needs explicit origins; "*" would let any site read credentialed responses.',
                [],
            ],
            'InvalidCorsOriginException::malformed' => [
                static fn(): ExceptionInterface => InvalidCorsOriginException::malformed(origin: 'https://app.example'),
                HttpCode::InvalidCorsOrigin,
                Category::Configuration,
                '[HTTP_1761] A CORS origin is "*" or scheme://host[:port].',
                ['origin' => 'https://app.example'],
            ],
            'NegativeMaxAgeException::belowZero' => [
                static fn(): ExceptionInterface => NegativeMaxAgeException::belowZero(),
                HttpCode::NegativeMaxAge,
                Category::Configuration,
                '[HTTP_1762] The CORS max-age must be zero or more seconds.',
                [],
            ],
            'InvalidTrustedProxyException::malformed' => [
                static fn(): ExceptionInterface => InvalidTrustedProxyException::malformed(proxy: '10.0.0.0/33'),
                HttpCode::InvalidTrustedProxy,
                Category::Configuration,
                '[HTTP_1763] A trusted proxy is an IP address or a CIDR range.',
                ['proxy' => '10.0.0.0/33'],
            ],
            'InvalidFingerprintException::notSha256' => [
                static fn(): ExceptionInterface => InvalidFingerprintException::notSha256(fingerprint: 'ab:cd'),
                HttpCode::InvalidFingerprint,
                Category::Configuration,
                '[HTTP_1769] A pinned fingerprint is a SHA-256 digest: 64 hexadecimal digits, with or without colons.',
                ['fingerprint' => 'ab:cd'],
            ],
            'InvalidBufferSizeException::belowOneByte' => [
                static fn(): ExceptionInterface => InvalidBufferSizeException::belowOneByte(),
                HttpCode::InvalidBufferSize,
                Category::Configuration,
                '[HTTP_1764] The emitter buffer size must be at least 1 byte.',
                [],
            ],
            'InvalidVerifyDepthException::belowOne' => [
                static fn(): ExceptionInterface => InvalidVerifyDepthException::belowOne(),
                HttpCode::InvalidVerifyDepth,
                Category::Configuration,
                '[HTTP_1765] The certificate verify depth must be at least 1.',
                [],
            ],
            'UnresolvableMiddlewareException::notPsr15' => [
                static fn(): ExceptionInterface => UnresolvableMiddlewareException::notPsr15(middleware: 'auth.jwt'),
                HttpCode::UnresolvableMiddleware,
                Category::Configuration,
                '[HTTP_1766] The route middleware "auth.jwt" does not resolve to a PSR-15 middleware.',
                ['middleware' => 'auth.jwt'],
            ],
        ];
    }

    /** @param array<string, mixed> $data */
    #[DataProvider('namedConstructors')]
    #[Test]
    public function aNamedConstructorWritesItsRuleAndKeepsItsData(\Closure $build, HttpCode $code, Category $family, string $message, array $data): void
    {
        $failure = $build();

        self::assertInstanceOf(ExceptionInterface::class, $failure);
        self::assertSame($code->value, $failure->getCode());
        self::assertSame($family, Category::of($failure));
        self::assertSame($message, $failure->getMessage());

        foreach ($data as $property => $value) {
            self::assertSame($value, $failure->{$property}, $property);
        }
    }

    #[Test]
    public function everyNamedConstructorHasACase(): void
    {
        $named = [];

        foreach (glob(__DIR__ . '/../../../src/Exception/*Exception.php') ?: [] as $file) {
            $name = 'KaririCode\\Http\\Exception\\' . basename($file, '.php');

            if (!class_exists($name)) {
                self::fail($name . ' is not a class');
            }

            $class = new ReflectionClass($name);

            if ($class->isAbstract()) {
                continue;
            }

            foreach ($class->getMethods(ReflectionMethod::IS_PUBLIC) as $method) {
                if ($method->isStatic() && $method->getDeclaringClass()->getName() === $class->getName()) {
                    $named[] = $class->getShortName() . '::' . $method->getName();
                }
            }
        }

        sort($named);
        $cases = array_keys(self::namedConstructors());
        sort($cases);

        self::assertSame($named, $cases);
    }
}
