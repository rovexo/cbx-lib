<?php
defined('CB_VALID_ENTRY') or die();

/**
 * Commerce2DealService - the deal on a sales partner's quote: the partner's sales tracking of the quote
 * towards its own customer, the way a CRM (Pipedrive, Salesforce) tracks a deal.
 *
 * TWO THINGS, KEPT APART. The quote's `status` is the DOCUMENT's lifecycle (requested, sent, converted,
 * expired ...). The deal is the PARTNER's view of the sale: which stage it is in (the store's pipeline,
 * #__cbx_deal_stage), whether it is open, won or lost, when the partner expects to close it, and why a lost
 * one was lost. Martin: "the sales partner offers it to the end customer and that end customer may accept
 * it ... three statuses open, won and closed. Plus a field expected close date."
 *
 * Statuses: open | won | lost (stored and served as `lost`; the page says "Lost", the brief's "closed").
 * Martin's "closed" is CRM-speak for both outcomes, so the record keeps both: deal_closed_at is set when a
 * deal is won AND when it is lost (Salesforce IsClosed, Pipedrive close_time); deal_won_at / deal_lost_at
 * say which. Won forces the probability to 100, lost to 0; a stage change sets the stage's default.
 *
 * ONE WAY IN: the partner area (ConfigboxControllerCommerce2Quotes::setDeal), the REST action `deal`
 * (ConfigboxApiResourceActions::quoteDeal) and the conversion of a quote into an order (markWonOnConversion)
 * all call update(), so the rules, the timestamps, the modification time and the webhooks are the same on
 * every path.
 *
 * Who sees it: the sales partner that raised the quote and the store. Never the partner's customer, never a
 * direct customer - ConfigboxApiRepresentation::filterDocument() takes it off for them.
 *
 * @see docs/technical/com_configbox_deal_pipeline.md
 */
class Commerce2DealService {

	const STATUS_OPEN = 'open';
	const STATUS_WON = 'won';
	const STATUS_LOST = 'lost';

	const LOST_REASON_MAX_LENGTH = 255;

	/** configbox_strings type of a stage's title */
	const STAGE_LANG_TYPE = 150;

	/** @var object[]|null memo of getStages(false) */
	protected static $stages = null;

	/**
	 * @return string[] status => label
	 */
	public static function statusLabels() {
		return array(
			self::STATUS_OPEN => KText::_('DEAL_STATUS_OPEN', 'Open'),
			self::STATUS_WON  => KText::_('DEAL_STATUS_WON', 'Won'),
			self::STATUS_LOST => KText::_('DEAL_STATUS_LOST', 'Lost'),
		);
	}

	/**
	 * The store's stages in their order, the title in the reader's language (see pickTitle(); the key, where
	 * there is no title at all).
	 *
	 * @param bool $activeOnly Only the active ones (a deal may still sit in one that was switched off)
	 * @return object[] id, stage_key, title, ordering, probability, published
	 */
	public static function getStages($activeOnly = true) {

		if (self::$stages === null) {

			self::$stages = array();

			if (!ConfigboxUpdateHelper::tableExists('#__cbx_deal_stage')) {
				return array();
			}

			$db = KenedoPlatform::getDb();
			$db->setQuery("SELECT * FROM `#__cbx_deal_stage` ORDER BY `ordering`, `id`");
			$rows = (array) $db->loadObjectList();
			$titles = self::getStoredTitles();

			foreach ($rows as $row) {
				$row->id = (int) $row->id;
				$row->ordering = (int) $row->ordering;
				$row->probability = (int) $row->probability;
				$row->published = (int) $row->published;
				$title = self::pickTitle(isset($titles[$row->id]) ? $titles[$row->id] : array(), KText::getLanguageTag());
				$row->title = ($title !== '') ? $title : ucfirst(str_replace('_', ' ', (string) $row->stage_key));
				self::$stages[$row->id] = $row;
			}
		}

		if (!$activeOnly) {
			return array_values(self::$stages);
		}

		return array_values(array_filter(self::$stages, function($stage) { return $stage->published === 1; }));
	}

