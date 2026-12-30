<?php

namespace Rovexo\CbxCore\Customer\Controllers;

use ConfigboxGeocoder;
use ConfigboxPartnerLocator;
use ConfigboxRateLimitHelper;
use ConfigboxXhrFormHelper;
use Exception;
use KenedoPlatform;
use KRequest;
use Rovexo\CbxCore\Customer\Controllers\PartnerLocatorController as ConfigboxControllerPartnerlocator;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Errors\ValidationException as KenedoValidationException;
use Rovexo\CbxCore\Framework\Http\Routes as KenedoRouterHelper;
use Rovexo\CbxCore\Framework\Logging\Log as KLog;
use Rovexo\CbxCore\Framework\Mvc\Controller as KenedoController;
use Rovexo\CbxCore\Framework\Mvc\View as KenedoView;
use Rovexo\CbxCore\Framework\Texts\Text as KText;
use stdClass;

use function in_array;
use function trim;

/**
 * ConfigboxControllerPartnerlocator — the storefront's dealer locator (ConfigboxPartnerLocator).
 *
 *   display      the page: the listed sales partners, a map, the search and the contact form
 *   locate       where a country / postal code is (JSON) - the visitor's search
 *   reverse      the country and postal code at a point (JSON) - after the browser said where the visitor is
 *   sendMessage  a visitor's message to a partner (JSON; a POST with the page's form token)
 *
 * SWITCHED OFF IS NOT FOUND. Joomla renders a component view by its query string whether or not a
 * menu item points at it, so the switch is checked here, on every task: while the locator (or sales
 * partners) is off, the page and the tasks answer 404 - by a menu item, by the SEF word, and as
 * index.php?option=com_configbox&view=partnerlocator alike.
 *
 * Abuse: the JSON tasks are rate-limited per address (`locator_search`, `locator_contact` - see
 * ConfigboxRateLimitHelper::DEFAULTS); the message form carries a field people do not see and bots fill.
 */
#[LegacyName('ConfigboxControllerPartnerlocator')]
class PartnerLocatorController extends KenedoController {

	/** The short name: in addresses, permissions, template folders. It does not change with the name of the class. */
	public const SLUG = 'partnerlocator';

	protected function getDefaultModel() { return null; }
	protected function getDefaultView() { return null; }
	protected function getDefaultViewList() { return null; }
	protected function getDefaultViewForm() { return null; }

	/**
	 * Public: a visitor's page. What is shown is the public projection only
	 * (ConfigboxPartnerLocator::getPublicPartners()).
	 *
	 * @param string $task
	 * @return bool
	 */
	public function isAuthorized($task = '') {
		return true;
	}

	/**
	 * locate and reverse only read. sendMessage is GUARD_FORM by its name (a POST with the form token).
	 *
	 * @param string $task
	 * @return string
	 */
	public function getRequestGuard($task) {
		if (in_array($task, array('display', 'locate', 'reverse'), true)) {
			return KenedoController::GUARD_NONE;
		}
		return parent::getRequestGuard($task);
	}

	/**
	 * @return bool true when the locator is there; else the 404 is sent and false returned
	 */
	protected function isAvailable() {

		if (ConfigboxPartnerLocator::isEnabled()) {
			return true;
		}

		if (ConfigboxXhrFormHelper::isXhr()) {
			KenedoPlatform::p()->setResponseStatus(404);
			$this->sendJsonResponse(array('success' => false, 'errors' => array('Not found.'), 'data' => new stdClass()));
			return false;
		}

		// The host's own "page not found", as for any other address that is not there.
		throw new Exception(KText::_('LOCATOR_NOT_FOUND', 'Page not found'), 404);
	}

	function display() {

		if (!$this->isAvailable()) {
			return;
		}

		KenedoView::getView('ConfigboxViewPartnerlocator')->display();
	}

