<?php
defined('CB_VALID_ENTRY') or die();

/**
 * ConfigboxLegalTextVersions - every version of the store's legal texts, kept: a dated copy that is never changed or
 * deleted (#__cbx_legal_text_version), per store, text and language.
 *
 * THE TEXTS (TEXTS): terms (`tac`), privacy (`privacypolicy`), withdrawal (`refundpolicy`), withdrawalform
 * (`withdrawalform`), deliveryinfo (`deliveryinfo`), accessibility (`accessibilitystatement`) and the optional imprint
 * (`imprint`) - the Store information fields of ConfigboxLegalAcceptance.
 *
 * WHEN A VERSION IS WRITTEN
 *   - Store information is saved (back office or API, ConfigboxModelShopData::store()): snapshotStore() compares each
 *     text in each language with its latest version and writes a new one where it changed (source `admin`, with the
 *     person who saved it);
 *   - an acceptance is recorded (ConfigboxLegalAcceptance::record()): the texts the customer saw - after
 *     onConfigboxLegalTexts, in the customer's language - are looked up the same way, and a version is written where
 *     the latest one differs (source `checkout`: a text changed without a save, by SQL, an observer, an import);
 *   - the statutory model withdrawal form, where the store wrote none, is kept the same way as the text the customer
 *     got (it holds the store's address and the language pack's wording, both may change);
 *   - migration 3.8.420 made the texts that existed then version 1 (source `migration`).
 *
 * Versions hold no personal data: the privacy tools neither export nor anonymise them.
 * A version is not a KenedoModel record on purpose: it is never edited, so there is no form, and the API reads it
 * through the acceptance.
 *
 * Events (KenedoObserver, docs/customization/com_configbox_legal_checkout.md):
 *   onConfigboxBeforeLegalTextVersion (&$row)   change the row before it is stored (e.g. normalise the HTML)
 *   onConfigboxAfterLegalTextVersion ($row)     after it is stored (e.g. archive it elsewhere too)
 */
class ConfigboxLegalTextVersions {

	const SOURCE_ADMIN = 'admin';
	const SOURCE_CHECKOUT = 'checkout';
	const SOURCE_MIGRATION = 'migration';

	/** text key => the Store information field and its langType */
	const TEXTS = array(
		'terms'          => array('field' => 'tac',            'langType' => 33),
		'privacy'        => array('field' => 'privacypolicy',  'langType' => 160),
		'withdrawal'     => array('field' => 'refundpolicy',   'langType' => 35),
		'withdrawalform' => array('field' => 'withdrawalform', 'langType' => 161),
		'deliveryinfo'   => array('field' => 'deliveryinfo',   'langType' => 162),
		'withdrawalafter' => array('field' => 'withdrawal_after', 'langType' => 163),
		'accessibility'  => array('field' => 'accessibilitystatement', 'langType' => 171),
		'imprint'        => array('field' => 'imprint',        'langType' => 172),
	);

	/**
	 * @return string[] text key => its name, for the back office and the PDFs
	 */
	public static function getTextLabels() {
		return array(
			'terms'          => KText::_('Terms and conditions'),
			'privacy'        => KText::_('LEGAL_PAGE_PRIVACY', 'Privacy notice'),
			'withdrawal'     => KText::_('LABEL_SHOPDATA_WITHDRAWALPOLICY', 'Withdrawal policy'),
			'withdrawalform' => KText::_('LEGAL_PAGE_WITHDRAWAL_FORM', 'Model withdrawal form'),
			'deliveryinfo'   => KText::_('LABEL_SHOPDATA_DELIVERYINFO', 'Delivery information'),
			'withdrawalafter' => KText::_('LABEL_SHOPDATA_WITHDRAWAL_AFTER', 'What happens after a withdrawal'),
			'accessibility'  => KText::_('LABEL_SHOPDATA_ACCESSIBILITY', 'Accessibility statement'),
			'imprint'        => KText::_('LABEL_SHOPDATA_IMPRINT', 'Imprint'),
		);
	}

