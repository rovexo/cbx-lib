<?php
defined('CB_VALID_ENTRY') or die();

/**
 * ConfigboxLegalAcceptance - the store's legal texts at the checkout, and the proof that the customer accepted them.
 *
 * THE TEXTS are the store's own (Store information): the terms (`tac`), the privacy notice (`privacypolicy`), the
 * withdrawal policy (`refundpolicy` - the column kept its name, the label says "Withdrawal policy"), the model
 * withdrawal form (`withdrawalform`), the delivery information (`deliveryinfo`) and the optional imprint (`imprint` -
 * most websites keep theirs in their own content, so it is linked only once written). Each has a page of its own
 * (views terms, privacypolicy, refundpolicy, withdrawalform, deliveryinfo, imprint); getPageUrls() names them - on
 * every platform, the one place that knows the pages' addresses - and an AI agent platform reads the same links
 * (ConfigboxAgentCommerceAcp::links()).
 *
 * THE ACCEPTANCE: where the store asks for it (setting "Customers accept the terms at the checkout",
 * legal_acceptance_required - on by default), the Commerce checkout shows a checkbox that is never ticked in advance,
 * and placing the order checks it again on the server (isAcceptedInRequest()). Every order then carries a row in
 * #__cbx_legal_acceptance (record()): when, through which channel, in which language and a hash of each text - the
 * texts change later, the hash shows which version was accepted. Every version of a text is kept
 * (ConfigboxLegalTextVersions), and the row names the versions the customer saw (`text_versions`, getAcceptedVersions()).
 * Where the privacy policy is a page CBX does not keep (the site's own, an address - ConfigboxPrivacyLinks::isExternal()),
 * the row records its address (`privacy_url`) with the time instead. The words on the button the customer ordered with
 * are kept too (`order_button`). An order that waits for an approval is a quote
 * first: its row moves to the order it becomes (copyToOrder()).
 *
 * Channels: storefront (the checkout), classic (the checkout from before Commerce), agent (an AI assistant ordering for
 * the customer with the permission to order - the tools say that the store's terms apply), api.
 *
 * Events (KenedoObserver, docs/customization/com_configbox_legal_checkout.md):
 *   onConfigboxLegalTexts (&$texts)                       change or add texts (key => HTML) before they are hashed and linked
 *   onConfigboxBeforeLegalAcceptance (&$row, $docType)    change the row before it is stored
 *   onConfigboxAfterLegalAcceptance ($row, $docType)      after it is stored
 */
class ConfigboxLegalAcceptance {

	const CHANNEL_STOREFRONT = 'storefront';
	const CHANNEL_CLASSIC = 'classic';
	const CHANNEL_AGENT = 'agent';
	const CHANNEL_API = 'api';

	/** The request field of the checkbox */
	const REQUEST_FIELD = 'legal_accept';

	/** The request field with the words of the order button (commerce2checkout part review) */
	const REQUEST_FIELD_ORDER_BUTTON = 'order_button';

	/**
	 * @return bool Whether the checkout asks the customer to accept the texts (setting legal_acceptance_required)
	 */
	public static function isRequired() {
		return ((string) CbSettings::getInstance()->get('legal_acceptance_required') !== '0');
	}

	/**
	 * @return bool Whether the request ticked the checkbox
	 */
	public static function isAcceptedInRequest() {
		return (KRequest::getInt(self::REQUEST_FIELD, 0) === 1);
	}

	/**
	 * A text with links in it, from one whole sentence: the link's words are marked inside it, "I accept the
	 * {terms}terms and conditions{/terms}.", so each language words (and inflects) them in its own sentence. The text is
	 * escaped; each marked part becomes the link $links[key] gives (its HTML from the opening tag on, e.g.
	 * '<a href="…">'), or stays plain text where $links has no such key.
	 *
	 * @param string   $text  The sentence, as KText gives it
	 * @param string[] $links key => the link's opening tag ('<a …>')
	 * @return string HTML
	 */
	public static function linkMarkedText($text, $links) {
		$html = hsc($text);
		return preg_replace_callback('/\{([a-z_]+)\}(.*?)\{\/\1\}/s', function ($match) use ($links) {
			return isset($links[$match[1]]) ? $links[$match[1]].$match[2].'</a>' : $match[2];
		}, $html);
	}

	/**
	 * @return string What placing the order says when the box was not ticked
	 */
	public static function getRefusal() {
		return KText::_('LEGAL_ACCEPT_MISSING_TERMS', 'Please accept the terms and conditions to place your order.');
	}

