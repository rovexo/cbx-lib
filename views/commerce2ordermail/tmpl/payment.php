<?php
defined('CB_VALID_ENTRY') or die();
/**
 * @var $this ConfigboxViewCommerce2Ordermail
 *
 * How it is paid: the method and whether it is paid - and for an open order the bank details or the method's
 * sentence. The text follows the order's state when the mail is written: never a thank-you for a payment still open.
 */
?>
<table role="presentation" class="cbx-order-mail-payment" width="100%" style="width:100%;border-collapse:collapse;margin:0 0 8px 0;">
	<tr>
		<td style="padding:12px 0 4px 0;border-top:1px solid <?php echo $this->rule;?>;font-size:14px;line-height:1.5;">
			<div style="color:<?php echo $this->muted;?>;opacity:0.85;font-size:12px;text-transform:uppercase;letter-spacing:0.04em;margin-bottom:2px;"><?php echo hsc(KText::_('ORDER_MAIL_PAYMENT', 'Payment'));?></div>
			<?php echo hsc(trim($this->paymentMethod.($this->paymentMethod !== '' ? ' · ' : '').($this->isPaid ? KText::_('ORDER_MAIL_PAYMENT_PAID', 'Paid') : KText::_('ORDER_MAIL_PAYMENT_OPEN', 'Not paid yet'))));?>
		</td>
	</tr>
	<?php if (!$this->isPaid && $this->paymentDetails) { ?>
		<tr>
			<td style="padding:4px 0 0 0;">
				<table role="presentation" class="cbx-order-mail-bank" style="border-collapse:collapse;">
					<?php foreach ($this->paymentDetails as $detail) { ?>
						<tr>
							<?php if ($detail['label'] === '') { ?>
								<td colspan="2" style="padding:2px 0 6px 0;"><?php echo nl2br(hsc($detail['value']));?></td>
							<?php } else { ?>
								<td style="padding:2px 16px 2px 0;color:<?php echo $this->muted;?>;opacity:0.85;vertical-align:top;"><?php echo hsc($detail['label']);?></td>
								<td style="padding:2px 0;font-weight:600;"><?php echo hsc($detail['value']);?></td>
							<?php } ?>
						</tr>
					<?php } ?>
				</table>
			</td>
		</tr>
	<?php } elseif (!$this->isPaid && $this->paymentNote !== '' && $this->kind !== ConfigboxCommerce2OrderMail::CUSTOMER_RECEIVED) { ?>
		<tr><td style="padding:4px 0 0 0;"><?php echo hsc($this->paymentNote);?></td></tr>
	<?php } ?>
</table>
