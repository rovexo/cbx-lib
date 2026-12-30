<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Framework\Properties\Types;

use ConfigboxUrlSegmentHelper;
use KenedoPlatform;
use KRequest;
use Rovexo\CbxCore\Catalog\Translation\Form\FormTranslator;
use Rovexo\CbxCore\Cbx;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Database\DatabaseException;
use Rovexo\CbxCore\Framework\Errors\ValidationException as KenedoValidationException;
use Rovexo\CbxCore\Framework\Logging\Log as KLog;
use Rovexo\CbxCore\Framework\Mvc\Model as KenedoModel;
use Rovexo\CbxCore\Framework\Properties\Definitions\Settings;
use Rovexo\CbxCore\Framework\Properties\Forms\FieldTemplates;
use Rovexo\CbxCore\Framework\Properties\Property as KenedoProperty;
use Rovexo\CbxCore\Framework\Texts\Languages as KenedoLanguageHelper;
use Rovexo\CbxCore\Framework\Texts\RecordTexts;
use Rovexo\CbxCore\Framework\Texts\StoredTexts;
use Rovexo\CbxCore\Framework\Texts\Text as KText;
use Rovexo\CbxCore\Framework\Texts\TextsOfRead;
use stdClass;

use function array_filter;
use function array_key_exists;
use function array_keys;
use function array_map;
use function array_unique;
use function array_values;
use function count;
use function defined;
use function html_entity_decode;
use function implode;
use function in_array;
use function intval;
use function is_array;
use function is_scalar;
use function is_string;
use function ob_get_clean;
use function ob_start;
use function preg_replace;
use function str_contains;
use function trim;

defined('CB_VALID_ENTRY') or die();

/**
 * A text with its translations: a record has one in the reader's language ('title') and one for each active language
 * ('title_en_GB', 'title_de_DE'). They are in the table of texts, under the kind the definition names (`langType`).
 */
#[LegacyName('KenedoPropertyTranslatable')]
class TranslatableProperty extends KenedoProperty
{
    /**
     * How many languages a form shows at once, the default one included; the others are folded
     */
    public const LANGUAGES_SHOWN = 4;

    /**
     * @param array<string, mixed> $propertyDefinition
     * @param KenedoModel $model
     */
    public function __construct($propertyDefinition, $model)
    {
        parent::__construct($propertyDefinition, $model);

        if ($this->hasLanguageSwitchers()) {
            $this->cssClasses[] = 'cb-using-editors';
        }
    }

    /**
     * @return string[]
     */
    public function getStyleSheetUrls()
    {
        return [KenedoPlatform::p()->getUrlAssets() . '/css/properties/translatable.css'];
    }

    /**
     * @return string[]
     */
    public function getJsInitCallsOnce()
    {
        return ['configbox/properties/translatable::initOnce'];
    }

    /**
     * @return string[]
     */
    public function getJsInitCallsEach()
    {
        return ['configbox/properties/translatable::initEach'];
    }

    /**
     * A title (a product's, a question's, an answer's...) is text an employee typed: the list cell shows it
     * escaped, so that markup in it shows as typed and never runs for whoever reads the list.
     *
     * @param object $record
     * @return string
     */
    public function getCellContentInListingTable($record)
    {
        return $this->getTextCellContent($record);
    }

    /**
     * Takes the texts per active language. A package from a site whose English is en-US carries title_en_US,
     * which a shop on en-GB never asked for - the texts were dropped and the products vanished from the
     * English lists. A tag this site lacks now fills the active tags of the same language, unless the
     * package carries those exactly. @see KenedoLanguageHelper::getTransferLanguageMapping
     *
     * @param object $data
     * @param object|array<string, mixed> $transferRecord
     * @param array<string, mixed> $propertyFilePaths
     * @param string $filesBaseDir
     * @return void
     */
    public function getDataFromTransferRecord(&$data, $transferRecord, $propertyFilePaths, $filesBaseDir)
    {
        $transferRecord = (array) $transferRecord;
        $tags = array_keys(KenedoLanguageHelper::getActiveLanguages());
        $mapping = KenedoLanguageHelper::getTransferLanguageMapping(KenedoLanguageHelper::getTagsInTransferRecord($transferRecord, $this->propertyName), $tags);

        foreach ($tags as $tag) {
            $key = $this->getTextKey($tag);

            if (array_key_exists($key, $transferRecord)) {
                $data->$key = $transferRecord[$key];
                continue;
            }

            $data->$key = null;

            foreach ($mapping['mapped'] as $packageTag => $targetTags) {
                $text = in_array($tag, $targetTags, true) ? ($transferRecord[$this->getTextKey($packageTag)] ?? '') : '';

                if ($text !== '') {
                    $data->$key = $text;
                    break;
                }
            }
        }
    }

