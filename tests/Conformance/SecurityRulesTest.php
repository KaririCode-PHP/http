<?php

declare(strict_types=1);

namespace KaririCode\Http\Tests\Conformance;

use Closure;
use KaririCode\Http\Tests\Support\SourceScan;
use PhpParser\Node;
use PhpParser\NodeFinder;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * The OWASP ASVS 5.0 requirements that hold for the code as a whole,
 * measured over src/ rather than asserted in prose: one line against a rule
 * fails here. SECURITY.md maps each rule to its requirement. SourceScan sees
 * a name in a call, in a first-class callable, in a string and behind an
 * import; a call without a name is allowed place by place, with its reason.
 */
#[CoversNothing]
final class SecurityRulesTest extends TestCase
{
    private const string ROOT = __DIR__ . '/../..';

    /** V1.2.5, V1.3.2, V1.5.1, V1.5.2: functions that run a program, code or a query out of a string, or rebuild objects and XML from one. */
    private const string INTERPRETER_FUNCTIONS = '/^(?:assert|call_user_func(?:_array)?|create_function|dl|exec|extract|forward_static_call(?:_array)?|igbinary_unserialize|mail|parse_str|passthru|pcntl_exec|popen|proc_open|shell_exec|system|unserialize|(?:ldap|libxml|mb_send|mysqli|odbc|pg|simplexml|sqlite|xml|xmlrpc|yaml)_\w+)$/';

    /** The same, as classes, and the reflection that calls or builds what a string names. */
    private const string INTERPRETER_CLASSES = '/^(?:Dom\\\\\w+|DOM\w+|FFI|mysqli\w*|PDO\w*|PhpToken|Reflection(?:Class|Function|Method|Object)|SimpleXML\w+|SoapClient|SQLite3|XMLReader|XSLTProcessor)$/';

    /** V13.1.1: functions that reach the network, or that open a URL as fopen() does. */
    private const string NETWORK_FUNCTIONS = '/^(?:checkdnsrr|copy|file|file_get_contents|file_put_contents|fsockopen|get_headers|gethostby\w+|getmxrr|highlight_file|pfsockopen|readfile|show_source|(?:curl|dns|ftp|imap|socket|ssh2|stream_socket)_\w+)$/';

    /** The same, as classes. */
    private const string NETWORK_CLASSES = '/^(?:Curl\w+|FTP\\\\\w+|IMAP\\\\\w+|Memcached?|Redis\w*|Soap(?:Client|Server)|Socket|Spl(?:FileInfo|FileObject|TempFileObject))$/i';

    /** V1.2.9, V1.3.10: functions whose first argument is a pattern or a format. */
    private const string PATTERN_FUNCTIONS = '/^(?:mb_ereg\w*|preg_\w+|v?[fs]?printf|f?scanf|sscanf)$/';

    /** V11.2.1, V11.4.1, V11.5.1: functions that digest, encrypt, sign or draw a random value. */
    private const string CRYPTOGRAPHIC_FUNCTIONS = '/^(?:array_rand|crc32|crypt|(?:str_)?shuffle|hash|lcg_value|(?:md5|sha1)(?:_file)?|rand|uniqid|(?:hash|mcrypt|mhash|mt|openssl|password|random|sodium)_\w+)$/';

    /** The same, as classes. */
    private const string CRYPTOGRAPHIC_CLASSES = '/^(?:HashContext|Random\\\\\w+(?:\\\\\w+)?|Sodium\w+)$/';

    /** V15.3.5: functions that compare loosely unless their third argument is true. */
    private const string LOOSE_FUNCTIONS = '/^(?:array_keys|array_search|in_array)$/';

    /** V15.3.5: what compares or tests loosely, whatever it is given. */
    private const array LOOSE_NODES = [Node\Expr\BinaryOp\Equal::class, Node\Expr\BinaryOp\NotEqual::class, Node\Expr\BinaryOp\Spaceship::class, Node\Expr\Empty_::class, Node\Stmt\Switch_::class];

