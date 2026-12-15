<?php
defined('CB_VALID_ENTRY') or die();

/**
 * HAND-OFF LINKS - an AI agent passes a configuration on to its person (cbx_shop_get_handoff_link).
 *
 * The agent works in the customer's cart over MCP; the person works in their browser, with a session of
 * their own. A hand-off link joins the two: it opens the configuration the agent prepared in the
 * person's browser, at the configurator, and says who prepared it.
 *
 *   a line of the cart      mode `edit`       opening reopens the line for editing (it is out of the
 *                                             cart while it is open, as with the cart's own Edit), and
 *                                             saving it there puts it back, changed
 *   a configuration that    mode `configure`  opening shows it in the configurator; the person adds it
 *   is not in the cart                        to their cart there, or leaves it
 *
 * A line of a cart that became a quote or an order is closed and cannot be handed off - the agent gets
 * the line cbx_shop_revise_quote or cbx_shop_copy_cart_line made instead.
 *
 * The link is a secret of 32 random bytes; only its SHA-256 is stored (#__cbx_agent_handoff). It works
 * for the account it was made for only - somebody signed out is sent to sign in and comes back, somebody
 * signed in as another account is turned away - and for VALIDITY_DAYS days. Making it and opening it are
 * both in the agent activity.
 */
class ConfigboxAgentHandoff {

	/** How long a link works. */
	const VALIDITY_DAYS = 7;

	const MODE_EDIT      = 'edit';
	const MODE_CONFIGURE = 'configure';

	/** Session key: cart position id => what the configurator page says about it. */
	const SESSION_KEY = 'agent_handoff';

	/**
	 * @param string $secret
	 * @return string
	 */
	public static function hash($secret) {
		return hash('sha256', (string) $secret);
	}

	/**
	 * The agent asks for a link to one of the customer's configurations.
	 *
	 * @param int    $cbUserId      The customer the agent acts for
	 * @param int    $positionId    The cart position
	 * @param string $connectionKey The acting connection
	 * @param int    $tokenId       The acting token
	 * @param string $agentName     What the customer calls the agent
	 * @return array url, expiresAt, mode, cartPositionId, product, note
	 * @throws Exception A position that is not the customer's, or whose cart is closed.
	 */
	public static function createLink($cbUserId, $positionId, $connectionKey, $tokenId, $agentName) {

		if (ConfigboxUpdateHelper::tableExists('#__cbx_agent_handoff') == false) {
			throw new Exception('Hand-off links are not set up in this store yet (its update to 3.8.98 has not run).');
		}

		$position = self::getPosition($positionId);

		if (!$position || (int) $position->user_id !== (int) $cbUserId) {
			throw new Exception('There is no configuration '.(int) $positionId.' in this customer\'s carts. Use the cart_position_id from cbx_shop_get_cart, cbx_shop_start_configuration or cbx_shop_copy_cart_line.');
		}

		if (self::isCartEditable((int) $position->cart_id) == false) {
			throw new Exception('Configuration '.(int) $positionId.' belongs to a cart that became a quote or an order, so it cannot be changed any more. Call cbx_shop_revise_quote (the quote\'s lines back in the cart) or cbx_shop_copy_cart_line (a copy in the current cart), then ask for a link to the line you get.');
		}

		$secret = ConfigboxApiTokenHelper::randomUrlToken(32);
		$now = KenedoTimeHelper::getFormattedOnly('now', 'datetime');
		$expires = gmdate('Y-m-d H:i:s', time() + self::VALIDITY_DAYS * 86400);
		$mode = ((int) $position->finished === 1) ? self::MODE_EDIT : self::MODE_CONFIGURE;

		$db = KenedoPlatform::getDb();
		$db->setPreparedQuery("INSERT INTO `#__cbx_agent_handoff` (`token_hash`, `cb_user_id`, `cart_position_id`, `mode`, `connection_key`, `token_id`, `agent_name`, `created_at`, `expires_at`)
			VALUES (:hash, :user, :position, :mode, :connection, :token, :name, :now, :expires)", array(
			'hash'       => self::hash($secret),
			'user'       => (int) $cbUserId,
			'position'   => (int) $positionId,
			'mode'       => $mode,
			'connection' => (string) $connectionKey,
			'token'      => (int) $tokenId,
			'name'       => mb_substr((string) $agentName, 0, ConfigboxAgentAccess::NAME_MAX_LENGTH),
			'now'        => $now,
			'expires'    => $expires,
		));
		$db->query();

