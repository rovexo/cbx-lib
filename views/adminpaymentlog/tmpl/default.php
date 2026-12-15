<?php
defined('CB_VALID_ENTRY') or die();
/** @var $this ConfigboxViewAdminpaymentlog */
$ledgerUrl = KLink::getRoute('index.php?option=com_configbox&controller=adminpayments');
?>
<div <?php echo $this->getViewAttributes();?>>
<div class="cbx-payment-eventlog">

	<a class="cbx-payment-back" href="<?php echo hsc($ledgerUrl);?>">&larr; <?php echo KText::_('PAYMENTS_LEDGER_TITLE');?></a>

	<h1><?php echo KText::_('PAYMENTS_EVENTLOG_TITLE');?></h1>
	<p class="cbx-eventlog-intro"><?php echo KText::_('PAYMENTS_EVENTLOG_INTRO');?></p>

	<div class="cbx-timeline-scroll">
		<table class="cbx-payment-timeline">
			<thead><tr>
				<th><?php echo KText::_('Time');?></th>
				<th><?php echo KText::_('Payment');?></th>
				<th><?php echo KText::_('Actor');?></th>
				<th><?php echo KText::_('Type');?></th>
				<th><?php echo KText::_('Message');?></th>
			</tr></thead>
			<tbody>
			<?php foreach ($this->events as $event) { ?>
				<tr class="event-type-<?php echo hsc($event->type);?>">
					<td class="event-time"><?php echo hsc($event->occurred);?></td>
					<td class="event-payment">
						<?php if ($event->payment_id) { ?>
							<a href="<?php echo hsc(KLink::getRoute('index.php?option=com_configbox&controller=adminpayments&task=edit&id='.(int) $event->payment_id));?>">#<?php echo (int) $event->payment_id;?></a>
							<?php echo hsc((string) $event->payment_provider);?>
						<?php } else { ?>
							<?php /* A refused webhook has no payment to hang on — that is exactly why this screen exists. */ ?>
							&mdash;
						<?php } ?>
					</td>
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
				<tr><td class="cbx-payment-empty" colspan="5"><?php echo KText::_('PAYMENTS_LEDGER_NO_EVENTS');?></td></tr>
			<?php } ?>
			</tbody>
		</table>
	</div>

</div>
</div>
