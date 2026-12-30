<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Sales\Orders;

use KenedoLanguageHelper;
use KText;
use Rovexo\CbxCore\Framework\Cache\Forgettable;
use Rovexo\CbxCore\Framework\Cache\ProcessMemory;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Database\Database;
use Rovexo\CbxCore\Framework\Texts\RecordTexts;

/**
 * The texts a classic order keeps of the records it was made from (#__cbx_classic_order_strings): a product's
 * title, a country's name, a salutation - copied when the order is placed, so that the order reads the same
 * after the catalogue changed.
 *
 * An order's texts of one language are read in one statement and kept for the request. Nothing here is in the
 * cache.
 *
 * THE TABLE NAME is a part of what a text is found by, and it is compared as it was given: texts are stored
 * under the name without the `#__` prefix ('configbox_strings'), so get() with '#__configbox_strings' finds
 * nothing. copy() and add() take the name either way.
 */
class OrderTexts implements Forgettable
{
    /** @var array<int, array<string, array<string, array<int|string, array<int|string, string|null>>>>> Order id => language tag => table => type => key => text */
    protected array $texts = [];

    public function __construct(protected Database $database, protected RecordTexts $recordTexts, ProcessMemory $memory)
    {
        $memory->add($this);
    }

    /**
     * A text an order keeps. Without $languageTag it is a text to be shown: one missing in the current
     * language is the main language's (see RecordTexts::get()).
     *
     * @param string $table The table the text came from, without the prefix: 'configbox_strings'
     * @param int $type The kind of text (a property's langType)
     * @param int $key The id of the record the text belongs to
     * @param string|null $languageTag Null for the current language, with the fallback
     * @return string '' when the order keeps no such text
     */
    #[LegacyName('ConfigboxCacheHelper::getOrderTranslation')]
    public function get(int $orderId, string $table, int $type, int $key, ?string $languageTag = null): string
    {
        $isForDisplay = ($languageTag === null);

        if ($languageTag === null) {
            $tag = KText::getLanguageTag();
            $languageTag = \is_string($tag) ? $tag : '';
        }

        if (!isset($this->texts[$orderId][$languageTag][$table][$type])) {
            $this->load($orderId, $languageTag);
        }

        if (isset($this->texts[$orderId][$languageTag][$table][$type][$key])) {
            return $this->texts[$orderId][$languageTag][$table][$type][$key];
        }

        if ($isForDisplay && ($fallbackTag = KenedoLanguageHelper::getFallbackLanguageTag($type, $languageTag)) !== null) {
            return $this->get($orderId, $table, $type, $key, $fallbackTag);
        }

        return '';
    }

    /**
     * Reads an order's texts of one language, unless they were read before.
     *
     * An order without any text in the language is asked for again by every call, as it always was: only
     * what was found is kept.
     */
    #[LegacyName('ConfigboxCacheHelper::writeOrderTranslations')]
    public function load(int $orderId, string $languageTag): void
    {
        if (isset($this->texts[$orderId][$languageTag])) {
            return;
        }

        $rows = $this->database->getRows(
            'SELECT * FROM `#__cbx_classic_order_strings` WHERE `order_id` = :orderId AND `language_tag` = :languageTag',
            ['orderId' => $orderId, 'languageTag' => $languageTag]
        );

        foreach ($rows as $row) {
            $this->texts[$orderId][$languageTag][(string) $row['table']][(string) $row['type']][(string) $row['key']] = $row['text'];
        }
    }

    /**
     * Copies a record's text in every active language to an order. A language without the text is left out;
     * a text the order has already is replaced.
     *
     * @param string $table The table the text comes from, with or without the `#__` prefix
     * @param int $type The kind of text (a property's langType)
     * @param int $key The record's id
     * @throws \Rovexo\CbxCore\Framework\Database\DatabaseException When the texts cannot be written
     */
    #[LegacyName('ConfigboxCacheHelper::copyTranslationToOrder')]
    public function copy(int $orderId, string $table, int $type, int $key): void
    {
        $texts = [];

        foreach (KenedoLanguageHelper::getActiveLanguages() as $language) {
            $tag = (isset($language->tag) && \is_string($language->tag)) ? $language->tag : '';
            $texts[$tag] = $this->recordTexts->get($type, $key, $tag);
        }

        $this->add($orderId, $table, $type, $key, $texts);
    }

    /**
     * Writes texts of a record to an order. An empty text is left out; a text the order has already is
     * replaced.
     *
     * What this request has read of the order's texts before is NOT renewed: a get() after an add() in the
     * same request gives what was read first (ProcessMemory::forget() drops it).
     *
     * @param string $table The table the texts belong to, with or without the `#__` prefix
     * @param array<array-key, mixed> $texts Language tag => text
     * @throws \Rovexo\CbxCore\Framework\Database\DatabaseException When the texts cannot be written
     */
    #[LegacyName('ConfigboxCacheHelper::addTranslationsToOrder')]
    public function add(int $orderId, string $table, int $type, int $key, array $texts): void
    {
        $table = \str_replace('#__', '', $table);

        $rows = [];
        $values = [];

        foreach ($texts as $languageTag => $text) {
            if ($text == '' || !\is_scalar($text)) {
                continue;
            }

            $rows[] = '(?, ?, ?, ?, ?, ?)';
            \array_push($values, $orderId, $table, $type, $key, (string) $languageTag, (string) $text);
        }

        if ($rows === []) {
            return;
        }

        $this->database->run(
            'REPLACE INTO `#__cbx_classic_order_strings` (`order_id`, `table`, `type`, `key`, `language_tag`, `text`) VALUES ' . \implode(",\n", $rows),
            $values
        );
    }

    /**
     * Drops the texts read so far. ProcessMemory::forget() calls it.
     */
    public function forget(): void
    {
        $this->texts = [];
    }
}