	/** @return string[][] stage id => language tag => title, as stored (empty ones left out) */
	protected static function getStoredTitles() {

		$db = KenedoPlatform::getDb();
		$db->setPreparedQuery("SELECT `key`, `language_tag`, `text` FROM `#__configbox_strings` WHERE `type` = :type AND TRIM(`text`) <> '' ORDER BY `language_tag`",
			array('type' => self::STAGE_LANG_TYPE));

		$titles = array();
		foreach ((array) $db->loadObjectList() as $row) {
			$titles[(int) $row->key][(string) $row->language_tag] = (string) $row->text;
		}

		return $titles;
	}

	/**
	 * A stage's title for a language. The default stages come with titles for the languages ConfigBox has a
	 * language pack for; a store can run in others (en-US is what Magento starts with, de-AT, ...). In order:
	 * the title in that language, in the same language of another region (de-DE for de-AT), in the store's
	 * default language, in en-GB.
	 *
	 * @param string[] $titles language tag => title, empty ones left out
	 * @param string   $languageTag
	 * @return string '' when there is none of these
	 */
	public static function pickTitle(array $titles, $languageTag) {

		if (isset($titles[$languageTag])) {
			return $titles[$languageTag];
		}

		$language = strtolower((string) strtok((string) $languageTag, '-'));
		// The language's home region first (fr-FR before fr-CA), then whichever is there
		$candidates = array($language.'-'.strtoupper($language));
		foreach (array_keys($titles) as $tag) {
			if (strtolower((string) strtok((string) $tag, '-')) === $language) {
				$candidates[] = $tag;
			}
		}
		$candidates[] = KenedoLanguageHelper::getMainLanguageTag();
		$candidates[] = 'en-GB';

		foreach ($candidates as $tag) {
			if (isset($titles[$tag])) {
				return $titles[$tag];
			}
		}

		return '';
	}

	/**
	 * @param int    $stageId
	 * @param string $languageTag '' for the reader's language
	 * @return string The stage's title, see pickTitle()
	 */
	public static function getTitle($stageId, $languageTag = '') {
		$titles = self::getStoredTitles();
		return self::pickTitle(isset($titles[(int) $stageId]) ? $titles[(int) $stageId] : array(), ($languageTag !== '') ? $languageTag : KText::getLanguageTag());
	}

	/**
	 * Stores a title (pickTitle()) for every active language a stage has none in. Never touches one that is there.
	 *
	 * @return int How many were added
	 */
	public static function addMissingTitles() {

		$db = KenedoPlatform::getDb();
		$added = 0;

		foreach (self::getStoredTitles() as $stageId => $titles) {
			foreach (KenedoLanguageHelper::getActiveLanguageTags() as $tag) {

				$title = isset($titles[$tag]) ? '' : self::pickTitle($titles, $tag);
				if ($title === '') {
					continue;
				}

				// REPLACE: there may be a row with an empty text
				$db->setPreparedQuery("REPLACE INTO `#__configbox_strings` (`type`, `key`, `language_tag`, `text`) VALUES (:type, :id, :tag, :text)",
					array('type' => self::STAGE_LANG_TYPE, 'id' => $stageId, 'tag' => $tag, 'text' => $title));
				$db->query();
				$added++;
			}
		}

		self::forgetStages();

		return $added;
	}

	/** Forget the stages read in this request (after a stage was saved). */
	public static function forgetStages() {
		self::$stages = null;
	}

	/**
	 * @param int $stageId
	 * @return object|null
	 */
	public static function getStage($stageId) {
		self::getStages(false);
		return isset(self::$stages[(int) $stageId]) ? self::$stages[(int) $stageId] : null;
	}

	/**
	 * @param string $key
	 * @return object|null
	 */
	public static function getStageByKey($key) {
		foreach (self::getStages(false) as $stage) {
			if ($stage->stage_key === (string) $key) {
				return $stage;
			}
		}
		return null;
	}

	/**
	 * @param object $quote A #__cbx_quote row
	 * @return bool Whether the quote carries a deal - a sales partner raised it
	 */
	public static function hasDeal($quote) {
		return !empty($quote->sales_partner_id) && property_exists($quote, 'deal_status');
	}

