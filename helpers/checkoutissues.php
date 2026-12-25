<?php
defined('CB_VALID_ENTRY') or die();

/**
 * ConfigboxCheckoutIssues - selections of a cart that were fine when they were made and cannot be ordered any more.
 *
 * A cart can wait for weeks. A date in it then lies in the past, or before the earliest date a calendar question
 * allows by now. Or the store changed the product meanwhile: switched it off, switched a chosen answer off, made a
 * question required that the line leaves open, or added a rule that excludes a chosen answer. The rules engine looks
 * at a selection only when something in the configuration changes, so an untouched cart would be ordered as it is -
 * a switched-off product at its base price and without its configuration. This asks the product and every question
 * of the cart again - ConfigboxQuestion::getCheckoutIssue() - right before an order is made of it.
 *
 * Asked by: the cart page (a note on the line, with the way to the question), the Commerce checkout, the cart exit's
 * orders, the storefront MCP's cbx_shop_place_order, the classic cart's checkout and the return to a purchasing
 * system. Not by quote requests, and not when a quote is accepted: a quote is the store's offer, and what it holds
 * cannot be changed by the customer.
 *
 * A store steps in with getCheckoutIssue() of its own question type, or with the event onConfigBoxGetCheckoutIssues.
 *
 * @see ConfigboxQuestionCalendar::getCheckoutIssue()
 */
class ConfigboxCheckoutIssues {

	/**
	 * What stands against ordering this cart as it is.
	 *
	 * @param int $cartId
	 * @return array[] One per selection: positionId, productId, productTitle, pageId, questionId, questionTitle,
	 *                 selection, selectionText, message (why it cannot be ordered). A product that is switched off is
	 *                 one issue of its own, with questionId and pageId 0; a required question left open has selection ''.
	 */
	public static function getForCart($cartId) {

		$db = KenedoPlatform::getDb();
		$db->setPreparedQuery("SELECT `id` FROM `#__configbox_cart_positions` WHERE `cart_id` = :cart AND `finished` = '1' ORDER BY `id`", array('cart' => (int) $cartId));

		$issues = array();

		foreach ((array) $db->loadResultList() as $positionId) {
			$issues = array_merge($issues, static::getForPosition((int) $positionId));
		}

		// A store adds an issue of its own, or takes one out
		KenedoObserver::triggerEvent('onConfigBoxGetCheckoutIssues', array(&$issues, (int) $cartId));

		return $issues;
	}

	/**
	 * The same for one line of a cart.
	 *
	 * @param int $positionId
	 * @return array[] As getForCart()
	 */
	public static function getForPosition($positionId) {

		$positionModel = KenedoModel::getModel('ConfigboxModelCartposition');
		$previousId = $positionModel->getId();

		// Rules and calculated limits read the line the model stands on
		$positionModel->setId((int) $positionId, false);

		$issues = array();

		try {

			$configuration = ConfigboxConfiguration::getInstance((int) $positionId);
			$productId = (int) $configuration->getProductId();
			$product = KenedoModel::getModel('ConfigboxModelProduct')->getProduct($productId);
			$productTitle = $product ? (string) $product->title : '';

			// Switched off: nothing of it can be ordered, the line can only be removed
			if (!$product || (string) $product->published !== '1') {
				$issues[] = static::makeIssue($positionId, $productId, $productTitle, null, '', KText::_('CHECKOUT_ISSUE_PRODUCT_GONE', 'This product is no longer offered.'));
				return $issues;
			}

			foreach ($configuration->getSelections(false) as $questionId => $selection) {

				$question = ConfigboxQuestion::getQuestion($questionId);

				if (!$question || empty($question->published) || $question->isEmptySelection($selection) || $question->applies() == false) {
					continue;
				}

				$message = $question->getCheckoutIssue($selection);

				if ($message === '') {
					continue;
				}

				$issues[] = static::makeIssue($positionId, $productId, $productTitle, $question, $selection, $message);

			}

			// A question made required since, which the line leaves open
			foreach ($positionModel->getMissingSelections(NULL, (int) $positionId) as $missing) {
				$issues[] = static::makeIssue($positionId, $productId, $productTitle, ConfigboxQuestion::getQuestion($missing['id']), '', (string) $missing['message']);
			}

		}
		finally {
			$positionModel->setId($previousId, false);
		}

		return $issues;
	}

	/**
	 * @param int                    $positionId
	 * @param int                    $productId
	 * @param string                 $productTitle
	 * @param ConfigboxQuestion|null $question  null for the product itself
	 * @param string                 $selection '' where nothing is chosen
	 * @param string                 $message
	 * @return array One issue, as getForCart() describes it
	 */
	protected static function makeIssue($positionId, $productId, $productTitle, $question, $selection, $message) {

		$selectionText = '';

		// An answer that is switched off has no text any more - its number means nothing to a customer
		if ($question && (string) $selection !== '' && ($question->selectionIsAnswerId() == false || isset($question->answers[$selection]))) {
			$selectionText = html_entity_decode(strip_tags((string) $question->getOutputValue($selection)), ENT_QUOTES, 'UTF-8');
		}

		return array(
			'positionId'    => (int) $positionId,
			'productId'     => (int) $productId,
			'productTitle'  => (string) $productTitle,
			'pageId'        => $question ? (int) $question->page_id : 0,
			'questionId'    => $question ? (int) $question->id : 0,
			'questionTitle' => $question ? (string) $question->title : '',
			'selection'     => $selection,
			'selectionText' => $selectionText,
			'message'       => $message,
		);
	}

	/**
	 * What a customer reads whose order is refused because of them.
	 *
	 * @param array[] $issues As getForCart() answers
	 * @return string '' without issues
	 */
	public static function getSentence(array $issues) {

		if (count($issues) === 0) {
			return '';
		}

		$parts = array(KText::_('CHECKOUT_ISSUES_INTRO', 'Something in your cart can no longer be ordered as it is. Please change it first.'));

		foreach ($issues as $issue) {
			$parts[] = $issue['productTitle'].' – '.static::describe($issue);
		}

		return implode(' ', $parts);
	}

	/**
	 * One of them in words, without the product: "Pick-up (20/12/2026): The earliest date is 24/12/2026.", or the
	 * message alone for the product itself.
	 *
	 * @param array $issue
	 * @return string Plain text
	 */
	public static function describe(array $issue) {
		// The product itself: the message alone
		if ($issue['questionTitle'] === '') {
			return $issue['message'];
		}
		$selection = ($issue['selectionText'] !== '') ? ' ('.$issue['selectionText'].')' : '';
		return $issue['questionTitle'].$selection.': '.$issue['message'];
	}

}
