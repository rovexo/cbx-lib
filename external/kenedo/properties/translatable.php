<?php 
defined('CB_VALID_ENTRY') or die();

class KenedoPropertyTranslatable extends KenedoProperty {

	function __construct($propertyDefinition, $model) {
		parent::__construct($propertyDefinition, $model);

		if (isset($this->propertyDefinition['optionTags']['USE_TEXTAREA']) || isset($this->propertyDefinition['optionTags']['USE_HTMLEDITOR'])) {
			$this->cssClasses[] = 'cb-using-editors';
		}
	}

	function getStyleSheetUrls() {
		return array(KenedoPlatform::p()->getUrlAssets().'/css/properties/translatable.css');
	}

	function getJsInitCallsOnce() {
		return array('configbox/properties/translatable::initOnce');
	}

	function getJsInitCallsEach() {
		return array('configbox/properties/translatable::initEach');
	}

	/**
	 * A title (a product's, a question's, an answer's...) is text an employee typed: the list cell shows it
	 * escaped, so that markup in it shows as typed and never runs for whoever reads the list.
	 */
	function getCellContentInListingTable($record) {
		return $this->getTextCellContent($record);
	}

	/**
	 * Takes the texts per active language. A package from a site whose English is en-US carries title_en_US,
	 * which a shop on en-GB never asked for - the texts were dropped and the products vanished from the
	 * English lists. A tag this site lacks now fills the active tags of the same language, unless the
	 * package carries those exactly. @see KenedoLanguageHelper::getTransferLanguageMapping
	 */
	function getDataFromTransferRecord(&$data, $transferRecord, $propertyFilePaths, $filesBaseDir) {

		$transferRecord = (array) $transferRecord;
		$languages = KenedoLanguageHelper::getActiveLanguages();

		$mapping = KenedoLanguageHelper::getTransferLanguageMapping(
			KenedoLanguageHelper::getTagsInTransferRecord($transferRecord, $this->propertyName),
			array_keys($languages)
		);

		foreach ($languages as $language) {

			$key = KenedoLanguageHelper::getTranslationKey($this->propertyName, $language->tag);

			if (array_key_exists($key, $transferRecord)) {
				$data->$key = $transferRecord[$key];
				continue;
			}

			$data->$key = null;

			foreach ($mapping['mapped'] as $packageTag => $targetTags) {

				if (!in_array($language->tag, $targetTags, true)) {
					continue;
				}

				$value = $transferRecord[KenedoLanguageHelper::getTranslationKey($this->propertyName, $packageTag)] ?? null;

				if ($value !== null && $value !== '') {
					$data->$key = $value;
					break;
				}

			}

		}

	}

	function getDataFromRequest( &$data ) {
		
		$languages = KenedoLanguageHelper::getActiveLanguages();
		
		foreach ($languages as $language) {
				
			$key = KenedoLanguageHelper::getTranslationKey($this->propertyName, $language->tag);
			
			if (KRequest::getVar($key,NULL) === NULL) {
				$data->$key = NULL;
			}
			else {
				if (isset($this->propertyDefinition['optionTags']['ALLOW_RAW'])) {
					$data->$key = KRequest::getVar($key,'','METHOD');
				}
				elseif (isset($this->propertyDefinition['optionTags']['ALLOW_HTML'])) {
					$data->$key = $this->keepPlainText(KRequest::getVar($key, ''), KRequest::getHtml($key, ''));
				}
				else {
					$data->$key = KRequest::getString($key,'');
				}
			}
			
		}

		// If for any reason we get e.g. a 'title' without a language tag, then remove it.
		if (isset($data->{$this->propertyName})) {
			unset( $data->{$this->propertyName} );
		}
		
	}

