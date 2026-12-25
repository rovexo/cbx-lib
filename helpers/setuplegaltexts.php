<?php
defined('CB_VALID_ENTRY') or die();

/**
 * The legal texts as the setup assistant's legal step lists and edits them: one row per text with its state, and the
 * editor dialog over the step (language tabs, a template to start from, things to insert). A text is saved into
 * Store information's translatable field and versioned like a save there (ConfigboxLegalTextVersions).
 *
 * Open to a store:
 *   - the event onConfigboxSetupLegalTexts(&$rows) changes the rows (add a text of its own - its field must then be a
 *     translatable property of the store, langType in ConfigboxLegalTextVersions::TEXTS through onConfigboxLegalTexts);
 *   - a text's template is the part legaltemplate_<key> of the view adminsetupassistant (the customization folder
 *     overrides it or adds one for another text); the parts get $this->legalTemplate (store name, address, …);
 *   - onConfigboxSetupBeforeLegalText($key, &$texts) and onConfigboxSetupAfterLegalText($key, $texts) around a save.
 *
 * Optional texts (OPTIONAL - the imprint: most websites keep theirs in their own content) are listed as "Optional"
 * while empty, never as missing: the setup checks do not ask for them and "Write them" passes them over. A row may
 * carry pageUrl, the address of the text's page in the shop, for the site's own menu or footer.
 *
 * Gaps: the templates mark each place the store has to fill in (<mark>[fill in]</mark>, the marker in the admin's
 * language). A text that still has one is not done: its row says "Has gaps - fill in N places" (state gaps), the
 * setup check legal-texts does not count it as written, and the editor warns when it is saved like that.
 * getGapCount() counts them - the legal step's messages and a store's own checks read it.
 */
class ConfigboxSetupLegalTexts {

	/** The texts with a template part in core (legaltemplate_<key>) */
	const TEMPLATES = array('terms', 'withdrawal', 'withdrawalform', 'deliveryinfo', 'accessibility', 'privacy', 'imprint');

	/** The texts a store may leave out: empty, they show as "Optional", not as missing */
	const OPTIONAL = array('imprint');

	/** The version a text joined the setup assistant in - a text newer than what the store has seen shows "New" */
	const SINCE = array('accessibility' => '3.8.520');

	/**
	 * @return array[] key => key, label, state (written, gaps, missing, optional, statutory, site), gaps (places to fill
	 *                 in), detail, action (edit, change, writeown, write), isNew, templateReady, pageUrl (the text's page
	 *                 in the shop, '' for none)
	 */
	public static function getRows() {

		$rows = array();
		$labels = ConfigboxLegalTextVersions::getTextLabels();
		$languages = KenedoLanguageHelper::getActiveLanguages();
		$storeId = ConfigboxStoreHelper::getStoreId();
		$seen = (string) ConfigboxSetupAssistant::getState()['seenVersion'];

		$pageUrls = array();
		try {
			$pageUrls = ConfigboxLegalAcceptance::getOwnPageUrls(true);
		}
		catch (Exception $e) {
			KLog::logException($e);
		}

		foreach (array('terms', 'privacy', 'withdrawal', 'withdrawalform', 'deliveryinfo', 'accessibility', 'imprint') as $key) {

			if (!isset(ConfigboxLegalTextVersions::TEXTS[$key], $labels[$key])) {
				continue;
			}

			if (($key === 'withdrawal' || $key === 'withdrawalform') && !ConfigboxComplianceRules::isFeatureOn('withdrawal') && !self::isWritten($key)) {
				continue;
			}

			$written = self::getWrittenLanguages($key);
			$state = $written ? 'written' : 'missing';
			$detail = '';
			$gaps = $written ? self::getGapCount($key) : 0;

			if ($written) {
				$tags = array();
				foreach ($languages as $language) {
					if (in_array($language->tag, $written, true)) {
						$tags[] = strtoupper(substr($language->tag, 0, 2));
					}
				}
				$latest = self::getLatestOfAny($storeId, $key);
				$detail = ($latest ? sprintf(KText::_('SETUP_LEGAL_UPDATED', 'updated %s'), KenedoTimeHelper::getFormatted($latest->created_at, 'date')).' · ' : '').implode(', ', $tags);
			}

			// Saved from the template as it came: the places to fill in are still in it, customers would read them
			if ($gaps > 0) {
				$state = 'gaps';
				$detail = self::describeGaps($gaps).' · '.$detail;
			}

			if (!$written && $key === 'withdrawalform') {
				$state = 'statutory';
				$detail = KText::_('SETUP_LEGAL_STATUTORY_DETAIL_PLAIN', 'the official EU form until you write your own');
			}
			if (!$written && $key === 'privacy' && class_exists('ConfigboxPrivacyLinks') && !ConfigboxPrivacyLinks::getFallback()) {
				$state = 'site';
				$detail = KText::_('SETUP_LEGAL_SITE_DETAIL', 'the site’s own page');
			}
			if ($state === 'missing' && in_array($key, self::OPTIONAL, true)) {
				$state = 'optional';
				$detail = KText::_('SETUP_LEGAL_OPTIONAL_DETAIL', 'only if your website has none');
			}
			if ($state === 'missing' && in_array($key, self::TEMPLATES, true) && $key !== 'deliveryinfo') {
				$detail = KText::_('SETUP_LEGAL_TEMPLATE_READY', 'a template is ready');
			}

			$action = 'edit';
			if ($state === 'missing' || $state === 'optional') {
				$action = 'write';
			}
			elseif ($state === 'statutory') {
				$action = 'writeown';
			}
			elseif ($state === 'site') {
				$action = 'change';
			}

			$rows[$key] = array(
				'key' => $key,
				'label' => $labels[$key],
				'state' => $state,
				'gaps' => $gaps,
				'detail' => $detail,
				'action' => $action,
				'isNew' => (!$written && isset(self::SINCE[$key]) && $seen !== '' && version_compare(self::SINCE[$key], $seen, '>')),
				'templateReady' => in_array($key, self::TEMPLATES, true),
				// The imprint's page, for the site's own footer: the checkout and the e-mails link it, the site's menu does not
				'pageUrl' => ($key === 'imprint' && $written && isset($pageUrls[$key])) ? (string) $pageUrls[$key] : '',
			);
		}

		KenedoObserver::triggerEvent('onConfigboxSetupLegalTexts', array(&$rows));

		return $rows;
	}

