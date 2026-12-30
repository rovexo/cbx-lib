<?php

namespace Rovexo\CbxCore\Store\Views\Admin;

use CbSettings;
use ConfigboxTracking;
use DateTime;
use KRequest;
use KSession;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Http\Link as KLink;
use Rovexo\CbxCore\Framework\Mvc\Model as KenedoModel;
use Rovexo\CbxCore\Framework\Mvc\View as KenedoView;
use Rovexo\CbxCore\Framework\Mvc\ViewTools as KenedoViewHelper;
use Rovexo\CbxCore\Framework\Texts\Text as KText;
use Rovexo\CbxCore\Store\Models\TrackingEventsModel as ConfigboxModelTrackingevents;
use Rovexo\CbxCore\Store\Views\Admin\TrackingEventsView as ConfigboxViewAdmintrackingevents;
use Rovexo\CbxCore\Store\Views\Admin\TrackingTabsView as ConfigboxViewAdmintrackingtabs;

use function array_column;
use function array_diff_key;
use function array_filter;
use function array_intersect_key;
use function array_sum;
use function count;
use function http_build_query;
use function implode;
use function is_array;

/**
 * Conversion tracking > Events: the store's own record (ConfigboxTracking).
 * Parts: default (the list); above it notice (events that did not reach Google), filters (search, period, more filters),
 * activefilters (what is set, to take off one by one), summary (the steps by who sold); listempty, listfooter (showing
 * x-y of z, how long events are kept). JS: configbox/trackingEvents.
 */
#[LegacyName('ConfigboxViewAdmintrackingevents')]
class TrackingEventsView extends KenedoView {

	/** The short name: in addresses, permissions, template folders. It does not change with the name of the class. */
	public const SLUG = 'admintrackingevents';

	public $component = 'com_configbox';
	public $controllerName = 'admintrackingevents';

	const FILTER_SESSION_KEY = 'cbx_tracking_events_filters';

	/** @var array The filter panel's values (ConfigboxModelTrackingevents::cleanListFilters()) - part 'filters' */
	public $eventFilters = array();

	/** @var array[] The panel's choices, name => (value => label) - part 'filters' */
	public $filterChoices = array();

	/** @var array[] The filters in use: label, url (the list without it) - part 'activefilters' */
	public $activeFilters = array();

	/** @var array[] ConfigboxModelTrackingevents::getSummary(), empty when there is nothing to count - part 'summary' */
	public $summary = array();

	/** @var string[] event name => label, the summary's columns - part 'summary' */
	public $summarySteps = array();

	/** @var string What the numbers are about, e.g. "Last 30 days" - part 'summary' */
	public $periodText = '';

	/** @var int Events that did not reach Google and still can - part 'notice' */
	public $failedCount = 0;
	public $failedUntil = '';
	public $urlFailed = '';

	/** @var bool Whether the record holds anything, in whatever period - part 'listempty' */
	public $hasEvents = false;

	/** @var bool Whether the store's server reports to Google: then there is a state to filter by */
	public $serverSends = false;

	/** @var bool Whether events are tracked and recorded - part 'listempty' */
	public $isRecording = false;

	/** @var int Days events are kept, 0 for good - part 'listfooter' */
	public $retentionDays = 0;

	public $urlSettings = '';
	public $urlReset = '';
	public $urlAll = '';

	/** @return ConfigboxModelTrackingevents */
	function getDefaultModel() {
		return KenedoModel::getModel('ConfigboxModelTrackingevents');
	}

	function getPageTitle() {
		return KText::_('TRACKING_SETTINGS_GROUP', 'Conversion tracking');
	}

	function getJsInitCallsOnce() {
		$calls = parent::getJsInitCallsOnce();
		$calls[] = 'configbox/trackingEvents::initOnce';
		return $calls;
	}

	function getJsInitCallsEach() {
		$calls = parent::getJsInitCallsEach();
		$calls[] = 'configbox/trackingEvents::initEach';
		return $calls;
	}

	function hideListTableWhenEmpty($isFiltered) {
		return !$isFiltered;
	}

	/** `te[...]` with te_apply sets the panel, te_reset clears it; otherwise the values stay through paging and sorting. */
	protected function prepareTemplateVarsList() {

		if (KRequest::getInt('te_reset', 0) || KRequest::getInt('te_apply', 0)) {
			KenedoViewHelper::setState($this->getListInstanceKey().'.listing_start', 0);
		}
		if (KRequest::getInt('te_reset', 0)) {
			KSession::delete(self::FILTER_SESSION_KEY, 'com_configbox');
		}
		elseif (KRequest::getInt('te_apply', 0)) {
			KSession::set(self::FILTER_SESSION_KEY, ConfigboxModelTrackingevents::cleanListFilters((array) KRequest::getArray('te', array())), 'com_configbox');
		}

		$stored = KSession::get(self::FILTER_SESSION_KEY, array(), 'com_configbox');
		$this->eventFilters = ConfigboxModelTrackingevents::cleanListFilters(is_array($stored) ? $stored : array());
		$inUse = (ConfigboxModelTrackingevents::countActiveListFilters($this->eventFilters) > 0);

		$this->urlReset = KLink::getRoute('index.php?option=com_configbox&controller=admintrackingevents&te_reset=1', false);
		$this->urlAll = $this->getFilterUrl(array('period' => 'all'));
		$this->listFilterResetUrl = $inUse ? $this->urlReset : '';

		// Only this list's reads are filtered - opening an event never is
		ConfigboxModelTrackingevents::$listFilters = $this->eventFilters;
		try {
			parent::prepareTemplateVarsList();
		}
		finally {
			ConfigboxModelTrackingevents::$listFilters = null;
		}

		$this->hasEvents = ($this->listTotalCount > 0 || ConfigboxModelTrackingevents::hasEvents());
		$this->serverSends = (ConfigboxTracking::getGa4Sender() === ConfigboxTracking::SENDER_SERVER);
		$this->filterChoices = $this->getFilterChoices();
		$this->activeFilters = $this->getActiveFilters();
		$this->prepareSummary();
		$this->prepareNotice();
	}

