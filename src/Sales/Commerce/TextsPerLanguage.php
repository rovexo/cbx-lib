<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Sales\Commerce;

use KenedoLanguageHelper;

/**
 * Texts of its own a store writes for each of its languages, kept as Commerce settings: the subject and the text of an
 * order e-mail, the sales partners' welcome e-mail. A text is under the name <prefix><part>_<language tag>; '' stands
 * for the built-in one.
 */
class TextsPerLanguage
{
    public function __construct(protected CommerceSettings $settings)
    {
    }

    /**
     * @param list<string> $parts subject and text, for example
     * @return array<string, array<string, string>> Language tag => part => text, for the languages in use
     */
    public function read(string $prefix, array $parts): array
    {
        $texts = [];

        foreach ($this->getLanguageTags() as $tag) {
            foreach ($parts as $part) {
                $texts[$tag][$part] = $this->normalize($this->settings->get($prefix . $part . '_' . $tag, ''));
            }
        }

        return $texts;
    }

    /**
     * Writes the texts that differ from what is kept: a form saved untouched writes nothing. A language or a part that
     * is not given stays as it is.
     *
     * @param list<string> $parts
     * @param array<array-key, array<string, string>> $texts As clean() gives them
     */
    public function write(string $prefix, array $parts, array $texts): void
    {
        foreach ($this->read($prefix, $parts) as $tag => $current) {
            foreach ($current as $part => $text) {
                $new = $texts[$tag][$part] ?? $text;

                if ($new !== $text) {
                    $this->settings->set($prefix . $part . '_' . $tag, $new);
                }
            }
        }
    }

    /**
     * @param mixed $texts Language tag => part => text, as a form or a caller gives them
     * @param list<string> $parts
     * @return array<array-key, array<string, string>> The parts that are texts, and nothing else
     */
    public function clean(mixed $texts, array $parts): array
    {
        $clean = [];

        foreach (\is_array($texts) ? $texts : [] as $tag => $ofLanguage) {
            foreach ($parts as $part) {
                if (\is_array($ofLanguage) && isset($ofLanguage[$part]) && \is_scalar($ofLanguage[$part])) {
                    $clean[$tag][$part] = $this->normalize($ofLanguage[$part]);
                }
            }
        }

        return $clean;
    }

    /**
     * A browser sends the line breaks of a text area as CRLF whatever they were: with one spelling, a text nobody
     * touched does not count as changed.
     */
    public function normalize(mixed $text): string
    {
        return \trim(\str_replace(["\r\n", "\r"], "\n", \is_scalar($text) ? (string) $text : ''));
    }

    /**
     * @return list<string>
     */
    protected function getLanguageTags(): array
    {
        return \array_map(\strval(...), \array_keys(KenedoLanguageHelper::getActiveLanguages()));
    }
}