	/**
	 * Counts the request; answers 429 when there were too many.
	 *
	 * @param string $limit
	 * @return bool
	 */
	protected function withinLimit($limit) {

		$hit = ConfigboxRateLimitHelper::hit($limit);

		if ($hit['allowed']) {
			return true;
		}

		KenedoPlatform::p()->setResponseStatus(429);
		KenedoPlatform::p()->setResponseHeader('Retry-After', (string) $hit['retryAfter']);
		$this->sendJsonResponse(array(
			'success' => false,
			'errors' => array(KText::_('LOCATOR_TOO_MANY', 'That was a lot at once. Please wait a minute and try again.')),
			'data' => new stdClass(),
		));

		return false;
	}

	/**
	 * Where a postal code (or a country alone) is. Answers found: false when the service does not know
	 * it or there is none - the page then compares postal codes itself.
	 */
	function locate() {

		if (!$this->isAvailable() || !$this->withinLimit('locator_search')) {
			return;
		}

		$place = ConfigboxPartnerLocator::locate(KRequest::getString('country', ''), KRequest::getString('postal', ''));

		$this->sendJsonResponse(array(
			'success' => true,
			'errors' => array(),
			'data' => $place ? array('found' => true) + $place : array('found' => false),
		));
	}

	/**
	 * The country and postal code at the visitor's location (the browser's), to fill in the search.
	 */
	function reverse() {

		if (!$this->isAvailable() || !$this->withinLimit('locator_search')) {
			return;
		}

		$lat = KRequest::getString('lat', '');
		$lng = KRequest::getString('lng', '');

		$place = ConfigboxGeocoder::isValidPoint($lat, $lng) ? ConfigboxGeocoder::reverse((float) $lat, (float) $lng) : null;

		$this->sendJsonResponse(array(
			'success' => true,
			'errors' => array(),
			'data' => $place ? array('found' => true, 'countryCode' => $place['countryCode'], 'postalCode' => $place['postalCode'], 'place' => $place['place']) : array('found' => false),
		));
	}

	/**
	 * A visitor's message to a listed partner.
	 */
	function sendMessage() {

		if (!$this->isAvailable() || !$this->withinLimit('locator_contact')) {
			return;
		}

		$answerSent = array(
			'success' => true,
			'errors' => array(),
			'messages' => array(KText::_('LOCATOR_CONTACT_SENT', 'Thank you - your message is on its way. The sales partner will get back to you by e-mail.')),
			'data' => array('issues' => new stdClass()),
		);

		// A bot filled in the field nobody sees: it is told it worked, and nothing is sent.
		if (trim(KRequest::getString(ConfigboxPartnerLocator::HONEYPOT, '')) !== '') {
			KLog::log('Dealer locator: a message with the trap field filled in was dropped.', 'info');
			$this->sendJsonResponse($answerSent);
			return;
		}

		try {
			ConfigboxPartnerLocator::sendMessage(KRequest::getInt('partner_id', 0), array(
				'name' => KRequest::getString('name', ''),
				'email' => KRequest::getString('email', ''),
				'phone' => KRequest::getString('phone', ''),
				'postal' => KRequest::getString('postal', ''),
				'message' => KRequest::getVar('message', '', 'METHOD', 'string'),
			));
		}
		catch (KenedoValidationException $e) {
			KenedoPlatform::p()->setResponseStatus(422);
			$this->sendJsonResponse(ConfigboxXhrFormHelper::getRefusedAnswer($e->getMessage(), $e->getMessagesByField()));
			return;
		}

		$this->sendJsonResponse($answerSent);
	}

	/**
	 * With a menu item: its Itemid. Without: one word after the language's root, the same in every
	 * language ('dealer-locator'), read back by router.php.
	 *
	 * @param array $queryParameters
	 * @return string[]
	 */
	function getUrlSegments(&$queryParameters) {

		$langTag = (!empty($queryParameters['lang'])) ? $queryParameters['lang'] : KenedoPlatform::p()->getLanguageTag();

		$id = KenedoRouterHelper::getItemIdByLink(ConfigboxPartnerLocator::getLink(), $langTag);

		unset($queryParameters['view']);

		if ($id) {
			$queryParameters['Itemid'] = $id;
			return array();
		}

		return array(ConfigboxPartnerLocator::PATH_WORD);
	}

}
