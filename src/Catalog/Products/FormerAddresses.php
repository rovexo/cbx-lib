<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Catalog\Products;

use ConfigboxUrlSegmentHelper;
use Rovexo\CbxCore\Framework\Database\Database;
use Rovexo\CbxCore\Framework\Http\Routes;
use Rovexo\CbxCore\Framework\Texts\RecordTexts;

/**
 * Which product and page an address means whose words nobody has now: words they had before, and their words in another
 * language (somebody changed the language, and the address still has the words of the one before).
 */
class FormerAddresses
{
    public function __construct(
        protected Database $database,
        protected RecordTexts $texts
    ) {
    }

    /**
     * @return array{id: int, foundIn: string|null}|null The product, and the language it was found in when the word is
     *         its word in another language; null for a word that says nothing
     */
    public function findProduct(string $word, string $languageTag): ?array
    {
        $former = ConfigboxUrlSegmentHelper::findFormerOwner([ConfigboxUrlSegmentHelper::TYPE_PRODUCT], $word, $languageTag);

        if ($former !== null && $this->hasWord(ConfigboxUrlSegmentHelper::TYPE_PRODUCT, $former[1], $languageTag)) {
            return ['id' => $former[1], 'foundIn' => null];
        }

        $row = $word === '' ? null : $this->database->getRow(
            'SELECT `key` AS `id`, `language_tag` FROM `#__cbx_strings` WHERE `text` = :word AND `type` = :type AND `language_tag` != :tag LIMIT 1',
            ['word' => $word, 'type' => ConfigboxUrlSegmentHelper::TYPE_PRODUCT, 'tag' => $languageTag]
        );

        if ($row === null || $this->texts->get(ConfigboxUrlSegmentHelper::TYPE_PRODUCT, (int) $row['id']) === '') {
            return null;
        }

        return ['id' => (int) $row['id'], 'foundIn' => (string) $row['language_tag']];
    }

    /**
     * @param string|null $foundIn The language the product was found in, when it was not this one: the page's word is of
     *                             the same language then
     * @return int 0 for a word that says nothing
     */
    public function findPage(int $productId, string $word, string $languageTag, ?string $foundIn = null): int
    {
        if ($word === '') {
            return 0;
        }

        $former = ConfigboxUrlSegmentHelper::findFormerOwner([ConfigboxUrlSegmentHelper::TYPE_PAGE], $word, $languageTag, $productId);

        if ($former !== null && $this->hasWord(ConfigboxUrlSegmentHelper::TYPE_PAGE, $former[1], $languageTag)) {
            return $former[1];
        }

        $id = (int) $this->database->getValue(
            'SELECT str.`key` FROM `#__cbx_strings` AS str INNER JOIN `#__cbx_pages` AS page ON page.`id` = str.`key`
            WHERE str.`text` = :word AND str.`type` = :type AND page.`product_id` = :product AND str.`language_tag` ' . ($foundIn === null ? '!=' : '=') . ' :tag LIMIT 1',
            ['word' => $word, 'type' => ConfigboxUrlSegmentHelper::TYPE_PAGE, 'product' => $productId, 'tag' => $foundIn ?? $languageTag]
        );

        return ($id && $this->hasWord(ConfigboxUrlSegmentHelper::TYPE_PAGE, $id, $languageTag)) ? $id : 0;
    }

    /**
     * @return int The page that has the word now; 0 for none
     */
    public function findCurrentPage(int $productId, string $word): int
    {
        return $word === '' ? 0 : (int) Routes::getPageId($productId, $word);
    }

    /**
     * Without a word in the language there is no address to go to.
     */
    protected function hasWord(int $type, int $recordId, string $languageTag): bool
    {
        return (ConfigboxUrlSegmentHelper::getStoredSegments($type, $recordId)[$languageTag] ?? '') !== '';
    }
}
