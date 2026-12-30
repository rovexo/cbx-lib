<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Catalog\Translation;

use ConfigboxAddressWords;
use ConfigboxUrlSegmentHelper;
use KenedoLanguageHelper;
use KenedoPlatform;
use KenedoPropertyTranslatable;
use Rovexo\CbxCore\Framework\Database\Database;
use Rovexo\CbxCore\Framework\Platform\HostCommerce;
use Rovexo\CbxCore\Framework\Platform\RecordPages;

/**
 * The words of products, pages and product lists in web addresses, made from their translated titles where the
 * language has none. A word that is there stays: links lead to it. A record nobody translated gets its word from the
 * title in the store's default language (complete()), as when it is saved: without a word it cannot be opened. Once its
 * title is translated the word follows, and the former one redirects.
 */
class WebAddresses
{
    protected const TYPE_PRODUCT = 17;
    protected const TYPE_PAGE = 18;
    protected const TYPE_LIST = 19;

    /** Type of the title => type of the word in the address, and the record's table */
    protected const KINDS = [
        1 => [self::TYPE_PRODUCT, '#__cbx_products'],
        3 => [self::TYPE_PAGE, '#__cbx_pages'],
        20 => [self::TYPE_LIST, '#__cbx_lists'],
    ];

    /** Up to so many words are made one by one; for more, the words in use are read once */
    protected const FEW = 20;

    /** Rows of one statement */
    protected const CHUNK = 500;

    public function __construct(
        protected Database $database,
        protected HostCommerce $commerce,
        protected ?RecordPages $recordPages = null
    ) {
    }

    /**
     * Gives every record a word in the languages of the store, translated or not. To be called when a language became active.
     *
     * @param list<string>|null $languageTags Null for all active languages
     * @return int How many were made
     */
    public function complete(?array $languageTags = null): int
    {
        $made = 0;

        foreach ($languageTags ?? $this->database->getColumn('SELECT `tag` FROM `#__cbx_active_languages` ORDER BY `tag`') as $languageTag) {
            $made += $this->fill((string) $languageTag);

            foreach ($this->getKinds() as $type => [$addressType, $table]) {
                $made += $this->add($addressType, (string) $languageTag, $this->findUntranslated((string) $languageTag, $type, $addressType, $table));
            }
        }

        if ($made > 0) {
            KenedoPropertyTranslatable::forget();
        }

        return $made;
    }

    /**
     * With $keys, for titles that were just translated: a word that came from the default language follows the translation.
     *
     * @param int            $titleType Only for titles of this type; 0 for all
     * @param list<int>|null $keys      Only these records; null for all
     * @return int How many were made
     */
    public function fill(string $languageTag, int $titleType = 0, ?array $keys = null): int
    {
        $made = 0;

        foreach ($this->getKinds() as $type => [$addressType, $table]) {
            if ($titleType !== 0 && $titleType !== $type) {
                continue;
            }

            $made += $this->add($addressType, $languageTag, $this->findMissing($languageTag, $type, $addressType, $table, $keys));

            if ($keys !== null) {
                $made += $this->followTranslations($languageTag, $type, $addressType, $keys);
            }
        }

        return $made;
    }

    /**
     * @return int Titles in that language without a word for the address
     */
    public function countMissing(string $languageTag): int
    {
        $count = 0;

        foreach ($this->getKinds() as $type => [$addressType, $table]) {
            $count += \count($this->findMissing($languageTag, $type, $addressType, $table, null));
        }

        return $count;
    }

    /**
     * @return array<int, array{0: int, 1: string}> None where the host shows the products under addresses of its own
     */
    protected function getKinds(): array
    {
        return $this->commerce->hostOwnsProductPages() ? [] : static::KINDS;
    }

    /**
     * @param list<int>|null $keys
     * @return array<int, string> Record id => title
     */
    protected function findMissing(string $languageTag, int $type, int $addressType, string $table, ?array $keys): array
    {
        $rows = $this->database->getRows(
            'SELECT s.`key`, s.`text` FROM `#__cbx_strings` AS s
            INNER JOIN `' . $table . "` AS r ON r.`id` = s.`key`
            LEFT JOIN `#__cbx_strings` AS a ON a.`type` = :addressType AND a.`key` = s.`key` AND a.`language_tag` = s.`language_tag`
            WHERE s.`type` = :type AND s.`language_tag` = :tag AND s.`text` <> '' AND (a.`text` IS NULL OR a.`text` = '')"
            . (($keys === null) ? '' : ' AND s.`key` IN (:keys)') . ' ORDER BY s.`key`',
            ['type' => $type, 'addressType' => $addressType, 'tag' => $languageTag] + (($keys === null) ? [] : ['keys' => $keys])
        );

        $missing = [];

        foreach ($rows as $row) {
            $missing[(int) $row['key']] = (string) $row['text'];
        }

        return $missing;
    }