	/**
	 * The store's legal texts in the current language, HTML. Empty ones are left out.
	 *
	 * @return string[] terms, privacy, withdrawal, withdrawalform, deliveryinfo, imprint => HTML
	 */
	public static function getTexts() {

		$store = ConfigboxStoreHelper::getStoreRecord();

		$texts = array(
			'terms'          => (string) ($store->tac ?? ''),
			'privacy'        => (string) ($store->privacypolicy ?? ''),
			'withdrawal'     => (string) ($store->refundpolicy ?? ''),
			'withdrawalform' => (string) ($store->withdrawalform ?? ''),
			'deliveryinfo'   => (string) ($store->deliveryinfo ?? ''),
			'imprint'        => (string) ($store->imprint ?? ''),
		);

		KenedoObserver::triggerEvent('onConfigboxLegalTexts', array(&$texts));

		return array_filter($texts, function($html) { return trim(strip_tags((string) $html)) !== ''; });
	}

	/**
	 * Gives a legal text's headings ids and lists them - the privacy policy page's "On this page". Headings that have an
	 * id keep it.
	 *
	 * @param string  $html The text, HTML
	 * @param array[] $toc  Filled: each array('id', 'title') of an <h2> (or of an <h3> where the text has no <h2>)
	 * @return string The text with the ids
	 */
	public static function addHeadingIds($html, &$toc) {

		$toc = array();
		$level = (stripos((string) $html, '<h2') !== false) ? 'h2' : 'h3';
		$count = 0;

		return preg_replace_callback('#<'.$level.'(\s[^>]*)?>(.*?)</'.$level.'>#is', function($match) use ($level, &$toc, &$count) {
			$attributes = isset($match[1]) ? (string) $match[1] : '';
			$title = trim(html_entity_decode(strip_tags($match[2]), ENT_QUOTES, 'UTF-8'));
			if ($title === '') {
				return $match[0];
			}
			if (preg_match('#\sid=["\']([^"\']+)["\']#i', $attributes, $idMatch)) {
				$id = $idMatch[1];
			}
			else {
				$id = 'cb-legal-section-'.(++$count);
				$attributes .= ' id="'.$id.'"';
			}
			$toc[] = array('id' => $id, 'title' => $title);
			return '<'.$level.$attributes.'>'.$match[2].'</'.$level.'>';
		}, (string) $html);
	}

	/**
	 * The views of the texts, key => view name.
	 *
	 * @return string[]
	 */
	public static function getPageViews() {
		return array(
			'terms'          => 'terms',
			'privacy'        => 'privacypolicy',
			'withdrawal'     => 'refundpolicy',
			'withdrawalform' => 'withdrawalform',
			'deliveryinfo'   => 'deliveryinfo',
			'imprint'        => 'imprint',
		);
	}

	/**
	 * The pages of the texts: the store's own (getOwnPageUrls()), and for the privacy policy the page the store chose
	 * (ConfigboxPrivacyLinks - the site's own page, an address of its own or ConfigBox's privacy text).
	 *
	 * @param bool $absolute With scheme and host (for e-mails and agent platforms); an external privacy page is always absolute
	 * @return string[] key => URL
	 */
	public static function getPageUrls($absolute = false) {

		$urls = self::getOwnPageUrls($absolute);

		if (ConfigboxPrivacyLinks::isExternal()) {
			$urls['privacy'] = ConfigboxPrivacyLinks::getPrivacyPolicyUrl();
		}
		elseif (ConfigboxPrivacyLinks::getPrivacyPolicyUrl() === '') {
			unset($urls['privacy']);
		}

		return $urls;
	}

	/**
	 * The pages of the texts the store wrote in Store information. The model withdrawal form has its page always (it
	 * falls back to the statutory wording); a text left empty - the imprint above all, which is optional - has none.
	 *
	 * @param bool $absolute With scheme and host, the storefront's from anywhere (for e-mails, agent platforms, the back office)
	 * @return string[] key => URL
	 */
	public static function getOwnPageUrls($absolute = false) {

		$texts = self::getTexts();
		$urls = array();

		foreach (self::getPageViews() as $key => $view) {
			if (!isset($texts[$key]) && $key !== 'withdrawalform') {
				continue;
			}
			$link = 'index.php?option=com_configbox&view='.$view;
			// Absolute: the storefront's address also where this runs in the back office or on the console (a mail sent
			// from there, the setup assistant's "Open the page") - routing there gives back-office addresses
			$urls[$key] = $absolute ? ConfigboxInvitationHelper::getStorefrontUrl($link, KText::getLanguageTag()) : KLink::getRoute($link, false);
		}

		return $urls;
	}