    /**
     * @param stdClass $data
     * @return void
     */
    public function getDataFromRequest(&$data)
    {
        $optionTags = $this->getOptionTags();

        foreach (array_keys(KenedoLanguageHelper::getActiveLanguages()) as $tag) {
            $key = $this->getTextKey($tag);

            $data->$key = match (true) {
                KRequest::getVar($key, null) === null => null,
                isset($optionTags['ALLOW_RAW']) => KRequest::getVar($key, '', 'METHOD'),
                isset($optionTags['ALLOW_HTML']) => $this->keepPlainText(KRequest::getVar($key, ''), KRequest::getHtml($key, '')),
                default => KRequest::getString($key, ''),
            };
        }

        // If for any reason we get e.g. a 'title' without a language tag, then remove it.
        unset($data->{$this->propertyName});
    }

    /**
     * The HTML filter writes a plain text's "&" as "&amp;", so a text without markup would change with every
     * first save. Where that is all the filter did, the text stays as it was sent.
     *
     * @param mixed $sent The text as it was sent
     * @param mixed $filtered The same after the HTML filter
     * @return mixed
     */
    protected function keepPlainText($sent, $filtered)
    {
        if (!is_string($sent) || !is_string($filtered) || str_contains($sent, '<')) {
            return $filtered;
        }

        return (html_entity_decode($filtered, ENT_QUOTES | ENT_HTML5, 'UTF-8') === $sent) ? $sent : $filtered;
    }

    /**
     * Draws a part of the field: `translatable_<part>.php` in the customization folder's properties/tmpl, else CBX's own.
     * Each part can be overridden alone.
     *
     * @param string $part  fold, translate or billed
     * @param array<string, mixed> $values What the part shows, as $values
     * @return string HTML
     */
    public function renderPart($part, array $values = [])
    {
        $file = Cbx::get(FieldTemplates::class)->find('translatable_' . preg_replace('/[^a-z]/', '', $part));

        ob_start();
        require $file;

        return (string) ob_get_clean();
    }

    /**
     * @return bool Whether the form offers to fill in the translations with AI: the store has the AI add-on and a model
     *              that can be asked, there is something to translate into, and this field's texts are to be translated
     */
    public function isTranslationOffered()
    {
        return count(KenedoLanguageHelper::getActiveLanguages()) > 1 && Cbx::get(FormTranslator::class)->isOfferedFor($this, $this->model);
    }

    /**
     * @param object $data
     * @return string[]
     */
    public function getDataKeysForBaseTable($data)
    {
        return [];
    }

    /**
     * A required field needs its text in the store's default language (getRequiredLanguages()). A language without a
     * translation shows that one.
     *
     * @param object $data
     * @return bool
     * @throws KenedoValidationException
     */
    public function check($data)
    {
        if ($this->isRequired() && $this->applies($data)) {
            $emptyIn = $this->getLanguagesLeftEmpty($data, $this->getRequiredLanguages());

            if ($emptyIn !== []) {
                throw KenedoValidationException::forProperty($this, $this->getEmptyMessage($emptyIn, count(KenedoLanguageHelper::getActiveLanguages())));
            }
        }

        return true;
    }

