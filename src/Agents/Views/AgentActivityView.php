<?php

namespace Rovexo\CbxCore\Agents\Views;

use ConfigboxAgentLogHelper;
use ConfigboxCommerce2Territory;
use ConfigboxPeriodPickerHelper;
use KenedoPlatform;
use KRequest;
use Rovexo\CbxCore\Agents\Views\AgentActivityView as ConfigboxViewAgentactivity;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Http\Link as KLink;
use Rovexo\CbxCore\Framework\Mvc\View as KenedoView;
use Rovexo\CbxCore\Framework\Texts\Text as KText;
use Rovexo\CbxCore\Framework\Time\Times as KenedoTimeHelper;

use function array_flip;
use function array_intersect_key;
use function array_keys;
use function array_merge;
use function count;
use function end;
use function explode;
use function max;
use function preg_replace;
use function sprintf;
use function substr;
use function trim;
use function ucfirst;

/**
 * ConfigboxViewAgentactivity — the back office's "Agent activity": what AI assistants did in this
 * store, grouped by day (the newest day first, a day in the order it happened), with the filters an operator asks with - when, what (the
 * "Show" menu of categories, and "Notable only"), how it ended, who, which agents, about which
 * document, and words.
 *
 * The page comes with the first entries; assets/javascript/agentActivity.js asks the controller's
 * `entries` task for the list again when a filter changes, and for the next ones on "Show more".
 * The same list (tmpl/entries.php) is what a customer sees of their own in their account.
 *
 * @see ConfigboxAgentLogHelper
 */
#[LegacyName('ConfigboxViewAgentactivity')]
class AgentActivityView extends KenedoView {

	/** The short name: in addresses, permissions, template folders. It does not change with the name of the class. */
	public const SLUG = 'agentactivity';

	public $usesAdminFrame = true;

	public $component = 'com_configbox';
	public $controllerName = 'agentactivity';

	/** @var array The filters in effect - ConfigboxAgentLogHelper::cleanFilters() */
	public $filters = array();

	/** @var object[] The entries on show */
	public $rows = array();

	/** @var int How many there are with these filters */
	public $total = 0;

	/** @var int How many came before the ones on show */
	public $offset = 0;

	/** @var string The entries, rendered */
	public $entriesHtml = '';

	/** @var string The day the last entry on show belongs to (Y-m-d) */
	public $lastDay = '';

	/** @var string How a chosen range of days reads on the picker's Custom button; empty otherwise */
	public $periodLabel = '';

	/** @var string The period picker */
	public $periodPickerHtml = '';

	/** @var string The "Show" menu (the categories) */
	public $showMenuHtml = '';

	/** @var string The "Agents" menu (the connections); empty when there is none */
	public $agentsMenuHtml = '';

	/** @var bool Whether what is shown differs from what an untouched list shows - "Clear filters" */
	public $isFiltered = false;

	/** @var string[] outcome => label */
	public $outcomeChoices = array();

	/** @var string[] actor key => name */
	public $actorChoices = array();

	/** @var string[] actor key => a second line (a company's partner code and town) */
	public $actorDetails = array();

	/** @var string[] connection key => name - the "Agents" menu's choices */
	public $connectionChoices = array();

	/** @var string What the subject filter is about, readable ("Quote Q-000001"); empty without one */
	public $subjectLabel = '';

	/** @var string The chip of a "what led to this quote / order" link; empty without one */
	public $ledToText = '';

	/** @var int What the store records: 1, 2 or 3 */
	public $recordedLevel = 2;

	/** @var string What the store records, in words */
	public $recordedLevelText = '';

	/** @var int Days entries are kept; 0 = for good */
	public $retentionDays = 0;

	public $urlEntries = '';

	/** @var bool Whether the list was opened by a link about one thing - its choices are not remembered */
	public $isLink = false;
	public $urlSettings = '';
	public $urlSelf = '';

	function getDefaultModel() {
		return NULL;
	}

	function getPageTitle() {
		return KText::_('AGENTLOG_TITLE', 'Agent activity');
	}

	function getViewCssClasses() {
		$classes = parent::getViewCssClasses();
		$classes[] = 'cb-agentlog-view';
		return $classes;
	}

