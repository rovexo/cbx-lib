<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Customization\Check;

use PhpToken;

/**
 * Reads a PHP file as tokens and says what it declares and what it refers to, without loading it.
 *
 * Declarations: classes, interfaces and traits with their parent, methods (parameters, return
 * type), properties and constants. References: the class names a file extends, makes, calls
 * statically, catches, tests with instanceof or names as a type - and the class names given as
 * texts to the model, view and controller factories.
 *
 * @phpstan-type ParameterInfo array{name: string, type: string|null, optional: bool, variadic: bool, byReference: bool}
 * @phpstan-type MethodInfo array{name: string, static: bool, visibility: string, final: bool, abstract: bool, parameters: list<ParameterInfo>, returnType: string|null, line: int}
 * @phpstan-type PropertyInfo array{name: string, type: string|null, static: bool, visibility: string, line: int}
 * @phpstan-type ClassInfo array{name: string, kind: string, file: string, line: int, parent: string|null, interfaces: list<string>, traits: list<string>, final: bool, methods: array<string, MethodInfo>, properties: array<string, PropertyInfo>, constants: array<string, bool>}
 * @phpstan-type ReferenceInfo array{kind: string, class: string, member: string|null, line: int, context: string|null}
 */
class SourceParser
{
    protected const FACTORIES = [
        'kenedomodel::getmodel' => 'model',
        'kenedoview::getview' => 'view',
        'kenedocontroller::getcontroller' => 'controller',
    ];

    /** @var list<PhpToken> */
    protected array $tokens = [];

    protected int $count = 0;

    protected string $namespace = '';

    /** @var array<string, string> Imported names: lower-case alias => full name */
    protected array $uses = [];

    protected string $file = '';

    /** @var list<ClassInfo> What the file being read declares */
    protected array $classes = [];

    /** @var PropertyInfo|null The property read last: the next one of the same statement is declared like it */
    protected ?array $lastProperty = null;

    /**
     * @return array{classes: list<ClassInfo>, references: list<ReferenceInfo>, functions: list<string>}
     */
    public function parse(string $file): array
    {
        $this->file = $file;
        $this->namespace = '';
        $this->uses = [];
        $this->tokens = array_values(array_filter(
            PhpToken::tokenize((string) file_get_contents($file)),
            static fn (PhpToken $token): bool => !$token->is([T_WHITESPACE, T_COMMENT, T_DOC_COMMENT, T_INLINE_HTML, T_OPEN_TAG, T_CLOSE_TAG, T_OPEN_TAG_WITH_ECHO])
        ));
        $this->count = count($this->tokens);

        $this->classes = [];
        $this->lastProperty = null;
        $references = [];
        $functions = [];
        /** @var list<array{index: int, depth: int}> $classStack */
        $classStack = [];
        $depth = 0;

        for ($i = 0; $i < $this->count; $i++) {
            $token = $this->tokens[$i];
            $text = $token->text;

            if ($text === '{' || $token->is([T_CURLY_OPEN, T_DOLLAR_OPEN_CURLY_BRACES])) {
                $depth++;
                continue;
            }
            if ($text === '}') {
                $depth--;
                if ($classStack !== [] && $classStack[count($classStack) - 1]['depth'] === $depth) {
                    array_pop($classStack);
                }
                continue;
            }

            $current = ($classStack !== []) ? $classStack[count($classStack) - 1] : null;
            $context = ($current !== null) ? $this->classes[$current['index']]['name'] : null;

            if ($token->is(T_NAMESPACE) && $this->isName($i + 1)) {
                $this->namespace = ltrim($this->tokens[$i + 1]->text, '\\');
                continue;
            }

            if ($token->is(T_USE) && $current === null && $depth === 0) {
                $i = $this->readImports($i);
                continue;
            }

            if ($token->is([T_CLASS, T_INTERFACE, T_TRAIT, T_ENUM]) && $this->isDeclaration($i)) {
                $info = $this->readClassHeader($i, $references);
                $this->classes[] = $info;
                $classStack[] = ['index' => count($this->classes) - 1, 'depth' => $depth];
                continue;
            }

            if ($current !== null && $depth === $current['depth'] + 1) {
                if ($token->is(T_USE)) {
                    for ($j = $i + 1; $j < $this->count && !in_array($this->tokens[$j]->text, [';', '{'], true); $j++) {
                        if ($this->isName($j)) {
                            $this->classes[$current['index']]['traits'][] = $this->resolve($this->tokens[$j]->text);
                        }
                    }
                    continue;
                }
                if ($token->is(T_FUNCTION)) {
                    $method = $this->readFunction($i, $references, $context);
                    if ($method !== null) {
                        $method = $this->applyModifiers($method, $i);
                        $this->classes[$current['index']]['methods'][strtolower($method['name'])] = $method;
                    }
                    continue;
                }
                if ($token->is(T_CONST)) {
                    for ($j = $i + 1; $j < $this->count && $this->tokens[$j]->text !== ';'; $j++) {
                        if ($this->tokens[$j]->is(T_STRING) && ($this->tokens[$j + 1]->text ?? '') === '=') {
                            $this->classes[$current['index']]['constants'][$this->tokens[$j]->text] = true;
                        }
                    }
                    continue;
                }
                if ($token->is(T_VARIABLE)) {
                    $property = $this->readProperty($i, $references, $context);
                    if ($property !== null) {
                        $this->classes[$current['index']]['properties'][$property['name']] = $property;
                    }
                }
            }

            if ($token->is(T_FUNCTION) && $current === null && isset($this->tokens[$i + 1])) {
                $next = ($this->tokens[$i + 1]->text === '&') ? $i + 2 : $i + 1;
                if (isset($this->tokens[$next]) && $this->tokens[$next]->is(T_STRING)) {
                    $functions[] = $this->tokens[$next]->text;
                }
                $this->readFunction($i, $references, null);
                continue;
            }

            if ($token->is(T_FUNCTION) || $token->is(T_FN)) {
                $this->readFunction($i, $references, $context);
                continue;
            }

            $this->readReference($i, $references, $context);
        }

        return ['classes' => $this->classes, 'references' => $references, 'functions' => $functions];
    }