	/**
	 * Gives a sales partner's new quote its deal: open, at the first active stage. Nothing for a quote
	 * that has one, or that no partner raised.
	 *
	 * @param int $quoteId
	 */
	public static function initDeal($quoteId) {

		if (!ConfigboxUpdateHelper::tableFieldExists('#__cbx_quote', 'deal_status')) {
			return;
		}

		$stages = self::getStages();
		$first = $stages ? $stages[0] : null;

		$db = KenedoPlatform::getDb();
		$db->setPreparedQuery("UPDATE `#__cbx_quote` SET `deal_status` = 'open', `deal_stage_id` = :stage, `deal_probability` = :probability, `deal_stage_changed_at` = :now
			WHERE `id` = :id AND `sales_partner_id` IS NOT NULL AND `deal_status` IS NULL",
			array('stage' => $first ? $first->id : null, 'probability' => $first ? $first->probability : null, 'now' => KenedoTimeHelper::getFormattedOnly('now', 'datetime'), 'id' => (int) $quoteId));
		$db->query();
	}

	/**
	 * The deal as a program reads it - the REST representation's `deal`, the webhooks', the partner's MCP
	 * tools'. Field names follow the CRM vocabulary (docs/technical/com_configbox_deal_pipeline.md maps them).
	 *
	 * @param object $quote A #__cbx_quote row
	 * @return array|null null for a quote without a deal
	 */
	public static function project($quote) {

		if (!self::hasDeal($quote) || $quote->deal_status === null) {
			return null;
		}

		$stage = !empty($quote->deal_stage_id) ? self::getStage((int) $quote->deal_stage_id) : null;
		$status = (string) $quote->deal_status;

		$position = null;
		if ($stage) {
			foreach (self::getStages(false) as $index => $one) {
				if ($one->id === $stage->id) {
					$position = $index + 1;
				}
			}
		}

		// The deal's value: what the partner's customer pays, net - the partner's prices where it set them,
		// else the store's (the partner's customer then pays the store's prices).
		$value = ($quote->partner_total_net !== null) ? $quote->partner_total_net : $quote->total_net;

		return array(
			'status'            => $status,
			'isWon'             => ($status === self::STATUS_WON),
			'isClosed'          => ($status !== self::STATUS_OPEN),
			'stageId'           => $stage ? $stage->id : null,
			'stageKey'          => $stage ? $stage->stage_key : null,
			'stageName'         => $stage ? $stage->title : null,
			'stagePosition'     => $position,
			'probability'       => ($quote->deal_probability !== null) ? (int) $quote->deal_probability : null,
			'value'             => ConfigboxApiRepresentation::decimal($value),
			'currency'          => (string) $quote->currency,
			'expectedCloseDate' => ConfigboxApiRepresentation::date($quote->deal_expected_close_date),
			'lostReason'        => ($quote->deal_lost_reason !== null && $quote->deal_lost_reason !== '') ? (string) $quote->deal_lost_reason : null,
			'stageChangedAt'    => ConfigboxApiRepresentation::dateTime($quote->deal_stage_changed_at),
			'wonAt'             => ConfigboxApiRepresentation::dateTime($quote->deal_won_at),
			'lostAt'            => ConfigboxApiRepresentation::dateTime($quote->deal_lost_at),
			'closedAt'          => ConfigboxApiRepresentation::dateTime($quote->deal_closed_at),
		);
	}

	/**
	 * The partner's way in: the quote must be one its approved sales partner raised.
	 *
	 * @param int   $quoteId
	 * @param int   $partyId The person of the sales partner
	 * @param array $changes see update()
	 * @return array the deal (project())
	 * @throws KenedoNotFoundException when it is not the partner's quote
	 * @throws KenedoValidationException
	 */
	public static function updateForParty($quoteId, $partyId, array $changes) {

		$quote = self::getPartnersQuote($quoteId, $partyId);

		if (!$quote) {
			throw new KenedoNotFoundException('There is no quote with ID '.(int) $quoteId.'.');
		}

		return self::update((int) $quoteId, $changes);
	}

