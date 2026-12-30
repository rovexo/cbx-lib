<?php
defined('CB_VALID_ENTRY') or die();

use Rovexo\CbxCore\Access\Website\StaffPage;
use Rovexo\CbxCore\Cbx;
use Rovexo\CbxCore\Framework\Platform\Urls;

/**
 * The e-mails around agent use: a request (to the store, to the person, the decision) and an agent's
 * order that waits for the store (to the store, to the person, the decision).
 *
 * Built-in translated texts written as plain text and sent in the store's e-mail frame, never fatal - the rules of ConfigboxCommerce2PartnerMail,
 * whose sender, address building and test seam (`ConfigboxCommerce2PartnerMail::$dispatched`) these
 * mails share.
 */
class ConfigboxAgentAccessMail extends ConfigboxCommerce2PartnerMail {

	/** What onConfigboxCommerceBeforeMail calls these mails ($mail['type']) */
	const MAIL_TYPE = 'ai_agent';

	/**
	 * @param string $link A storefront page's link before routing.
	 * @return string Its absolute address, wherever the mail is sent from.
	 */
	public static function storefrontUrl($link) {
		return self::getStorefrontUrl($link);
	}

	/** @return string */
	protected static function shopName() {
		$shopData = ConfigboxStoreHelper::getStoreRecord();
		return ($shopData && !empty($shopData->shopname)) ? (string) $shopData->shopname : (string) KenedoPlatform::p()->getMailerFromName();
	}

	/**
	 * @param string $path The back office's address after index.php?option=com_configbox
	 * @return string '' where the back office's address is not known (see getApprovalsUrl())
	 */
	protected static function backOfficeUrl($path) {

		return Cbx::get(Urls::class)->getBackOfficeUrl('index.php?option=com_configbox'.$path);
	}

	/**
	 * @param string $what For the log.
	 * @param callable $send Sends; returns what the caller returns.
	 * @return mixed false when it threw
	 */
	protected static function guarded($what, $send) {
		try {
			return $send();
		}
		catch (Exception $e) {
			KLog::log('Sending the '.$what.' failed: '.$e->getMessage(), 'error');
			return false;
		}
	}

	/**
	 * @param string[] $recipients
	 * @param string   $subject
	 * @param string   $body
	 * @param array    $button The main action: array(url, label) - a button, the address small below it
	 * @return int How many went out.
	 */
	protected static function sendToAll(array $recipients, $subject, $body, array $button = array()) {

		$sent = 0;

		foreach ($recipients as $recipient) {
			if (self::send($recipient, $subject, trim(preg_replace("/\n{3,}/", "\n\n", $body)), array(), $button)) {
				$sent++;
			}
		}

		return $sent;
	}

	// --- Requests ---------------------------------------------------------------------------------

	public static function notifyStoreOfRequest($request) {

		return self::guarded('store notification about AI agent request '.(int) $request->id, function() use ($request) {

			$build = function($recipient) use ($request) {

			$intents = ConfigboxAgentAccess::getIntents();

			$lines = array(
				sprintf(KText::_('AGENT_MAIL_STORE_REQUEST_INTRO', '%s asks to use an AI agent in your shop.'), $request->display_name.(!empty($request->email) ? ' <'.$request->email.'>' : '')),
				'',
			);

			if (trim((string) $request->company_name) !== '') {
				$lines[] = KText::_('AGENT_REQUEST_FIELD_COMPANY', 'Company').': '.$request->company_name;
			}
			if (trim((string) $request->software) !== '') {
				$lines[] = KText::_('AGENT_REQUEST_FIELD_SOFTWARE', 'Which AI agent or software').': '.$request->software;
			}

			$lines[] = KText::_('AGENT_REQUEST_FIELD_INTENT', 'What it should be able to do').': '.(isset($intents[$request->intent]) ? $intents[$request->intent] : $request->intent);
			$lines[] = KText::_('AGENT_REQUEST_FIELD_PURPOSE', 'What they want to use it for').':';
			$lines[] = (string) $request->purpose;
			$lines[] = '';

			$url = Cbx::get(StaffPage::class)->getMailUrl($recipient, self::backOfficeUrl('&controller=companies&show=requests'));
			$lines[] = ($url !== '')
				? KText::_('AGENT_MAIL_STORE_REQUEST_DECIDE', 'Approve or decline the request here:')."\n".$url
				: KText::_('AGENT_MAIL_STORE_REQUEST_DECIDE_NO_LINK', 'Approve or decline the request in the back office under Account requests.');

			return $lines;
			};

			// The account's regional sales manager where the managers decide, the store's recipients
			// otherwise - one e-mail each, in their language and time zone.
			$manager = ConfigboxAgentAccess::getRequestManager((int) $request->cb_user_id);
			$managerAddresses = $manager ? self::parseAddresses((string) $manager->email) : array();
			$recipients = $managerAddresses ? array(ConfigboxApprovalRecipients::forAddress($managerAddresses[0])) : null;

			return ConfigboxApprovalRecipients::notify(ConfigboxApprovals::TYPE_AGENT_USE, function($recipient) use ($request, $build) {
				$lines = $build($recipient);
				$lines[] = '';
				$lines[] = ConfigboxApprovalRecipients::getMailFooter($recipient);
				return self::sendToAll(array($recipient->email), sprintf(KText::_('AGENT_MAIL_STORE_REQUEST_SUBJECT', 'AI agent use requested: %s'), $request->display_name), implode("\n", $lines)) > 0;
			}, $recipients);
		});
	}