	/**
	 * How many places of a legal text are still to fill in - the template's markers (<mark>[fill in]</mark>) left in it.
	 * The legal step's messages, the setup check legal-texts and the rows read it.
	 *
	 * @param string      $key         terms, privacy, withdrawal, withdrawalform, deliveryinfo, accessibility, imprint
	 * @param string|null $languageTag One language; null: all active languages added up
	 * @return int 0 when the text has none (or is not written)
	 */
	public static function getGapCount($key, $languageTag = null) {
		$count = 0;
		foreach (self::getTexts($key) as $tag => $html) {
			if ($languageTag !== null && $tag !== $languageTag) {
				continue;
			}
			$count += self::countGaps($html);
		}
		return $count;
	}

	/**
	 * The markers in one text: each <mark> around a bracketed word ([fill in], [ausfüllen], …), and the marker written
	 * without its <mark> (an editor that dropped the highlight) in the admin's language or in English.
	 *
	 * @param string $html
	 * @return int
	 */
	public static function countGaps($html) {

		$html = (string) $html;
		if (trim(strip_tags($html)) === '') {
			return 0;
		}

		$count = 0;
		$rest = preg_replace_callback('#<mark\b[^>]*>\s*\[[^\]<]{1,80}\]\s*</mark>#iu', function() use (&$count) {
			$count++;
			return ' ';
		}, $html);

		$text = html_entity_decode(strip_tags((string) $rest), ENT_QUOTES, 'UTF-8');
		$markers = array_unique(array(KText::_('SETUP_LEGAL_FILL_IN', '[fill in]'), '[fill in]'));
		foreach ($markers as $marker) {
			if (trim($marker) !== '') {
				$count += mb_substr_count(mb_strtolower($text, 'UTF-8'), mb_strtolower($marker, 'UTF-8'), 'UTF-8');
			}
		}

		return $count;
	}

	/**
	 * @param int $gaps
	 * @return string "fill in 3 places"
	 */
	public static function describeGaps($gaps) {
		return ((int) $gaps === 1)
			? KText::_('SETUP_LEGAL_GAPS_DETAIL_ONE', 'fill in 1 place')
			: sprintf(KText::_('SETUP_LEGAL_GAPS_DETAIL', 'fill in %d places'), (int) $gaps);
	}

	/**
	 * @param string $key
	 * @return bool Whether the text is written in any language
	 */
	public static function isWritten($key) {
		return (bool) self::getWrittenLanguages($key);
	}

	/**
	 * @param string $key
	 * @return string[] The language tags the text is written in
	 */
	public static function getWrittenLanguages($key) {
		$texts = self::getTexts($key);
		$tags = array();
		foreach ($texts as $tag => $html) {
			if (trim(strip_tags($html)) !== '') {
				$tags[] = $tag;
			}
		}
		return $tags;
	}

