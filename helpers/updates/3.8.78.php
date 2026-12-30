<?php
require __DIR__.'/guard/older_cbx.php';
defined('CB_VALID_ENTRY') or die();

/**
 * Webhook events reorganized by resource (docs/technical/com_configbox_commerce_api.md §4): the
 * stored subscriptions get the new keys, so every webhook keeps hearing what it heard before.
 *
 * order.status_changed / order.paid / payment.state_changed / customer.registered were the classic
 * checkout's and become checkout_*; the plain order.* keys now mean Commerce orders. Re-running
 * right after a failure is harmless (a remapped list holds none of the old keys). It must NOT be
 * re-run once webhooks subscribe to the new Commerce order.status_changed / order.paid
 * keys: those would be remapped to checkout_* again. The runner applies a script
 * once, so only a hand re-run can do that. The delivery rows below are guarded by their envelope.
 */

$db = KenedoPlatform::getDb();

if (ConfigboxUpdateHelper::tableExists('#__configbox_webhooks')) {

	$renamed = array(
		'order.status_changed'           => array('checkout_order.status_changed'),
		'order.paid'                     => array('checkout_order.paid'),
		'payment.state_changed'          => array('checkout_payment.state_changed'),
		'customer.registered'            => array('checkout_customer.registered'),
		'quote.released'                 => array('quote.prices_released'),
		'partner.applied'                => array('account_request.created'),
		'partner.decided'                => array('account_request.decided', 'company.status_changed'),
		'customer.applied'               => array('account_request.created'),
		'customer.decided'               => array('account_request.decided'),
		'agent_access.requested'         => array('agent_request.created'),
		'agent_access.decided'           => array('agent_request.decided'),
		'agent_order.approval_requested' => array('quote.store_approval_requested'),
		'agent_order.approval_decided'   => array('quote.store_approval_decided'),
	);

	$db->setQuery("SELECT `id`, `events` FROM `#__configbox_webhooks`");
	$rows = $db->loadObjectList();

	foreach ((array) $rows as $row) {

		$keys = array_filter(array_map('trim', explode(',', (string) $row->events)));
		$new = array();

		foreach ($keys as $key) {
			foreach (isset($renamed[$key]) ? $renamed[$key] : array($key) as $mapped) {
				if (!in_array($mapped, $new, true)) {
					$new[] = $mapped;
				}
			}
		}

		$events = implode(',', $new);

		if ($events !== (string) $row->events) {
			$db->setPreparedQuery("UPDATE `#__configbox_webhooks` SET `events` = :events WHERE `id` = :id", array('events' => $events, 'id' => (int) $row->id));
			$db->query();
		}
	}

	// The delivery log names its event with the same keys: an old delivery of the classic checkout
	// would otherwise be listed as a Commerce order event. Only rows with the old envelope (no
	// "resourceType") are renamed, so a re-run leaves new deliveries of order.* alone. A key that
	// split in two keeps its first successor.
	if (ConfigboxUpdateHelper::tableExists('#__configbox_webhook_deliveries')) {
		foreach ($renamed as $old => $successors) {
			$db->setPreparedQuery(
				"UPDATE `#__configbox_webhook_deliveries` SET `event` = :new WHERE `event` = :old AND `payload` NOT LIKE :marker",
				array('new' => $successors[0], 'old' => $old, 'marker' => '%"resourceType"%')
			);
			$db->query();
		}
	}
}