	function getStyleSheetUrls() {
		$urls = parent::getStyleSheetUrls();
		$urls[] = ConfigboxPeriodPickerHelper::getStyleSheetUrl();
		$urls[] = KenedoPlatform::p()->getUrlAssets().'/css/agent-activity.css';
		return $urls;
	}

	function getJsInitCallsEach() {
		$calls = parent::getJsInitCallsEach();
		$calls[] = 'configbox/agentActivity::initEach';
		return $calls;
	}

	/** @return string "12 of 240 entries" */
	function getCountText() {

		$shown = $this->offset + count($this->rows);

		if ($this->total === 0) {
			return '';
		}

		if ($this->total === 1) {
			return KText::_('AGENTLOG_COUNT_ONE', 'One entry');
		}

		if ($shown >= $this->total) {
			return sprintf(KText::_('AGENTLOG_COUNT_ALL', '%s entries'), $this->total);
		}

		return sprintf(KText::_('AGENTLOG_COUNT_SOME', '%1$s of %2$s entries'), $shown, $this->total);
	}

	function prepareTemplateVars() {

		$this->addViewCssClasses();

		$choices = ConfigboxAgentLogHelper::resolveChoices('agentactivity', 'admin');

		$this->isLink = $choices['isLink'] || KRequest::getString('transient', '') === '1';

		$this->filters = ConfigboxAgentLogHelper::cleanFilters(array(
			'period'     => KRequest::getString('period', ''),
			'show'       => ConfigboxAgentLogHelper::encodeCategories($choices['show']),
			'notable'    => $choices['notable'],
			'agents'     => $choices['agents'],
			'level'      => KRequest::getInt('level', 0),
			'outcome'    => KRequest::getString('outcome', ''),
			'kind'       => KRequest::getString('kind', ''),
			'tool'       => KRequest::getString('tool', ''),
			'actor'      => KRequest::getString('actor', ''),
			'connection' => KRequest::getString('connection', ''),
			'subject'    => KRequest::getString('subject', ''),
			'ledto'      => KRequest::getString('ledto', ''),
			'q'          => KRequest::getString('q', ''),
		));

		// One connection, as a link names it (an agent's session), is the "Agents" menu with one ticked.
		if ($this->filters['connection'] !== '') {
			$this->filters['agents'] = array($this->filters['connection']);
			$this->filters['connection'] = '';
		}

		$this->offset = max(0, KRequest::getInt('offset', 0));

		$range = ConfigboxPeriodPickerHelper::parseRange($this->filters['period']);
		$this->periodLabel = $range ? ConfigboxPeriodPickerHelper::getRangeLabel($range[0], $range[1]) : '';

		$found = ConfigboxAgentLogHelper::find($this->filters, ConfigboxAgentLogHelper::PAGE_SIZE, $this->offset);

		$this->rows = $found['rows'];
		$this->total = $found['total'];

		if ($this->rows) {
			$last = end($this->rows);
			$this->lastDay = KenedoTimeHelper::getFormatted($last->occurred, 'Y-m-d');
		}

		$this->isFiltered = ConfigboxAgentLogHelper::isFiltered($this->filters, 'admin');
		$isFiltered = $this->isFiltered;

		$this->entriesHtml = ConfigboxAgentLogHelper::renderEntries($this->rows, array(
			'audience'  => 'admin',
			'lastDay'   => KRequest::getString('after_day', ''),
			'emptyText' => $isFiltered
				? KText::_('AGENTLOG_EMPTY_FILTERED', 'Nothing matches these filters.')
				: KText::_('AGENTLOG_EMPTY_ADMIN', 'No assistant has done anything yet that this store records. Entries appear here as soon as one does.'),
		));

		$this->recordedLevel = ConfigboxAgentLogHelper::getRecordedLevel();
		$this->retentionDays = ConfigboxAgentLogHelper::getRetentionDays();

		$recorded = ConfigboxAgentLogHelper::getRecordingLabels();
		$this->recordedLevelText = $recorded[$this->recordedLevel];

		$this->outcomeChoices = array('problems' => KText::_('AGENTLOG_OUTCOME_PROBLEMS', 'Refused or failed')) + ConfigboxAgentLogHelper::getOutcomeLabels();
		// The Company filter: the companies only. A link about one person (u:<id>) still filters by them -
		// they get a choice of their own below.
		$this->actorChoices = ConfigboxAgentLogHelper::getActors($this->filters['actor'], true);
		// Each company's partner code and town under its name (Tom Select's data-detail line).
		$this->actorDetails = ConfigboxAgentLogHelper::getActorDetails(array_keys($this->actorChoices));
		$this->connectionChoices = ConfigboxAgentLogHelper::getConnections(0, (array) $this->filters['agents']);

		// An agent a link names that has done nothing yet still gets its checkbox.
		foreach ((array) $this->filters['agents'] as $key) {
			if (!isset($this->connectionChoices[$key])) {
				// Not in the log yet: named by its token or its customer until it has done something.
				$this->connectionChoices[$key] = sprintf(KText::_('AGENTLOG_AGENT_UNNAMED', 'Agent %s'), '#'.preg_replace('/^.*:/', '', $key));
			}
		}

		$this->showMenuHtml = ConfigboxAgentLogHelper::renderShowMenu($this->filters['show'], 'admin');
		$this->agentsMenuHtml = $this->connectionChoices ? ConfigboxAgentLogHelper::renderAgentsMenu($this->connectionChoices, $this->filters['agents'], 'admin', ConfigboxAgentLogHelper::getConnectionActors(array_keys($this->connectionChoices))) : '';

		// A link from a record can name somebody or something the lists above do not hold (yet).
		if ($this->filters['actor'] !== '' && !isset($this->actorChoices[$this->filters['actor']])) {
			$this->actorChoices[$this->filters['actor']] = '#'.substr($this->filters['actor'], 2);
		}


		if ($this->filters['subject'] !== '') {

			list($type, $id) = explode(':', $this->filters['subject']);

			$types = array(
				'quote'         => KText::_('AGENTLOG_SUBJECT_QUOTE', 'Quote'),
				'order'         => KText::_('AGENTLOG_SUBJECT_ORDER', 'Order'),
				'shoporder'     => KText::_('AGENTLOG_SUBJECT_ORDER', 'Order'),
				'product'       => KText::_('AGENTLOG_SUBJECT_PRODUCT', 'Product'),
				'configuration' => KText::_('AGENTLOG_SUBJECT_CONFIGURATION', 'Configuration'),
				'cart'          => KText::_('AGENTLOG_SUBJECT_CART', 'Cart'),
				'customer'      => KText::_('AGENTLOG_SUBJECT_CUSTOMER', 'Customer'),
			);

			$label = '';

			foreach ($this->rows as $row) {
				if (ConfigboxAgentLogHelper::getSubjectLabel($row) !== '') {
					$label = ConfigboxAgentLogHelper::getSubjectLabel($row);
					break;
				}
			}

			$this->subjectLabel = trim((isset($types[$type]) ? $types[$type] : ucfirst($type)).' '.(($label !== '') ? $label : '#'.$id));
		}

		if ($this->filters['ledto'] !== '') {
			$this->ledToText = ConfigboxAgentLogHelper::getLedToChipText($this->filters['ledto']);
		}

		$shortcuts = ConfigboxCommerce2Territory::getPeriodShortcuts();
		$titles = ConfigboxCommerce2Territory::getPeriods();
		$offered = array_flip(array_merge(array('all'), array_keys(ConfigboxAgentLogHelper::getPeriodSeconds())));

		$this->periodPickerHtml = ConfigboxPeriodPickerHelper::render(array(
			'id'        => 'cb-agentlog-period',
			'class'     => 'cb-agentlog-period',
			'label'     => KText::_('AGENTLOG_FILTER_PERIOD', 'When'),
			'shortcuts' => array_intersect_key($shortcuts, $offered),
			'titles'    => array_intersect_key($titles, $offered),
			'active'    => ($this->filters['period'] === '') ? 'all' : $this->filters['period'],
		));

		$this->urlSelf = KLink::getRoute('index.php?option=com_configbox&controller=agentactivity', false);
		$this->urlEntries = KLink::getRoute('index.php?option=com_configbox&controller=agentactivity&task=entries&output_mode=view_only&format=raw', false);
		// The Settings screen with the assistants' group unfolded (KenedoPropertyGroupstart::isOpenedByRequest()).
		$this->urlSettings = KLink::getRoute('index.php?option=com_configbox&controller=adminconfig&open=agent_start', false);

	}

}