	/**
	 * @param string $key
	 * @return string[] language tag => the text's HTML, for every active language ('' where it is not written)
	 */
	public static function getTexts($key) {

		$texts = array();
		foreach (KenedoLanguageHelper::getActiveLanguages() as $language) {
			$texts[$language->tag] = '';
		}

		if (!isset(ConfigboxLegalTextVersions::TEXTS[$key])) {
			return $texts;
		}

		$db = KenedoPlatform::getDb();
		$db->setPreparedQuery("SELECT `language_tag`, `text` FROM `#__configbox_strings` WHERE `type` = :type AND `key` = :store",
			array('type' => (int) ConfigboxLegalTextVersions::TEXTS[$key]['langType'], 'store' => (int) ConfigboxStoreHelper::getStoreId()));

		foreach ((array) $db->loadObjectList() as $row) {
			if (array_key_exists((string) $row->language_tag, $texts)) {
				$texts[(string) $row->language_tag] = (string) $row->text;
			}
		}

		return $texts;
	}

	/**
	 * What the editor dialog needs for one text.
	 *
	 * @param string $key
	 * @param ConfigboxViewAdminsetupassistant $view The view to render the template part with
	 * @return array|null key, title, optional (an optional text: its empty languages are not "Missing"), languages
	 *                    [tag, label, html, written, version], template [text, button, html] or null, inserts [label,
	 *                    html], note
	 */
	public static function getEditor($key, $view) {

		$rows = self::getRows();
		if (!isset($rows[$key])) {
			return null;
		}

		$storeId = ConfigboxStoreHelper::getStoreId();
		$texts = self::getTexts($key);
		$languages = array();

		foreach (KenedoLanguageHelper::getActiveLanguages() as $language) {
			$latest = ConfigboxLegalTextVersions::getLatest($storeId, $key, $language->tag);
			$html = isset($texts[$language->tag]) ? $texts[$language->tag] : '';
			$languages[] = array(
				'tag' => $language->tag,
				'label' => self::getLanguageName($language),
				'html' => $html,
				'written' => (trim(strip_tags($html)) !== ''),
				'version' => $latest ? ((int) $latest->version_number + 1) : 1,
			);
		}

		$template = null;
		$templateHtml = self::getTemplateHtml($key, $view);
		if ($templateHtml !== '') {
			$template = array(
				'text' => self::getTemplateText($key),
				'button' => ($key === 'deliveryinfo') ? KText::_('SETUP_LEGAL_USE_OUTLINE', 'Use the outline') : (($key === 'withdrawalform') ? KText::_('SETUP_LEGAL_USE_OFFICIAL', 'Start from the official form') : KText::_('SETUP_LEGAL_USE_TEMPLATE', 'Use the template')),
				'html' => $templateHtml,
			);
		}

		$note = '';
		if ($key === 'privacy' && $rows[$key]['state'] === 'site') {
			$note = KText::_('SETUP_LEGAL_PRIVACY_SITE_NOTE_PLAIN', 'Your store links to the site’s own privacy page now. A text written here is used once you choose “The privacy text you write in CBX” under Data protection.');
		}
		if ($key === 'withdrawalform' && $rows[$key]['state'] === 'statutory') {
			$note = KText::_('SETUP_LEGAL_STATUTORY_NOTE_PLAIN', 'Until you write your own, customers get the official EU model form.');
		}
		if ($key === 'imprint') {
			$note = KText::_('SETUP_LEGAL_IMPRINT_NOTE', 'Optional. Most websites have their imprint in their own pages – then leave this empty. Written here, it gets a page of its own, and the checkout and the e-mails link to it.');
		}

		return array(
			'key' => $key,
			'title' => $rows[$key]['label'],
			'optional' => in_array($key, self::OPTIONAL, true),
			'languages' => $languages,
			'template' => $template,
			'inserts' => self::getInserts($key),
			'note' => $note,
		);
	}

	/**
	 * @param object $language
	 * @return string The language's name in its own words ("English", "Deutsch") - as the board's tabs say it
	 */
	protected static function getLanguageName($language) {
		return (string) KenedoLanguageHelper::getLabel($language, $language->tag);
	}