    protected function isName(int $i): bool
    {
        return isset($this->tokens[$i]) && $this->tokens[$i]->is([T_STRING, T_NAME_QUALIFIED, T_NAME_FULLY_QUALIFIED, T_NAME_RELATIVE]);
    }

    protected function isDeclaration(int $i): bool
    {
        if (!isset($this->tokens[$i + 1]) || !$this->tokens[$i + 1]->is(T_STRING)) {
            return false;
        }
        // X::class, new class, enum used as a name
        return $i < 1 || !$this->tokens[$i - 1]->is([T_DOUBLE_COLON, T_NEW, T_OBJECT_OPERATOR, T_NULLSAFE_OBJECT_OPERATOR]);
    }

    protected function readImports(int $i): int
    {
        $kind = $this->tokens[$i + 1] ?? null;
        $isClassImport = $kind !== null && !$kind->is([T_FUNCTION, T_CONST]);
        $prefix = '';

        for ($j = $i + 1; $j < $this->count && $this->tokens[$j]->text !== ';'; $j++) {
            if (!$this->isName($j)) {
                continue;
            }
            $name = ltrim($this->tokens[$j]->text, '\\');
            if (($this->tokens[$j + 1]->text ?? '') === '{') {
                $prefix = rtrim($name, '\\') . '\\';
                continue;
            }
            $alias = $name;
            if (isset($this->tokens[$j + 1]) && $this->tokens[$j + 1]->is(T_AS) && isset($this->tokens[$j + 2])) {
                $alias = $this->tokens[$j + 2]->text;
                $j += 2;
            }
            if ($isClassImport) {
                $position = strrpos($alias, '\\');
                $this->uses[strtolower(($position === false) ? $alias : substr($alias, $position + 1))] = $prefix . $name;
            }
        }

        return $j;
    }

    /**
     * @return string The full name a written name stands for
     */
    protected function resolve(string $name): string
    {
        if ($name === '' || in_array(strtolower($name), ['self', 'static', 'parent'], true)) {
            return $name;
        }
        if ($name[0] === '\\') {
            return substr($name, 1);
        }
        if (strncasecmp($name, 'namespace\\', 10) === 0) {
            return ltrim($this->namespace . '\\' . substr($name, 10), '\\');
        }

        $position = strpos($name, '\\');
        $first = strtolower(($position === false) ? $name : substr($name, 0, $position));

        if (isset($this->uses[$first])) {
            return $this->uses[$first] . (($position === false) ? '' : substr($name, $position));
        }

        return ($this->namespace !== '') ? $this->namespace . '\\' . $name : $name;
    }