    /**
     * The languages a required field must have a text in: the store's default language alone. A property type of a store
     * that wants more of them returns more, the form marks the same ones.
     *
     * @return object[] By language tag
     */
    public function getRequiredLanguages()
    {
        $mainTag = KenedoLanguageHelper::getMainLanguageTag();

        return array_filter(KenedoLanguageHelper::getActiveLanguages(), static fn (string $tag): bool => $tag === $mainTag, ARRAY_FILTER_USE_KEY);
    }

    /**
     * The active languages the field was left empty in. '0' is a text.
     *
     * @param object   $data
     * @param object[] $languages KenedoLanguageHelper::getActiveLanguages()
     * @return object[]
     */
    protected function getLanguagesLeftEmpty($data, $languages)
    {
        return array_values(array_filter($languages, function (object $language) use ($data): bool {
            $text = $data->{$this->getTextKey($this->readText($language, 'tag'))} ?? null;

            return empty($text) && $text !== '0';
        }));
    }

    /**
     * "Field Text to show cannot be empty (Deutsch)." - names the required language that has no text, as the field names
     * it: a text area by its language switchers (each language in itself, "Deutsch"), a line by its inputs' labels (in
     * the reader's language, "Title - German"). A store with one language gets the plain message.
     *
     * @param object[] $emptyIn        The languages the field is empty in
     * @param int      $languageCount  How many languages are active
     * @return string
     */
    protected function getEmptyMessage($emptyIn, $languageCount)
    {
        $label = Settings::of($this)->getText('label');

        if ($languageCount < 2) {
            return KText::sprintf('Field %s cannot be empty.', $label);
        }

        $inItself = $this->hasLanguageSwitchers();
        $names = array_map(fn (object $language): string => KenedoLanguageHelper::getLabel($language, $inItself ? $this->readText($language, 'tag') : null), $emptyIn);

        return KText::sprintf('Field %s cannot be empty (%s).', $label, implode(', ', $names));
    }

    /**
     * A text sent empty is deleted. A language the data says nothing about (NULL, or no key at all) keeps the text it
     * has: only the default language is required, so whoever saves need not know the others.
     *
     * @param object $data
     * @return bool
     */
    public function store(&$data)
    {
        $type = $this->getTextType();
        $recordId = $this->readRecordId($data);

        // The URL segment of a product, page or product list: the word it had goes on leading to it
        $isUrlSegment = $this->isUrlSegment();
        $formerSegments = $isUrlSegment ? ConfigboxUrlSegmentHelper::getStoredSegments($type, $recordId) : [];

        foreach (array_keys(KenedoLanguageHelper::getActiveLanguages()) as $tag) {
            $text = $data->{$this->getTextKey($tag)} ?? null;

            if ($text === null) {
                continue;
            }

            $text = is_scalar($text) ? (string) $text : '';
            Cbx::get(StoredTexts::class)->write($type, $recordId, $tag, $text);

            if ($isUrlSegment) {
                ConfigboxUrlSegmentHelper::keepFormerSegment($type, $recordId, $tag, $formerSegments[$tag] ?? '', $text);
            }
        }

        return true;
    }

    /**
     * @param object $data Model data object
     * @param int $newId
     * @param int $oldId
     * @return bool
     * @throws DatabaseException
     */
    public function copy($data, $newId, $oldId)
    {
        $count = 0;

        foreach (array_keys(KenedoLanguageHelper::getActiveLanguages()) as $tag) {
            $text = $data->{$this->getTextKey($tag)} ?? null;

            if (!is_scalar($text) || !$text) {
                continue;
            }

            // Two pages cannot have the same address
            $text = $this->isUrlSegment() ? $text . '-copy-' . $newId : (string) $text;

            Cbx::get(StoredTexts::class)->write($this->getTextType(), (int) $newId, $tag, $text);
            $count++;
        }

        KLog::log($this->model::class . '\\' . $this->propertyName . '. Type "' . $this->getType() . '": Copied ' . $count . ' translatable texts (Rest was empty). Elapsed time: ' . KLog::time('ModelCopyMethod') . 'ms', 'custom_copying');

        return true;
    }

