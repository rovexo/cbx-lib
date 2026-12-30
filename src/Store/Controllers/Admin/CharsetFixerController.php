<?php

namespace Rovexo\CbxCore\Store\Controllers\Admin;

use ConfigboxApiResponse;
use ConfigboxUpdateHelper;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Logging\Log as KLog;
use Rovexo\CbxCore\Framework\Mvc\Controller as KenedoController;
use Rovexo\CbxCore\Framework\Mvc\View as KenedoView;
use Rovexo\CbxCore\Store\Controllers\Admin\CharsetFixerController as ConfigboxControllerAdmincharsetfixer;
use Throwable;

use function array_values;
use function count;
use function header;
use function ob_clean;

/**
 * Backend page + AJAX endpoints that convert ConfigBox tables to the target charset/collation
 * (ConfigboxUpdateHelper::TARGET_COLLATION). The dashboard health check links here.
 *
 * The conversion runs ONE table per AJAX request (convertNext), so no single request approaches the
 * assumed 60s CDN timeout - even a large table's ALTER is one bounded request. The client (see
 * assets/javascript/charsetfixer.js, via the reusable configbox/poller) drives the loop and the
 * progress bar. If a request does time out, the ALTER keeps running server-side and the next poll
 * simply sees that table already conforming and moves on, so the job is self-healing.
 */
#[LegacyName('ConfigboxControllerAdmincharsetfixer')]
class CharsetFixerController extends KenedoController {

	/** The short name: in addresses, permissions, template folders. It does not change with the name of the class. */
	public const SLUG = 'admincharsetfixer';

	/**
	 * Request guards that differ from what the task names say (KenedoController::getRequestGuard()).
	 * Converting the next table changes the database.
	 *
	 * @return string[]
	 */
	protected function getTaskGuards() {
		return array(
			'convertNext' => KenedoController::GUARD_FORM,
		);
	}

	/**
	 * No KenedoModel backs this page - the view reads ConfigboxUpdateHelper directly and the tasks do
	 * their own work. getDefaultModel() is abstract on KenedoController, so implement it as NULL.
	 */
	protected function getDefaultModel() {
		return NULL;
	}

	protected function getDefaultView() {
		return KenedoView::getView('ConfigboxViewAdmincharsetfixer');
	}

	protected function getDefaultViewList() {
		return NULL;
	}

	protected function getDefaultViewForm() {
		return NULL;
	}

	/**
	 * AJAX: current conversion status. totalTables = all CBX tables (for context), remaining = how
	 * many are still not on the target collation, tables = their names.
	 */
	function getStatus() {

		$this->isAuthorized() or $this->abortUnauthorized();

		$remaining = ConfigboxUpdateHelper::getNonConformingCharsetTables();

		$this->sendJson(array(
			'targetCollation' => ConfigboxUpdateHelper::TARGET_COLLATION,
			'totalTables' => count(ConfigboxUpdateHelper::getCbxTableNames()),
			'remaining' => count($remaining),
			'tables' => array_values($remaining),
		));

	}

	/**
	 * AJAX: convert the FIRST still-non-conforming table, then report the new remaining count. The
	 * client owns the initial total and derives "done" from (initialTotal - remaining), so this stays
	 * correct across timeouts/retries. Returns done=true when nothing is left.
	 */
	function convertNext() {

		$this->isAuthorized() or $this->abortUnauthorized();

		$remaining = ConfigboxUpdateHelper::getNonConformingCharsetTables();

		if (count($remaining) === 0) {
			$this->sendJson(array('done' => true, 'converted' => null, 'remaining' => 0));
			return;
		}

		$table = $remaining[0];

		try {
			ConfigboxUpdateHelper::convertTableToTargetCharset($table);
		}
		catch (Throwable $e) {
			KLog::log('Charset fixer: converting "'.$table.'" FAILED: '.$e->getMessage(), 'charset_fixer');
			$this->sendJson(array('done' => false, 'converted' => null, 'error' => $e->getMessage(), 'table' => $table));
			return;
		}

		$remainingAfter = ConfigboxUpdateHelper::getNonConformingCharsetTables();

		$this->sendJson(array(
			'done' => (count($remainingAfter) === 0),
			'converted' => $table,
			'remaining' => count($remainingAfter),
		));

	}

	/**
	 * Sends a progress payload in the standard envelope.
	 *
	 * Kept as a local helper because both tasks report the same shape, but it goes through
	 * ConfigboxApiResponse now rather than echoing a bare object - so the poller reads `data` like
	 * every other caller, and a failure here would look like a failure everywhere else.
	 *
	 * @param array $payload
	 * @return void
	 */
	protected function sendJson($payload) {
		ob_clean();
		header('Cache-Control: no-cache, must-revalidate');
		ConfigboxApiResponse::ok($payload)->send();
	}

}