	/**
	 * After Store information was saved: a new version of every text that changed, in every language.
	 *
	 * @param int    $storeId
	 * @param string $source
	 * @return int How many versions were written
	 */
	public static function snapshotStore($storeId, $source = self::SOURCE_ADMIN) {

		$db = KenedoPlatform::getDb();
		$written = 0;

		foreach (self::TEXTS as $textKey => $text) {
			$db->setPreparedQuery("SELECT `language_tag`, `text` FROM `#__configbox_strings` WHERE `type` = :type AND `key` = :store",
				array('type' => (int) $text['langType'], 'store' => (int) $storeId));
			foreach ((array) $db->loadObjectList() as $row) {
				$latest = self::getLatest($storeId, $textKey, (string) $row->language_tag);
				if (trim(strip_tags((string) $row->text)) === '' && !$latest) {
					continue;
				}
				if (!$latest || $latest->content_hash !== hash('sha256', (string) $row->text)) {
					self::ensure($storeId, $textKey, (string) $row->language_tag, (string) $row->text, $source);
					$written++;
				}
			}
		}

		return $written;
	}

	/**
	 * The version of a text as it stands: the latest one when it has the same content, else a new one.
	 *
	 * @param int    $storeId
	 * @param string $textKey     One of TEXTS (or a key an observer of onConfigboxLegalTexts added)
	 * @param string $languageTag
	 * @param string $html
	 * @param string $source      One of the SOURCE_ constants
	 * @return int The version's id
	 */
	public static function ensure($storeId, $textKey, $languageTag, $html, $source) {

		$hash = hash('sha256', (string) $html);

		for ($attempt = 0; $attempt < 3; $attempt++) {

			$latest = self::getLatest($storeId, $textKey, $languageTag);
			if ($latest && $latest->content_hash === $hash) {
				return (int) $latest->id;
			}

			$platform = KenedoPlatform::p();
			// The person saving (the back-office user - on Magento the admin user); none for a save over the API or from a script
			$userId = ($source === self::SOURCE_ADMIN) ? ConfigboxBackOfficeAccounts::getCurrentUserId() : 0;

			$row = new stdClass();
			$row->store_id = (int) $storeId;
			$row->text_key = (string) $textKey;
			$row->language_tag = (string) $languageTag;
			$row->version_number = $latest ? ((int) $latest->version_number + 1) : 1;
			$row->content = (string) $html;
			$row->content_hash = $hash;
			$row->created_at = KenedoTimeHelper::getFormattedOnly('NOW', 'datetime');
			$row->created_by = $userId ?: null;
			$row->created_by_name = $userId ? ConfigboxBackOfficeAccounts::getFullName($userId) : null;
			$row->source = (string) $source;

			KenedoObserver::triggerEvent('onConfigboxBeforeLegalTextVersion', array(&$row));

			try {
				KenedoPlatform::getDb()->insertObject('#__cbx_legal_text_version', $row, 'id');
			}
			catch (Exception $e) {
				// Another request wrote this version number meanwhile: look again
				continue;
			}

			KenedoObserver::triggerEvent('onConfigboxAfterLegalTextVersion', array($row));

			return (int) $row->id;
		}

		throw new Exception('The version of the legal text "'.$textKey.'" ('.$languageTag.') could not be stored.');
	}

	/**
	 * @param int    $storeId
	 * @param string $textKey
	 * @param string $languageTag
	 * @return object|null The latest version, with its content
	 */
	public static function getLatest($storeId, $textKey, $languageTag) {
		$db = KenedoPlatform::getDb();
		$db->setPreparedQuery("SELECT * FROM `#__cbx_legal_text_version` WHERE `store_id` = :store AND `text_key` = :textKey AND `language_tag` = :lang ORDER BY `version_number` DESC LIMIT 1",
			array('store' => (int) $storeId, 'textKey' => (string) $textKey, 'lang' => (string) $languageTag));
		$row = $db->loadObject();
		return $row ?: null;
	}

	/**
	 * When the text a customer reads now was last changed: the latest version's date in the current language (the
	 * storefront's "Last updated …" and the checkout dialog's "Version of …").
	 *
	 * @param string $textKey One of TEXTS
	 * @return string The date in the reader's format, '' while the text has no version yet
	 */
	public static function getCurrentVersionDate($textKey) {
		$latest = self::getLatest(ConfigboxStoreHelper::getStoreId(), $textKey, KText::getLanguageTag());
		return $latest ? KenedoTimeHelper::getFormatted($latest->created_at, 'date') : '';
	}

	/**
	 * @param int $versionId
	 * @return object|null The version, with its content
	 */
	public static function get($versionId) {
		$db = KenedoPlatform::getDb();
		$db->setPreparedQuery("SELECT * FROM `#__cbx_legal_text_version` WHERE `id` = :id", array('id' => (int) $versionId));
		$row = $db->loadObject();
		return $row ?: null;
	}

