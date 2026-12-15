<?php
defined('CB_VALID_ENTRY') or die();
/**
 * @var $this KenedoPropertyWebhookactions
 */
$kind = (string) $this->getPropertyDefinition('actionKind', 'test');

if (empty($this->data->id)) { ?>
	<div class="form-text"><?php echo KText::_('Save the webhook first, then send it the test event here.');?></div>
<?php } elseif ($kind === 'retry') { ?>
	<div class="cb-webhook-actions">
		<button type="button" class="btn btn-sm btn-outline-primary trigger-kenedo-form-task" data-task="retryDelivery">
			<span class="cb-idle"><?php echo KText::_('Send this delivery again');?></span>
			<span class="cb-busy-label"><?php echo KText::_('Sending…');?></span>
		</button>
	</div>
	<div class="form-text"><?php echo KText::_('The same payload and the same idempotency key, a new attempt - whatever the schedule says.');?></div>
<?php } else { ?>
	<div class="cb-webhook-actions">
		<button type="button" class="btn btn-sm btn-outline-primary trigger-kenedo-form-task" data-task="sendTest">
			<span class="cb-idle"><?php echo KText::_('Send the test event');?></span>
			<span class="cb-busy-label"><?php echo KText::_('Sending…');?></span>
		</button>
	</div>
	<div class="form-text"><?php echo KText::_('Posts a webhook.test event to the URL with a real signature, and shows what came back. It is recorded under Deliveries like any other.');?></div>
<?php } ?>