	/**
	 * @param int $quoteId
	 * @param int $partyId
	 * @return object|null The quote, when the person works for the approved sales partner that raised it
	 *                     and may work on it (ConfigboxCommerce2PartnerTeam::mayWorkOnPartnerQuote())
	 */
	public static function getPartnersQuote($quoteId, $partyId) {

		// Who may work on it (a supervisor, the author, the owner of the system that raised it) - not an
		// employee who only approves it; the quote page shows the deal panel by the same answer.
		if (ConfigboxCommerce2PartnerTeam::mayWorkOnPartnerQuote($quoteId, $partyId) == false) {
			return null;
		}

		$db = KenedoPlatform::getDb();
		$db->setPreparedQuery("SELECT * FROM `#__cbx_quote` WHERE `id` = :id", array('id' => (int) $quoteId));
		$quote = $db->loadObject();

		return $quote ? $quote : null;
	}

	/**
	 * Changes the deal. Every key is optional; what is left out stays.
	 *
	 *   stageId | stageKey   move to this stage (an open deal only; sets the stage's probability)
	 *   status               open | won | lost (won: probability 100; lost: 0, with lostReason; open again:
	 *                        the stage's probability, the outcome's dates and reason taken off)
	 *   lostReason           why it was lost (with status lost, or on a lost deal)
	 *   expectedCloseDate    YYYY-MM-DD, '' or null takes it off
	 *   probability          0..100, overrides the stage's default until the next stage change
	 *
	 * @param int   $quoteId
	 * @param array $changes
	 * @param bool  $conversion The quote just became an order (markWonOnConversion) - won even where
	 *                          reopening is refused
	 * @return array the deal (project())
	 * @throws KenedoNotFoundException
	 * @throws KenedoValidationException
	 */
	public static function update($quoteId, array $changes, $conversion = false) {

		$quoteId = (int) $quoteId;
		$db = KenedoPlatform::getDb();
		$db->setPreparedQuery("SELECT * FROM `#__cbx_quote` WHERE `id` = :id", array('id' => $quoteId));
		$quote = $db->loadObject();

		if (!$quote) {
			throw new KenedoNotFoundException('There is no quote with ID '.$quoteId.'.');
		}

		if (empty($quote->sales_partner_id)) {
			throw new KenedoValidationException(KText::_('DEAL_ONLY_PARTNER_QUOTES', 'Only quotes of a sales partner have a deal.'));
		}

		if ($quote->deal_status === null) {
			self::initDeal($quoteId);
			$db->setPreparedQuery("SELECT * FROM `#__cbx_quote` WHERE `id` = :id", array('id' => $quoteId));
			$quote = $db->loadObject();
		}

		$before = self::project($quote);
		$now = KenedoTimeHelper::getFormattedOnly('now', 'datetime');
		$set = array();
		$issues = array();

		$currentStatus = (string) $quote->deal_status;
		$status = array_key_exists('status', $changes) && $changes['status'] !== null && $changes['status'] !== '' ? (string) $changes['status'] : $currentStatus;

		if (!isset(self::statusLabels()[$status])) {
			$issues[] = array('field' => 'deal_status', 'message' => sprintf(KText::_('DEAL_STATUS_UNKNOWN', 'The deal status must be open, won or lost - not %s.'), $status));
		}

		// Reopening a deal whose quote became an order: the customer bought it, it stays won.
		if ($status === self::STATUS_OPEN && $currentStatus !== self::STATUS_OPEN && (!empty($quote->converted_order_id) || $quote->status === 'converted')) {
			$issues[] = array('field' => 'deal_status', 'message' => KText::_('DEAL_CONVERTED_STAYS_WON', 'This quote became an order, so the deal stays won.'));
		}

		// The stage.
		$stage = null;
		if (!empty($changes['stageKey'])) {
			$stage = self::getStageByKey((string) $changes['stageKey']);
			if (!$stage) {
				$issues[] = array('field' => 'deal_stage', 'message' => sprintf(KText::_('DEAL_STAGE_UNKNOWN', 'There is no deal stage %s.'), (string) $changes['stageKey']));
			}
		}
		elseif (!empty($changes['stageId'])) {
			$stage = self::getStage((int) $changes['stageId']);
			if (!$stage) {
				$issues[] = array('field' => 'deal_stage', 'message' => sprintf(KText::_('DEAL_STAGE_UNKNOWN', 'There is no deal stage %s.'), (int) $changes['stageId']));
			}
		}

		$stageChanges = ($stage && (int) $stage->id !== (int) $quote->deal_stage_id);

		if ($stageChanges && $status !== self::STATUS_OPEN && !$conversion) {
			$issues[] = array('field' => 'deal_stage', 'message' => KText::_('DEAL_STAGE_NEEDS_OPEN', 'The deal is closed. Reopen it to move it to another stage.'));
		}

		// The expected close date.
		$closeDate = false;
		if (array_key_exists('expectedCloseDate', $changes)) {
			$given = trim((string) $changes['expectedCloseDate']);
			if ($given === '') {
				$closeDate = null;
			}
			elseif (preg_match('/^\d{4}-\d{2}-\d{2}$/', $given) && checkdate((int) substr($given, 5, 2), (int) substr($given, 8, 2), (int) substr($given, 0, 4))) {
				$closeDate = $given;
			}
			else {
				$issues[] = array('field' => 'deal_expected_close_date', 'message' => KText::_('DEAL_CLOSE_DATE_INVALID', 'Please enter the expected close date as a date.'));
			}
		}

		// The lost reason.
		$lostReason = false;
		if (array_key_exists('lostReason', $changes) && $changes['lostReason'] !== null) {
			$lostReason = trim((string) $changes['lostReason']);
			if (mb_strlen($lostReason) > self::LOST_REASON_MAX_LENGTH) {
				$issues[] = array('field' => 'deal_lost_reason', 'message' => sprintf(KText::_('DEAL_LOST_REASON_TOO_LONG', 'Please use at most %s characters.'), self::LOST_REASON_MAX_LENGTH));
			}
		}

		// The probability.
		$probability = false;
		if (array_key_exists('probability', $changes) && $changes['probability'] !== null && $changes['probability'] !== '') {
			if (!is_numeric($changes['probability']) || (int) $changes['probability'] < 0 || (int) $changes['probability'] > 100 || (string) (int) $changes['probability'] !== trim((string) $changes['probability'])) {
				$issues[] = array('field' => 'deal_probability', 'message' => KText::_('DEAL_PROBABILITY_INVALID', 'The probability is a whole number from 0 to 100.'));
			}
			else {
				$probability = (int) $changes['probability'];
			}
		}

		if ($issues) {
			foreach ($issues as $index => $issue) {
				$issues[$index]['label'] = '';
			}
			throw new KenedoValidationException($issues[0]['message'], $issues);
		}

		if ($stageChanges) {
			$set['deal_stage_id'] = (int) $stage->id;
			$set['deal_stage_changed_at'] = $now;
			$set['deal_probability'] = (int) $stage->probability;
		}

		if ($status !== $currentStatus) {

			$set['deal_status'] = $status;

			if ($status === self::STATUS_WON) {
				$set['deal_won_at'] = $now;
				$set['deal_closed_at'] = $now;
				$set['deal_lost_at'] = null;
				$set['deal_lost_reason'] = null;
				$set['deal_probability'] = 100;
			}
			elseif ($status === self::STATUS_LOST) {
				$set['deal_lost_at'] = $now;
				$set['deal_closed_at'] = $now;
				$set['deal_won_at'] = null;
				$set['deal_probability'] = 0;
			}
			else {
				$set['deal_won_at'] = null;
				$set['deal_lost_at'] = null;
				$set['deal_closed_at'] = null;
				$set['deal_lost_reason'] = null;
				$currentStage = $stageChanges ? $stage : self::getStage((int) $quote->deal_stage_id);
				$set['deal_probability'] = $currentStage ? (int) $currentStage->probability : null;
			}
		}

		// A reason goes with a lost deal only.
		if ($lostReason !== false && $status === self::STATUS_LOST) {
			$set['deal_lost_reason'] = ($lostReason === '') ? null : $lostReason;
		}

		if ($closeDate !== false) {
			$set['deal_expected_close_date'] = $closeDate;
		}

		if ($probability !== false && $status === self::STATUS_OPEN) {
			$set['deal_probability'] = $probability;
		}

		// Only what really changes is written.
		foreach ($set as $column => $value) {
			$old = $quote->$column;
			if ((string) $old === (string) $value && ($old === null) === ($value === null)) {
				unset($set[$column]);
			}
		}

		if (!$set) {
			return $before;
		}

		$assignments = array();
		$params = array('id' => $quoteId);
		foreach ($set as $column => $value) {
			$assignments[] = "`".$column."` = :".$column;
			$params[$column] = $value;
		}

		$db->setPreparedQuery("UPDATE `#__cbx_quote` SET ".implode(', ', $assignments)." WHERE `id` = :id", $params);
		$db->query();
		ConfigboxCommerceTouch::quote($quoteId);

		$db->setPreparedQuery("SELECT * FROM `#__cbx_quote` WHERE `id` = :id", array('id' => $quoteId));
		$after = self::project($db->loadObject());

		self::emitChanges($quoteId, $before, $after);

		KLog::log('Deal of quote '.$quote->quote_number.' changed: '.implode(', ', array_keys($set)).'.', 'debug');

		return $after;
	}