    /**
     * @return array<int, string> Record id => title in the default language, else in another, of the records without title and word
     */
    protected function findUntranslated(string $languageTag, int $type, int $addressType, string $table): array
    {
        $rows = $this->database->getRows(
            'SELECT r.`id`, (
                SELECT m.`text` FROM `#__cbx_strings` AS m WHERE m.`type` = :type AND m.`key` = r.`id` AND m.`text` <> \'\'
                ORDER BY (m.`language_tag` = :main) DESC, m.`language_tag` LIMIT 1
            ) AS `title`
            FROM `' . $table . "` AS r
            LEFT JOIN `#__cbx_strings` AS t ON t.`type` = :type AND t.`key` = r.`id` AND t.`language_tag` = :tag
            LEFT JOIN `#__cbx_strings` AS a ON a.`type` = :addressType AND a.`key` = r.`id` AND a.`language_tag` = :tag
            WHERE (t.`text` IS NULL OR t.`text` = '') AND (a.`text` IS NULL OR a.`text` = '') ORDER BY r.`id`",
            ['type' => $type, 'addressType' => $addressType, 'tag' => $languageTag, 'main' => (string) KenedoLanguageHelper::getMainLanguageTag()]
        );

        $untranslated = [];

        foreach ($rows as $row) {
            if ((string) $row['title'] !== '') {
                $untranslated[(int) $row['id']] = (string) $row['title'];
            }
        }