    /**
     * @param list<ReferenceInfo> $references
     * @return ClassInfo
     */
    protected function readClassHeader(int &$i, array &$references): array
    {
        $token = $this->tokens[$i];
        $name = $this->tokens[$i + 1]->text;
        $fullName = ($this->namespace !== '') ? $this->namespace . '\\' . $name : $name;
        $final = false;

        for ($j = $i - 1; $j >= 0 && $this->tokens[$j]->is([T_FINAL, T_ABSTRACT, T_READONLY]); $j--) {
            $final = $final || $this->tokens[$j]->is(T_FINAL);
        }

        $info = [
            'name' => $fullName, 'kind' => strtolower($token->text), 'file' => $this->file, 'line' => $token->line,
            'parent' => null, 'interfaces' => [], 'traits' => [], 'final' => $final,
            'methods' => [], 'properties' => [], 'constants' => [],
        ];

        $mode = '';

        for ($j = $i + 2; $j < $this->count && $this->tokens[$j]->text !== '{'; $j++) {
            if ($this->tokens[$j]->is(T_EXTENDS)) {
                $mode = 'extends';
            } elseif ($this->tokens[$j]->is(T_IMPLEMENTS)) {
                $mode = 'implements';
            } elseif ($this->isName($j) && $mode !== '') {
                $resolved = $this->resolve($this->tokens[$j]->text);
                if ($mode === 'extends' && $info['kind'] === 'class') {
                    $info['parent'] = $resolved;
                } else {
                    $info['interfaces'][] = $resolved;
                }
                $references[] = ['kind' => $mode, 'class' => $resolved, 'member' => null, 'line' => $this->tokens[$j]->line, 'context' => $fullName];
            }
        }

        $i = $j - 1;

        return $info;
    }

    /**
     * Reads a function or method from its `function` (or `fn`) token on: the name, the parameters
     * and the return type. Leaves the position on the token before the body.
     *
     * @param list<ReferenceInfo> $references
     * @return MethodInfo|null null for a closure
     */
    protected function readFunction(int &$i, array &$references, ?string $context): ?array
    {
        $line = $this->tokens[$i]->line;
        $j = $i + 1;

        if (($this->tokens[$j]->text ?? '') === '&') {
            $j++;
        }

        $name = null;

        if (isset($this->tokens[$j]) && $this->tokens[$j]->text !== '(') {
            $name = $this->tokens[$j]->text;
            $j++;
        }

        if (($this->tokens[$j]->text ?? '') !== '(') {
            return null;
        }

        $parameters = [];
        $level = 0;
        $type = '';
        $parameter = null;
        $optional = false;

        for (; $j < $this->count; $j++) {
            $token = $this->tokens[$j];
            $text = $token->text;

            if ($text === '(' || $text === '[') {
                $level++;
                continue;
            }
            if ($text === ')' || $text === ']') {
                $level--;
                if ($level === 0) {
                    if ($parameter !== null) {
                        $parameter['optional'] = $parameter['optional'] || $optional;
                        $parameters[] = $parameter;
                    }
                    break;
                }
                continue;
            }
            if ($token->is(T_ATTRIBUTE)) {
                for ($square = 1, $j++; $j < $this->count && $square > 0; $j++) {
                    $square += ($this->tokens[$j]->text === '[') ? 1 : (($this->tokens[$j]->text === ']') ? -1 : 0);
                }
                $j--;
                continue;
            }
            if ($level !== 1) {
                continue;
            }
            if ($text === ',') {
                if ($parameter !== null) {
                    $parameter['optional'] = $parameter['optional'] || $optional;
                    $parameters[] = $parameter;
                }
                $type = '';
                $parameter = null;
                $optional = false;
                continue;
            }
            if ($parameter !== null) {
                $optional = $optional || $text === '=';
                continue;
            }
            if ($token->is(T_VARIABLE)) {
                $byReference = false;
                $variadic = false;
                for ($k = $j - 1; $k > 0 && ($this->tokens[$k]->is(T_ELLIPSIS) || $this->tokens[$k]->text === '&'); $k--) {
                    $variadic = $variadic || $this->tokens[$k]->is(T_ELLIPSIS);
                    $byReference = $byReference || $this->tokens[$k]->text === '&';
                }
                $parameter = [
                    'name' => substr($text, 1), 'type' => ($type !== '') ? $this->resolveType($type, $references, $token->line, $context) : null,
                    'optional' => $variadic, 'variadic' => $variadic, 'byReference' => $byReference,
                ];
                continue;
            }
            if ($token->is([T_PUBLIC, T_PROTECTED, T_PRIVATE, T_READONLY, T_ELLIPSIS]) || $text === '&') {
                continue;
            }
            $type .= $text;
        }

        $returnType = null;
        $j++;

        // Closures: use (...)
        if (isset($this->tokens[$j]) && $this->tokens[$j]->is(T_USE)) {
            for ($level = 0; $j < $this->count; $j++) {
                $level += ($this->tokens[$j]->text === '(') ? 1 : (($this->tokens[$j]->text === ')') ? -1 : 0);
                if ($level === 0 && $this->tokens[$j]->text === ')') {
                    $j++;
                    break;
                }
            }
        }

        if (($this->tokens[$j]->text ?? '') === ':') {
            $type = '';
            for ($j++; $j < $this->count && !in_array($this->tokens[$j]->text, ['{', ';'], true) && !$this->tokens[$j]->is(T_DOUBLE_ARROW); $j++) {
                $type .= $this->tokens[$j]->text;
            }
            $returnType = $this->resolveType($type, $references, $line, $context);
        }

        $i = $j - 1;

        if ($name === null) {
            return null;
        }

        return [
            'name' => $name, 'static' => false, 'visibility' => 'public', 'final' => false, 'abstract' => false,
            'parameters' => $parameters, 'returnType' => $returnType, 'line' => $line,
        ];
    }

