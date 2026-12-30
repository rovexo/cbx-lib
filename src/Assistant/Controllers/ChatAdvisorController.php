<?php

namespace Rovexo\CbxCore\Assistant\Controllers;

use ConfigboxChatAdvisorHelper;
use ConfigboxChatCheckoutHelper;
use ConfigboxJsonResponse;
use ConfigboxViewHelper;
use Exception;
use KRequest;
use KSession;
use Rovexo\CbxCore\Assistant\Controllers\ChatAdvisorController as ConfigboxControllerChatadvisor;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Events\Observers as KenedoObserver;
use Rovexo\CbxCore\Framework\Logging\Log as KLog;
use Rovexo\CbxCore\Framework\Mvc\Controller as KenedoController;
use Rovexo\CbxCore\Framework\Mvc\Model as KenedoModel;
use Rovexo\CbxCore\Framework\Mvc\View as KenedoView;
use Rovexo\CbxCore\Framework\Texts\Text as KText;

use function array_filter;
use function array_values;
use function count;
use function is_array;
use function json_decode;
use function time;

/**
 * HTTP endpoint of the chat advisor: sendMessage, called by the panel
 * (assets/javascript/chatadvisor.js) through the cbx-api route, and getPagePanel for the website's pages.
 *
 * The visitor-facing surface is deliberately tiny: everything of substance (the Claude tool loop,
 * the product digest, the visitor-scope tools) lives in ConfigboxChatAdvisorHelper. This
 * controller validates the input shape, enforces that the visitor owns the cart position (the
 * same check every configuratorpage task makes), applies a small per-session rate limit, and
 * translates helper exceptions into a JSON error the panel can show.
 *
 * @see ConfigboxChatAdvisorHelper
 */
#[LegacyName('ConfigboxControllerChatadvisor')]
class ChatAdvisorController extends KenedoController {

	/** The short name: in addresses, permissions, template folders. It does not change with the name of the class. */
	public const SLUG = 'chatadvisor';

	/** Fallback lid on API spend when the store setting is empty; not a security boundary. */
	const RATE_LIMIT_MESSAGES = 60;

	protected function getDefaultModel() {
		return NULL;
	}

	protected function getDefaultView() {
		return NULL;
	}

	protected function getDefaultViewList() {
		return NULL;
	}

	protected function getDefaultViewForm() {
		return NULL;
	}

	/**
	 * Takes {cartPositionId, productId, messages[]} and answers {reply, stateChanged, addedToCart,
	 * cartChanged, redirectUrl}. `messages` is the panel's conversation, newest last, the new
	 * visitor message included - see ConfigboxChatAdvisorHelper::handleMessage() for shape and caps.
	 * On the checkout and the quote request it takes {cartId, quoteId, way, pageState} in place of the position and the
	 * product - see ConfigboxChatCheckoutHelper.
	 */
	function sendMessage() {

		try {

			// THE SURFACE IS READ FIRST, because it decides what the rest of this even requires.
			// The two assistants are separately enabled and the product finder has no binding at
			// all, so gating or demanding a cart position before knowing which surface this is
			// would refuse every product-finder message on a store that runs only that one.
			$surface = ConfigboxChatAdvisorHelper::normalizeSurface(KRequest::getString('surface', 'configurator'));

			if (!ConfigboxChatAdvisorHelper::isConfigured($surface)) {
				throw new Exception(KText::_('The chat advisor is not available on this site.'));
			}

			// "Ask visitors to agree before the first message": the panel sends consent=1 once the visitor
			// clicked "I agree" in the notice. Without it nothing reaches the AI provider.
			if ($this->consentIsMissing()) {
				echo ConfigboxJsonResponse::makeOne()
					->setSuccess(false)
					->setCustomData('errorCode', 'CONSENT_REQUIRED')
					->setFeedback(KText::_('AI_NOTICE_CONSENT_MISSING', 'Please agree to the note above the chat before sending a message.'))
					->toJson();
				return;
			}

			if (!$this->passesRateLimit()) {
				throw new Exception(KText::_('You have sent a lot of messages in a short time. Please wait a bit before continuing the conversation.'));
			}

			$isCheckout = ConfigboxChatCheckoutHelper::isCheckoutSurface($surface);
			$cartPositionId = KRequest::getInt('cartPositionId', 0);
			$productId = KRequest::getInt('productId', 0);

			// The product finder advises on the catalog and holds no tool that touches a
			// configuration, so it needs neither - and handleMessage() zeroes both for that surface
			// regardless of what arrived. The binding requirement and the ownership check below are
			// therefore asked only where they mean something.
			// The checkout and the quote request have a gate of their own (getPage(), below).
			if ($surface !== 'productlist' && !$isCheckout) {

				if (!$cartPositionId || !$productId) {
					throw new Exception('Missing cartPositionId or productId.');
				}

				// The one authorization that matters: the position must be the visitor's own. Every
				// tool call re-checks this server-side, but failing early gives a clean message.
				$positionModel = KenedoModel::getModel('ConfigboxModelCartposition');

				if ($positionModel->userOwnsPosition($cartPositionId) == false) {
					throw new Exception(KText::_('Cart position does not exist or does not belong to your user account.'));
				}

			}

			$messagesJson = KRequest::getString('messages', '[]');
			$messages = json_decode($messagesJson, true);

			if (!is_array($messages)) {
				throw new Exception('Parameter "messages" must be a JSON array.');
			}

			$pageUrl = KRequest::getString('pageUrl', '');
			$conversationRef = KRequest::getString('conversationRef', '');
			// What the host page said about itself (the panel's page-context attribute) - read for
			// the product finder, ignored by handleMessage() on the other surfaces.
			$pageContext = KRequest::getString('pageContext', '');

			if ($isCheckout) {
				// Whose cart or quote it is and whether they may use the page is checked in getPage()
				$page = ConfigboxChatCheckoutHelper::getPage($surface, KRequest::getInt('cartId', 0), KRequest::getInt('quoteId', 0), KRequest::getKeyword('way', ''));
				$result = ConfigboxChatCheckoutHelper::handleCheckoutMessage($page, $messages, json_decode(KRequest::getString('pageState', '{}'), true), $conversationRef);
			}
			else {
				$result = ConfigboxChatAdvisorHelper::handleMessage($cartPositionId, $productId, $messages, $pageUrl, $conversationRef, $surface, $pageContext);
			}

			echo ConfigboxJsonResponse::makeOne()
				->setSuccess(true)
				->setCustomData('reply', $result['reply'])
				->setCustomData('stateChanged', $result['stateChanged'])
				->setCustomData('addedToCart', $result['addedToCart'])
				->setCustomData('cartChanged', $result['cartChanged'])
				->setCustomData('positionRemoved', $result['positionRemoved'])
				->setCustomData('rebindCartPositionId', $result['rebindCartPositionId'])
				// THE TWO THE PANEL NAVIGATES ON. handleMessage() has always returned these and the
				// panel has always gated on them - `if (data.openedForEditing && data.redirectUrl)` -
				// but they were never put on the wire, so that branch could not fire and the one tool
				// whose whole job is to take the visitor back to the configurator never took them
				// anywhere. Watched it: "let me change the frame size" reopened the line (so it left
				// the cart) and left the visitor sitting on the cart page watching their bike vanish.
				//
				// It also cost them the conversation. With the navigation branch dead, the turn fell
				// through to the cartChanged reload below it, and a reopened line is by definition no
				// longer IN the cart - so the panel's stale-transcript check dropped the whole
				// conversation on the way back. One missing field, three symptoms.
				->setCustomData('openedForEditing', $result['openedForEditing'])
				->setCustomData('scrollQuestionId', $result['scrollQuestionId'])
				->setCustomData('redirectUrl', $result['redirectUrl'])
				->setCustomData('conversationRef', $result['conversationRef'])
				->setCustomData('uiCommands', $result['uiCommands'])
				->setCustomData('quickReplies', $result['quickReplies'])
				->toJson();

		}
		catch (Exception $e) {

			KLog::logException($e);

			echo ConfigboxJsonResponse::makeOne()
				->setSuccess(false)
				->setFeedback($e->getMessage())
				->toJson();

		}

	}

