<?php
defined('CB_VALID_ENTRY') or die();

/**
 * ConfigboxRecommendationVendorSend - sends ONE recommendation to the software vendor, now, because a
 * person read it and pressed "Send to the software vendor" (3.8.290).
 *
 * While the automatic relay (`ai_vendor_relay`) is off, the vendor's recommendations wait in the list
 * for the supervisor or the account named to review them (ConfigboxRecommendationWorkflow). They edit
 * the text and take out what visitors said that should not leave the store, then send it. The press is
 * the consent for that one recommendation - the switch is not asked, the address it sends to is.
 *
 * It is the relay's own sending, not a second one: the same envelope, install identity, quote switch
 * (`ai_vendor_relay_verbatim`), per-row result and relay log (ConfigboxChatVendorRelayHelper's
 * protected parts, reached as a subclass). So the hub sees the same store, a later automatic send
 * replaces the same record there, and the list's relay status reads the same log.
 *
 * @see ConfigboxChatVendorRelayHelper
 * @see ConfigboxRecommendationWorkflow::sendToVendor()
 */
class ConfigboxRecommendationVendorSend extends ConfigboxChatVendorRelayHelper {

	/**
	 * @param int $id
	 * @return array{ok: bool, hubId: int|null, message: string, status: string}
	 */
	public static function sendOne($id) {

		$config = ConfigboxChatAdvisorHelper::getConfigRow();
		$base = isset($config->ai_vendor_relay_url) ? trim((string) $config->ai_vendor_relay_url) : '';

		if ($base === '') {
			return array('ok' => false, 'hubId' => null, 'status' => 'failed', 'message' => KText::_('RECOMMENDATION_VENDOR_NO_URL', 'No address to send to is set - see Settings › AI assistant › Vendor recommendations.'));
		}

		$urlProblem = self::checkUrl($base);

		if ($urlProblem !== null) {
			return array('ok' => false, 'hubId' => null, 'status' => 'failed', 'message' => $urlProblem);
		}

		$row = self::loadRow((int) $id);

		if (!$row) {
			return array('ok' => false, 'hubId' => null, 'status' => 'failed', 'message' => KText::_('RECOMMENDATION_NOT_FOUND', 'This recommendation does not exist.'));
		}

		// A changed identity re-stamps the vendor rows, as an automatic run would.
		self::adoptIdentity();

		$includeVerbatim = self::sendsVerbatim();
		$install = self::getInstallEnvelopePart();
		$batch = array('records' => array(self::buildRecord($row, $includeVerbatim)), 'rows' => array($row));

		$outcome = self::sendBatch(rtrim($base, '/').'/v1/recommendations', $install, $batch, $includeVerbatim);

		$db = KenedoPlatform::getDb();
		$db->setPreparedQuery("SELECT * FROM `#__configbox_chat_recommendation_relays` WHERE `recommendation_id` = :id", array('id' => (int) $id));
		$log = $db->loadObject();

		if ($outcome['sent'] > 0) {
			$hubId = ($log && $log->hub_id !== null) ? (int) $log->hub_id : null;
			return array('ok' => true, 'hubId' => $hubId, 'status' => 'sent',
				'message' => ($hubId !== null)
					? sprintf(KText::_('RECOMMENDATION_VENDOR_SENT_ID', 'The software vendor received it (their number %s).'), $hubId)
					: KText::_('RECOMMENDATION_VENDOR_SENT', 'The software vendor received it.'));
		}

		if ($outcome['rejected'] > 0) {
			return array('ok' => false, 'hubId' => null, 'status' => 'rejected',
				'message' => sprintf(KText::_('RECOMMENDATION_VENDOR_REJECTED', 'The software vendor did not take it: %s'), $log ? (string) $log->last_error : ''));
		}

		return array('ok' => false, 'hubId' => null, 'status' => 'failed',
			'message' => sprintf(KText::_('RECOMMENDATION_VENDOR_FAILED', 'It could not be sent - try again later. %s'), (string) $outcome['error']));
	}

	/**
	 * The row with its evidence (the newest ones, oldest first) and its visitor count, as the relay
	 * loads due rows.
	 *
	 * @param int $id
	 * @return object|null
	 */
	protected static function loadRow($id) {

		$db = KenedoPlatform::getDb();

		$db->setPreparedQuery("SELECT * FROM `#__configbox_chat_recommendations` WHERE `id` = :id AND `stakeholder` = 'vendor'", array('id' => (int) $id));
		$row = $db->loadObject();

		if (!$row) {
			return null;
		}

		$db->setPreparedQuery("SELECT * FROM `#__configbox_chat_recommendation_evidence` WHERE `recommendation_id` = :id ORDER BY `created_at` ASC, `id` ASC", array('id' => (int) $id));
		$row->evidence = (array) $db->loadObjectList();

		$db->setPreparedQuery("
		SELECT COUNT(DISTINCT c.`user_id`) FROM `#__configbox_chat_recommendation_evidence` e
		INNER JOIN `#__configbox_chat_conversations` c ON c.`id` = e.`conversation_id`
		WHERE e.`recommendation_id` = :id", array('id' => (int) $id));
		$visitors = (int) $db->loadResult();

		if ($visitors > 0) {
			$row->impactedVisitors = $visitors;
		}

		return $row;
	}

}