	/**
	 * A partner's quote became an order (Commerce2ConvertService::convert) - its customer bought: the deal
	 * is won. Never throws; a quote without a partner is left alone.
	 *
	 * @param int $quoteId
	 */
	public static function markWonOnConversion($quoteId) {

		try {

			if (!ConfigboxUpdateHelper::tableFieldExists('#__cbx_quote', 'deal_status')) {
				return;
			}

			$db = KenedoPlatform::getDb();
			$db->setPreparedQuery("SELECT `sales_partner_id`, `deal_status` FROM `#__cbx_quote` WHERE `id` = :id", array('id' => (int) $quoteId));
			$row = $db->loadObject();

			if (!$row || empty($row->sales_partner_id) || $row->deal_status === self::STATUS_WON) {
				return;
			}

			self::update((int) $quoteId, array('status' => self::STATUS_WON), true);
		}
		catch (Exception $e) {
			KLog::log('Marking the deal of quote '.(int) $quoteId.' won failed: '.$e->getMessage(), 'error');
		}
	}

	/**
	 * The webhooks of one change: the stage moved, the deal was won or lost, or anything else changed
	 * (expected close date, probability, reopened, a new lost reason) - each with what changed.
	 *
	 * @param int        $quoteId
	 * @param array|null $before
	 * @param array|null $after
	 */
	protected static function emitChanges($quoteId, $before, $after) {

		if (!is_array($before) || !is_array($after)) {
			return;
		}

		$changes = array();
		foreach (array('status', 'stageId', 'stageKey', 'probability', 'expectedCloseDate', 'lostReason') as $field) {
			if ($before[$field] !== $after[$field]) {
				$changes['deal.'.$field] = array($before[$field], $after[$field]);
			}
		}

		if (!$changes) {
			return;
		}

		$key = (string) $after['stageChangedAt'].'-'.(string) $after['closedAt'].'-'.gmdate('His').substr((string) microtime(), 2, 4);

		if ($after['status'] !== $before['status'] && $after['status'] === self::STATUS_WON) {
			ConfigboxWebhookEvents::emit(ConfigboxWebhookEvents::QUOTE_DEAL_WON, $quoteId, $changes, array(), 'won-'.$key);
		}
		elseif ($after['status'] !== $before['status'] && $after['status'] === self::STATUS_LOST) {
			ConfigboxWebhookEvents::emit(ConfigboxWebhookEvents::QUOTE_DEAL_LOST, $quoteId, $changes, array(), 'lost-'.$key);
		}
		elseif ($after['stageId'] !== $before['stageId']) {
			ConfigboxWebhookEvents::emit(ConfigboxWebhookEvents::QUOTE_DEAL_STAGE_CHANGED, $quoteId, $changes, array(), 'stage-'.$key);
		}
		else {
			ConfigboxWebhookEvents::emit(ConfigboxWebhookEvents::QUOTE_DEAL_UPDATED, $quoteId, $changes, array(), 'updated-'.$key);
		}
	}

}
