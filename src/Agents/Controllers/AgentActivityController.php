<?php

namespace Rovexo\CbxCore\Agents\Controllers;

use ConfigboxAgentLogHelper;
use Rovexo\CbxCore\Agents\Controllers\AgentActivityController as ConfigboxControllerAgentactivity;
use Rovexo\CbxCore\Agents\Views\AgentActivityView as ConfigboxViewAgentactivity;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Mvc\Controller as KenedoController;
use Rovexo\CbxCore\Framework\Mvc\View as KenedoView;

use function count;

/**
 * ConfigboxControllerAgentactivity — the back office's "Agent activity": everything AI assistants
 * did in this store, as a list to read and to narrow. Read-only: an entry is a record of what
 * happened, so there is nothing to edit and nothing to delete by hand (the retention does that).
 *
 * @see ConfigboxAgentLogHelper
 * @see ConfigboxViewAgentactivity
 */
#[LegacyName('ConfigboxControllerAgentactivity')]
class AgentActivityController extends KenedoController {

	/** The short name: in addresses, permissions, template folders. It does not change with the name of the class. */
	public const SLUG = 'agentactivity';

	protected function getDefaultModel() {
		return NULL;
	}

	/**
	 * @return ConfigboxViewAgentactivity
	 */
	protected function getDefaultView() {
		return KenedoView::getView('ConfigboxViewAgentactivity');
	}

	protected function getDefaultViewList() {
		return NULL;
	}

	protected function getDefaultViewForm() {
		return NULL;
	}

	/**
	 * Back office, every task: the name carries no `admin` prefix.
	 *
	 * @param string $task
	 * @return bool
	 */
	protected function requiresBackOfficeAccess($task) {
		return true;
	}

	function display() {
		$this->wrapViewAndDisplay($this->getDefaultView());
	}

	/**
	 * The entries alone, as HTML - what the screen asks for when a filter changes or more are wanted.
	 * Answers JSON: html (the entries), total, shown (how many are on the screen then), lastDay.
	 */
	function entries() {

		$view = $this->getDefaultView();
		$view->prepareTemplateVars();

		$this->sendJsonResponse(array(
			'html'    => $view->entriesHtml,
			'total'   => $view->total,
			'shown'   => $view->offset + count($view->rows),
			'lastDay' => $view->lastDay,
			'summary' => $view->getCountText(),
			'periodLabel' => $view->periodLabel,
		));
	}

}