	/**
	 * @param array $filters name => value
	 * @return string The list with these filters and no other
	 */
	public function getFilterUrl(array $filters) {
		$filters = array_filter($filters, function($value) { return (string) $value !== ''; });
		return KLink::getRoute('index.php?option=com_configbox&controller=admintrackingevents&te_apply=1'.($filters ? '&'.http_build_query(array('te' => $filters)) : ''), false);
	}

	/** @return array[] label, url. The search and a ready-made period have their fields on the page. */
	protected function getActiveFilters() {
		$prefixes = array(
			'who' => KText::_('TRACKING_LABEL_WHO', 'Who'),
			'group' => KText::_('GOOGLE_SETUP_DIM_CUSTOMER_GROUP', 'Customer group'),
			'channel' => KText::_('GOOGLE_SETUP_DIM_SALES_CHANNEL', 'Sold by'),
			'status' => KText::_('TRACKING_COLUMN_SENT', 'Google'),
			'from' => KText::_('TRACKING_FILTER_FROM', 'From'),
			'to' => KText::_('TRACKING_FILTER_TO', 'To'),
		);
		$out = array();
		foreach ($this->eventFilters as $name => $value) {
			if ($value === '' || $name === 'q' || $name === 'period') {
				continue;
			}
			$text = isset($this->filterChoices[$name][$value]) ? $this->filterChoices[$name][$value] : $value;
			if ($name === 'from' || $name === 'to') {
				$text = (new DateTime($value))->format(KText::_('KENEDO_DATEFORMAT_PHP_DATE', 'Y-m-d'));
			}
			$out[$name] = array(
				'label' => (isset($prefixes[$name]) ? $prefixes[$name].': ' : '').$text,
				'url' => $this->getFilterUrl(array_diff_key($this->eventFilters, array($name => 1) + (($name === 'from' || $name === 'to') ? array('period' => 1) : array()))),
			);
		}
		return $out;
	}

	protected function prepareSummary() {
		$summary = ConfigboxModelTrackingevents::getSummary($this->eventFilters);
		$total = 0;
		foreach ($summary as $line) {
			$total += array_sum($line['counts']);
		}
		$this->summary = $total ? $summary : array();

		$labels = ConfigboxModelTrackingevents::getEventLabels();
		$this->summarySteps = array();
		foreach (ConfigboxModelTrackingevents::getSummarySteps() as $name) {
			$this->summarySteps[$name] = isset($labels[$name]) ? $labels[$name] : $name;
		}

		$periods = ConfigboxModelTrackingevents::getPeriodLabels();
		$this->periodText = $periods[$this->eventFilters['period']];
		if ($this->eventFilters['period'] === ConfigboxModelTrackingevents::PERIOD_CUSTOM) {
			$dates = array_intersect_key($this->activeFilters, array('from' => 1, 'to' => 1));
			$this->periodText = implode(', ', array_column($dates, 'label'));
		}
	}

	/** @return string The list a number of the summary stands for */
	public function getSummaryUrl($channel, $event) {
		return $this->getFilterUrl(array('event' => $event, 'channel' => $channel) + array_intersect_key($this->eventFilters, array('period' => 1, 'from' => 1, 'to' => 1)));
	}

	protected function prepareNotice() {
		$failures = ConfigboxTracking::getSendableFailures();
		$this->failedCount = count($failures);
		if (!$failures) {
			return;
		}
		$this->failedUntil = ConfigboxTracking::getSendableUntil($failures[0]->created_at);
		$this->urlFailed = ($this->failedCount === 1)
			? KLink::getRoute('index.php?option=com_configbox&controller=admintrackingevents&task=edit&id='.(int) $failures[0]->id, false)
			: $this->getFilterUrl(array('status' => ConfigboxTracking::SEND_FAILED, 'period' => '7'));
	}

	/** @return array[] name => (value => label); who and channel from the properties, so a store's own choices show */
	protected function getFilterChoices() {
		$properties = $this->getDefaultModel()->getProperties();
		$status = ConfigboxModelTrackingevents::getStatusLabels();
		unset($status['sending'], $status['none']);
		return ConfigboxModelTrackingevents::getFilterChoices() + array(
			'who' => (array) $properties['buyer_role']->getPropertyDefinition('choices') + array('no_consent' => KText::_('TRACKING_NO_CONSENT', 'No consent')),
			'channel' => (array) $properties['sales_channel']->getPropertyDefinition('choices'),
			'status' => $status,
		);
	}

	function prepareTemplateVars() {
		parent::prepareTemplateVars();
		$settings = CbSettings::getInstance();
		$this->isRecording = (ConfigboxTracking::isEnabled() && $settings->get('tracking_log_enabled', '1') == '1');
		$this->retentionDays = (int) $settings->get('tracking_log_days', 180);
		$this->urlSettings = KLink::getRoute('index.php?option=com_configbox&controller=adminconfig&open=tracking_start', false);
		$this->contentAfterTitle = ConfigboxViewAdmintrackingtabs::render('admintrackingevents');
		foreach (array('notice', 'filters', 'activefilters', 'summary') as $part) {
			$this->contentAfterTitle .= $this->getViewOutput($part);
		}
	}

}
