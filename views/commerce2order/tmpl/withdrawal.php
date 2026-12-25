<?php
defined('CB_VALID_ENTRY') or die();
/**
 * @var $this ConfigboxViewCommerce2Order
 *
 * The right of withdrawal on the order page (ConfigboxWithdrawal, EU Directive 2023/2673), by $this->withdrawalState:
 *   offered     the button "Withdraw from contract" ($this->urlWithdrawStart - the same page with the confirmation step),
 *               until when ($this->withdrawalDeadlineText) and the link to the withdrawal policy ($this->urlWithdrawalPolicy)
 *   confirming  "Withdraw from order …": the whole order goes back - what is sent back ($this->withdrawalReturnLines) and
 *               what is not part of it ($this->withdrawalExcludedTitles, made to the customer's specification) -, a field
 *               for a message, "Send withdrawal" (posts to $this->urlWithdrawPost with the form token; busy while it is
 *               sent - configbox/legalpages) and Cancel ($this->urlWithdrawCancel)
 *   done        "Your withdrawal is recorded": when, for which order, and where the confirmation went ($this->withdrawal)
 *   closed      why it cannot be withdrawn from ($this->withdrawalBlocker); by $this->withdrawalClosedKind: period (the
 *               button shows disabled with the date the period ended), made_to_spec (only such products - with the
 *               store's e-mail to ask), refunded (the store refunded the whole order - the reason, no button), other
 * Nothing for '' (a business order, a store without the button). Without JavaScript all of it works.
 */
