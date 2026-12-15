<?php
defined('CB_VALID_ENTRY') or die();
/** @var $this ConfigboxViewAdminpayment */
$p = $this->payment;
$ledgerUrl = KLink::getRoute('index.php?option=com_configbox&controller=adminpayments');
?>
<div <?php echo $this->getViewAttributes();?>>
<div class="cbx-payment-detail">

	<a class="cbx-payment-back" href="<?php echo hsc($ledgerUrl);?>">&larr; <?php echo KText::_('PAYMENTS_LEDGER_TITLE');?></a>

	<h1><?php echo KText::_('PAYMENTS_LEDGER_DETAIL_TITLE');?> #<?php echo (int) $p->id;?>
		<span class="cbx-state-pill state-<?php echo hsc($p->state);?>"><?php echo hsc(KText::_($p->state));?></span>
		<?php if ($p->test_mode) { ?><span class="cbx-testmode-pill"><?php echo KText::_('Test');?></span><?php } ?>
	</h1>

	<table class="cbx-payment-facts">
		<tr><th><?php echo KText::_('Order');?></th>
			<td><a href="<?php echo hsc(KLink::getRoute('index.php?option=com_configbox&controller=adminorders&task=edit&id='.(int) $p->order_id));?>">#<?php echo (int) $p->order_id;?></a></td></tr>
		<tr><th><?php echo KText::_('Provider');?></th><td><?php echo hsc($p->provider);?> (<?php echo hsc($p->flow);?>)</td></tr>
		<tr><th><?php echo KText::_('Amount');?></th><td><?php echo hsc($this->amountDisplay);?></td></tr>
		<?php if ($p->provider_ref !== '') { ?>
			<tr><th><?php echo KText::_('Provider reference');?></th><td><code><?php echo hsc($p->provider_ref);?></code></td></tr>
		<?php } ?>
		<?php if ($p->transfer_reference !== '') { ?>
			<tr><th><?php echo KText::_('Transfer reference');?></th><td><code class="cbx-transfer-reference"><?php echo hsc($p->transfer_reference);?></code></td></tr>
		<?php } ?>
		<tr><th><?php echo KText::_('Created');?></th><td><?php echo hsc($p->created);?></td></tr>
		<tr><th><?php echo KText::_('Settled');?></th><td><?php echo hsc($p->settled_at ?: '—');?></td></tr>
	</table>

	<?php
	// Each button carries its full endpoint URL (output_mode baked in) — the adminorder idiom.
	// The JS posts payment_id + the note field and reads the normalised CbResponse.
	$taskUrl = function($task) {
		return KLink::getRoute('index.php?option=com_configbox&controller=adminpayments&task='.$task.'&output_mode=view_only', false);
	};
	?>
	<div class="cbx-payment-actions" data-payment-id="<?php echo (int) $p->id;?>">
		<input type="text" class="cbx-payment-note-input form-control" placeholder="<?php echo hsc(KText::_('PAYMENTS_LEDGER_NOTE_PLACEHOLDER'));?>">
		<?php if (in_array($p->state, array('created', 'pending'), true)) { ?>
			<button type="button" class="btn btn-primary trigger-payment-settle" data-url="<?php echo hsc($taskUrl('markSettled'));?>"><?php echo KText::_('PAYMENTS_LEDGER_MARK_SETTLED');?></button>
			<button type="button" class="btn btn-outline-danger trigger-payment-fail" data-url="<?php echo hsc($taskUrl('markFailed'));?>"><?php echo KText::_('PAYMENTS_LEDGER_MARK_FAILED');?></button>
		<?php } ?>
		<?php if ($this->canPoll && $p->state === 'pending') { ?>
			<button type="button" class="btn btn-outline-secondary trigger-payment-poll" data-url="<?php echo hsc($taskUrl('pollProvider'));?>"><?php echo KText::_('PAYMENTS_LEDGER_POLL');?></button>
		<?php } ?>
		<button type="button" class="btn btn-outline-secondary trigger-payment-note" data-url="<?php echo hsc($taskUrl('addNote'));?>"><?php echo KText::_('PAYMENTS_LEDGER_ADD_NOTE');?></button>
	</div>
	<div class="cbx-payment-messages" aria-live="polite"></div>

	<h2><?php echo KText::_('PAYMENTS_LEDGER_TIMELINE');?></h2>

	<div class="cbx-timeline-scroll">
		<table class="cbx-payment-timeline">
			<thead><tr>
				<th><?php echo KText::_('Time');?></th><th><?php echo KText::_('Actor');?></th>
				<th><?php echo KText::_('Type');?></th><th><?php echo KText::_('Message');?></th>
			</tr></thead>
			<tbody>
			<?php foreach ($this->events as $event) { ?>
				<tr class="event-type-<?php echo hsc($event->type);?>">
					<td class="event-time"><?php echo hsc($event->occurred);?></td>
					<td class="event-actor"><?php echo hsc($event->actor);?></td>
					<td class="event-type"><?php echo hsc($event->type);?><?php if ($event->new_state !== '') { ?> <span class="event-transition"><?php echo hsc($event->old_state.' → '.$event->new_state);?></span><?php } ?></td>
					<td class="event-message">
						<?php echo hsc($event->message);?>
						<?php if (!empty($event->payload)) { ?>
							<details><summary><?php echo KText::_('Payload');?></summary>
								<pre class="event-payload"><?php echo hsc(json_encode(json_decode($event->payload), JSON_PRETTY_PRINT));?></pre>
							</details>
						<?php } ?>
					</td>
				</tr>
			<?php } ?>
			<?php if (!$this->events) { ?>
				<tr><td class="cbx-payment-empty" colspan="4"><?php echo KText::_('PAYMENTS_LEDGER_NO_EVENTS');?></td></tr>
			<?php } ?>
			</tbody>
		</table>
	</div>

</div>
</div>