    /**
     * The record's translations are rows, so they are inside the transaction and there is nothing
     * to defer. @see KenedoProperty::delete
     *
     * @param int $id
     * @param string $tableName
     * @return bool
     */
    public function delete($id, $tableName)
    {
        Cbx::get(StoredTexts::class)->delete($this->getTextType(), (int) $id);

        return true;
    }

    /**
     * @param string $selectAliasPrefix
     * @param string $selectAliasOverride
     * @return string[]
     */
    public function getSelectsForGetRecord($selectAliasPrefix = '', $selectAliasOverride = '')
    {
        return [$this->getTableAlias() . '.' . $this->getTableColumnName() . ' AS `' . $selectAliasPrefix . ($selectAliasOverride ?: $this->getSelectAlias()) . '`'];
    }

    /**
     * The text in the language of the read; the others come with appendDataForGetRecord().
     *
     * @return string[]
     */
    public function getJoinsForGetRecord()
    {
        $alias = $this->getTableAlias();

        return [$alias => 'LEFT JOIN `#__cbx_strings` AS `' . $alias . '` ON
		`' . $alias . "`.type = '" . $this->getTextType() . "' AND
		`" . $alias . '`.key = `' . $this->model->getModelName() . '`.`' . $this->model->getTableKey() . '` AND
		`' . $alias . "`.language_tag = '" . KenedoPlatform::getDb()->getEscaped($this->model->languageTag) . "'"];
    }

    /**
     * Reads the texts of a set of records in every active language, with one statement, before the records are put
     * together (TextsOfRead says why).
     *
     * @param KenedoModel $model
     * @param array<array-key, int|string> $ids
     * @return void
     */
    public static function preload($model, $ids)
    {
        $types = [];

        foreach ($model->getProperties() as $property) {
            if ($property instanceof self) {
                $types[] = $property->getTextType();
            }
        }

        $types = array_values(array_unique(array_filter($types)));
        $ids = array_values(array_filter(array_map(intval(...), $ids)));

        if ($types !== [] && $ids !== []) {
            Cbx::get(TextsOfRead::class)->load($types, $ids, array_values(KenedoLanguageHelper::getActiveLanguageTags()));
        }
    }

    /**
     * Drops the texts read by preload(). Called when a record is written: who saves a title and reads the record again
     * must see the title that was saved.
     *
     * @return void
     */
    public static function forget()
    {
        Cbx::get(TextsOfRead::class)->forget();
    }

    /**
     * Adds the texts of all active languages. They are no joins, since a statement can only have so many of them.
     *
     * @param object $data
     * @return void
     */
    public function appendDataForGetRecord(&$data)
    {
        $texts = Cbx::get(TextsOfRead::class);
        $type = $this->getTextType();
        $recordId = $this->readRecordId($data);

        foreach (KenedoLanguageHelper::getActiveLanguageTags() as $tag) {
            // Read by preload() for getRecord() and getRecords(); whoever puts a record together in another way gets
            // the text one by one
            $data->{$this->getTextKey($tag)} = $texts->find($type, $recordId, $tag) ?? Cbx::get(RecordTexts::class)->get($type, $recordId, $tag);
        }

        // The query joined the text of the language the record was asked for
        $this->fillFromMainLanguage($data, $this->model->languageTag ?: KText::getLanguageTag());

        parent::appendDataForGetRecord($data);
    }

    /**
     * A text without a translation is shown in the store's main language.
     *
     * Only the plain key ('title'), which is there for showing. The keys per language ('title_de_DE') stay
     * as they are stored: forms, copies and exports write them back.
     *
     * @param object $data
     * @param string $languageTag The language the plain key is in
     *
     * @return void
     */
    protected function fillFromMainLanguage(&$data, $languageTag)
    {
        if ($this->readText($data, (string) $this->propertyName, true) !== '') {
            return;
        }

        $fallbackTag = KenedoLanguageHelper::getFallbackLanguageTag($this->getTextType(), $languageTag);
        $text = ($fallbackTag === null) ? '' : $this->readText($data, $this->getTextKey($fallbackTag));

        if ($text !== '') {
            $data->{$this->propertyName} = $text;
        }
    }

    /**
     * Puts the text into the plain key ('title') in the reader's language.
     *
     * @param object $data
     * @return void
     */
    public function appendDataForPostCaching(&$data)
    {
        // The current language, not the model's languageTag: that one is of the model's latest read, and a
        // record out of the cache was not read now - in a process that switched languages it was the old one.
        $languageTag = (string) KText::getLanguageTag();

        // A record has a key per active language. The preview of a translation shows one that is not active yet
        $data->{$this->propertyName} = $data->{$this->getTextKey($languageTag)}
            ?? Cbx::get(RecordTexts::class)->get($this->getTextType(), $this->readRecordId($data), $languageTag);

        $this->fillFromMainLanguage($data, $languageTag);
    }

    /**
     * @return string|string[]
     */
    public function getFilterName()
    {
        if (!$this->getPropertyDefinition('addDropdownFilter', false) && !$this->getPropertyDefinition('addSearchBox', false)) {
            return '';
        }

        return $this->getTableAlias() . '.' . $this->getTableColumnName();
    }

    /**
     * @return string
     */
    public function getSelectAlias()
    {
        return (string) $this->propertyName;
    }

    /**
     * @return string
     */
    public function getTableColumnName()
    {
        return 'text';
    }

    /**
     * @return string
     */
    public function getTableAlias()
    {
        return 'translation_' . $this->model->getModelName() . '_' . $this->propertyName;
    }

    /**
     * Appears on records but is not a column of the model's own table.
     *
     * @return string
     */
    public function getStorageKind()
    {
        return 'derived';
    }

    /**
     * The plain key comes from a LEFT JOIN on the strings table: a record with no text in the
     * requested language reads NULL there, and fillFromMainLanguage() only fills it when the main
     * language has a text. A field required everywhere always has that text, so only one that is
     * optional - or required only where its 'appliesWhen' holds, or only on some platforms - can be
     * NULL. (The per-language keys are '' when empty, never NULL.)
     *
     * @return bool
     */
    public function getReadNullable()
    {
        $definition = (array) $this->getPropertyDefinition();

        if (array_key_exists('readNullable', $definition)) {
            return parent::getReadNullable();
        }

        return empty($definition['required']) || !empty($definition['appliesWhen']) || !empty($definition['platforms']);
    }

    /**
     * The kind of text in the table of texts: 1 a product's title, 4 a question's ...
     *
     * @return int
     */
    protected function getTextType()
    {
        return (int) Settings::of($this)->getText('langType');
    }

    /**
     * @return bool Whether the text is a part of a page's address
     */
    protected function isUrlSegment()
    {
        return in_array($this->getTextType(), KenedoLanguageHelper::TYPES_WITHOUT_FALLBACK, true);
    }

    /**
     * @param string $languageTag
     * @return string What a record calls the text in that language: 'title_de_DE'
     */
    protected function getTextKey($languageTag)
    {
        return KenedoLanguageHelper::getTranslationKey($this->propertyName, $languageTag);
    }

    /**
     * @return bool Whether the form shows one language at a time, with a button for each
     */
    protected function hasLanguageSwitchers()
    {
        $optionTags = $this->getOptionTags();

        return isset($optionTags['USE_TEXTAREA']) || isset($optionTags['USE_HTMLEDITOR']);
    }

    /**
     * @return array<array-key, mixed>
     */
    protected function getOptionTags()
    {
        $optionTags = $this->getPropertyDefinition('optionTags');

        return is_array($optionTags) ? $optionTags : [];
    }

    /**
     * @param object $data
     * @param string $key
     * @param bool $trimmed
     * @return string
     */
    protected function readText($data, $key, $trimmed = false)
    {
        $text = $data->$key ?? '';
        $text = is_scalar($text) ? (string) $text : '';

        return $trimmed ? trim($text) : $text;
    }

    /**
     * @param object $data
     * @return int
     */
    protected function readRecordId($data)
    {
        $id = $data->{$this->model->getTableKey()} ?? 0;

        return is_scalar($id) ? (int) $id : 0;
    }
}
