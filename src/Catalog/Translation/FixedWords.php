<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Catalog\Translation;

use Rovexo\CbxCore\Framework\Database\Database;

/**
 * The store's own words (#__cbx_translation_word): names that stay as they are in every language, and terms that are
 * always translated the same way.
 */
class FixedWords
{
    public function __construct(protected Database $database)
    {
    }

    /**
     * @return array<string, array{stays: bool, translations: array<string, string>}> By word
     */
    public function getAll(): array
    {
        $words = [];

        foreach ($this->database->getRows('SELECT `word`, `stays`, `translations` FROM `#__cbx_translation_word` ORDER BY `word`') as $row) {
            $translations = [];
            $stored = \json_decode((string) $row['translations'], true);

            foreach (\is_array($stored) ? $stored : [] as $tag => $translation) {
                if (\is_string($translation) && $translation !== '') {
                    $translations[(string) $tag] = $translation;
                }
            }

            $words[(string) $row['word']] = ['stays' => $row['stays'] === '1', 'translations' => $translations];
        }

        return $words;
    }

    /**
     * @return array<string, string> Word => what it is in that language; itself for a name that stays
     */
    public function getFor(string $languageTag): array
    {
        $fixed = [];

        foreach ($this->getAll() as $word => $entry) {
            $translation = $entry['stays'] ? (string) $word : ($entry['translations'][$languageTag] ?? '');

            if ($translation !== '') {
                $fixed[(string) $word] = $translation;
            }
        }

        return $fixed;
    }

    /**
     * Adds a word or changes it; its translations into other languages are kept.
     *
     * @param array<string, string> $translations Language tag => translation; '' removes one
     */
    public function set(string $word, bool $stays, array $translations = []): void
    {
        $word = \mb_substr(\trim($word), 0, 190);

        if ($word === '') {
            return;
        }

        $all = \array_filter(
            \array_replace($this->getAll()[$word]['translations'] ?? [], \array_map('trim', $translations)),
            static fn (string $translation): bool => $translation !== ''
        );

        $this->database->run(
            'INSERT INTO `#__cbx_translation_word` (`word`, `stays`, `translations`) VALUES (:word, :stays, :translations)
            ON DUPLICATE KEY UPDATE `stays` = VALUES(`stays`), `translations` = VALUES(`translations`)',
            ['word' => $word, 'stays' => $stays ? 1 : 0, 'translations' => \json_encode((object) $all, \JSON_UNESCAPED_UNICODE | \JSON_THROW_ON_ERROR)]
        );
    }

    /**
     * Makes the list the one that is given: what is not in it is removed.
     *
     * @param list<mixed> $words [{word, was, stays, translations: {tag: text}}], was: the word before it was changed
     * @return list<array{word: string, language: string, translation: string}> The translations that are new or other ones
     */
    public function replaceAll(array $words): array
    {
        $before = $this->getAll();
        $kept = [];
        $changed = [];

        foreach ($words as $entry) {
            $word = \is_array($entry) && \is_string($entry['word'] ?? null) ? \mb_substr(\trim($entry['word']), 0, 190) : '';

            if ($word === '' || !\is_array($entry)) {
                continue;
            }

            $translations = [];

            foreach (\is_array($entry['translations'] ?? null) ? $entry['translations'] : [] as $tag => $translation) {
                if (\is_string($tag) && \is_string($translation)) {
                    $translations[$tag] = \trim($translation);

                    if ($translations[$tag] !== '' && $translations[$tag] !== ($before[$word]['translations'][$tag] ?? '') && empty($entry['stays'])) {
                        $changed[] = ['word' => $word, 'language' => $tag, 'translation' => $translations[$tag]];
                    }
                }
            }

            $kept[] = $word;
            $this->set($word, !empty($entry['stays']), $translations);
        }

        foreach (\array_diff(\array_map('strval', \array_keys($before)), $kept) as $word) {
            $this->remove($word);
        }

        return $changed;
    }

    public function remove(string $word): void
    {
        $this->database->run('DELETE FROM `#__cbx_translation_word` WHERE `word` = :word', ['word' => $word]);
    }
}
