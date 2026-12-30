<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Assistant\BackOffice\Screens;

/**
 * Reads what a browser or a model sent: the screen the panel posted and the input of a tool call. Both are decoded
 * JSON, so a value may be anything.
 */
class LooseInput
{
    /**
     * A value as the text PHP makes of it: a number as written, TRUE as "1", FALSE and NULL as ''.
     *
     * A list reads as the word "Array", as it always did (without PHP's warning): a part called so is not on any
     * screen, and the refusal names it. An object that cannot be a text is an Error, as it always was - decoded
     * JSON has none.
     */
    public static function text(mixed $value): string
    {
        if ($value === null || \is_scalar($value)) {
            return (string) $value;
        }

        if (\is_array($value)) {
            return 'Array';
        }

        if ($value instanceof \Stringable) {
            return (string) $value;
        }

        throw new \Error('Object of class ' . \get_debug_type($value) . ' could not be converted to string');
    }

    /**
     * A value as one line of at most $length characters: trimmed, every run of white space one space. What is no
     * plain value (a list, an object, NULL) is '', and so is a text that is not UTF-8.
     */
    public static function line(mixed $value, int $length): string
    {
        $text = \is_scalar($value) ? \trim((string) $value) : '';
        $text = \preg_replace('/\s+/u', ' ', $text) ?? '';

        return \function_exists('mb_substr') ? \mb_substr($text, 0, $length) : \substr($text, 0, $length);
    }

    /**
     * A value as a list: a list as it is, NULL as an empty one, a single value as a list of it.
     *
     * @return array<array-key, mixed>
     */
    public static function items(mixed $value): array
    {
        return (array) $value;
    }
}