	public static function confirmRequest($request) {

		return self::guarded('confirmation of AI agent request '.(int) $request->id, function() use ($request) {

			if (empty($request->email)) {
				return 0;
			}

			$values = array('{name}' => (string) $request->display_name, '{shop_name}' => self::shopName(), '{page_url}' => ConfigboxAgentAccess::getPageUrl());

			return self::sendToAll(array((string) $request->email),
				strtr(KText::_('AGENT_MAIL_REQUEST_RECEIVED_SUBJECT', 'Your request to use an AI agent at {shop_name}'), $values),
				ConfigboxMailHelper::fillPlaceholders(KText::_('AGENT_MAIL_REQUEST_RECEIVED_BODY', "Hello {name},\n\nwe have received your request to use an AI agent in our shop.\n\nWe will look at it and write to you as soon as it is decided. Until then there is nothing you need to do.\n\nYou can see your request here: {page_url}\n\nBest regards\n{shop_name}"), $values));
		});
	}

	public static function sendDecision($request) {

		return self::guarded('decision on AI agent request '.(int) $request->id, function() use ($request) {

			if (empty($request->email)) {
				return 0;
			}

			$values = array(
				'{name}'      => (string) $request->display_name,
				'{shop_name}' => self::shopName(),
				'{page_url}'  => ConfigboxAgentAccess::getPageUrl(),
				'{mcp_url}'   => ConfigboxAgentAccess::getMcpUrl(),
				'{message}'   => trim((string) $request->decision_note),
			);

			if ($request->status === ConfigboxAgentAccess::REQUEST_APPROVED) {
				$subject = KText::_('AGENT_MAIL_REQUEST_APPROVED_SUBJECT', 'You can now use an AI agent at {shop_name}');
				$body = KText::_('AGENT_MAIL_REQUEST_APPROVED_BODY', "Hello {name},\n\nyour account is enabled: you can now connect an AI assistant to our shop.\n\n{message}\n\nHow to connect it, step by step: {page_url}\nThe address your assistant needs: {mcp_url}\n\nBest regards\n{shop_name}");
			}
			else {
				$subject = KText::_('AGENT_MAIL_REQUEST_DECLINED_SUBJECT', 'About your request to use an AI agent at {shop_name}');
				$body = KText::_('AGENT_MAIL_REQUEST_DECLINED_BODY', "Hello {name},\n\nwe have looked at your request to use an AI agent in our shop and cannot approve it.\n\n{message}\n\nYour customer account is not affected by this.\n\nBest regards\n{shop_name}");
			}

			return self::sendToAll(array((string) $request->email), strtr($subject, $values), ConfigboxMailHelper::fillPlaceholders($body, $values));
		});
	}

	// --- An agent's order that waits for the store ----------------------------------------------------

	/**
	 * @param object $quote
	 * @return string[] placeholder => value
	 */
	protected static function orderValues($quote, $partyId) {

		$person = Commerce2QuoteService::projectParty((int) $partyId);

		return array(
			'{name}'      => $person ? (string) $person['name'] : '',
			'{email}'     => ($person && !empty($person['email'])) ? (string) $person['email'] : '',
			'{shop_name}' => self::shopName(),
			'{quote}'     => (string) $quote->quote_number,
			// As the quote shows it: in its currency, the store's number format ("€ 7,560.00")
			'{total}'     => cbdocprice((float) $quote->total_net, $quote),
			'{agent}'     => ConfigboxAgentAccess::getAgentLabel($quote),
			'{quote_url}' => self::getStorefrontUrl('index.php?option=com_configbox&controller=commerce2quotes&task=showQuote&quote_id='.(int) $quote->id),
			'{message}'   => isset($quote->store_approval_note) ? trim((string) $quote->store_approval_note) : '',
		);
	}

