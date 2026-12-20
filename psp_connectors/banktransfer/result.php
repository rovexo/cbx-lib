<?php
defined('CB_VALID_ENTRY') or die();
/** @var ConfigboxViewPaymentresult $this */

$rows = array(
	array(KText::_('Bank Name'), $this->shopdata->shopbankname ?? ''),
	array(KText::_('Bank Account Name'), $this->shopdata->shopbankaccountholder ?? ''),
	array(KText::_('Bank Account Number'), $this->shopdata->shopbankaccount ?? ''),
	array(KText::_('Bank Code'), $this->shopdata->shopbankcode ?? ''),
	array(KText::_('BIC'), $this->shopdata->shopbic ?? ''),
	array(KText::_('IBAN'), ConfigboxPaymentUrls::formatIban($this->shopdata->shopiban ?? '')),
	array(KText::_('Purpose'), KText::sprintf('Order Number %s', $this->orderRecord->id)),
);
?>
<div <?php echo $this->getViewAttributes();?>>

	<section class="cb-card cb-payment-state payment-result-card">

		<span class="cb-payment-state-icon is-done"><?php echo ConfigboxStorefrontIconHelper::get('check');?></span>
		<h1 class="cb-payment-state-title payment-result-title"><?php echo KText::_('PAYMENTS_RESULT_THANKS_TITLE', 'Thank you for your order');?></h1>

		<p><?php echo KText::sprintf('To pay via bank transaction, please transfer the amount of %s to following bank account:', cbprice($this->orderRecord->payableAmount));?></p>

		<div class="cbx-transfer-instructions">
			<div class="cbx-transfer-details">
				<h2 class="cbx-transfer-headline"><?php echo KText::_('Payment via bank transaction');?></h2>
				<table class="cbx-transfer-table">
					<?php foreach ($rows as list($label, $value)) {
						if ((string) $value === '') { continue; }
						?>
						<tr>
							<th scope="row"><?php echo hsc($label);?></th>
							<td><?php echo hsc($value);?></td>
						</tr>
					<?php } ?>
				</table>
			</div>
		</div>

		<?php $this->renderView('contact');?>
		<?php $this->renderView('links');?>

	</section>

</div>
