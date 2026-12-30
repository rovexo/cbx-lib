<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Customization\Check;

use PhpToken;

/**
 * Finds where a source asks PHP's reflection for a property or a method of a class it names in the source.
 *
 * A static class of the component that forwards to services no longer has what it remembered (its static
 * properties) nor its protected methods: they are the services' now. Code that reached them by reflection
 * - test code as a rule, to empty a memory or to call a protected method - gets a ReflectionException
 * where it asks. The check compares what this finds with the classes the component has now.
 *
 * Found:
 *
 *     new ReflectionProperty('ConfigboxUserHelper', 'users')
 *     new ReflectionProperty(ConfigboxUserHelper::class, 'users')
 *     new ReflectionMethod('ConfigboxUserHelper', 'readUser')
 *     new ReflectionMethod('ConfigboxUserHelper::readUser')
 *     (new ReflectionClass('ConfigboxUserHelper'))->getProperty('users')
 *     $class = new ReflectionClass('ConfigboxUserHelper'); ... $class->setStaticPropertyValue('users', [])
 *
 * Not found: a class or a member named by a variable, and a closure bound to a class (Closure::bind()).
 *
 * Read from the tokens alone: nothing is loaded or run.
 */
class ReflectionReads
{
    /** What a ReflectionClass is asked with, and what the name it is given is (lower case) */
    protected const CLASS_QUESTIONS = [
        'getproperty' => 'property',
        'getstaticpropertyvalue' => 'property',
        'setstaticpropertyvalue' => 'property',
        'getmethod' => 'method',
    ];

    /**
     * @return list<array{class: string, member: string, kind: string, line: int}> Per read: the class as the source
     *         names it (without a leading backslash), the property or method, which of the two ('property' or
     *         'method') and the line
     */
    public function find(string $source): array
    {
        $tokens = \array_values(\array_filter(PhpToken::tokenize($source), static fn (PhpToken $token): bool => !$token->isIgnorable()));
        $count = \count($tokens);
        $found = [];

        /** @var array<string, string> $variables Variables that hold a ReflectionClass: name => the class it reads */
        $variables = [];
        /** @var array<int, string> $closings The index of the bracket that closes `new ReflectionClass(...)` => the class */
        $closings = [];

        for ($i = 0; $i < $count; $i++) {
            $token = $tokens[$i];

            // A function has variables of its own
            if ($token->id === T_FUNCTION) {
                $variables = [];

                continue;
            }

            if ($token->id === T_VARIABLE && ($tokens[$i + 1]->text ?? '') === '=') {
                unset($variables[$token->text]);
            }

            if ($token->id === T_NEW && isset($tokens[$i + 2]) && $tokens[$i + 2]->text === '(') {
                $made = \strtolower(\ltrim($tokens[$i + 1]->text, '\\'));
                $class = $this->readClassName($tokens, $i + 3);

                if ($made === 'reflectionclass' && $class !== null && ($tokens[$class['next']]->text ?? '') === ')') {
                    $closings[$class['next']] = $class['name'];

                    if ($i >= 2 && $tokens[$i - 1]->text === '=' && $tokens[$i - 2]->id === T_VARIABLE) {
                        $variables[$tokens[$i - 2]->text] = $class['name'];
                    }
                } elseif (($made === 'reflectionproperty' || $made === 'reflectionmethod') && $class !== null) {
                    $member = (($tokens[$class['next']]->text ?? '') === ',') ? $this->readText($tokens, $class['next'] + 1) : null;

                    if ($member !== null) {
                        $found[] = ['class' => $class['name'], 'member' => $member, 'kind' => \substr($made, 10), 'line' => $token->line];
                    }
                } elseif ($made === 'reflectionmethod') {
                    // new ReflectionMethod('Name::method')
                    $both = $this->readText($tokens, $i + 3);

                    if ($both !== null && \substr_count($both, '::') === 1 && ($tokens[$i + 4]->text ?? '') === ')') {
                        [$name, $member] = \explode('::', $both);
                        $found[] = ['class' => \ltrim($name, '\\'), 'member' => $member, 'kind' => 'method', 'line' => $token->line];
                    }
                }

                continue;
            }

            if ($token->id !== T_OBJECT_OPERATOR || !isset($tokens[$i + 3]) || $tokens[$i + 2]->text !== '(') {
                continue;
            }

            $kind = self::CLASS_QUESTIONS[\strtolower($tokens[$i + 1]->text)] ?? null;
            $member = ($kind !== null) ? $this->readText($tokens, $i + 3) : null;

            if ($kind === null || $member === null || $i < 1) {
                continue;
            }

            $before = $tokens[$i - 1];
            // new ReflectionClass(...)->x() and (new ReflectionClass(...))->x()
            $class = $closings[$i - 1] ?? (($before->text === ')') ? ($closings[$i - 2] ?? null) : null);

            if ($class === null && $before->id === T_VARIABLE) {
                $class = $variables[$before->text] ?? null;
            }

            if ($class !== null) {
                $found[] = ['class' => $class, 'member' => $member, 'kind' => $kind, 'line' => $token->line];
            }
        }

        return $found;
    }

    /**
     * A class named at $i: as a text ('Name') or as Name::class.
     *
     * @param list<PhpToken> $tokens
     *
     * @return array{name: string, next: int}|null The name without a leading backslash and the index after it
     */
    protected function readClassName(array $tokens, int $i): ?array
    {
        $text = $this->readText($tokens, $i);

        if ($text !== null) {
            return ($text !== '' && \strpos($text, '::') === false) ? ['name' => \ltrim($text, '\\'), 'next' => $i + 1] : null;
        }

        if (isset($tokens[$i + 2]) && $tokens[$i]->is([T_STRING, T_NAME_QUALIFIED, T_NAME_FULLY_QUALIFIED])
            && $tokens[$i + 1]->id === T_DOUBLE_COLON && $tokens[$i + 2]->id === T_CLASS
            && !\in_array(\strtolower($tokens[$i]->text), ['self', 'static', 'parent'], true)
        ) {
            return ['name' => \ltrim($tokens[$i]->text, '\\'), 'next' => $i + 3];
        }

        return null;
    }

    /**
     * @param list<PhpToken> $tokens
     *
     * @return string|null The text of the token at $i when it is a text without variables, null otherwise
     */
    protected function readText(array $tokens, int $i): ?string
    {
        if (!isset($tokens[$i]) || $tokens[$i]->id !== T_CONSTANT_ENCAPSED_STRING) {
            return null;
        }

        return \stripslashes(\substr($tokens[$i]->text, 1, -1));
    }
}