	public static function notifyStoreOfOrder($quote, $partyId) {

		return self::guarded('store notification about agent order '.(int) $quote->id, function() use ($quote, $partyId) {

			// One e-mail per person, in their language and time zone (the request's time in theirs).
			return ConfigboxApprovalRecipients::notify(ConfigboxApprovals::TYPE_AGENT_ORDER, function($recipient) use ($quote, $partyId) {

				$values = self::orderValues($quote, $partyId);
				$url = Cbx::get(StaffPage::class)->getMailUrl($recipient, self::backOfficeUrl('&controller=salesorders&show=agentorders'));

				$body = strtr(KText::_('AGENT_MAIL_STORE_ORDER_BODY', "The AI agent {agent} placed an order for {name}: quote {quote} over {total} net.\n\nIt is not an order yet. It waits until you approve or decline it."), $values)."\n\n"
					.(!empty($quote->store_approval_requested_at) ? ConfigboxCommerce2Mandate::describeRequest($quote->store_approval_requested_at)."\n\n" : '')
					.(($url !== '') ? KText::_('AGENT_MAIL_STORE_ORDER_DECIDE', 'Approve or decline it here:')."\n".$url : KText::_('AGENT_MAIL_STORE_ORDER_DECIDE_NO_LINK', 'Approve or decline it in the back office under Orders, Agent orders waiting for approval.'))
					."\n\n".ConfigboxApprovalRecipients::getMailFooter($recipient);

				return self::sendToAll(array($recipient->email), strtr(KText::_('AGENT_MAIL_STORE_ORDER_SUBJECT', 'An AI agent order waits for your approval: {quote}'), $values), $body,
					($url !== '') ? array($url, KText::_('MAIL_BUTTON_DECIDE', 'Approve or decline'), Cbx::get(StaffPage::class)->getMailLinkText($recipient)) : array()) > 0;
			});
		});
	}

	public static function tellPersonOrderWaits($quote, $partyId) {

		return self::guarded('notice about waiting agent order '.(int) $quote->id, function() use ($quote, $partyId) {

			$values = self::orderValues($quote, $partyId);

			if ($values['{email}'] === '') {
				return 0;
			}

			return self::sendToAll(array($values['{email}']),
				strtr(KText::_('AGENT_MAIL_ORDER_WAITS_SUBJECT', 'Your order {quote} waits for our approval'), $values),
				ConfigboxMailHelper::fillPlaceholders(KText::_('AGENT_MAIL_ORDER_WAITS_BODY', "Hello {name},\n\nyour AI agent {agent} placed an order with us: quote {quote} over {total} net.\n\nWe look at every order an AI agent places before we accept it. It is not ordered yet - we will write to you as soon as it is decided.\n\nYou can see it here: {quote_url}\n\nBest regards\n{shop_name}"), $values),
				array($values['{quote_url}'], KText::_('MAIL_BUTTON_VIEW_QUOTE', 'View the quote')));
		});
	}

	public static function tellPersonOrderDecided($quote, $partyId, $approved, $orderId) {

		return self::guarded('decision on agent order '.(int) $quote->id, function() use ($quote, $partyId, $approved, $orderId) {

			$values = self::orderValues($quote, $partyId);

			if ($values['{email}'] === '') {
				return 0;
			}

			if ($approved && !$orderId) {
				// Approved for somebody who pays first: the order follows the payment in the quote's checkout
				$values['{checkout_url}'] = self::getStorefrontUrl(Commerce2QuoteService::checkoutLink((int) $quote->id));
				$subject = KText::_('AGENT_MAIL_ORDER_APPROVED_CHECKOUT_SUBJECT', 'Your order {quote} is approved - please check it out');
				$button = array($values['{checkout_url}'], KText::_('MAIL_BUTTON_CHECKOUT', 'Check out'));
				$body = KText::_('AGENT_MAIL_ORDER_APPROVED_CHECKOUT_BODY', "Hello {name},\n\nwe have approved the order your AI agent {agent} placed: quote {quote} over {total} net. It is ordered once it is paid. Check out now, or let your agent do it: {checkout_url}\n\n{message}\n\nBest regards\n{shop_name}");
			}
			elseif ($approved && ConfigboxCommerce2OrderMail::takeOver((int) $orderId, (int) $partyId, 'agent', $values['{message}'])) {
				// The order's own e-mail says it was accepted, with the store's message - not two mails
				return 0;
			}
			elseif ($approved) {
				$values['{order_url}'] = self::getStorefrontUrl('index.php?option=com_configbox&controller=commerce2order&task=showOrder&order_id='.(int) $orderId);
				$subject = KText::_('AGENT_MAIL_ORDER_APPROVED_SUBJECT', 'Your order {quote} is accepted');
				$button = array($values['{order_url}'], KText::_('MAIL_BUTTON_VIEW_ORDER', 'View your order'));
				$body = KText::_('AGENT_MAIL_ORDER_APPROVED_BODY', "Hello {name},\n\nwe have accepted the order your AI agent {agent} placed: quote {quote} over {total} net. It is an order now.\n\n{message}\n\nYou find it here: {order_url}\n\nBest regards\n{shop_name}");
			}
			else {
				$subject = KText::_('AGENT_MAIL_ORDER_DECLINED_SUBJECT', 'About the order {quote} your AI agent placed');
				$button = array($values['{quote_url}'], KText::_('MAIL_BUTTON_VIEW_QUOTE', 'View the quote'));
				$body = KText::_('AGENT_MAIL_ORDER_DECLINED_BODY', "Hello {name},\n\nwe have looked at the order your AI agent {agent} placed - quote {quote} over {total} net - and do not accept it. Nothing was ordered.\n\n{message}\n\nThe quote is still in your account: {quote_url}\n\nBest regards\n{shop_name}");
			}

			return self::sendToAll(array($values['{email}']), strtr($subject, $values), ConfigboxMailHelper::fillPlaceholders($body, $values), $button);
		});
	}

}
