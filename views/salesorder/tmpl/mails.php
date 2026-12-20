<?php
defined('CB_VALID_ENTRY') or die();
/**
 * The order's e-mails (ConfigboxCommerce2OrderMail): each kind, whether and when it went out and to whom, and
 * Send again. Uses $this->orderMails, urlResendMail, orderRow.
 *
 * @var $this ConfigboxViewSalesOrder
 */
$states = array(
	'sent'    => KText::_('ORDER_MAIL_LOG_SENT', 'Sent'),
	'failed'  => KText::_('ORDER_MAIL_LOG_FAILED', 'Could not be sent'),
	'skipped' => KText::_('ORDER_MAIL_LOG_SKIPPED', 'Not sent'),
	'sending' => KText::_('ORDER_MAIL_LOG_SENDING', 'Being sent'),
);
$notes = array(
	'switched off'           => KText::_('ORDER_MAIL_LOG_NOTE_OFF', 'switched off in the settings'),
	'purchasing system'      => KText::_('ORDER_MAIL_LOG_NOTE_PUNCHOUT', 'the order came from a purchasing system'),
	'no address'             => KText::_('ORDER_MAIL_LOG_NOTE_NO_ADDRESS', 'no e-mail address'),
	'stopped by an observer' => KText::_('ORDER_MAIL_LOG_NOTE_OBSERVER', 'stopped by a customization'),
);
?>
<div class="card cb-doc-card cb-order-mails mt-4">
	<div class="card-body">
		<h3 class="cb-doc-heading"><?php echo hsc(KText::_('ORDER_MAIL_LOG_TITLE', 'E-mails about this order'));?></h3>
		<table class="table table-sm align-middle cb-order-mails-table mb-0">
			<tbody>
				<?php foreach ($this->orderMails as $mail) {
					$row = $mail['row'];
					$state = $row ? (isset($states[$row->status]) ? $states[$row->status] : $row->status) : '';
					$note = ($row && $row->note !== '') ? (isset($notes[$row->note]) ? $notes[$row->note] : '') : '';
					?>
					<tr class="cb-order-mail-row" data-kind="<?php echo hsc($mail['kind']);?>" data-status="<?php echo hsc($row ? $row->status : 'none');?>">
						<td class="cb-order-mail-kind"><?php echo hsc($mail['label']);?></td>
						<td class="cb-order-mail-state">
							<?php if ($row) { ?>
								<?php echo hsc($state);?><?php echo ($note !== '') ? ' - '.hsc($note) : '';?>
								<?php if ($row->sent_at) { ?>
									<span class="text-body-secondary"><?php echo hsc(KenedoTimeHelper::getFormatted((string) $row->sent_at));?><?php echo ($row->recipient !== '') ? ' · '.hsc($row->recipient) : '';?></span>
								<?php } ?>
								<?php if ((int) $row->resent_count > 0) { ?>
									<span class="text-body-secondary cb-order-mail-resent"><?php echo hsc(sprintf(KText::_('ORDER_MAIL_LOG_RESENT', 'sent again %1$s times, last on %2$s'), (int) $row->resent_count, KenedoTimeHelper::getFormatted((string) $row->resent_at)));?></span>
								<?php } ?>
							<?php } else { ?>
								<span class="text-body-secondary"><?php echo hsc($mail['enabled'] ? KText::_('ORDER_MAIL_LOG_NOT_YET', 'Not sent so far') : KText::_('ORDER_MAIL_LOG_OFF', 'Switched off in the settings'));?></span>
							<?php } ?>
						</td>
						<td class="cb-order-mail-action text-end">
							<?php if ($mail['applies']) { ?>
							<form method="post" action="<?php echo hsc($this->urlResendMail);?>" class="d-inline">
								<?php echo ConfigboxFormTokenHelper::getHiddenField();?>
								<input type="hidden" name="id" value="<?php echo (int) $this->orderRow->id;?>" />
								<input type="hidden" name="kind" value="<?php echo hsc($mail['kind']);?>" />
								<button type="submit" class="btn btn-sm btn-outline-secondary cb-order-mail-resend"><?php echo hsc(($row && $row->sent_at) ? KText::_('ORDER_MAIL_RESEND', 'Send again') : KText::_('ORDER_MAIL_SEND_NOW', 'Send now'));?></button>
							</form>
							<?php } ?>
						</td>
					</tr>
				<?php } ?>
			</tbody>
		</table>
	</div>
</div>
