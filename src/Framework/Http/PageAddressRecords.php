<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Framework\Http;

use Rovexo\CbxCore\Framework\Database\Database;
use Rovexo\CbxCore\Framework\Texts\RecordTexts;

/**
 * What the database knows about the words in readable addresses: the word a product, a configurator page or a
 * product list has in a language, the record a word belongs to, and who had a word before.
 *
 * Every question names its language: nothing here asks for the language of the present request. PageAddresses
 * does the thinking; this class only looks up.
 */
class PageAddressRecords
{
    /** The kinds of record that have a word, by the type of their text in #__cbx_strings */
    public const PRODUCT = 17;
    public const PAGE = 18;
    public const PRODUCT_LIST = 19;

    /** @var array<int, string> Kind => its table */
    protected const TABLES = [
        self::PRODUCT => '#__cbx_products',
        self::PAGE => '#__cbx_pages',
        self::PRODUCT_LIST => '#__cbx_lists',
    ];

    public function __construct(protected Database $database, protected RecordTexts $texts)
    {
    }

    /**
     * @return string The word the record has in that language; '' when it has none (a language's word is never
     *                borrowed from another language)
     */
    public function getWord(int $kind, int $id, string $languageTag): string
    {
        return ($id > 0) ? $this->texts->get($kind, $id, $languageTag) : '';
    }

    /**
     * @return int The product or the product list that has the word in that language now; 0 for none
     */
    public function findId(int $kind, string $word, string $languageTag): int
    {
        if ($word === '') {
            return 0;
        }

        return (int) $this->database->getValue(
            'SELECT `key` FROM `#__cbx_strings`
            WHERE `type` = :kind AND `language_tag` = :tag AND `text` = :word
            ORDER BY `key` LIMIT 1',
            ['kind' => $kind, 'tag' => $languageTag, 'word' => $word]
        );
    }

    /**
     * @return int The page of that product that has the word in that language now; 0 for none. Pages of two
     *             products may share a word
     */
    public function findPageId(int $productId, string $word, string $languageTag): int
    {
        if ($word === '' || $productId <= 0) {
            return 0;
        }

        return (int) $this->database->getValue(
            'SELECT page.`id` FROM `#__cbx_pages` AS page
            INNER JOIN `#__cbx_strings` AS word ON word.`type` = :kind AND word.`key` = page.`id`
            WHERE page.`product_id` = :productId AND word.`language_tag` = :tag AND word.`text` = :word
            ORDER BY page.`id` LIMIT 1',
            ['kind' => self::PAGE, 'productId' => $productId, 'tag' => $languageTag, 'word' => $word]
        );
    }

    /**
     * Who had a word before (#__cbx_oldlabels). Of several records the one that gave it up last; a record that
     * is not published does not count. Ask for the record that has the word now first: it wins.
     *
     * @param list<int> $kinds     The kinds to look among
     * @param int|null  $productId For pages: the product they belong to
     * @return array{0: int, 1: int}|null Kind and id; null for nobody
     */
    public function findFormer(array $kinds, string $word, string $languageTag, ?int $productId = null): ?array
    {
        if ($word === '' || $kinds === []) {
            return null;
        }

        $values = ['kinds' => $kinds, 'word' => $word, 'tag' => $languageTag];
        $sql = 'SELECT former.`type`, former.`key` FROM `#__cbx_oldlabels` AS former
            LEFT JOIN `#__cbx_products` AS product ON former.`type` = ' . self::PRODUCT . ' AND product.`id` = former.`key`
            LEFT JOIN `#__cbx_pages` AS page ON former.`type` = ' . self::PAGE . ' AND page.`id` = former.`key`
            LEFT JOIN `#__cbx_lists` AS list ON former.`type` = ' . self::PRODUCT_LIST . ' AND list.`id` = former.`key`
            WHERE former.`type` IN (:kinds) AND former.`label` = :word AND former.`language_tag` = :tag
                AND COALESCE(product.`published`, page.`published`, list.`published`, 0) = 1';

        if ($productId !== null) {
            $sql .= ' AND page.`product_id` = :productId';
            $values['productId'] = $productId;
        }

        $row = $this->database->getRow($sql . ' ORDER BY former.`created` DESC, former.`id` DESC LIMIT 1', $values);

        return ($row === null) ? null : [(int) $row['type'], (int) $row['key']];
    }

    /**
     * @return int The product's first published page in the store's order; 0 when it has none
     */
    public function getFirstPageId(int $productId): int
    {
        return (int) $this->database->getValue(
            'SELECT `id` FROM `#__cbx_pages` WHERE `product_id` = :productId AND `published` = 1 ORDER BY `ordering`, `id` LIMIT 1',
            ['productId' => $productId]
        );
    }

    /**
     * @return bool Whether visitors get to see the record: it is there and published
     */
    public function isShown(int $kind, int $id): bool
    {
        if (!isset(static::TABLES[$kind]) || $id <= 0) {
            return false;
        }

        return (int) $this->database->getValue('SELECT `published` FROM `' . static::TABLES[$kind] . '` WHERE `id` = :id', ['id' => $id]) === 1;
    }
}
