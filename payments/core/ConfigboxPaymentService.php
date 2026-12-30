<?php
defined('CB_VALID_ENTRY') or die();

/**
 * The one state-writer of the payments subsystem.
 *
 * Everything that changes a payment goes through here: creation, provider begin(), settlement from
 * any channel (return, webhook, poll, admin), and the order side-effect. Providers hand this class
 * FACTS (ConfigboxPaymentOutcome); this class decides what they mean — legal transitions, amount
 * verification, replay dedup — writes the row, appends the events, and fires the observers.
 *
 * @see docs/technical/com_configbox_payments.md §3, §5
 */
class ConfigboxPaymentService {

	/**
	 * Create the payment row and run the provider's begin().
	 *
	 * @param int    $orderId
	 * @param string $providerKey
	 * @return array {payment: object, step: ConfigboxPaymentStep}
	 * @throws Exception when the order or provider cannot be resolved
	 */
	public static function begin($orderId, $providerKey) {

		$provider = ConfigboxPaymentRegistry::getProvider($providerKey);
		$settings = ConfigboxPaymentRegistry::getSettingsForProvider($providerKey);

		// The offering already hides unconfigured providers (ConfigboxModelPayment), but a stored
		// selection can outlive a config change and a POST can name any method - refuse HERE, before
		// a ledger row exists, instead of failing inside the PSP call with whatever half-configured
		// settings produce. The checkout controller turns this into its clean start-failed answer.
		if ($provider->isConfigured($settings) == false) {
			throw new Exception('Payment provider "'.$providerKey.'" is not configured (order '.$orderId.'): '.$provider->getConfigurationProblem($settings));
		}

		$ctx = ConfigboxPaymentContext::forOrder($orderId, $settings);

		$db = KenedoPlatform::getDb();
		$now = KenedoTimeHelper::nowUtc();

		$row = new stdClass();
		$row->order_id = (int) $orderId;
		$row->provider = $provider->getKey();
		$row->flow = $provider->getFlow($settings);
		$row->state = ConfigboxPaymentState::CREATED;
		$row->amount_minor = $ctx->amountMinor;
		$row->currency = $ctx->currency;
		$row->test_mode = (int) $settings->get('test_mode', 1);
		$row->provider_ref = '';
		$row->transfer_reference = '';
		$row->created = $now;
		$row->updated = $now;
		$row->meta = json_encode(array('returnNonce' => bin2hex(random_bytes(16))));
		$db->insertObject('#__cbx_classic_payments', $row, 'id');

		$ctx->paymentId = (int) $row->id;

		// The URLs the provider stores at the PSP carry the payment id and the return nonce — the
		// nonce gates handleReturn/handleCancel, the provider_key routes the shared webhook.
		$meta = json_decode($row->meta, true);
		$ctx->returnUrl  = ConfigboxPaymentUrls::withParams($ctx->returnUrl,  array('payment_id' => $row->id, 'nonce' => $meta['returnNonce']));
		$ctx->cancelUrl  = ConfigboxPaymentUrls::withParams($ctx->cancelUrl,  array('payment_id' => $row->id, 'nonce' => $meta['returnNonce']));
		$ctx->webhookUrl = ConfigboxPaymentUrls::withParams($ctx->webhookUrl, array('provider_key' => $provider->getKey()));

		ConfigboxPaymentEvents::append($row->id, $orderId, 'checkout', 'created', '', ConfigboxPaymentState::CREATED,
			'Payment created for order '.$ctx->orderNumber.' ('.$ctx->currency.' '.$ctx->amountMinor.' minor, '.$provider->getKey().')');
		KenedoObserver::triggerEvent('onCbxPaymentCreated', array($row));

		$step = $provider->begin($ctx);

		ConfigboxPaymentEvents::append($row->id, $orderId, 'checkout', 'begin_'.$step->kind, '', '',
			($step->kind == 'fail') ? $step->message : 'Provider answered: '.$step->kind, $step->logPayload);

		if ($step->kind == 'fail') {
			self::transition($row->id, ConfigboxPaymentState::FAILED, 'checkout', $step->message);
		}
		else {
			if ($step->providerRef !== '') {
				$field = ($step->kind == 'instructions') ? 'transfer_reference' : 'provider_ref';
				$db->setPreparedQuery("UPDATE `#__cbx_classic_payments` SET `".$field."` = :ref, `updated` = :now WHERE `id` = :id",
					array('ref' => $step->providerRef, 'now' => $now, 'id' => $row->id));
				$db->query();
			}

			// Persist what the step needs re-rendered later: the payment-result page shows bank
			// instructions (or mounts the onsite fields) on every visit until the payment settles,
			// not only in the second the checkout happened to answer.
			$meta = json_decode($row->meta, true);
			if ($step->kind === 'instructions') {
				$meta['instructions'] = $step->instructions;
			}
			if ($step->kind === 'onsite') {
				$meta['clientConfig'] = $step->clientConfig;
			}
			if ($step->kind === 'post') {
				// The gateway's bridge endpoint renders these into the self-submitting form. The
				// token inside is the PSP's own short-lived, one-time page token - not a credential.
				$meta['bridge'] = array('action' => $step->url, 'fields' => $step->fields);
			}
			$db->setPreparedQuery("UPDATE `#__cbx_classic_payments` SET `meta` = :meta WHERE `id` = :id",
				array('meta' => json_encode($meta), 'id' => $row->id));
			$db->query();

			self::transition($row->id, ConfigboxPaymentState::PENDING, 'checkout', 'Awaiting '.$step->kind.' outcome');
		}

		return array('payment' => self::getPayment($row->id), 'step' => $step);

	}

