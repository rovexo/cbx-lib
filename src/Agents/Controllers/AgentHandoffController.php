<?php

namespace Rovexo\CbxCore\Agents\Controllers;

use ConfigboxAgentHandoff;
use ConfigboxCommerce2Partner;
use ConfigboxUserHelper;
use KenedoPlatform;
use KRequest;
use Rovexo\CbxCore\Agents\Controllers\AgentHandoffController as ConfigboxControllerAgenthandoff;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Http\Link as KLink;
use Rovexo\CbxCore\Framework\Mvc\Controller as KenedoController;
use Rovexo\CbxCore\Framework\Texts\Text as KText;

use function method_exists;
use function rawurlencode;

/**
 * ConfigboxControllerAgenthandoff - where a hand-off link of an AI agent lands (task `open`).
 *
 * The link opens a configuration the agent prepared in the person's browser, for the account it was
 * made for only: somebody signed out is sent to sign in and comes back here, somebody signed in as
 * another account is told so. An expired or unknown link says so, and the person asks their agent for
 * a new one.
 *
 * @see ConfigboxAgentHandoff
 */
#[LegacyName('ConfigboxControllerAgenthandoff')]
class AgentHandoffController extends KenedoController {

	/** The short name: in addresses, permissions, template folders. It does not change with the name of the class. */
	public const SLUG = 'agenthandoff';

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

	function display() {
		$this->open();
	}

	/** The link. */
	function open() {

		$secret = KRequest::getString('t', '');
		$link = ConfigboxAgentHandoff::getBySecret($secret);

		if (!$link) {
			$this->turnAway(KText::_('AGENT_HANDOFF_UNKNOWN', 'This link does not work. Please ask your AI agent for a new one.'));
			return;
		}

		if (ConfigboxAgentHandoff::isExpired($link)) {
			$this->turnAway(KText::_('AGENT_HANDOFF_EXPIRED', 'This link has expired. Please ask your AI agent for a new one.'));
			return;
		}

		$cbUserId = $this->getCustomerId();

		// Signed out: sign in first, then on to the configuration.
		if ($cbUserId === 0) {
			KenedoPlatform::p()->sendSystemMessage(KText::_('AGENT_HANDOFF_SIGN_IN', 'Please sign in - your AI agent prepared a configuration for your account.'), 'notice');
			$this->setRedirect(ConfigboxCommerce2Partner::getLoginUrl('index.php?option=com_configbox&controller=agenthandoff&task=open&t='.rawurlencode($secret)));
			$this->redirect();
			return;
		}

		if ($cbUserId !== (int) $link->cb_user_id) {
			$this->turnAway(KText::_('AGENT_HANDOFF_OTHER_ACCOUNT', 'This link was made for another account. Please sign in with the account your AI agent works for.'));
			return;
		}

		$position = ConfigboxAgentHandoff::getPosition((int) $link->cart_position_id);

		if (!$position || (int) $position->user_id !== $cbUserId) {
			$this->turnAway(KText::_('AGENT_HANDOFF_GONE', 'This configuration is no longer there - it was removed from your cart. Please ask your AI agent for a new link.'));
			return;
		}

		if (ConfigboxAgentHandoff::isCartEditable((int) $position->cart_id) == false) {
			$this->turnAway(KText::_('AGENT_HANDOFF_CLOSED', 'This configuration became part of a quote or an order and cannot be changed any more. Please ask your AI agent for a new link.'));
			return;
		}

		$this->setRedirect(ConfigboxAgentHandoff::open($link, $position));
		$this->redirect();
	}

	/**
	 * @return int The signed-in customer's ConfigBox user id; 0 for a visitor.
	 */
	protected function getCustomerId() {

		if (KenedoPlatform::p()->isLoggedIn() == false) {
			return 0;
		}

		$user = ConfigboxUserHelper::getUser();

		return ($user && (int) $user->is_temporary === 0) ? (int) ConfigboxUserHelper::getUserId() : 0;
	}

	/**
	 * The link does not lead anywhere: the sentence, on the cart page.
	 *
	 * @param string $message
	 */
	protected function turnAway($message) {
		KenedoPlatform::p()->sendSystemMessage($message, 'warning');
		// A host that keeps the cart itself (Magento) has its own cart page; ConfigBox's would be empty there.
		$platform = KenedoPlatform::p();
		$hostCart = ($platform->hostOwnsCart() && method_exists($platform, 'getHostCartUrl')) ? (string) $platform->getHostCartUrl() : '';
		$this->setRedirect($hostCart !== '' ? $hostCart : KLink::getRoute('index.php?option=com_configbox&view=cart', false));
		$this->redirect();
	}

}