	/**
	 * A hash of each text the customer accepts (terms, privacy, withdrawal), and of all of them together.
	 *
	 * @return array {hash: string, texts: {key: sha256}}
	 */
	public static function getFingerprint() {

		$texts = array_intersect_key(self::getTexts(), self::getAcceptedKeys());
		$hashes = array();
		foreach ($texts as $key => $html) {
			$hashes[$key] = hash('sha256', (string) $html);
		}
		ksort($hashes);

		return array('hash' => hash('sha256', json_encode($hashes)), 'texts' => $hashes);
	}

	/**
	 * @return int[] The texts a customer accepts, key => 1: terms, withdrawal and the privacy notice - the privacy notice
	 *               only while it is ConfigBox's own text (an external page cannot be fingerprinted or versioned)
	 */
	public static function getAcceptedKeys() {
		$keys = array('terms' => 1, 'privacy' => 1, 'withdrawal' => 1);
		if (ConfigboxPrivacyLinks::isExternal()) {
			unset($keys['privacy']);
		}
		return $keys;
	}

	/**
	 * The versions of the texts the customer sees now (ConfigboxLegalTextVersions): the accepted ones and the model
	 * withdrawal form (the store's own, else the statutory one as it reads now), in the current language.
	 *
	 * @return int[] key => version id
	 */
	public static function getCurrentVersionIds() {

		$storeId = (int) ConfigboxStoreHelper::getStoreId();
		$language = KText::getLanguageTag();
		$texts = self::getTexts();
		$ids = array();

		foreach (array_keys(self::getAcceptedKeys()) as $key) {
			if (isset($texts[$key])) {
				$ids[$key] = ConfigboxLegalTextVersions::ensure($storeId, $key, $language, $texts[$key], ConfigboxLegalTextVersions::SOURCE_CHECKOUT);
			}
		}

		$form = isset($texts['withdrawalform']) ? $texts['withdrawalform'] : ConfigboxLegalTextVersions::getStatutoryFormHtml();
		$ids['withdrawalform'] = ConfigboxLegalTextVersions::ensure($storeId, 'withdrawalform', $language, $form, ConfigboxLegalTextVersions::SOURCE_CHECKOUT);

		return $ids;
	}

	/**
	 * The versions an acceptance names.
	 *
	 * @param object|null $row A #__cbx_legal_acceptance row
	 * @return object[] key => the version (ConfigboxLegalTextVersions::get()), with its content
	 */
	public static function getAcceptedVersions($row) {
		if (!$row || empty($row->text_versions)) {
			return array();
		}
		$ids = json_decode((string) $row->text_versions, true);
		if (!is_array($ids)) {
			return array();
		}
		$versions = ConfigboxLegalTextVersions::getMany(array_values($ids));
		$byKey = array();
		foreach ($ids as $key => $id) {
			if (isset($versions[(int) $id])) {
				$byKey[(string) $key] = $versions[(int) $id];
			}
		}
		return $byKey;
	}

