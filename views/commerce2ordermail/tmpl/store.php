<?php
defined('CB_VALID_ENTRY') or die();
/**
 * @var $this ConfigboxViewCommerce2Ordermail
 *
 * The store's mail: who ordered, how much, paid or open, how - and the button to the order in the back office.
 */
$facts = array(
	KText::_('ORDER_MAIL_STORE_CUSTOMER', 'Customer') => $this->customerLabel,
	KText::_('ORDER_MAIL_TOTAL', 'Total') => $this->totalFormatted,
	KText::_('ORDER_MAIL_PAYMENT', 'Payment') => trim($this->paymentMethod.($this->paymentMethod !== '' ? ' · ' : '').($this->isPaid ? KText::_('ORDER_MAIL_PAYMENT_PAID', 'Paid') : KText::_('ORDER_MAIL_PAYMENT_OPEN', 'Not paid yet'))),
	KText::_('ORDER_MAIL_STORE_APPROVED_BY', 'Approved by') => $this->approvedBy,
	KText::_('ORDER_MAIL_STORE_REFERENCE', 'Customer reference') => (string) $this->order->customer_reference,
	KText::_('COMMERCE2_PDF_CONFIGURATION_CODE', 'Configuration code') => $this->getCodesText(),
);
?>
<div class="cbx-order-mail cbx-order-mail-<?php echo hsc($this->kind);?>">

	<h1 class="cbx-order-mail-heading" style="margin:0 0 12px 0;font-size:21px;line-height:1.3;font-weight:bold;"><?php echo hsc($this->heading);?></h1>

	<?php if ($this->nextText !== '') { ?>
		<p class="cbx-order-mail-next" style="margin:0 0 12px 0;"><?php echo nl2br(hsc($this->nextText));?></p>
	<?php } ?>

	<?php if ($this->paidTwiceText !== '') { ?>
		<p class="cbx-order-mail-paid-twice" style="margin:0 0 16px 0;font-weight:600;"><?php echo hsc($this->paidTwiceText);?></p>
	<?php } ?>

	<table role="presentation" class="cbx-order-mail-facts" style="border-collapse:collapse;margin:0 0 20px 0;">
		<?php foreach ($facts as $label => $value) {
			if (trim((string) $value) === '') { continue; } ?>
			<tr>
				<td style="padding:3px 16px 3px 0;color:<?php echo $this->muted;?>;opacity:0.85;vertical-align:top;"><?php echo hsc($label);?></td>
				<td style="padding:3px 0;font-weight:600;"><?php echo hsc($value);?></td>
			</tr>
		<?php } ?>
	</table>

	<?php if ($this->buttonUrl !== '') { ?>
		<?php echo ConfigboxMailHelper::buttonWithLink($this->buttonUrl, $this->buttonLabel, ConfigboxMailHelper::getBackOfficeLinkText());?>
	<?php } ?>

</div>