	/**
	 * @param int[] $versionIds
	 * @return object[] id => the version, with its content
	 */
	public static function getMany(array $versionIds) {
		$versionIds = array_values(array_filter(array_map('intval', $versionIds)));
		if (!$versionIds) {
			return array();
		}
		$db = KenedoPlatform::getDb();
		$db->setPreparedQuery("SELECT * FROM `#__cbx_legal_text_version` WHERE `id` IN (:ids)", array('ids' => $versionIds));
		$rows = array();
		foreach ((array) $db->loadObjectList() as $row) {
			$rows[(int) $row->id] = $row;
		}
		return $rows;
	}

	/**
	 * Every version of a text, newest first, without the content.
	 *
	 * @param int    $storeId
	 * @param string $textKey
	 * @return object[] id, language_tag, version_number, created_at, created_by, created_by_name, source
	 */
	public static function getHistory($storeId, $textKey) {
		$db = KenedoPlatform::getDb();
		$db->setPreparedQuery("SELECT `id`, `language_tag`, `version_number`, `created_at`, `created_by`, `created_by_name`, `source`
			FROM `#__cbx_legal_text_version` WHERE `store_id` = :store AND `text_key` = :textKey ORDER BY `created_at` DESC, `id` DESC",
			array('store' => (int) $storeId, 'textKey' => (string) $textKey));
		return (array) $db->loadObjectList();
	}

	/**
	 * How many orders and quotes accepted each version (the acceptance rows naming it in `text_versions`).
	 *
	 * @param string $textKey
	 * @param int[]  $versionIds
	 * @return int[] version id => count (0 for none)
	 */
	public static function countAcceptances($textKey, $versionIds) {
		$counts = array();
		$db = KenedoPlatform::getDb();
		foreach (array_unique(array_map('intval', $versionIds)) as $id) {
			// text_versions is a JSON object of key => id, e.g. {"terms":12,"privacy":13}
			$needle = '"'.str_replace(array('\\', '%', '_'), array('\\\\', '\\%', '\\_'), (string) $textKey).'":'.$id;
			$db->setPreparedQuery("SELECT COUNT(*) FROM `#__cbx_legal_acceptance` WHERE `text_versions` LIKE :a OR `text_versions` LIKE :b",
				array('a' => '%'.$needle.',%', 'b' => '%'.$needle.'}%'));
			$counts[$id] = (int) $db->loadResult();
		}
		return $counts;
	}

	/**
	 * @param int $versionId
	 * @return string The back office's page of the version (read-only), '' without an id
	 */
	public static function getBackOfficeUrl($versionId) {
		if (!$versionId) {
			return '';
		}
		return KLink::getRoute('index.php?option=com_configbox&controller=adminlegaltextversion&id='.(int) $versionId, false);
	}

	/**
	 * The statutory model withdrawal form (part 'statutory' of the view withdrawalform) as HTML, addressed to the
	 * store - in the current language. What a customer gets where the store wrote no form of its own.
	 *
	 * @return string
	 */
	public static function getStatutoryFormHtml() {
		/** @var ConfigboxViewWithdrawalform $view */
		$view = KenedoView::getView('ConfigboxViewWithdrawalform');
		$view->prepareStatutoryVars(ConfigboxStoreHelper::getStoreRecord());
		return trim($view->getViewOutput('statutory'));
	}

	/**
	 * Who made a version, in the store owner's words.
	 *
	 * @param object $version
	 * @return string
	 */
	public static function describeAuthor($version) {
		if (!empty($version->created_by_name)) {
			return (string) $version->created_by_name;
		}
		switch ((string) $version->source) {
			case self::SOURCE_MIGRATION:
				return KText::_('LEGAL_VERSION_BY_MIGRATION', 'Taken over when versions were introduced');
			case self::SOURCE_CHECKOUT:
				return KText::_('LEGAL_VERSION_BY_CHECKOUT', 'Kept at an order (the text had changed without a save)');
			case self::SOURCE_ADMIN:
				return KText::_('LEGAL_VERSION_BY_SYSTEM', 'Saved over the API or by a script');
			default:
				return KText::_('LEGAL_VERSION_BY_UNKNOWN', 'Unknown');
		}
	}

}
