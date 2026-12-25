<?php
defined('CB_VALID_ENTRY') or die();

/**
 * ConfigboxDashboardQueueKind - one kind of work in the dashboard's queue "Waiting for you" (price requests, account
 * requests, orders to confirm, recommendations, the store's setup, health warnings ...).
 *
 * THE QUEUE IS PERSONAL. A kind gives only what the signed-in back-office user may decide or fix: approvals only to
 * the people who may decide them (ConfigboxApprovals::getPending() asks the approver lists and the permission), setup
 * and health only to who may change the settings, orders only to who may open the orders. What somebody else decides
 * never shows as waiting for you - and the counts in the headline and the tabs follow the queue, so they never count
 * it either. A store's own kind has to keep that rule: return nothing from getItems() to a user who may not act.
 *
 * A kind is a file in one of two folders (ConfigboxDashboardQueue::getKinds()):
 *
 *   classes/dashboard_queue_kinds/<key>.php                   ConfigboxDashboardQueueKind<Key>   the component
 *   <getDirCustomization()>/dashboard_queue_kinds/<key>.php   CustomDashboardQueueKind<Key>      a store
 *
 * Each item is an object made with newItem() - its fields are listed there. An item may carry a detail: a template
 * part of the dashboard view (detailPart, rendered with $this->queueDetail set to the item's detail) shown when the
 * row is opened; the part can be overridden in the customization folder like every other part of the view.
 *
 * @see ConfigboxDashboardQueue
 * @see docs/customization/com_configbox_dashboard.md
 */
abstract class ConfigboxDashboardQueueKind {

	/** Needs the user today: a decision somebody waits for, something that stops selling. */
	const URGENCY_TODAY = 'today';

	/** Wants attention this week. */
	const URGENCY_WEEK = 'week';

	/** Tips and things that can wait. */
	const URGENCY_LATER = 'later';

	/** The filter tabs an item can belong to. A store's kind may name one of these or a tab of its own. */
	const TAB_SALES = 'sales';
	const TAB_ACCOUNTS = 'accounts';
	const TAB_STORE = 'store';

	/** @var string The key the registry found the kind under (its file name) */
	public $key = '';

	/**
	 * @return int Where the kind's items stand within an urgency (lower first). The component's kinds use steps of 10.
	 */
	public function getOrdering() {
		return 100;
	}

	/**
	 * @return object[] The items for the signed-in user - newItem() objects. Nothing for a user who may not act on them.
	 */
	abstract public function getItems();

	/**
	 * A new item with every field the queue reads.
	 *
	 *   key            unique in the queue, also the row's data-queue-item
	 *   kind           the kind's key (data-queue-kind)
	 *   tab            sales | accounts | store (or a store's own tab key)
	 *   urgency        today | week | later
	 *   tone           critical | warning | info - the dot in front of the row
	 *   label          what kind of thing it is, in a word or two ("Orders", "Account requests")
	 *   meta           a short line beside the label: how old, how many ("oldest 3 days")
	 *   title          what waits, in a sentence
	 *   subtitle       one line more (amounts, names)
	 *   count          how many things the row stands for (for the counts; 1 for a single thing)
	 *   actionLabel    the row's button
	 *   actionUrl      where it goes
	 *   actionPrimary  whether the button is the primary one (a decision to take today)
	 *   actionAttributes  extra attributes for the button, attribute => value (e.g. data-cb-assistant-prompt)
	 *   detailPart     a template part of the dashboard view shown when the row opens ('' for none)
	 *   detail         what that part draws ($this->queueDetail)
	 *   expanded       whether the row starts open
	 *   cssClass       extra classes for the row (hooks of your own)
	 *
	 * @param string $key
	 * @return object
	 */
	public function newItem($key) {
		return (object) array(
			'key'              => $this->key.'-'.$key,
			'kind'             => $this->key,
			'tab'              => self::TAB_STORE,
			'urgency'          => self::URGENCY_WEEK,
			'tone'             => 'warning',
			'label'            => '',
			'meta'             => '',
			'title'            => '',
			'subtitle'         => '',
			'count'            => 1,
			'actionLabel'      => '',
			'actionUrl'        => '',
			'actionPrimary'    => false,
			'actionAttributes' => array(),
			'detailPart'       => '',
			'detail'           => null,
			'expanded'         => false,
			'cssClass'         => '',
		);
	}

	/**
	 * "today", "1 day ago", "12 days ago" - how long something waits, from a stored (normalized) time.
	 *
	 * @param string $storedTime
	 * @return string
	 */
	public static function getAge($storedTime) {

		if (empty($storedTime)) {
			return '';
		}

		try {
			$zone = new DateTimeZone(KenedoTimeHelper::$normalizedTimeZoneName ? KenedoTimeHelper::$normalizedTimeZoneName : 'UTC');
			$then = new DateTimeImmutable((string) $storedTime, $zone);
			$days = (int) floor((time() - $then->getTimestamp()) / 86400);
		}
		catch (Exception $e) {
			return '';
		}

		if ($days <= 0) {
			return KText::_('DASHBOARD_QUEUE_AGE_TODAY', 'since today');
		}

		if ($days === 1) {
			return KText::_('DASHBOARD_QUEUE_AGE_ONE_DAY', 'waiting 1 day');
		}

		return sprintf(KText::_('DASHBOARD_QUEUE_AGE_DAYS', 'waiting %d days'), $days);
	}

	/**
	 * An amount in the base currency, with its symbol.
	 *
	 * @param float $value
	 * @return string
	 */
	public static function formatMoney($value) {
		return ConfigboxCurrencyHelper::getFormattedWithSymbol((float) $value, ConfigboxCurrencyHelper::getBaseCurrency()->symbol, 0);
	}

}