if ($this->withdrawalState === '') {
	return;
}
$shop = ConfigboxStoreHelper::getStoreRecord();
$storeEmail = !empty($shop->shopemailsupport) ? (string) $shop->shopemailsupport : (!empty($shop->shopemailsales) ? (string) $shop->shopemailsales : '');
?>
<section class="cb-card commerce2-card commerce2-withdrawal commerce2-withdrawal-<?php echo hsc($this->withdrawalState);?>" id="commerce2-withdrawal" aria-labelledby="commerce2-withdrawal-title">

	<?php if ($this->withdrawalState === 'done') { ?>

		<div class="commerce2-withdrawal-done">
			<span class="commerce2-confirm-check" aria-hidden="true"><?php echo ConfigboxStorefrontIconHelper::get('check');?></span>
			<div class="commerce2-withdrawal-done-body">
				<h2 class="cb-title commerce2-withdrawal-title" id="commerce2-withdrawal-title"><?php echo hsc(KText::_('WITHDRAWAL_DONE_TITLE', 'Your withdrawal is recorded'));?></h2>
				<p class="commerce2-withdrawal-done-text">
					<?php echo hsc(sprintf(KText::_('WITHDRAWAL_DONE_RECEIVED', 'Received %1$s for order %2$s.'), KenedoTimeHelper::getFormatted($this->withdrawal->declared_at, ''), (string) $this->order->order_number));?>
					<?php if ((int) $this->withdrawal->confirmation_sent === 1) { ?>
						<span class="commerce2-withdrawal-done-mail"><?php echo hsc(sprintf(KText::_('WITHDRAWAL_DONE_MAIL_SENT', 'We have sent a confirmation to %s.'), $this->withdrawal->email));?></span>
					<?php } ?>
				</p>
				<?php $this->renderView('withdrawalafter'); ?>
				<?php if ($this->withdrawalJustSent) { // Right after sending: to the order's top again (the page without the confirmation) ?>
					<a class="cb-link commerce2-withdrawal-back" href="<?php echo hsc($this->urlWithdrawCancel);?>"><?php echo hsc(KText::_('WITHDRAWAL_BACK_TO_ORDER', 'Back to the order'));?></a>
				<?php } ?>
			</div>
		</div>

	<?php } elseif ($this->withdrawalState === 'closed') { ?>

		<h2 class="cb-eyebrow commerce2-card-title" id="commerce2-withdrawal-title"><?php echo hsc(KText::_('WITHDRAWAL_SECTION_TITLE', 'Right of withdrawal'));?></h2>
		<?php if ($this->withdrawalClosedKind === 'period') { ?>
			<button type="button" class="cb-btn cb-btn-outline commerce2-withdrawal-unavailable" disabled="disabled"><?php echo hsc(KText::_('WITHDRAWAL_BUTTON', 'Withdraw from contract'));?></button>
			<p class="cb-hint commerce2-withdrawal-closed-text"><?php echo hsc($this->withdrawalBlocker);?></p>
		<?php } elseif ($this->withdrawalClosedKind === 'made_to_spec') { ?>
			<p class="cb-hint commerce2-withdrawal-closed-text">
				<?php echo hsc(KText::_('WITHDRAWAL_MADE_TO_SPEC_ONLY', 'Items made to your specification can’t be withdrawn.'));?>
				<?php if ($storeEmail !== '') { ?>
					<?php echo hsc(KText::_('WITHDRAWAL_QUESTIONS', 'Questions?'));?> <a class="cb-link cb-link-inline" href="mailto:<?php echo hsc($storeEmail);?>"><?php echo hsc(KText::_('WITHDRAWAL_CONTACT_US', 'Contact us.'));?></a>
				<?php } ?>
			</p>
		<?php } else { ?>
			<p class="cb-hint commerce2-withdrawal-closed-text"><?php echo hsc($this->withdrawalBlocker);?></p>
		<?php } ?>

	<?php } elseif ($this->withdrawalState === 'confirming') { ?>

		<form method="post" action="<?php echo hsc($this->urlWithdrawPost);?>" class="commerce2-withdrawal-form">
			<?php echo ConfigboxFormTokenHelper::getHiddenField();?>
			<h2 class="cb-title commerce2-withdrawal-title" id="commerce2-withdrawal-title"><?php echo hsc(sprintf(KText::_('WITHDRAWAL_CONFIRM_TITLE', 'Withdraw from order %s'), (string) $this->order->order_number));?></h2>
			<p class="cb-hint commerce2-withdrawal-confirm-text"><?php echo hsc(KText::_('WITHDRAWAL_CONFIRM_WHOLE_ORDER', 'You withdraw from the whole order. You don’t need to give a reason.'));?></p>
			<?php if ($this->withdrawalReturnLines) { ?>
				<div class="cb-notice commerce2-withdrawal-return">
					<strong class="commerce2-withdrawal-return-title"><?php echo hsc(KText::_('WITHDRAWAL_YOU_SEND_BACK', 'You send back'));?></strong>
					<ul class="commerce2-withdrawal-return-list">
						<?php foreach ($this->withdrawalReturnLines as $line) { ?>
							<li class="commerce2-withdrawal-return-line">
								<span><?php echo hsc($line['title']);?> × <?php echo ConfigboxCurrencyHelper::getFormattedInteger($line['quantity']);?></span>
								<?php if ($line['priceHtml'] !== '') { ?>
									<span class="commerce2-withdrawal-return-price"><?php echo $line['priceHtml'];?></span>
								<?php } ?>
							</li>
						<?php } ?>
					</ul>
					<?php if ($this->withdrawalExcludedTitles) { ?>
						<p class="cb-hint commerce2-withdrawal-excluded"><?php echo hsc(sprintf(KText::_('WITHDRAWAL_NOT_PART', 'Not part of the withdrawal: %s – made to your specification.'), implode(', ', $this->withdrawalExcludedTitles)));?></p>
					<?php } ?>
				</div>
			<?php } ?>
			<?php $this->renderView('withdrawalafter'); ?>
			<div class="form-field commerce2-withdrawal-statement">
				<label class="cb-label" for="commerce2-withdrawal-statement"><?php echo hsc(KText::_('WITHDRAWAL_MESSAGE_LABEL', 'Message to us (optional)'));?></label>
				<textarea class="cb-input" id="commerce2-withdrawal-statement" name="withdrawal_statement" rows="3" maxlength="4000"></textarea>
			</div>
			<div class="commerce2-withdrawal-buttons">
				<button type="submit" class="cb-btn cb-btn-primary button-commerce2-withdrawal-confirm" data-cb-busy-on-submit="1">
					<span class="cb-btn-label-idle"><?php echo hsc(KText::_('WITHDRAWAL_SEND_BUTTON', 'Send withdrawal'));?></span>
					<span class="cb-btn-label-busy" data-label="<?php echo hsc(KText::_('WITHDRAWAL_SENDING', 'Sending…'));?>"></span>
				</button>
				<a class="cb-btn cb-btn-outline button-commerce2-withdrawal-cancel" href="<?php echo hsc($this->urlWithdrawCancel);?>"><?php echo hsc(KText::_('WITHDRAWAL_CANCEL', 'Cancel'));?></a>
			</div>
		</form>

	<?php } else { ?>

		<h2 class="cb-eyebrow commerce2-card-title" id="commerce2-withdrawal-title"><?php echo hsc(KText::_('WITHDRAWAL_SECTION_TITLE', 'Right of withdrawal'));?></h2>
		<a class="cb-btn cb-btn-outline button-commerce2-withdrawal-start" href="<?php echo hsc($this->urlWithdrawStart);?>"><?php echo hsc(KText::_('WITHDRAWAL_BUTTON', 'Withdraw from contract'));?></a>
		<p class="cb-hint commerce2-withdrawal-deadline">
			<?php echo hsc($this->withdrawalDeadlineText);?>
			<?php if ($this->urlWithdrawalPolicy !== '') { ?>
				<a class="cb-link cb-link-inline commerce2-withdrawal-policy-link" href="<?php echo hsc($this->urlWithdrawalPolicy);?>" target="_blank" rel="noopener"><?php echo hsc(KText::_('LABEL_SHOPDATA_WITHDRAWALPOLICY', 'Withdrawal policy'));?></a>
			<?php } ?>
		</p>
		<?php if ($this->withdrawalExcludedTitles) { ?>
			<p class="cb-hint commerce2-withdrawal-excluded"><?php echo hsc(sprintf(KText::_('WITHDRAWAL_NOT_PART', 'Not part of the withdrawal: %s – made to your specification.'), implode(', ', $this->withdrawalExcludedTitles)));?></p>
		<?php } ?>

	<?php } ?>
</section>