	/**
	 * The HTML filter writes a plain text's "&" as "&amp;", so a text without markup would change with every
	 * first save. Where that is all the filter did, the text stays as it was sent.
	 *
	 * @param mixed $sent The text as it was sent
	 * @param mixed $filtered The same after the HTML filter
	 * @return mixed
	 */
	protected function keepPlainText($sent, $filtered) {

		if (!is_string($sent) || !is_string($filtered) || strpos($sent, '<') !== false) {
			return $filtered;
		}

		return (html_entity_decode($filtered, ENT_QUOTES | ENT_HTML5, 'UTF-8') === $sent) ? $sent : $filtered;
	}

	function getDataKeysForBaseTable($data) {
		return array();
	}

	function check($data) {

		// If field is required, go through all languages, check if values are set
		if ($this->isRequired() && $this->applies($data)) {

			$languages = KenedoLanguageHelper::getActiveLanguages();
			$emptyIn = $this->getLanguagesLeftEmpty($data, $languages);

			if ($emptyIn) {
				throw KenedoValidationException::forProperty($this, $this->getEmptyMessage($emptyIn, count($languages)));
			}

		}

		return true;

	}

	/**
	 * The active languages the field was left empty in. '0' is a text.
	 *
	 * @param object   $data
	 * @param object[] $languages KenedoLanguageHelper::getActiveLanguages()
	 * @return object[]
	 */
	protected function getLanguagesLeftEmpty($data, $languages) {

		$emptyIn = array();

		foreach ($languages as $language) {
			$dataFieldKey = KenedoLanguageHelper::getTranslationKey($this->propertyName, $language->tag);
			$value = $data->$dataFieldKey ?? null;
			if (empty($value) && $value !== '0') {
				$emptyIn[] = $language;
			}
		}

		return $emptyIn;
	}

	/**
	 * "Field Text to show cannot be empty (Deutsch)." - a field filled in one language and left empty in another
	 * names the ones it lacks, as the field names them: a text area by its language switchers (each language in
	 * itself, "Deutsch"), a line by its inputs' labels (in the reader's language, "Title - German"). A field that is
	 * empty in every language, or a store with one language, keeps the plain message.
	 *
	 * @param object[] $emptyIn        The languages the field is empty in
	 * @param int      $languageCount  How many languages are active
	 * @return string
	 */
	protected function getEmptyMessage($emptyIn, $languageCount) {

		$label = $this->propertyDefinition['label'];

		if ($languageCount < 2 || count($emptyIn) === $languageCount) {
			return KText::sprintf('Field %s cannot be empty.', $label);
		}

		$optionTags = $this->getPropertyDefinition('optionTags');
		$hasSwitchers = (isset($optionTags['USE_TEXTAREA']) || isset($optionTags['USE_HTMLEDITOR']));

		$names = array();
		foreach ($emptyIn as $language) {
			$names[] = $hasSwitchers ? KenedoLanguageHelper::getLabel($language, $language->tag) : KenedoLanguageHelper::getLabel($language);
		}

		return KText::sprintf('Field %s cannot be empty (%s).', $label, implode(', ', $names));
	}

	function store(&$data) {
		
		$db = KenedoPlatform::getDb();
		
		$languages = KenedoLanguageHelper::getActiveLanguages();

		// The URL segment of a product, page or product list: the word it had goes on leading to it
		$isUrlSegment = in_array((int) $this->propertyDefinition['langType'], KenedoLanguageHelper::TYPES_WITHOUT_FALLBACK, true);
		$formerSegments = $isUrlSegment
			? ConfigboxUrlSegmentHelper::getStoredSegments($this->propertyDefinition['langType'], $data->{$this->model->getTableKey()})
			: array();

		foreach ($languages as $language) {
			$type = $this->propertyDefinition['langType'];
			$key = $data->{$this->model->getTableKey()};
			$dataFieldKey = KenedoLanguageHelper::getTranslationKey($this->propertyName, $language->tag);
			$text = $data->$dataFieldKey ?? null;

			if ($text) {
				$query = "REPLACE INTO `#__configbox_strings` SET `type` = ".intval($type).", `key` = ".intval($key).", `language_tag` = '".$db->getEscaped($language->tag)."', `text` = '".$db->getEscaped($text)."'";
				$db->setQuery($query);
				$db->query();
			}
			else {
				$query = "DELETE FROM `#__configbox_strings` WHERE `type` = ".intval($type)." AND `key` = ".intval($key)." AND `language_tag` = '".$db->getEscaped($language->tag)."'";
				$db->setQuery($query);
				$db->query();
			}

			if ($isUrlSegment) {
				ConfigboxUrlSegmentHelper::keepFormerSegment($type, (int) $key, $language->tag, $formerSegments[$language->tag] ?? '', (string) $text);
			}

//			unset($data->$dataFieldKey);
		}
		
		return true;
		
	}