        return $untranslated;
    }

    /**
     * Not where the host keeps a page per record: the word is also that page's name there.
     *
     * @param list<int> $keys
     * @return int How many words were made anew
     */
    protected function followTranslations(string $languageTag, int $type, int $addressType, array $keys): int
    {
        $main = (string) KenedoLanguageHelper::getMainLanguageTag();

        if ($languageTag === $main || $keys === [] || $this->recordPages !== null) {
            return 0;
        }

        $rows = $this->database->getRows(
            "SELECT a.`key`, a.`text` AS `word`, t.`text` AS `title`, m.`text` AS `main` FROM `#__cbx_strings` AS a
            INNER JOIN `#__cbx_strings` AS t ON t.`type` = :type AND t.`key` = a.`key` AND t.`language_tag` = :tag AND t.`text` <> ''
            INNER JOIN `#__cbx_strings` AS m ON m.`type` = :type AND m.`key` = a.`key` AND m.`language_tag` = :main AND m.`text` <> ''
            WHERE a.`type` = :addressType AND a.`language_tag` = :tag AND a.`text` <> '' AND a.`key` IN (:keys) ORDER BY a.`key`",
            ['type' => $type, 'addressType' => $addressType, 'tag' => $languageTag, 'main' => $main, 'keys' => $keys]
        );
        $made = 0;

        foreach ($rows as $row) {
            $key = (int) $row['key'];
            $word = (string) $row['word'];

            if (!$this->isFrom((string) $row['main'], $word, $languageTag) || $this->isFrom((string) $row['title'], $word, $languageTag)) {
                continue;
            }

            $new = $this->make((string) $row['title'], $languageTag, $addressType, $key);
            $this->write($addressType, $languageTag, [$key => $new]);
            ConfigboxUrlSegmentHelper::keepFormerSegment($addressType, $key, $languageTag, $word, $new);
            $made++;
        }

        return $made;
    }

    /**
     * @return bool Whether the word is what the title gives, with or without the number that makes it unique
     */
    protected function isFrom(string $title, string $word, string $languageTag): bool
    {
        $made = (string) ConfigboxUrlSegmentHelper::fromTitle($title, $languageTag);

        return $made !== '' && \preg_match('/^' . \preg_quote($made, '/') . '(-\d+)?$/', $word) === 1;
    }

    /**
     * @param array<int, string> $titles Record id => title; records without a word
     * @return int How many words were made
     */
    protected function add(int $addressType, string $languageTag, array $titles): int
    {
        if (\count($titles) <= static::FEW) {
            foreach ($titles as $key => $title) {
                $this->write($addressType, $languageTag, [$key => $this->make($title, $languageTag, $addressType, $key)]);
            }

            return \count($titles);
        }

        $isPage = $addressType === self::TYPE_PAGE;
        $products = $isPage ? $this->getProductsOfPages() : [];
        $taken = $this->getWordsInUse($addressType, $languageTag, $products);
        $words = [];

        foreach ($titles as $key => $title) {
            $wanted = $this->getWanted($title, $languageTag, $addressType, $key);
            $scope = $products[$key] ?? 0;
            $word = $wanted;

            for ($number = 2; isset($taken[$scope][$word]) || (!$isPage && $this->isTakenElsewhere($word, $languageTag, $addressType, $key)); $number++) {
                $word = $wanted . '-' . $number;
            }

            $taken[$scope][$word] = true;
            $words[$key] = $word;
        }

        // A part at a time: after a stop halfway the next run makes the rest
        foreach (\array_chunk($words, static::CHUNK, true) as $part) {
            $this->write($addressType, $languageTag, $part);
        }

        return \count($words);
    }

    /**
     * @param array<int, int> $products Page id => product id, for the words of pages
     * @return array<int, array<string, true>> Product id (0 for products and lists, which share their words) => the words
     */
    protected function getWordsInUse(int $addressType, string $languageTag, array $products): array
    {
        $types = ($addressType === self::TYPE_PAGE) ? [self::TYPE_PAGE] : [self::TYPE_PRODUCT, self::TYPE_LIST];
        $rows = $this->database->getRows(
            "SELECT `key`, `text` FROM `#__cbx_strings` WHERE `type` IN (:types) AND `language_tag` = :tag AND `text` <> ''",
            ['types' => $types, 'tag' => $languageTag]
        );
        $words = [];

        foreach ($rows as $row) {
            $words[$products[(int) $row['key']] ?? 0][\mb_strtolower((string) $row['text'])] = true;
        }

        return $words;
    }

    /**
     * @return array<int, int> Page id => product id
     */
    protected function getProductsOfPages(): array
    {
        $products = [];

        foreach ($this->database->getRows('SELECT `id`, `product_id` FROM `#__cbx_pages`') as $row) {
            $products[(int) $row['id']] = (int) $row['product_id'];
        }

        return $products;
    }

    /**
     * @return bool Whether CBX or the website uses the word for something else. Asks the database on WordPress only
     */
    protected function isTakenElsewhere(string $word, string $languageTag, int $addressType, int $key): bool
    {
        return ConfigboxAddressWords::isReserved($word)
            || KenedoPlatform::p()->isAddressWordTaken($word, $languageTag, ($addressType === self::TYPE_LIST) ? 'list' : 'product', $key);
    }

    /**
     * @param array<int, string> $words Record id => word
     */
    protected function write(int $addressType, string $languageTag, array $words): void
    {
        $values = ['type' => $addressType, 'tag' => $languageTag];
        $rows = [];

        foreach ($words as $key => $word) {
            $rows[] = '(:type, ' . $key . ', :tag, :word' . $key . ')';
            $values['word' . $key] = $word;
        }

        $this->database->run('REPLACE INTO `#__cbx_strings` (`type`, `key`, `language_tag`, `text`) VALUES ' . \implode(', ', $rows), $values);
    }

    protected function getWanted(string $title, string $languageTag, int $addressType, int $key): string
    {
        $word = (string) ConfigboxUrlSegmentHelper::fromTitle($title, $languageTag);

        // A title nothing is left of in plain Latin letters
        return ($word === '') ? ([self::TYPE_PRODUCT => 'product', self::TYPE_PAGE => 'page'][$addressType] ?? 'list') . '-' . $key : $word;
    }

    protected function make(string $title, string $languageTag, int $addressType, int $key): string
    {
        $word = $this->getWanted($title, $languageTag, $addressType, $key);

        if ($addressType !== self::TYPE_PAGE) {
            return (string) ConfigboxUrlSegmentHelper::getFreeSegment($addressType, $word, $languageTag, $key);
        }

        // A page's word is its own within the product
        $taken = $this->database->getColumn(
            'SELECT a.`text` FROM `#__cbx_strings` AS a INNER JOIN `#__cbx_pages` AS p ON p.`id` = a.`key`
            WHERE a.`type` = :type AND a.`language_tag` = :tag AND p.`id` <> :id AND p.`product_id` = (SELECT o.`product_id` FROM `#__cbx_pages` AS o WHERE o.`id` = :id)',
            ['type' => $addressType, 'tag' => $languageTag, 'id' => $key]
        );
        $free = $word;

        for ($number = 2; \in_array($free, $taken, true); $number++) {
            $free = $word . '-' . $number;
        }

        return $free;
    }
}
