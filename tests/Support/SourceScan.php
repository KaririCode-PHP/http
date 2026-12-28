<?php

declare(strict_types=1);

namespace KaririCode\Http\Tests\Support;

use Closure;
use FilesystemIterator;
use PhpParser\Node;
use PhpParser\NodeFinder;
use PhpParser\NodeTraverser;
use PhpParser\NodeVisitor\NameResolver;
use PhpParser\NodeVisitor\ParentConnectingVisitor;
use PhpParser\ParserFactory;
use PhpParser\PrettyPrinter\Standard;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use SplFileInfo;

/**
 * Finds what PHP code names, in each form a name can take: a function that
 * is called, taken as a first-class callable, imported under another name or
 * written in a string, and a class in a type, a `new` or a string. Where the
 * code gives no name, dynamic() finds the call. The parser is the one kcode
 * installs with the toolchain.
 */
final readonly class SourceScan
{
    /** @param array<string, array<Node>> $files the syntax tree of each file, by its name */
    private function __construct(private array $files) {}

    /** The PHP files of a directory, by path relative to it. */
    public static function ofDirectory(string $root): self
    {
        $files = [];

        foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS)) as $file) {
            if ($file instanceof SplFileInfo && $file->getExtension() === 'php') {
                $files[str_replace('\\', '/', substr($file->getPathname(), strlen($root) + 1))] = self::tree((string) file_get_contents($file->getPathname()));
            }
        }

        ksort($files);

        return new self($files);
    }

    public static function ofCode(string $code): self
    {
        return new self(['sample.php' => self::tree($code)]);
    }

    /**
     * Each place that names a function: a call, a first-class callable or a string.
     *
     * @param non-empty-string                       $names    a pattern over the lower-case name
     * @param (Closure(Node\Expr\FuncCall): bool)|null $accepted the calls to leave out; the other two forms show no arguments, so they always count
     *
     * @return list<string>
     */
    public function functions(string $names, ?Closure $accepted = null): array
    {
        return $this->places(static fn(Node $node): bool => match (true) {
            $node instanceof Node\Expr\FuncCall => preg_match($names, self::functionOf($node)) === 1 && ($accepted === null || $node->isFirstClassCallable() || !$accepted($node)),
            $node instanceof Node\Scalar\String_ => preg_match($names, strtolower(ltrim($node->value, '\\'))) === 1,
            default => false,
        });
    }

    /**
     * Each place that names a class, in code or in a string.
     *
     * @param non-empty-string $names a pattern over the full name
     *
     * @return list<string>
     */
    public function classes(string $names): array
    {
        return $this->places(static fn(Node $node): bool => ($node instanceof Node\Name && preg_match($names, $node->toString()) === 1)
            || ($node instanceof Node\Scalar\String_ && preg_match($names, ltrim($node->value, '\\')) === 1));
    }

    /**
     * @param non-empty-list<class-string<Node>> $types
     *
     * @return list<string>
     */
    public function nodes(array $types): array
    {
        return $this->places(static fn(Node $node): bool => in_array($node::class, $types, true));
    }

    /**
     * Each variable whose name matches.
     *
     * @param non-empty-string $names
     *
     * @return list<string>
     */
    public function variables(string $names): array
    {
        return $this->places(static fn(Node $node): bool => $node instanceof Node\Expr\Variable && is_string($node->name) && preg_match($names, $node->name) === 1);
    }

    /**
     * Each call whose target the code does not name, and each variable variable.
     *
     * @return list<string>
     */
    public function dynamic(): array
    {
        return $this->places(static fn(Node $node): bool => match (true) {
            $node instanceof Node\Expr\FuncCall, $node instanceof Node\Expr\Variable => $node->name instanceof Node\Expr,
            $node instanceof Node\Expr\MethodCall, $node instanceof Node\Expr\NullsafeMethodCall => $node->name instanceof Node\Expr,
            $node instanceof Node\Expr\StaticCall => $node->name instanceof Node\Expr || $node->class instanceof Node\Expr,
            $node instanceof Node\Expr\New_ => $node->class instanceof Node\Expr,
            default => false,
        });
    }

    /**
     * The nearest node of a type around another one.
     *
     * @template T of Node
     *
     * @param class-string<T> $type
     *
     * @return T|null
     */
    public static function around(Node $node, string $type): ?Node
    {
        do {
            $node = $node->getAttribute('parent');
        } while ($node instanceof Node && !$node instanceof $type);

        return $node instanceof $type ? $node : null;
    }

    /**
     * The same places without their lines, each one once.
     *
     * @param list<string> $places
     *
     * @return list<string>
     */
    public static function withoutLines(array $places): array
    {
        return array_values(array_unique(array_map(static fn(string $place): string => (string) preg_replace('/:\d+ /', ' ', $place, 1), $places)));
    }

    /**
     * @param Closure(Node): bool $wanted
     *
     * @return list<string> the file, the line and what stands there
     */
    private function places(Closure $wanted): array
    {
        $places = [];

        foreach ($this->files as $name => $nodes) {
            foreach ((new NodeFinder())->find($nodes, $wanted) as $node) {
                $places[] = $name . ':' . $node->getStartLine() . ' ' . self::text($node);
            }
        }

        return $places;
    }

    private static function text(Node $node): string
    {
        return match (true) {
            $node instanceof Node\Expr\FuncCall => ($node->name instanceof Node\Name ? self::functionOf($node) : (new Standard())->prettyPrintExpr($node->name)) . ($node->isFirstClassCallable() ? '(...)' : '()'),
            $node instanceof Node\Name => $node->toString(),
            $node instanceof Node\Scalar\String_ => "'" . $node->value . "'",
            $node instanceof Node\Expr => (new Standard())->prettyPrintExpr($node),
            default => $node->getType(),
        };
    }

    private static function functionOf(Node\Expr\FuncCall $call): string
    {
        return $call->name instanceof Node\Name ? $call->name->toLowerString() : '';
    }

    /** @return array<Node> with each imported name written in full */
    private static function tree(string $code): array
    {
        return (new NodeTraverser(new NameResolver(), new ParentConnectingVisitor()))->traverse((new ParserFactory())->createForNewestSupportedVersion()->parse($code) ?? []);
    }
}