		return array(
			'url'            => self::getUrl($secret),
			'expiresAt'      => str_replace(' ', 'T', $expires).'Z',
			'mode'           => $mode,
			'cartPositionId' => (int) $positionId,
			'product'        => (string) $position->product_title,
			'note'           => ($mode === self::MODE_EDIT)
				? 'Give the person this link. It opens this line of their cart in their browser for them to change; what they save there updates the line. While it is open there the line is out of the cart - they put it back by saving. It works for their account only and expires on '.$expires.' UTC.'
				: 'Give the person this link. It opens this configuration in their browser; they can change it and add it to their cart there. It works for their account only and expires on '.$expires.' UTC.',
		);
	}

	/**
	 * @param string $secret
	 * @return string The link's absolute address.
	 */
	public static function getUrl($secret) {
		return ConfigboxAgentAccessMail::storefrontUrl('index.php?option=com_configbox&controller=agenthandoff&task=open&t='.rawurlencode((string) $secret));
	}

	/**
	 * @param string $secret From the link
	 * @return object|null The link's row
	 */
	public static function getBySecret($secret) {

		$secret = (string) $secret;

		if ($secret === '' || strlen($secret) > 200 || ConfigboxUpdateHelper::tableExists('#__cbx_agent_handoff') == false) {
			return null;
		}

		$db = KenedoPlatform::getDb();
		$db->setPreparedQuery("SELECT * FROM `#__cbx_agent_handoff` WHERE `token_hash` = ?", array(self::hash($secret)));
		$row = $db->loadObject();

		return $row ? $row : null;
	}

	/**
	 * @param object $link
	 * @return bool Whether its time is up.
	 */
	public static function isExpired($link) {
		return (strtotime((string) $link->expires_at.' UTC') < time());
	}

	/**
	 * The position, with its cart's owner and its product's title.
	 *
	 * @param int $positionId
	 * @return object|null id, cart_id, prod_id, finished, user_id, product_title
	 */
	public static function getPosition($positionId) {

		if ((int) $positionId <= 0) {
			return null;
		}

		$db = KenedoPlatform::getDb();
		$db->setPreparedQuery("
			SELECT p.`id`, p.`cart_id`, p.`prod_id`, p.`finished`, c.`user_id`
			FROM `#__configbox_cart_positions` AS p
			LEFT JOIN `#__configbox_carts` AS c ON c.`id` = p.`cart_id`
			WHERE p.`id` = ?", array((int) $positionId));
		$position = $db->loadObject();

		if (!$position) {
			return null;
		}

		$product = KenedoModel::getModel('ConfigboxModelProduct')->getProduct((int) $position->prod_id);
		$position->product_title = $product ? (string) $product->title : '';
		$position->first_page_id = $product ? (int) $product->firstPageId : 0;

		return $position;
	}

	/**
	 * @param int $cartId
	 * @return bool Whether the cart's lines can still be changed (not a quote or an order yet).
	 */
	public static function isCartEditable($cartId) {

		// A cart that became a quote or an order is closed, whatever the legacy order status says.
		if (Commerce2FreezeService::getCartClosure((int) $cartId) !== null) {
			return false;
		}

		$cartDetails = KenedoModel::getModel('ConfigboxModelCart')->getCartDetails((int) $cartId);

		return ($cartDetails && ConfigboxPermissionHelper::isPermittedAction('editOrder', $cartDetails) == true);
	}

	/**
	 * The person opened the link, signed in as the account it is for: the browser's session is pointed
	 * at the configuration (reopening a cart line), the configurator page is told who prepared it, and
	 * the agent activity records it.
	 *
	 * @param object $link     The link's row
	 * @param object $position getPosition()
	 * @return string Where to send the browser: the configurator page.
	 */
	public static function open($link, $position) {

		$cartModel = KenedoModel::getModel('ConfigboxModelCart');
		$positionModel = KenedoModel::getModel('ConfigboxModelCartposition');

		// The browser's cart is not necessarily the one the agent worked in: point the session at the
		// position's cart and at the position (setId() remembers it as the one being configured).
		$cartModel->setSessionCartId((int) $position->cart_id);
		$positionModel->setId((int) $position->id);

		// A line of the cart: reopened, as the cart's own Edit does. Saving in the configurator puts it back.
		if ((int) $position->finished === 1) {
			$positionModel->editPosition((int) $position->id, array('finished' => 0));
		}

		$cartModel->forgetMemoizedData();

		$notices = (array) KSession::get(self::SESSION_KEY, array(), 'com_configbox');
		$notices[(int) $position->id] = array('name' => (string) $link->agent_name, 'mode' => (string) $link->mode);
		KSession::set(self::SESSION_KEY, $notices, 'com_configbox');

		$db = KenedoPlatform::getDb();
		$db->setPreparedQuery("UPDATE `#__cbx_agent_handoff` SET `opened_at` = COALESCE(`opened_at`, ?), `open_count` = `open_count` + 1 WHERE `id` = ?", array(KenedoTimeHelper::getFormattedOnly('now', 'datetime'), (int) $link->id));
		$db->query();

		ConfigboxAgentLogHelper::recordEvent('agent_handoff_opened', (int) $link->token_id, (int) $link->cb_user_id,
			array('product' => (string) $position->product_title),
			ConfigboxAgentLogHelper::SURFACE_ACCOUNT,
			array('type' => 'configuration', 'id' => (int) $position->id, 'label' => (string) $position->product_title)
		);

		$pageId = (int) $position->first_page_id;

		// The platform's page for configuring the product: on Joomla and WordPress ConfigBox's configurator
		// page, on Magento the product page the store sells it from (its configurator picks up the position
		// the session now points at, and the page's add-to-cart is Magento's). The bare configuratorpage
		// route there could not put the configuration into Magento's cart.
		return KenedoPlatform::p()->getConfiguratorPageUrl((int) $position->prod_id, $pageId);
	}

	/**
	 * What the configurator page says above a configuration an agent handed off.
	 *
	 * @param int $positionId The position the page shows
	 * @return array|null name (the agent's), mode (edit | configure); null when no agent handed it off
	 */
	public static function getNotice($positionId) {

		if ((int) $positionId <= 0) {
			return null;
		}

		$notices = (array) KSession::get(self::SESSION_KEY, array(), 'com_configbox');

		return isset($notices[(int) $positionId]) ? $notices[(int) $positionId] : null;
	}

}