    /** V15.3.7: functions that read what the superglobals hold. */
    private const string INPUT_FUNCTIONS = '/^(?:apache_request_headers|filter_has_var|filter_input(?:_array)?|get_defined_vars|getallheaders|getenv)$/';

    #[Test]
    public function noStringIsRunAsCodeAsAProgramOrAsAQuery(): void
    {
        self::assertSame([], self::interpreters(self::source()));
    }

    /** Each call without a name in the code, and what it can reach. */
    #[Test]
    public function aCallWithoutANameStandsOnlyWhereTheApplicationOrTheClassGivesTheCallable(): void
    {
        self::assertSame(
            [
                'Core/Client/HttpClient.php $operation()',                  // the two closures of sendRequest()
                'Core/Message/Silently.php $operation()',                   // the closure of the class that calls it
                'Core/Middleware/ProblemDetailsMiddleware.php $this->report()',    // the application's closure
                'Core/Middleware/ProblemDetailsMiddleware.php $this->correlate()', // the application's closure
                'Core/Security/ClientCertificate.php $value()',             // a closure of the same method
                'Core/Security/ClientCertificate.php $header()',            // a closure of the same method
                'Core/Security/ForwardedHops.php $trusted()',               // the closure of TrustedProxyMiddleware
                'Integration/CallableHandler.php $this->handler()',         // the callable of the route
                'Integration/RouterRequestHandler.php $this->resolver()',   // the application's closure
            ],
            SourceScan::withoutLines(self::source()->dynamic()),
        );
    }

    #[Test]
    public function everyPatternAndFormatIsWrittenInTheSource(): void
    {
        self::assertSame([], self::patterns(self::source()), 'a pattern or a format is a literal or a constant, so no value reaches it');
    }

    #[Test]
    public function everyComparisonIsStrict(): void
    {
        self::assertSame([], self::comparisons(self::source()), 'a switch compares loosely too: use match');
    }

    #[Test]
    public function theSuperglobalsAreReadInOnePlaceAndNeverMerged(): void
    {
        $found = SourceScan::withoutLines(self::inputs(self::source()));
        sort($found);

        self::assertSame(array_map(static fn(string $name): string => 'Core/Message/ServerRequest.php $_' . $name, ['COOKIE', 'FILES', 'GET', 'POST', 'SERVER']), $found, '$_REQUEST would mix the query, the body and the cookies');
    }

    #[Test]
    public function onlyTheClientOpensAConnection(): void
    {
        $opened = array_map(static fn(string $place): string => (string) preg_replace('/:\d+ /', ' ', $place, 1), self::source()->functions('/^(?:fopen|stream_context_create)$/'));

        self::assertSame([], self::connections(self::source()));
        self::assertSame(
            [
                'Core/Client/HttpClient.php stream_context_create()',
                'Core/Client/HttpClient.php fopen()',     // the request's own URI
                'Core/Factory/HttpFactory.php fopen()',   // the name given to createStreamFromFile()
                'Core/Message/ServerRequest.php fopen()', // php://input
                'Core/Message/Stream.php fopen()',        // php://temp
                'Core/Message/UploadedFile.php fopen()',  // PHP's temporary file
                'Core/Message/UploadedFile.php fopen()',  // the target of moveTo()
            ],
            $opened,
        );
    }