	/**
	 * The product finder's panel for a page that does not render it itself, its stylesheets, and the script that starts
	 * ConfigBox's JavaScript where the page has none (ConfigboxChatAdvisorHelper::getPageScript()).
	 * Nothing is sent to the AI provider.
	 */
	function getPagePanel() {

		if (ConfigboxChatAdvisorHelper::isConfigured('productlist') == false) {
			echo ConfigboxJsonResponse::makeOne()->setSuccess(false)->toJson();
			return;
		}

		$view = KenedoView::getView('ConfigboxViewChatadvisor')->setSurface('productlist');

		echo ConfigboxJsonResponse::makeOne()
			->setSuccess(true)
			->setCustomData('stylesheets', array_values($view->getOptimizedStylesheetUrls()))
			->setCustomData('html', $view->getViewOutput())
			->setCustomData('loader', ConfigboxViewHelper::getAmdLoaderJs(true))
			->toJson();

	}

	/**
	 * Whether the store wants the visitor's agreement before a message goes to the AI provider and this request
	 * does not carry it (`consent=1`, sent by the panel after "I agree"). A store's observer may decide otherwise:
	 * onConfigboxChatAdvisorConsent(&$missing, $surface) - e.g. to take the agreement from its own cookie banner.
	 *
	 * @return bool
	 */
	protected function consentIsMissing() {

		$settings = ConfigboxChatAdvisorHelper::getSettings();
		$missing = !empty($settings['askConsent']) && KRequest::getString('consent', '') !== '1';

		KenedoObserver::triggerEvent('onConfigboxChatAdvisorConsent', array(&$missing, KRequest::getString('surface', 'configurator')));

		return (bool) $missing;
	}

	/**
	 * A sliding-window counter in the visitor's session.
	 *
	 * @return bool Whether this message is still within the limit
	 */
	protected function passesRateLimit() {

		$now = time();

		$timestamps = KSession::get('chatadvisor_messages', array(), 'com_configbox');

		if (!is_array($timestamps)) {
			$timestamps = array();
		}

		$timestamps = array_values(array_filter($timestamps, function ($timestamp) use ($now) {
			return ($now - (int) $timestamp) < 3600;
		}));

		$settings = ConfigboxChatAdvisorHelper::getSettings();
		$limit = !empty($settings['rateLimit']) ? (int) $settings['rateLimit'] : self::RATE_LIMIT_MESSAGES;

		if (count($timestamps) >= $limit) {
			return false;
		}

		$timestamps[] = $now;

		KSession::set('chatadvisor_messages', $timestamps, 'com_configbox');

		return true;

	}

}