	/**
	 * The no-customer backstop (docs §6, invariant 9): re-ask every pollable provider about its
	 * pending payments older than $minutes, and the Commerce checkout's providers about their open ones
	 * (ConfigboxCommerce2Provisional::settleOpen()) — the lost-return and undelivered-webhook recovery,
	 * runnable from cron via `configbox:payments:poll`. Outcomes go through applyOutcome like any
	 * other channel; a payment whose provider cannot poll is skipped (its webhook or the admin
	 * remains its path).
	 *
	 * @param int $minutes only payments last updated at least this long ago
	 * Every call leaves a run record (ConfigboxScheduledJobsHelper), which is how the back office
	 * tells whether the check is on a schedule: the console command and a platform's own scheduler
	 * count, a call somebody asked for does not.
	 *
	 * @param int $limit   safety cap per run
	 * @param string|null $trigger ConfigboxScheduledJobsHelper::TRIGGER_*; default: console on the command line, manual otherwise
	 * @return array[] one row per polled payment: {id, order_id, provider, from, to}
	 */
	public static function pollPending($minutes = 30, $limit = 50, $trigger = null) {

		$startedAt = ConfigboxScheduledJobsHelper::recordStart(ConfigboxScheduledJobsHelper::JOB_PAYMENTS_POLL, $trigger);

		$db = KenedoPlatform::getDb();
		$db->setPreparedQuery(
			"SELECT `id`, `provider`, `state` FROM `#__cbx_classic_payments`
			 WHERE `state` = :pending AND `updated` <= :cutoff ORDER BY `id` LIMIT ".(int) $limit,
			array('pending' => ConfigboxPaymentState::PENDING,
				'cutoff' => KenedoTimeHelper::nowUtc('Y-m-d H:i:s', time() - ((int) $minutes * 60))));
		$rows = (array) $db->loadObjectList();

		$results = array();

		foreach ($rows as $row) {
			try {
				$provider = ConfigboxPaymentRegistry::getProvider($row->provider);
				if ($provider->supportsPolling() == false) {
					continue;
				}
				$payment = self::getPayment($row->id);
				$settings = ConfigboxPaymentRegistry::getSettingsForProvider($row->provider);
				$outcome = $provider->poll($payment, $settings);
				$fresh = self::applyOutcome($row->id, $outcome, 'poll');
				$results[] = array(
					'id' => (int) $row->id, 'order_id' => (int) $fresh->order_id,
					'provider' => $row->provider, 'from' => $row->state, 'to' => $fresh->state,
				);
			}
			catch (Exception $e) {
				KLog::log('Payments poll sweep: payment '.$row->id.' errored: '.$e->getMessage(), 'error', '', 'payments');
			}
		}

		// The Commerce checkout's open payments: settled by their provider (ConfigboxCommerce2Provisional::settleOpen())
		try {
			$results = array_merge($results, ConfigboxCommerce2Provisional::settleOpen($minutes, $limit));
		}
		catch (Throwable $e) {
			KLog::log('Payments poll sweep: the Commerce payments could not be checked: '.$e->getMessage(), 'error');
		}

		ConfigboxScheduledJobsHelper::recordFinish(ConfigboxScheduledJobsHelper::JOB_PAYMENTS_POLL, $trigger, $startedAt, 'done', array(
			'polled'  => count($results),
			'changed' => count(array_filter($results, function ($row) { return $row['from'] !== $row['to']; })),
		));

		return $results;

	}