	/**
	 * Records what was accepted with a document.
	 *
	 * @param string $docType  order | quote | classic_order
	 * @param int    $docId
	 * @param int    $partyId  The person ordering (0 for unknown)
	 * @param string $channel  One of the CHANNEL_ constants
	 * @param bool   $accepted Whether the customer ticked the box (false where the store does not ask for it)
	 * @param int[]  $madeToSpecProductIds The products the checkout said are made to the customer's specification
	 * @return int The row's id
	 */
	public static function record($docType, $docId, $partyId, $channel, $accepted, array $madeToSpecProductIds = array()) {

		$fingerprint = self::getFingerprint();

		$row = new stdClass();
		$row->document_type = (string) $docType;
		$row->document_id = (int) $docId;
		$row->party_id = $partyId ? (int) $partyId : null;
		$row->channel = (string) $channel;
		$row->accepted = $accepted ? 1 : 0;
		$row->accepted_at = KenedoTimeHelper::getFormattedOnly('NOW', 'datetime');
		$row->language_tag = KText::getLanguageTag();
		$row->texts_hash = $fingerprint['hash'];
		$row->texts = json_encode($fingerprint['texts']);
		$row->made_to_spec_notice = $madeToSpecProductIds ? 1 : 0;
		$row->made_to_spec_products = $madeToSpecProductIds ? json_encode(array_values(array_map('intval', $madeToSpecProductIds))) : null;
		// The exact texts (a failure to keep them never stops the record: the hash still proves the version)
		try {
			$row->text_versions = json_encode(self::getCurrentVersionIds());
		}
		catch (Exception $e) {
			$row->text_versions = null;
			KLog::log('The versions of the legal texts could not be linked to '.$docType.' '.(int) $docId.': '.$e->getMessage(), 'error');
		}
		$row->privacy_url = ConfigboxPrivacyLinks::isExternal() ? ConfigboxPrivacyLinks::getPrivacyPolicyUrl() : null;
		if (ConfigboxUpdateHelper::tableFieldExists('#__cbx_legal_acceptance', 'order_button')) {
			$row->order_button = self::getOrderButtonInRequest($channel);
		}

		KenedoObserver::triggerEvent('onConfigboxBeforeLegalAcceptance', array(&$row, (string) $docType));

		$db = KenedoPlatform::getDb();
		$db->insertObject('#__cbx_legal_acceptance', $row, 'id');

		KenedoObserver::triggerEvent('onConfigboxAfterLegalAcceptance', array($row, (string) $docType));

		return (int) $row->id;
	}

	/**
	 * The words on the button the customer ordered with: what the checkout sent along (its hidden order_button follows
	 * the button, "Pay € 112.00" for a method that pays online), else the checkout's own words. NULL where no button was
	 * clicked (an AI assistant, an integration).
	 *
	 * @param string $channel
	 * @return string|null
	 */
	protected static function getOrderButtonInRequest($channel) {
		if ($channel !== self::CHANNEL_STOREFRONT) {
			return null;
		}
		$sent = trim(strip_tags(KRequest::getString(self::REQUEST_FIELD_ORDER_BUTTON, '')));
		if ($sent === '') {
			$sent = KText::_('COMMERCE2_CHECKOUT_PLACE_ORDER');
		}
		return mb_substr($sent, 0, 255);
	}

	/**
	 * The row of a quote moves to the order the quote became - where the order has none of its own.
	 *
	 * @param int $quoteId
	 * @param int $orderId
	 */
	public static function copyToOrder($quoteId, $orderId) {

		if (self::getForDocument('order', $orderId)) {
			return;
		}

		$row = self::getForDocument('quote', $quoteId);
		if (!$row) {
			return;
		}

		unset($row->id);
		$row->document_type = 'order';
		$row->document_id = (int) $orderId;

		KenedoPlatform::getDb()->insertObject('#__cbx_legal_acceptance', $row, 'id');
	}

	/**
	 * @param string $docType
	 * @param int    $docId
	 * @return object|null The latest row
	 */
	public static function getForDocument($docType, $docId) {
		$db = KenedoPlatform::getDb();
		$db->setPreparedQuery("SELECT * FROM `#__cbx_legal_acceptance` WHERE `document_type` = :type AND `document_id` = :id ORDER BY `id` DESC LIMIT 1",
			array('type' => (string) $docType, 'id' => (int) $docId));
		$row = $db->loadObject();
		return $row ?: null;
	}

	/**
	 * Records the texts that applied to an order that has no record yet - one an AI assistant placed for the customer
	 * (channel agent: the customer gave it the permission to order, and the tools say that the store's terms apply), one
	 * of an integration (api), or one the store placed for the customer (storefront, not ticked). Called when the order's
	 * e-mails are written (ConfigboxCommerce2OrderMail), after the checkout wrote its own.
	 *
	 * @param object $order A #__cbx_order row
	 */
	public static function recordIfMissing($order) {

		try {
			if (self::getForDocument('order', (int) $order->id)) {
				return;
			}

			if (!empty($order->agent_token_id) || !empty($order->agent_client_id)) {
				$channel = self::CHANNEL_AGENT;
				$accepted = true;
			}
			elseif (in_array((string) $order->source, array('punchout', 'import', 'api'), true)) {
				$channel = self::CHANNEL_API;
				$accepted = false;
			}
			else {
				$channel = self::CHANNEL_STOREFRONT;
				$accepted = false;
			}

			$productIds = array();
			$db = KenedoPlatform::getDb();
			$db->setPreparedQuery("SELECT `product_id` FROM `#__cbx_order_line` WHERE `order_id` = :id", array('id' => (int) $order->id));
			foreach ((array) $db->loadResultList() as $productId) {
				$productIds[] = (int) $productId;
			}

			self::record('order', (int) $order->id, (int) ($order->author_party_id ?: $order->customer_party_id), $channel, $accepted, ConfigboxWithdrawal::filterMadeToSpec($productIds));
		}
		catch (Exception $e) {
			KLog::log('The legal texts of order '.(int) $order->id.' could not be recorded: '.$e->getMessage(), 'error');
		}
	}