    /**
     * @param object $data Model data object
     * @param int $newId
     * @param int $oldId
     * @return bool
	 * @throws Exception if insert query failed
     */
    public function copy($data, $newId, $oldId) {

		$logPrefix = get_class($this->model).'\\'.$this->propertyName.'. Type "'.$this->getType().'": ';
		KLog::log($logPrefix.'Looking for translatable texts to copy. Elapsed time: '.KLog::time('ModelCopyMethod').'ms', 'custom_copying');

        $db = KenedoPlatform::getDb();

        // get languages
        $languages = KenedoLanguageHelper::getActiveLanguages();

        $count = 0;

		foreach ($languages as $language) {
			$type = $this->propertyDefinition['langType'];
			$key = $newId;
			$dataFieldKey = KenedoLanguageHelper::getTranslationKey($this->propertyName, $language->tag);
			$text = $data->$dataFieldKey ?? null;

			if ($text) {

				$count++;

				// Change alias for product, page and product list aliases (the URL segment value)
				if (in_array((int) $type, KenedoLanguageHelper::TYPES_WITHOUT_FALLBACK, true)) {
					$text = $text . '-copy-' . $key;
				}

				try {
					// update translatable in current language
					$query = "REPLACE INTO `#__configbox_strings` SET `type` = " . intval($type) . ", `key` = " . intval($key) . ", `language_tag` = '" . $db->getEscaped($language->tag) . "', `text` = '" . $db->getEscaped($text) . "'";
					$db->setQuery($query);
					$db->query();
				}
				catch (Exception $e) {
					$logMsg = 'SQL error occurred during copying. Error was "'.$db->getErrorMsg().'".';
					KLog::log($logMsg, 'error');
					KLog::log($logMsg, 'custom_copying');
					throw new Exception($logMsg);
				}
			}

//			unset($data->$dataFieldKey);
		}

		KLog::log($logPrefix.'Copied '.$count.' translatable texts (Rest was empty). Elapsed time: '.KLog::time('ModelCopyMethod').'ms', 'custom_copying');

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
	function delete($id, $tableName) {

		$db = KenedoPlatform::getDb();
		$query = "DELETE FROM `#__configbox_strings` WHERE `type` = ".(int) $this->propertyDefinition['langType']." AND `key` = ".(int)$id;
		$db->setQuery($query);
		$db->query();

		return true;

	}

	public function getSelectsForGetRecord($selectAliasPrefix = '', $selectAliasOverride = '') {

		$selectAlias = ($selectAliasOverride) ? $selectAliasPrefix.$selectAliasOverride : $selectAliasPrefix.$this->getSelectAlias();

		$select = $this->getTableAlias().".".$this->getTableColumnName()." AS `".$selectAlias."`";

		return array($select);
	}

	public function getJoinsForGetRecord() {
		$db = KenedoPlatform::getDb();
		$tableAlias = $this->getTableAlias();

		$joins = array();
		$joins[$tableAlias] = "LEFT JOIN `#__configbox_strings` AS `".$tableAlias."` ON
		`".$tableAlias."`.type = '".$this->getPropertyDefinition('langType')."' AND
		`".$tableAlias."`.key = `".$this->model->getModelName()."`.`".$this->model->getTableKey()."` AND
		`".$tableAlias."`.language_tag = '".$db->getEscaped($this->model->languageTag)."'";

		return $joins;
	}

	/**
	 * Texts fetched by preload(), as [langType][recordId][languageTag] => text.
	 *
	 * A key being PRESENT means "we looked", even when the text is ''. That distinction is the whole
	 * point: without it an untranslated field is indistinguishable from an unfetched one and gets
	 * looked up again, one query at a time, which is the behaviour this class exists to avoid.
	 *
	 * @var array
	 */
	protected static $preloaded = array();

	/**
	 * Fetches every translation a set of records needs, in ONE query.
	 *
	 * WHY THIS EXISTS. A translatable field can be read two ways, and both have a ceiling:
	 *
	 *   - as a JOIN per property (getJoinsForGetRecord). One LEFT JOIN on `#__configbox_strings` each,
	 *     for the current language only. Products already carry 12 translatable properties, so a
	 *     single getRecord() is 12 joins before anything else joins anything; MySQL stops at 61 tables
	 *     and a customization with a few dozen translatables reaches that.
	 *   - one lookup per record per property per language, which is what this method used to do via
	 *     ConfigboxCacheHelper::getTranslation(). 200 records x 12 properties x 2 languages is 4,800
	 *     lookups, and they are only cheap because that helper holds the ENTIRE strings table for the
	 *     language in memory — which is the reason that cache exists at all.
	 *
	 * Batching by id set is neither. One query returns exactly what this read needs:
	 *
	 *     WHERE language_tag IN (active) AND type IN (this model's langTypes) AND key IN (these ids)
	 *
	 * That is n x m x L rows, no joins, and it is served by the existing unique index, which happens
	 * to lead on exactly (type, key, language_tag).
	 *
	 * Only uncovered combinations are queried, so reading the same record twice costs nothing, and
	 * writes drop the coverage (see forget()) rather than the whole thing going stale.
	 *
	 * @param KenedoModel $model
	 * @param int[]       $ids
	 * @return void
	 */
	public static function preload($model, $ids) {

		$langTypes = array();

		foreach ($model->getProperties() as $property) {
			if ($property instanceof KenedoPropertyTranslatable) {
				$langType = (int) $property->getPropertyDefinition('langType', 0);
				if ($langType) {
					$langTypes[$langType] = $langType;
				}
			}
		}

		if (!$langTypes) {
			return;
		}

		$tags = KenedoLanguageHelper::getActiveLanguageTags();
		$wanted = array();

		foreach ($ids as $id) {

			$id = (int) $id;

			if (!$id) {
				continue;
			}

			foreach ($langTypes as $langType) {
				foreach ($tags as $tag) {
					if (!isset(self::$preloaded[$langType][$id][$tag])) {
						$wanted[$id] = $id;
					}
				}
			}

		}

		if (!$wanted) {
			return;
		}

		$db = KenedoPlatform::getDb();

		$quotedTags = array();
		foreach ($tags as $tag) {
			$quotedTags[] = "'".$db->getEscaped($tag)."'";
		}

		// Seed every requested combination as '' first, so a record with no row for a field is marked
		// as looked-up rather than re-queried on the next read.
		foreach ($wanted as $id) {
			foreach ($langTypes as $langType) {
				foreach ($tags as $tag) {
					if (!isset(self::$preloaded[$langType][$id][$tag])) {
						self::$preloaded[$langType][$id][$tag] = '';
					}
				}
			}
		}

		$db->setQuery("
		SELECT `type`, `key`, `language_tag`, `text`
		FROM `#__configbox_strings`
		WHERE `language_tag` IN (".implode(',', $quotedTags).")
		AND `type` IN (".implode(',', $langTypes).")
		AND `key` IN (".implode(',', $wanted).")");

		foreach ((array) $db->loadAssocList() as $row) {
			self::$preloaded[(int) $row['type']][(int) $row['key']][$row['language_tag']] = (string) $row['text'];
		}

	}

	/**
	 * Drops everything preloaded.
	 *
	 * Called when a record is written, for the same reason the assignment lookups are dropped: a
	 * caller that saves a title and then re-reads the record must see the title it just saved.
	 *
	 * @return void
	 */
	public static function forget() {
		self::$preloaded = array();
	}

	/**
	 * Adds translations since queries have a limit on how many joins can be done
	 * @param $data
	 */
	public function appendDataForGetRecord(&$data) {

		$tags = KenedoLanguageHelper::getActiveLanguageTags();
		$langType = (int) $this->propertyDefinition['langType'];
		$recordId = (int) $data->{$this->model->getTableKey()};

		foreach ($tags as $tag) {

			$fieldName = KenedoLanguageHelper::getTranslationKey($this->propertyName, $tag);

			// Preloaded when the read came through getRecord()/getRecords(). The fallback is for
			// callers that build a record some other way — it is the old per-lookup path, kept so this
			// change cannot make anything worse than it was.
			if (isset(self::$preloaded[$langType][$recordId][$tag])) {
				$data->$fieldName = self::$preloaded[$langType][$recordId][$tag];
			}
			else {
				$data->$fieldName = ConfigboxCacheHelper::getTranslation('', $langType, $recordId, $tag);
			}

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
	 */
	protected function fillFromMainLanguage(&$data, $languageTag) {

		if (trim((string) ($data->{$this->propertyName} ?? '')) !== '') {
			return;
		}

		$fallbackTag = KenedoLanguageHelper::getFallbackLanguageTag((int) $this->propertyDefinition['langType'], $languageTag);

		if ($fallbackTag === NULL) {
			return;
		}

		$text = (string) ($data->{KenedoLanguageHelper::getTranslationKey($this->propertyName, $fallbackTag)} ?? '');

		if ($text !== '') {
			$data->{$this->propertyName} = $text;
		}

	}

	/**
	 * Puts translatable default texts into default language
	 *
	 * @param object $data
	 */
	public function appendDataForPostCaching(&$data) {
		// The current language, not the model's languageTag: that one is of the model's latest read, and a
		// record out of the cache was not read now - in a process that switched languages it was the old one.
		$languageTag = KText::getLanguageTag();
		$keyDesiredLanguage = KenedoLanguageHelper::getTranslationKey($this->propertyName, $languageTag);
		if (!isset($data->{$keyDesiredLanguage})) {
			KLog::log('Requested translation from possibly cached item, but translation does not exist in record. Desired key was "'.$keyDesiredLanguage.'", data was '. var_export($data, true), 'error');
			$data->{$this->propertyName} = '';
		}
		else {
			$data->{$this->propertyName} = $data->{$keyDesiredLanguage};
			$this->fillFromMainLanguage($data, $languageTag);
		}

	}

	/**
	 * @return string|string[]
	 */
	public function getFilterName() {

		if (!$this->getPropertyDefinition('addDropdownFilter', false) && !$this->getPropertyDefinition('addSearchBox', false)) {
			return '';
		}

		return $this->getTableAlias().'.'.$this->getTableColumnName();

	}

	/**
	 * @return string
	 */
	public function getSelectAlias() {
		return $this->propertyName;
	}

	/**
	 * @return string
	 */
	public function getTableColumnName() {
		return 'text';
	}

	/**
	 * @return string
	 */
	public function getTableAlias() {
		return 'translation_'.$this->model->getModelName().'_'.$this->propertyName;
	}


	/**
	 * Appears on records but is not a column of the model's own table.
	 * @return string
	 */
	public function getStorageKind() {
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
	public function getReadNullable() {

		$definition = $this->getPropertyDefinition();

		if (array_key_exists('readNullable', $definition)) {
			return parent::getReadNullable();
		}

		return empty($definition['required']) || !empty($definition['appliesWhen']) || !empty($definition['platforms']);
	}

}
