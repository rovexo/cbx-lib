<?php
defined('CB_VALID_ENTRY') or die();

/**
 * A customer's connected AI assistants, and the customer-facing half of turning one off.
 *
 * WHAT THEY DID is not here any more: since 3.8.55 that is the agent activity log
 * (ConfigboxAgentLogHelper), which the back office reads as well. This class keeps the connections.
 *
 * WHY THIS EXISTS. Since 3.8.19 a customer can grant an agent a standing credential to shop as them.
 * Two questions follow immediately - "what has it done?" and "how do I stop it?" - and until now the
 * store could answer neither from the customer's side: the token row carries one `last_used`
 * timestamp, and revoking was an operator-only screen. The consent screen had to say "ask the store".
 *
 * WHY IT IS SEPARATE FROM ConfigboxApiTokenHelper. That helper is the OPERATOR's view: getTokens()
 * returns every token in the store and revoke() takes any id. Neither may be handed to a customer.
 * Everything here is scoped to one `cb_user_id` and takes it as an argument rather than reading the
 * session, so a caller cannot forget to scope it - see revokeForCustomer(), which refuses a token that
 * is not that customer's rather than trusting the id it was given.
 *
 * @see ConfigboxAgentLogHelper       what the connections did
 * @see helpers/apitokens.php       the tokens themselves, and the operator's view of them
 */
class ConfigboxApiActivityHelper {

	/**
	 * The customer's connected agents, newest first - ONE ROW PER CONNECTION, not per token.
	 *
	 * An assistant connected through the OAuth flow gets a new access token every hour, and each is a
	 * row of its own. Listed as they are, one assistant would fill the page with its renewals, each
	 * with a "Turn off" button that suggests the others stay on. So the tokens one client holds for
	 * this customer are shown as the one thing the customer knows: the newest token stands for the
	 * connection (its id is what "Turn off" posts, and its `revoked` says whether the connection is
	 * off - turning off revokes all of them, consenting again adds a live one), `created` is when the
	 * connection was first made and `last_used` when any of its tokens was last used. A token the
	 * store minted by hand has no client and stays a row of its own.
	 *
	 * Hashes are never selected, for the reason ConfigboxApiTokenHelper::getTokens() gives: a listing
	 * is the likeliest thing to end up in a screenshot or a support ticket.
	 *
	 * @param int $cbUserId
	 * @return object[] id, name, scopes, client_id, created, expires, last_used, revoked, self_named
	 */
	public static function getConnectionsForCustomer($cbUserId) {

		$cbUserId = (int) $cbUserId;

		if (!$cbUserId) {
			return array();
		}

		$db = KenedoPlatform::getDb();

		// The customer's own API keys (kind 'customer') have their own section - ConfigboxCustomerApiKeys.
		$db->setPreparedQuery("
			SELECT t.`id`, t.`name`, t.`scopes`, t.`client_id`, g.`created`, t.`expires`, g.`last_used`, t.`revoked`
			FROM `#__configbox_api_tokens` AS t
			JOIN (
				SELECT MAX(`id`) AS `id`, MIN(`created`) AS `created`, MAX(`last_used`) AS `last_used`
				FROM `#__configbox_api_tokens`
				WHERE `cb_user_id` = ? AND `kind` = ''
				GROUP BY CASE WHEN `client_id` = '' THEN CONCAT('token:', `id`) ELSE `client_id` END
			) AS g ON g.`id` = t.`id`
			ORDER BY t.`id` DESC",
			array($cbUserId)
		);

		$connections = (array) $db->loadObjectList();

		foreach ($connections as $connection) {
			// The name of a client that registered itself is whatever it sent. The page says so.
			$connection->self_named = ConfigboxOauthHelper::isSelfRegisteredClientId((string) $connection->client_id);
		}

		return $connections;
	}

	/**
	 * How many of the customer's agents are connected - the ones turned off (by the customer, their company or
	 * the store) are in getConnectionsForCustomer(), which lists them as off, and don't count here.
	 *
	 * @param int $cbUserId
	 * @return int
	 */
	public static function countActiveConnections($cbUserId) {
		return count(array_filter(self::getConnectionsForCustomer($cbUserId), function($connection) {
			return (int) $connection->revoked === 0;
		}));
	}

	/**
	 * Turns off one of THIS customer's agents.
	 *
	 * The ownership check is the whole point, and it is done here rather than by the caller: a cart
	 * position or a token is addressable by a small integer, so "revoke id 41" from a signed-in
	 * customer must never be able to reach somebody else's credential. Answers false rather than
	 * throwing on a foreign or unknown id - the customer gets one message either way, so the screen
	 * cannot be used to find out which token ids exist.
	 *
	 * TURNING OFF ENDS THE CONNECTION, not one token. The token is the handle the page has; what the
	 * customer means is the assistant. Revoking that one row left the refresh token that renews it -
	 * the assistant was back within the hour - and a machine client simply asked for the next token
	 * with its secret. So for a token the OAuth flow issued, everything the same client holds for this
	 * customer goes with it: see ConfigboxOauthHelper::endConnection(). The way back is a new consent
	 * by the customer (or, for a machine client, the store setting one up again).
	 *
	 * @param int $tokenId
	 * @param int $cbUserId The customer doing the revoking.
	 * @return bool Whether a token of theirs was revoked.
	 */
	public static function revokeForCustomer($tokenId, $cbUserId) {

		$tokenId  = (int) $tokenId;
		$cbUserId = (int) $cbUserId;

		if (!$tokenId || !$cbUserId) {
			return false;
		}

		$db = KenedoPlatform::getDb();

		// Scoped UPDATE rather than "read, compare, write": the ownership condition and the change are
		// one statement, so there is no window between the two and no way to skip the check.
		$db->setPreparedQuery("
			UPDATE `#__configbox_api_tokens`
			SET `revoked` = 1
			WHERE `id` = ? AND `cb_user_id` = ? AND `revoked` = 0",
			array($tokenId, $cbUserId)
		);

		$db->query();

		if ((int) $db->getAffectedRows() !== 1) {
			return false;
		}

		// Read with the same ownership condition as the UPDATE: the client id is taken from a row that
		// is this customer's, never from the request.
		$db->setPreparedQuery("SELECT `client_id` FROM `#__configbox_api_tokens` WHERE `id` = ? AND `cb_user_id` = ?", array($tokenId, $cbUserId));
		$clientId = (string) $db->loadResult();

		if ($clientId !== '') {
			ConfigboxOauthHelper::endConnection($clientId, $cbUserId);
		}

		ConfigboxAgentLogHelper::recordEvent('connection_revoked', $tokenId, $cbUserId);

		return true;
	}
}
