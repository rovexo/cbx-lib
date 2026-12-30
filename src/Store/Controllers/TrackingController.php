<?php

namespace Rovexo\CbxCore\Store\Controllers;

use ConfigboxRateLimitHelper;
use ConfigboxTracking;
use KRequest;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Mvc\Controller as KenedoController;
use Rovexo\CbxCore\Store\Controllers\TrackingController as ConfigboxControllerTracking;

use function array_slice;
use function in_array;
use function is_array;
use function is_string;
use function json_decode;

/**
 * The storefront's side of conversion tracking (configbox/tracking):
 *
 *   context   who is in front of the page, and server events that wait for it
 *   collect   takes the events of a page: events = [{name, event_id, params}], page_url; and tag_manager, tag_manager_id:
 *             whether the page has Tag Manager (ConfigboxTracking::noteTagManager()); received = [event_id]: the waiting
 *             events of `context` the page has now
 *
 * Both return their answer as a response (Rovexo\CbxCore\Framework\Http\JsonResponse), in place of echoing it.
 *
 * Both are public. collect takes known names only and never says why it refused one; what an event claims about money
 * is marked as the browser's, and purchases cannot be reported here at all.
 */
#[LegacyName('ConfigboxControllerTracking')]
class TrackingController extends KenedoController {

	/** The short name: in addresses, permissions, template folders. It does not change with the name of the class. */
	public const SLUG = 'tracking';

	const MAX_EVENTS = 20;
	const MAX_RECEIVED = 100;

	protected function getDefaultModel() { return null; }
	protected function getDefaultView() { return null; }
	protected function getDefaultViewList() { return null; }
	protected function getDefaultViewForm() { return null; }

	public function isAuthorized($task = '') {
		return true;
	}

	/** Both change something (a sign-in noticed, a row), so neither is for other websites' pages. */
	public function getRequestGuard($task) {
		return in_array($task, array('context', 'collect'), true) ? KenedoController::GUARD_API : parent::getRequestGuard($task);
	}

	function context() {
		if (!ConfigboxTracking::isEnabled()) {
			return $this->getResponses()->json(array('data' => array('enabled' => false)));
		}
		ConfigboxTracking::noticeSignIn();
		return $this->getResponses()->json(array('data' => array(
			'enabled' => true,
			'context' => ConfigboxTracking::getBrowserContext(),
			'pending' => ConfigboxTracking::getPendingForBrowser(),
		)));
	}

	function collect() {

		$hit = ConfigboxRateLimitHelper::hit('tracking');
		if (!$hit['allowed']) {
			return $this->getResponses()
				->json(array('data' => array('accepted' => 0)), 429)
				->setHeader('Retry-After', (string) $hit['retryAfter']);
		}

		$events = json_decode((string) KRequest::getVar('events', ''), true);
		$pageUrl = (string) KRequest::getVar('page_url', '');
		$accepted = 0;

		foreach (array_slice(is_array($events) ? $events : array(), 0, self::MAX_EVENTS) as $event) {
			if (is_array($event) && isset($event['name'], $event['event_id']) && is_string($event['name']) && is_string($event['event_id'])) {
				$params = (isset($event['params']) && is_array($event['params'])) ? $event['params'] : array();
				$accepted += ConfigboxTracking::collect($event['name'], $event['event_id'], $params, $pageUrl) ? 1 : 0;
			}
		}

		$received = json_decode((string) KRequest::getVar('received', ''), true);
		if (is_array($received)) {
			ConfigboxTracking::confirmForBrowser(array_slice($received, 0, self::MAX_RECEIVED));
		}

		if (KRequest::getString('tag_manager', '') !== '') {
			ConfigboxTracking::noteTagManager(KRequest::getString('tag_manager', ''), KRequest::getString('tag_manager_id', ''));
		}

		return $this->getResponses()->json(array('data' => array('accepted' => $accepted)));
	}

}