    #[Test]
    public function theOnlyCryptographyReadsCertificatesAndDigestsThemWithSha256(): void
    {
        $found = SourceScan::withoutLines(self::cryptography(self::source()));
        sort($found);

        self::assertSame(
            [
                "Core/Security/ClientCertificate.php 'openssl_x509_fingerprint'", // function_exists(), without ext-openssl
                'Core/Security/ClientCertificate.php openssl_x509_export()',
                'Core/Security/ClientCertificate.php openssl_x509_fingerprint()',
                'Core/Security/ClientCertificate.php openssl_x509_parse()',
                'Core/Security/ClientCertificate.php openssl_x509_read()',
                'Core/Security/TlsConfiguration.php hash_equals()',
            ],
            $found,
        );
        self::assertSame(["Core/Security/ClientCertificate.php 'openssl_x509_fingerprint'"], SourceScan::withoutLines(self::source()->functions('/^openssl_x509_fingerprint$/', self::digestsWithSha256(...))), 'the default of PHP is SHA-1');
    }

    /** @return iterable<string, array{Closure(SourceScan): list<string>, string, string}> a rule, code against it, and what the rule finds */
    public static function codeAgainstARule(): iterable
    {
        $interpreters = self::interpreters(...);
        $patterns = self::patterns(...);
        $comparisons = self::comparisons(...);
        $inputs = self::inputs(...);
        $connections = self::connections(...);
        $cryptography = self::cryptography(...);
        $dynamic = static fn(SourceScan $scan): array => $scan->dynamic();

        yield 'a call' => [$interpreters, 'system($given);', 'system()'];
        yield 'a call in other case, from the root' => [$interpreters, '\\SYSTEM($given);', 'system()'];
        yield 'a first-class callable' => [$interpreters, 'return shell_exec(...);', 'shell_exec(...)'];
        yield 'a name in a string' => [$interpreters, 'return array_map("exec", $given);', "'exec'"];
        yield 'a name from the root in a string' => [$interpreters, 'return array_map("\\\\Exec", $given);', "'\\Exec'"];
        yield 'a function under another name' => [$interpreters, 'return harmless($given);', 'unserialize()'];
        yield 'a class under another name' => [$interpreters, 'return new Harmless($given);', 'PDO'];
        yield 'a class in a string' => [$interpreters, 'return is_a($given, "SoapClient");', "'SoapClient'"];
        yield 'reflection' => [$interpreters, 'return new \ReflectionFunction($given);', 'ReflectionFunction'];
        yield 'eval' => [$interpreters, 'eval($given);', 'eval($given)'];
        yield 'an include' => [$interpreters, 'include $given;', 'include $given'];
        yield 'a shell' => [$interpreters, 'return `ls`;', '`ls`'];

        yield 'a dynamic function' => [$dynamic, '$given();', '$given()'];
        yield 'a dynamic function in parentheses' => [$dynamic, '("md" . "5")($given);', '"md" . "5"()'];
        yield 'a dynamic class' => [$dynamic, 'return new $given();', 'new $given()'];
        yield 'a dynamic method' => [$dynamic, '$this->$given();', '$this->{$given}()'];
        yield 'a dynamic nullsafe method' => [$dynamic, '$this?->$given();', '$this?->{$given}()'];
        yield 'a dynamic static method' => [$dynamic, 'self::$given();', 'self::$given()'];
        yield 'a static method of a dynamic class' => [$dynamic, '$given::run();', '$given::run()'];
        yield 'a dynamic variable' => [$dynamic, 'return $$given;', '${$given}'];

        yield 'a pattern from outside' => [$patterns, 'return preg_match($given, "a");', 'preg_match()'];
        yield 'a pattern function as a callable' => [$patterns, 'return preg_quote(...);', 'preg_quote(...)'];
        yield 'a format function in a string' => [$patterns, 'return array_map("sprintf", $given);', "'sprintf'"];

        yield 'an equality' => [$comparisons, 'return $given == 1;', '$given == 1'];
        yield 'a spaceship' => [$comparisons, 'return $given <=> 1;', '$given <=> 1'];
        yield 'empty' => [$comparisons, 'return empty($given);', 'empty($given)'];
        yield 'a switch' => [$comparisons, 'switch ($given) {}', 'Stmt_Switch'];
        yield 'a loose search' => [$comparisons, 'return in_array($given, [1]);', 'in_array()'];
        yield 'a search told to be loose' => [$comparisons, 'return array_search($given, [1], false);', 'array_search()'];
        yield 'a loose list of keys' => [$comparisons, 'return array_keys([1], $given);', 'array_keys()'];
        yield 'a search as a callable' => [$comparisons, 'return in_array(...);', 'in_array(...)'];

        yield 'a superglobal' => [$inputs, 'return $_REQUEST;', '$_REQUEST'];
        yield 'the variables of every scope' => [$inputs, 'return $GLOBALS["a"];', '$GLOBALS'];
        yield 'a filtered superglobal' => [$inputs, 'return filter_input(INPUT_GET, "a");', 'filter_input()'];

        yield 'a connection' => [$connections, 'return stream_socket_client($given);', 'stream_socket_client()'];
        yield 'a file that can be a URL' => [$connections, 'return new \SplFileObject($given);', 'SplFileObject'];
        yield 'a SOAP client' => [$connections, 'return new \SoapClient($given);', 'SoapClient'];
        yield 'a file function as a callable' => [$connections, 'return file_get_contents(...);', 'file_get_contents(...)'];

        yield 'another digest' => [$cryptography, 'return md5($given);', 'md5()'];
        yield 'another digest as a callable' => [$cryptography, 'return md5(...);', 'md5(...)'];
        yield 'another digest in a string' => [$cryptography, 'return array_map("md5", $given);', "'md5'"];
        yield 'a random value' => [$cryptography, 'return new \Random\Randomizer();', 'Random\Randomizer'];
        yield 'an engine' => [$cryptography, 'return new \Random\Engine\Mt19937();', 'Random\Engine\Mt19937'];
    }