    /**
     * @param MethodInfo $method
     * @return MethodInfo
     */
    protected function applyModifiers(array $method, int $functionIndex): array
    {
        // The position has moved past the signature: find the `function` token of this method again
        for ($j = $functionIndex; $j >= 0 && !($this->tokens[$j]->is(T_FUNCTION) && $this->tokens[$j]->line === $method['line']); $j--) {
        }

        for ($j--; $j >= 0 && $this->tokens[$j]->is([T_STATIC, T_PUBLIC, T_PROTECTED, T_PRIVATE, T_ABSTRACT, T_FINAL]); $j--) {
            $token = $this->tokens[$j];
            if ($token->is(T_STATIC)) {
                $method['static'] = true;
            } elseif ($token->is(T_FINAL)) {
                $method['final'] = true;
            } elseif ($token->is(T_ABSTRACT)) {
                $method['abstract'] = true;
            } else {
                $method['visibility'] = strtolower($token->text);
            }
        }

        return $method;
    }

    /**
     * @param list<ReferenceInfo> $references
     * @return PropertyInfo|null
     */
    protected function readProperty(int $i, array &$references, ?string $context): ?array
    {
        // `static $a, $b;`: what is written before the first name counts for every name of the statement
        if ($i > 0 && $this->tokens[$i - 1]->text === ',' && $this->lastProperty !== null) {
            return ['name' => substr($this->tokens[$i]->text, 1), 'line' => $this->tokens[$i]->line] + $this->lastProperty;
        }

        $type = '';
        $static = false;
        $visibility = null;

        for ($j = $i - 1; $j >= 0 && !in_array($this->tokens[$j]->text, [';', '{', '}', ','], true); $j--) {
            $token = $this->tokens[$j];
            if ($token->is(T_STATIC)) {
                $static = true;
            } elseif ($token->is([T_PUBLIC, T_PROTECTED, T_PRIVATE, T_VAR])) {
                $visibility = $token->is(T_VAR) ? 'public' : strtolower($token->text);
            } elseif (!$token->is(T_READONLY)) {
                $type = $token->text . $type;
            }
        }

        if ($visibility === null && !$static) {
            return null;
        }

        return $this->lastProperty = [
            'name' => substr($this->tokens[$i]->text, 1),
            'type' => ($type !== '') ? $this->resolveType($type, $references, $this->tokens[$i]->line, $context) : null,
            'static' => $static, 'visibility' => $visibility ?? 'public', 'line' => $this->tokens[$i]->line,
        ];
    }