	/**
	 * Apply what a channel learned. THE choke point: legality, amount check, order side-effect.
	 *
	 * @param int    $paymentId
	 * @param ConfigboxPaymentOutcome $outcome
	 * @param string $actor  return|webhook|poll|admin
	 * @param string $dedupKey PSP event id for replay safety ('' = channel has none)
	 * @return object the fresh payment row
	 */
	public static function applyOutcome($paymentId, ConfigboxPaymentOutcome $outcome, $actor, $dedupKey = '') {

		$payment = self::getPayment($paymentId);

		// Replay safety by schema: the INSERT on the UNIQUE dedup key decides, not a read-then-act.
		if ($dedupKey !== '') {
			if (ConfigboxPaymentEvents::appendDeduped($paymentId, $payment->order_id, $actor, 'channel_report',
					$outcome->message, $outcome->logPayload, $dedupKey) == false) {
				ConfigboxPaymentEvents::append($paymentId, $payment->order_id, $actor, 'replay_ignored', '', '',
					'Duplicate delivery ignored (dedup key '.$dedupKey.')');
				return $payment;
			}
		}
		else {
			ConfigboxPaymentEvents::append($paymentId, $payment->order_id, $actor, 'channel_report',
				'', '', $outcome->message, $outcome->logPayload);
		}

		if ($outcome->state === '') {
			return $payment; // nothing learned; the report itself is on the timeline
		}

		// The amount check gates SETTLED only — a decline does not need its amount verified.
		if ($outcome->state === ConfigboxPaymentState::SETTLED && $outcome->reportedAmountMinor !== null) {
			$amountOk = ((int) $outcome->reportedAmountMinor === (int) $payment->amount_minor)
				&& ($outcome->reportedCurrency === '' || strtoupper($outcome->reportedCurrency) === strtoupper($payment->currency));

			if ($amountOk == false) {
				self::transition($paymentId, ConfigboxPaymentState::FAILED, $actor,
					'AMOUNT MISMATCH: provider reports '.$outcome->reportedCurrency.' '.$outcome->reportedAmountMinor
					.' minor, payment expects '.$payment->currency.' '.$payment->amount_minor.' minor');
				ConfigboxPaymentOrderBinding::onAmountMismatch($payment);
				return self::getPayment($paymentId);
			}
		}

		if ($outcome->providerRef !== '' && $outcome->providerRef !== $payment->provider_ref) {
			$db = KenedoPlatform::getDb();
			$db->setPreparedQuery("UPDATE `#__cbx_classic_payments` SET `provider_ref` = :ref WHERE `id` = :id",
				array('ref' => $outcome->providerRef, 'id' => $paymentId));
			$db->query();
		}

		self::transition($paymentId, $outcome->state, $actor, $outcome->message);
		return self::getPayment($paymentId);

	}

	/**
	 * The transition primitive. Refuses illegal moves (logged, never thrown at a webhook), stamps
	 * settled_at, and applies the order side-effect + observer events.
	 */
	public static function transition($paymentId, $toState, $actor, $message = '') {

		$payment = self::getPayment($paymentId);
		$fromState = $payment->state;

		if ($fromState === $toState) {
			return true; // idempotent no-op; channel_report already recorded the fact
		}

		if (ConfigboxPaymentState::canGo($fromState, $toState) == false) {
			ConfigboxPaymentEvents::append($paymentId, $payment->order_id, $actor, 'error', $fromState, $toState,
				'REFUSED illegal transition '.$fromState.' -> '.$toState.($message !== '' ? ' ('.$message.')' : ''));
			KLog::log('Payments: refused illegal transition '.$fromState.' -> '.$toState.' on payment '.$paymentId, 'error', '', 'payments');
			return false;
		}

		$db = KenedoPlatform::getDb();
		$now = KenedoTimeHelper::nowUtc();

		if ($toState === ConfigboxPaymentState::SETTLED) {
			$db->setPreparedQuery(
				"UPDATE `#__cbx_classic_payments` SET `state` = :state, `updated` = :now, `settled_at` = :now2 WHERE `id` = :id",
				array('state' => $toState, 'now' => $now, 'now2' => $now, 'id' => $paymentId));
		}
		else {
			$db->setPreparedQuery(
				"UPDATE `#__cbx_classic_payments` SET `state` = :state, `updated` = :now WHERE `id` = :id",
				array('state' => $toState, 'now' => $now, 'id' => $paymentId));
		}
		$db->query();

		ConfigboxPaymentEvents::append($paymentId, $payment->order_id, $actor, 'state', $fromState, $toState, $message);
		KenedoObserver::triggerEvent('onCbxPaymentStateChanged', array(self::getPayment($paymentId), $fromState, $toState));

		if ($toState === ConfigboxPaymentState::SETTLED) {
			ConfigboxPaymentOrderBinding::onSettled(self::getPayment($paymentId));
		}

		return true;

	}

	/** @return object @throws Exception */
	public static function getPayment($paymentId) {
		$db = KenedoPlatform::getDb();
		$db->setPreparedQuery("SELECT * FROM `#__cbx_classic_payments` WHERE `id` = :id", array('id' => (int) $paymentId));
		$payment = $db->loadObject();
		if (!$payment) {
			throw new Exception('Payment "'.(int) $paymentId.'" not found.');
		}
		return $payment;
	}

	/** The absolute return URL for a payment, nonce included — for pages that simulate a PSP side. */
	public static function returnUrlFor($payment, $cancel = false) {
		$meta = json_decode((string) $payment->meta, true);
		$task = $cancel ? 'handleCancel' : 'handleReturn';
		return ConfigboxPaymentUrls::withParams(
			ConfigboxPaymentUrls::absolute('index.php?option=com_configbox&controller=paymentgateway&task='.$task),
			array('payment_id' => $payment->id, 'nonce' => (string) ($meta['returnNonce'] ?? '')));
	}

	/** The return-URL nonce gate: a return request must present the nonce stored at creation. */
	public static function returnNonceMatches($payment, $nonce) {
		$meta = json_decode((string) $payment->meta, true);
		return is_string($nonce) && $nonce !== '' && isset($meta['returnNonce']) && hash_equals($meta['returnNonce'], $nonce);
	}

}