    /** @param Closure(SourceScan): list<string> $rule */
    #[Test]
    #[DataProvider('codeAgainstARule')]
    public function aRuleSeesTheCodeAgainstItInEachForm(Closure $rule, string $code, string $found): void
    {
        $file = '<?php namespace Sample; use PDO as Harmless; use function unserialize as harmless; final class Sample { public function run($given) { %s } }';

        self::assertContains('sample.php:1 ' . $found, $rule(SourceScan::ofCode(str_replace('%s', $code, $file))));
    }

    #[Test]
    public function aFingerprintWithoutItsDigestIsFound(): void
    {
        $found = static fn(string $call): array => SourceScan::ofCode('<?php ' . $call . ';')->functions('/^openssl_x509_fingerprint$/', self::digestsWithSha256(...));

        self::assertCount(1, $found('openssl_x509_fingerprint($c)'));
        self::assertCount(1, $found('openssl_x509_fingerprint($c, "sha1")'));
        self::assertCount(1, $found('openssl_x509_fingerprint(...)'));
        self::assertSame([], $found('openssl_x509_fingerprint($c, "sha256")'));
    }

    #[Test]
    public function everyLockedPackageComesFromTheOrganizationOrFromThePublisherOfThePsrs(): void
    {
        /** @var array{packages: list<array{name: string, source: array{url: string}, dist: array{url: string}, notification-url: string}>} $lock */
        $lock = json_decode((string) file_get_contents(self::ROOT . '/composer.lock'), true, 512, JSON_THROW_ON_ERROR);
        $foreign = [];

        foreach ($lock['packages'] as $package) {
            [$vendor, $name] = explode('/', $package['name'], 2);
            $owner = ['kariricode' => 'KaririCode-PHP', 'psr' => 'php-fig'][$vendor] ?? null;

            if ($owner === null || $package['source']['url'] !== 'https://github.com/' . $owner . '/' . $name . '.git' || !str_starts_with($package['dist']['url'], 'https://api.github.com/repos/' . $owner . '/' . $name . '/zipball/') || $package['notification-url'] !== 'https://packagist.org/downloads/') {
                $foreign[] = $package['name'];
            }
        }

        self::assertNotSame([], $lock['packages']);
        self::assertSame([], $foreign);
    }