	/**
	 * @param string $key
	 * @return string What the "Start from" card says
	 */
	protected static function getTemplateText($key) {
		switch ($key) {
			case 'deliveryinfo':
				return KText::_('SETUP_LEGAL_TEMPLATE_DELIVERY', 'Our outline for delivery information: the headings to fill in.');
			case 'withdrawalform':
				return KText::_('SETUP_LEGAL_TEMPLATE_WITHDRAWALFORM', 'The official EU model form, addressed to your store – change it where you need to.');
			case 'accessibility':
				return KText::_('SETUP_LEGAL_TEMPLATE_ACCESSIBILITY', 'Our template: what CBX already does for accessibility, and the places to fill in for your store.');
			case 'imprint':
				return KText::_('SETUP_LEGAL_TEMPLATE_IMPRINT', 'Our template: your business details from Store information, and the places to fill in. Have it checked by your adviser.');
		}
		return KText::_('SETUP_LEGAL_TEMPLATE_GENERIC', 'Our template: the usual sections, with your store’s details filled in. Have it checked by your adviser.');
	}

	/**
	 * The template of a text: the part legaltemplate_<key> (customization folder first); for the withdrawal form the
	 * statutory form when there is no part.
	 *
	 * @param string $key
	 * @param ConfigboxViewAdminsetupassistant $view
	 * @return string HTML, '' for none
	 */
	public static function getTemplateHtml($key, $view) {

		if (!preg_match('/^[a-z0-9_]+$/', $key)) {
			return '';
		}

		$store = ConfigboxStoreHelper::getStoreRecord();
		$view->legalTemplate = array(
			'storeName' => ConfigboxStoreHelper::getLegalName($store),
			'address' => self::getAddressLine($store),
			'email' => trim((string) ($store->shopemailsales ?? '')),
			'phone' => trim((string) ($store->shopphonesales ?? '')),
			'website' => trim((string) ($store->shopwebsite ?? '')),
			'deliveryCountries' => self::getDeliveryCountriesText(),
			// The seller details of Store information (the imprint's template)
			'managingDirector' => trim((string) ($store->shopowner ?? '')),
			'companyRegister' => trim((string) ($store->shopcomreg ?? '')),
			'vatId' => trim((string) ($store->shopuid ?? '')),
			'taxNumber' => trim((string) ($store->shoptaxregno ?? '')),
		);
		// The figures of the withdrawal policy: the store's period and its start, the refund deadline of the law
		$terms = ConfigboxComplianceRules::getWithdrawalTerms();
		$view->legalTemplate['withdrawalDays'] = ConfigboxWithdrawal::getPeriodDays();
		$view->legalTemplate['withdrawalStart'] = ConfigboxWithdrawal::getPeriodStart();
		$view->legalTemplate['refundDays'] = $terms['refundDays'];
		$view->legalTemplate['returnDays'] = $terms['returnDays'];

		if ($key === 'withdrawalform') {
			return ConfigboxLegalTextVersions::getStatutoryFormHtml();
		}

		// A part of core, or one the customization folder adds for a text of its own
		try {
			return trim($view->getViewOutput('legaltemplate_'.$key));
		}
		catch (Exception $e) {
			return '';
		}
	}

	/**
	 * @param string $key
	 * @return array[] label, html - "Insert" buttons
	 */
	public static function getInserts($key) {

		$store = ConfigboxStoreHelper::getStoreRecord();
		$inserts = array();

		$name = ConfigboxStoreHelper::getLegalName($store);
		if ($name !== '') {
			$inserts[] = array('label' => KText::_('SETUP_LEGAL_INSERT_NAME', 'Store name'), 'html' => hsc($name));
		}

		$address = self::getAddressLine($store);
		if ($address !== '') {
			$inserts[] = array('label' => KText::_('SETUP_LEGAL_INSERT_ADDRESS', 'Company address'), 'html' => hsc($address));
		}

		$email = trim((string) ($store->shopemailsales ?? ''));
		if ($email !== '' && $key !== 'deliveryinfo') {
			$inserts[] = array('label' => KText::_('SETUP_LEGAL_INSERT_EMAIL', 'E-mail address'), 'html' => hsc($email));
		}

		$countries = self::getDeliveryCountriesText();
		if ($countries !== '' && ($key === 'deliveryinfo' || $key === 'terms')) {
			$inserts[] = array('label' => KText::_('SETUP_LEGAL_INSERT_COUNTRIES', 'Delivery countries'), 'html' => hsc($countries));
		}

		// The imprint names the seller: the details of Store information's "Tax and register" and the phone
		if ($key === 'imprint') {
			$seller = array(
				array(KText::_('ORDER_MAIL_SELLER_PHONE', 'Phone'), (string) ($store->shopphonesales ?? '')),
				array(KText::_('SELLER_MANAGING_DIRECTOR', 'Managing director'), (string) ($store->shopowner ?? '')),
				array(KText::_('SELLER_COMPANY_REGISTER', 'Company register'), (string) ($store->shopcomreg ?? '')),
				array(KText::_('ORDER_MAIL_SELLER_VAT', 'VAT ID'), (string) ($store->shopuid ?? '')),
			);
			foreach ($seller as $detail) {
				if (trim($detail[1]) !== '') {
					$inserts[] = array('label' => $detail[0], 'html' => hsc(trim($detail[1])));
				}
			}
		}

		return $inserts;
	}