	/**
	 * Whether the store asks for acceptance and the request did not give it - for the checkout and every other place
	 * a customer orders in the shop. Agents and the API are not asked (see the class comment).
	 *
	 * @return bool
	 */
	public static function isMissingInRequest() {
		return self::isRequired() && !self::isAcceptedInRequest();
	}


	/**
	 * The privacy tools' area "legal" (ConfigboxPrivacy::getAreas()): what the person accepted (#__cbx_legal_acceptance),
	 * the withdrawals they declared (#__cbx_order_withdrawal) and the changes of their newsletter consent
	 * (#__configbox_consent_log).
	 *
	 * @param array $subject ConfigboxPrivacy's subject (cbUserIds, partyIds)
	 * @return array rows, files
	 */
	public static function collectForPrivacy($subject) {

		$db = KenedoPlatform::getDb();
		$rows = array();
		$partyIds = array_map('intval', (array) $subject['partyIds']);
		$cbUserIds = array_map('intval', (array) $subject['cbUserIds']);

		if ($partyIds) {
			$db->setPreparedQuery("SELECT 'acceptance' AS `record`, a.* FROM `#__cbx_legal_acceptance` AS a WHERE a.`party_id` IN (:ids) ORDER BY a.`id`", array('ids' => $partyIds));
			$rows = array_merge($rows, (array) $db->loadAssocList());
			$db->setPreparedQuery("SELECT 'withdrawal' AS `record`, w.* FROM `#__cbx_order_withdrawal` AS w WHERE w.`party_id` IN (:ids) ORDER BY w.`id`", array('ids' => $partyIds));
			$rows = array_merge($rows, (array) $db->loadAssocList());
		}

		if ($cbUserIds) {
			$db->setPreparedQuery("SELECT 'newsletter_consent' AS `record`, c.* FROM `#__configbox_consent_log` AS c WHERE c.`customer_id` IN (:ids) ORDER BY c.`id`", array('ids' => $cbUserIds));
			$rows = array_merge($rows, (array) $db->loadAssocList());
		}

		return array('rows' => $rows, 'files' => array());
	}

	/**
	 * Anonymising keeps the records as the store's proof - when which version of the texts was accepted, that a
	 * withdrawal was declared, when consent changed; none of them holds a name or an address. What a person wrote or
	 * where it was sent goes: the withdrawal's message and e-mail address.
	 *
	 * @param array $subject
	 * @param array $options
	 * @return array changed, kept, note
	 */
	public static function anonymiseForPrivacy($subject, $options) {

		$db = KenedoPlatform::getDb();
		$partyIds = array_map('intval', (array) $subject['partyIds']);
		$changed = 0;
		$kept = 0;

		if ($partyIds) {
			$db->setPreparedQuery("UPDATE `#__cbx_order_withdrawal` SET `statement` = NULL, `email` = '' WHERE `party_id` IN (:ids) AND (`statement` IS NOT NULL OR `email` <> '')", array('ids' => $partyIds));
			$db->query();
			$changed += (int) $db->getAffectedRows();
			$db->setPreparedQuery("SELECT COUNT(*) FROM `#__cbx_legal_acceptance` WHERE `party_id` IN (:ids)", array('ids' => $partyIds));
			$kept += (int) $db->loadResult();
		}

		$cbUserIds = array_map('intval', (array) $subject['cbUserIds']);
		if ($cbUserIds) {
			$db->setPreparedQuery("SELECT COUNT(*) FROM `#__configbox_consent_log` WHERE `customer_id` IN (:ids)", array('ids' => $cbUserIds));
			$kept += (int) $db->loadResult();
		}

		return array(
			'changed' => $changed,
			'kept'    => $kept,
			'note'    => $kept ? KText::_('PRIVACY_LEGAL_KEPT_NOTE', 'Kept as proof of what was accepted; they hold no name or address') : '',
		);
	}
}