    /** @return list<string> */
    private static function interpreters(SourceScan $scan): array
    {
        return [...$scan->functions(self::INTERPRETER_FUNCTIONS), ...$scan->classes(self::INTERPRETER_CLASSES), ...$scan->nodes([Node\Expr\Eval_::class, Node\Expr\Include_::class, Node\Expr\ShellExec::class])];
    }

    /** @return list<string> */
    private static function patterns(SourceScan $scan): array
    {
        return $scan->functions(self::PATTERN_FUNCTIONS, static fn(Node\Expr\FuncCall $call): bool => self::isWritten($call->getArgs()[0]->value, $call));
    }

    /** @return list<string> */
    private static function comparisons(SourceScan $scan): array
    {
        $strict = static function (Node\Expr\FuncCall $call): bool {
            $arguments = $call->getArgs();
            $third = $arguments[2]->value ?? null;

            return ($third instanceof Node\Expr\ConstFetch && $third->name->toLowerString() === 'true') || (count($arguments) === 1 && $call->name instanceof Node\Name && $call->name->toLowerString() === 'array_keys');
        };

        return [...$scan->functions(self::LOOSE_FUNCTIONS, $strict), ...$scan->nodes(self::LOOSE_NODES)];
    }

    /** @return list<string> */
    private static function inputs(SourceScan $scan): array
    {
        return [...$scan->variables('/^(?:_[A-Z]+|GLOBALS)$/'), ...$scan->functions(self::INPUT_FUNCTIONS)];
    }

    /** @return list<string> */
    private static function connections(SourceScan $scan): array
    {
        return [...$scan->functions(self::NETWORK_FUNCTIONS), ...$scan->classes(self::NETWORK_CLASSES)];
    }

    /** @return list<string> */
    private static function cryptography(SourceScan $scan): array
    {
        return [...$scan->functions(self::CRYPTOGRAPHIC_FUNCTIONS), ...$scan->classes(self::CRYPTOGRAPHIC_CLASSES)];
    }

    private static function digestsWithSha256(Node\Expr\FuncCall $call): bool
    {
        $digest = $call->getArgs()[1]->value ?? null;

        return $digest instanceof Node\Scalar\String_ && $digest->value === 'sha256';
    }

    /** True for a literal, a constant, or a parameter of a private method that every call in the class gives one of them. */
    private static function isWritten(Node\Expr $value, Node $place): bool
    {
        if ($value instanceof Node\Scalar\String_ || $value instanceof Node\Expr\ClassConstFetch) {
            return true;
        }

        $method = SourceScan::around($place, Node\Stmt\ClassMethod::class);
        $class = SourceScan::around($place, Node\Stmt\Class_::class);

        if (!$value instanceof Node\Expr\Variable || $method === null || $class === null || !$method->isPrivate()) {
            return false;
        }

        $position = array_find_key($method->params, static fn(Node\Param $parameter): bool => $parameter->var instanceof Node\Expr\Variable && $parameter->var->name === $value->name);
        $calls = array_filter((new NodeFinder())->findInstanceOf($class, Node\Expr\StaticCall::class), static fn(Node\Expr\StaticCall $call): bool => $call->name instanceof Node\Identifier && $call->name->toString() === $method->name->toString());

        return $position !== null && $calls !== [] && array_all($calls, static function (Node\Expr\StaticCall $call) use ($position): bool {
            $given = $call->isFirstClassCallable() ? null : $call->getArgs()[$position]->value ?? null;

            return $given instanceof Node\Scalar\String_ || $given instanceof Node\Expr\ClassConstFetch;
        });
    }

    private static function source(): SourceScan
    {
        /** @var SourceScan|null $source one reading for the whole class */
        static $source = null;

        return $source ??= SourceScan::ofDirectory(self::ROOT . '/src');
    }
}