    /**
     * @param list<ReferenceInfo> $references
     * @return string The type with its class names in full
     */
    protected function resolveType(string $type, array &$references, int $line, ?string $context): string
    {
        $builtin = [
            'int', 'float', 'string', 'bool', 'array', 'callable', 'iterable', 'object', 'mixed', 'void', 'null',
            'never', 'false', 'true', 'self', 'static', 'parent',
        ];

        return (string) preg_replace_callback('/[A-Za-z_\\\\][A-Za-z0-9_\\\\]*/', function (array $match) use ($builtin, &$references, $line, $context): string {
            if (in_array(strtolower($match[0]), $builtin, true)) {
                return strtolower($match[0]);
            }
            $resolved = $this->resolve($match[0]);
            $references[] = ['kind' => 'type', 'class' => $resolved, 'member' => null, 'line' => $line, 'context' => $context];
            return $resolved;
        }, $type);
    }

    /**
     * @param list<ReferenceInfo> $references
     */
    protected function readReference(int $i, array &$references, ?string $context): void
    {
        $token = $this->tokens[$i];

        if ($token->is([T_NEW, T_INSTANCEOF]) && $this->isName($i + 1)) {
            $references[] = [
                'kind' => $token->is(T_NEW) ? 'new' : 'instanceof', 'class' => $this->resolve($this->tokens[$i + 1]->text),
                'member' => null, 'line' => $token->line, 'context' => $context,
            ];
            return;
        }

        if ($token->is(T_CATCH)) {
            for ($j = $i + 2; $j < $this->count && $this->tokens[$j]->text !== ')'; $j++) {
                if ($this->isName($j)) {
                    $references[] = ['kind' => 'catch', 'class' => $this->resolve($this->tokens[$j]->text), 'member' => null, 'line' => $token->line, 'context' => $context];
                }
            }
            return;
        }

        // static::x() too: `static` is a keyword there, not a name
        $isStatic = $token->is(T_DOUBLE_COLON) && $i > 0 && $this->tokens[$i - 1]->is(T_STATIC);

        if (!$token->is(T_DOUBLE_COLON) || !($isStatic || $this->isName($i - 1)) || !isset($this->tokens[$i + 1])) {
            return;
        }

        $class = $isStatic ? 'static' : $this->resolve($this->tokens[$i - 1]->text);
        $member = $this->tokens[$i + 1];
        $isCall = ($this->tokens[$i + 2]->text ?? '') === '(';

        if ($member->is(T_CLASS)) {
            $references[] = ['kind' => 'name', 'class' => $class, 'member' => null, 'line' => $token->line, 'context' => $context];
            return;
        }

        if ($member->is(T_VARIABLE)) {
            // Name::$method() calls a method whose name a variable holds: no property is read, and which method is not known
            $references[] = $isCall
                ? ['kind' => 'static-call', 'class' => $class, 'member' => null, 'line' => $token->line, 'context' => $context]
                : ['kind' => 'static-property', 'class' => $class, 'member' => substr($member->text, 1), 'line' => $token->line, 'context' => $context];
            return;
        }

        $references[] = [
            'kind' => $isCall ? 'static-call' : 'constant', 'class' => $class, 'member' => $member->text,
            'line' => $token->line, 'context' => $context,
        ];

        // KenedoModel::getModel('ConfigboxModelProducts'): the class is named in a text
        $factory = self::FACTORIES[strtolower($class . '::' . $member->text)] ?? null;

        if ($isCall && $factory !== null && isset($this->tokens[$i + 3], $this->tokens[$i + 4])
            && $this->tokens[$i + 3]->is(T_CONSTANT_ENCAPSED_STRING)
            && in_array($this->tokens[$i + 4]->text, [')', ','], true)
        ) {
            $references[] = [
                'kind' => $factory, 'class' => stripslashes(substr($this->tokens[$i + 3]->text, 1, -1)),
                'member' => null, 'line' => $token->line, 'context' => $context,
            ];
        }
    }
}