	/**
	 * @param object|null $store
	 * @return string "Street 1, 1010 Vienna, Austria"
	 */
	public static function getAddressLine($store) {
		if (!$store) {
			return '';
		}
		$city = trim(trim((string) ($store->shopzipcode ?? '')).' '.trim((string) ($store->shopcity ?? '')));
		$country = ConfigboxComplianceRules::getStoreCountryIso();
		$parts = array_filter(array(trim((string) ($store->shopaddress1 ?? '')), trim((string) ($store->shopaddress2 ?? '')), $city, $country !== '' ? ConfigboxComplianceRules::getCountryName($country) : ''));
		return implode(', ', $parts);
	}

	/**
	 * @return string Where the store delivers, as a phrase ("Austria and the other EU countries"); '' while unanswered
	 */
	public static function getDeliveryCountriesText() {

		$areas = ConfigboxComplianceRules::getDeliveryAreas();
		$iso = ConfigboxComplianceRules::getStoreCountryIso();
		if (!$areas || $iso === '') {
			return '';
		}

		$home = ConfigboxComplianceRules::getCountryName($iso);
		$inEu = ConfigboxComplianceRules::isEuCountry($iso);

		if (in_array(ConfigboxComplianceRules::AREA_WORLD, $areas, true)) {
			return sprintf(KText::_('SETUP_LEGAL_COUNTRIES_WORLD', '%s and countries worldwide'), $home);
		}
		if (in_array(ConfigboxComplianceRules::AREA_REGION, $areas, true)) {
			return $inEu ? sprintf(KText::_('SETUP_LEGAL_COUNTRIES_EU', '%s and the other EU countries'), $home) : sprintf(KText::_('SETUP_LEGAL_COUNTRIES_REGION', '%s and its neighbouring countries'), $home);
		}
		return $home;
	}

	/**
	 * Saves a text in the languages sent (those not sent stay as they are) and keeps a version of each that changed.
	 *
	 * @param string $key
	 * @param string[] $texts language tag => HTML (already filtered)
	 * @return int How many versions were written
	 * @throws Exception
	 */
	public static function store($key, array $texts) {

		if (!isset(ConfigboxLegalTextVersions::TEXTS[$key])) {
			throw new Exception('Unknown legal text '.$key);
		}

		$active = array();
		foreach (KenedoLanguageHelper::getActiveLanguages() as $language) {
			$active[] = $language->tag;
		}
		$texts = array_intersect_key($texts, array_flip($active));

		KenedoObserver::triggerEvent('onConfigboxSetupBeforeLegalText', array($key, &$texts));

		$db = KenedoPlatform::getDb();
		$type = (int) ConfigboxLegalTextVersions::TEXTS[$key]['langType'];
		$storeId = (int) ConfigboxStoreHelper::getStoreId();

		foreach ($texts as $tag => $html) {
			$db->setPreparedQuery("REPLACE INTO `#__configbox_strings` (`type`, `key`, `language_tag`, `text`) VALUES (:type, :store, :tag, :text)",
				array('type' => $type, 'store' => $storeId, 'tag' => (string) $tag, 'text' => (string) $html));
			$db->query();
		}

		ConfigboxStoreHelper::forgetStoreRecords();
		KenedoPropertyTranslatable::forget();
		ConfigboxCacheHelper::purgeCache();

		$written = ConfigboxLegalTextVersions::snapshotStore($storeId);

		KenedoObserver::triggerEvent('onConfigboxSetupAfterLegalText', array($key, $texts));

		return $written;
	}

	/**
	 * @param int $storeId
	 * @param string $key
	 * @return object|null The newest version in any language
	 */
	protected static function getLatestOfAny($storeId, $key) {
		$db = KenedoPlatform::getDb();
		$db->setPreparedQuery("SELECT `created_at` FROM `#__cbx_legal_text_version` WHERE `store_id` = :store AND `text_key` = :textKey ORDER BY `created_at` DESC LIMIT 1",
			array('store' => (int) $storeId, 'textKey' => (string) $key));
		$row = $db->loadObject();
		return $row ?: null;
	}

}
