<?php
defined('CB_VALID_ENTRY') or die();
/**
 * @var $this ConfigboxViewCommerce2Ordermail
 *
 * The customer's mail about an order: what happened (the order confirmation opens with $this->greetingText, which
 * confirms the contract), what happens next, number, date and total, ONE button -
 * then the lines, the totals, the addresses and the payment - and in the order confirmation the legal part (the seller,
 * the terms, the withdrawal policy and form). Each part below is a template of its own.
 */
?>
<div class="cbx-order-mail cbx-order-mail-<?php echo hsc($this->kind);?>">

	<h1 class="cbx-order-mail-heading" style="margin:0 0 10px 0;font-size:21px;line-height:1.3;font-weight:bold;"><?php echo hsc($this->heading);?></h1>

	<?php if ($this->greetingText !== '') { ?>
		<p class="cbx-order-mail-greeting" style="margin:0 0 8px 0;"><?php echo hsc($this->greetingText);?></p>
	<?php } ?>
	<?php if ($this->contextText !== '') { ?>
		<p class="cbx-order-mail-context" style="margin:0 0 8px 0;"><?php echo hsc($this->contextText);?></p>
	<?php } ?>
	<?php if ($this->contextNote !== '') { ?>
		<div class="cbx-order-mail-note" style="margin:0 0 12px 0;padding:8px 12px;border-left:4px solid <?php echo $this->accent;?>;"><?php echo nl2br(hsc($this->contextNote));?></div>
	<?php } ?>

	<?php if ($this->nextText !== '') { ?>
		<p class="cbx-order-mail-next" style="margin:0 0 16px 0;"><?php echo nl2br(hsc($this->nextText));?></p>
	<?php } ?>

	<?php $this->renderView('summary'); ?>

	<?php if ($this->buttonUrl !== '') { ?>
		<?php echo ConfigboxMailHelper::button($this->buttonUrl, $this->buttonLabel, '0 0 28px 0');?>
	<?php } ?>

	<?php if ($this->kind === ConfigboxCommerce2OrderMail::CUSTOMER_SHIPPED && ($this->carrier !== '' || $this->trackingNumber !== '')) { ?>
		<table role="presentation" class="cbx-order-mail-shipment" style="border-collapse:collapse;margin:0 0 24px 0;">
			<?php if ($this->carrier !== '') { ?>
				<tr><td style="padding:2px 16px 2px 0;color:<?php echo $this->muted;?>;opacity:0.85;"><?php echo hsc(KText::_('ORDER_MAIL_CARRIER', 'Carrier'));?></td><td style="padding:2px 0;font-weight:600;"><?php echo hsc($this->carrier);?></td></tr>
			<?php } ?>
			<?php if ($this->trackingNumber !== '') { ?>
				<tr><td style="padding:2px 16px 2px 0;color:<?php echo $this->muted;?>;opacity:0.85;"><?php echo hsc(KText::_('ORDER_MAIL_TRACKING', 'Tracking number'));?></td><td style="padding:2px 0;font-weight:600;"><?php if ($this->trackingUrl !== '') { ?><a class="cbx-order-mail-tracking-link" href="<?php echo hsc($this->trackingUrl);?>" style="color:<?php echo ConfigboxMailHelper::ACCENT;?>;text-decoration:underline;"><?php echo hsc($this->trackingNumber);?></a><?php } else { echo hsc($this->trackingNumber); } ?></td></tr>
			<?php } ?>
		</table>
	<?php } ?>

	<?php $this->renderView('lines'); ?>

	<?php $this->renderView('totals'); ?>

	<?php $this->renderView('addresses'); ?>

	<?php $this->renderView('payment'); ?>

	<?php $this->renderView('legal'); ?>

</div>
