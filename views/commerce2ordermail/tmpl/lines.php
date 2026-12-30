<?php
defined('CB_VALID_ENTRY') or die();
/**
 * @var $this ConfigboxViewCommerce2Ordermail
 *
 * The lines as on the order page: the product in bold, the quantity, the selections muted below, the amount to the
 * right; a line made to the customer's specification says so ($this->madeToSpecLineIds), and each its delivery time
 * as the checkout said it (getLineDispatchText()). Two inline blocks: on a narrow screen the amount wraps under the name by itself (no media query - the
 * frame's style block is the store's to override). No pictures.
 */
?>
<table role="presentation" class="cbx-order-mail-lines" width="100%" style="width:100%;border-collapse:collapse;margin:0 0 4px 0;">
	<?php foreach ($this->lines as $line) {
		$selections = $this->getLineSelections($line);
		$dispatch = $this->getLineDispatchText($line);
		$code = $this->getLineCode($line); ?>
		<tr class="cbx-order-mail-line">
			<td style="padding:12px 0;border-top:1px solid <?php echo $this->rule;?>;text-align:right;font-size:0;">
				<div style="display:inline-block;width:100%;max-width:383px;vertical-align:top;text-align:left;font-size:14px;line-height:1.5;">
					<strong class="cbx-order-mail-line-title"><?php echo hsc($this->getLineTitle($line));?></strong>
					<?php if ($this->isDeliveryLine($line)) { ?>
						<?php // The order's delivery method: the carrier and how long it takes, and the note for the buyer ?>
						<div class="cbx-order-mail-line-delivery" style="color:<?php echo $this->muted;?>;opacity:0.85;font-size:13px;"><?php echo hsc($this->getDeliveryFactsText());?></div>
						<?php if (!$this->delivery->isPickup && $this->delivery->note !== '') { ?>
							<div class="cbx-order-mail-line-delivery-note" style="color:<?php echo $this->muted;?>;opacity:0.85;font-size:13px;"><?php echo hsc($this->delivery->note);?></div>
						<?php } ?>
					<?php } else { ?>
					<div class="cbx-order-mail-line-qty" style="color:<?php echo $this->muted;?>;opacity:0.85;font-size:13px;"><?php echo hsc(sprintf(KText::_('ORDER_MAIL_QUANTITY', 'Quantity %s'), ConfigboxCurrencyHelper::getFormattedInteger($line->quantity)));?><?php if (in_array((int) $line->id, $this->madeToSpecLineIds, true)) { ?> · <span class="cbx-order-mail-line-made-to-spec" style="font-weight:600;"><?php echo hsc(KText::_('MADE_TO_SPEC_BADGE', 'Made to your specification'));?></span><?php } ?><?php if ($dispatch !== '') { ?> · <span class="cbx-order-mail-line-dispatch"><?php echo hsc($dispatch);?></span><?php } ?></div>
					<?php } ?>
					<?php if ($code !== '') { ?>
						<div class="cbx-order-mail-line-code" style="color:<?php echo $this->muted;?>;opacity:0.85;font-size:13px;margin-top:2px;"><?php echo hsc(KText::_('COMMERCE2_PDF_CONFIGURATION_CODE', 'Configuration code'));?>: <span style="font-variant-ligatures:none;word-break:break-word;"><?php echo hsc($code);?></span></div>
					<?php } ?>
					<?php if ($selections['shown']) { ?>
						<div class="cbx-order-mail-line-selections" style="color:<?php echo $this->muted;?>;opacity:0.85;font-size:13px;margin-top:2px;">
							<?php echo hsc(implode(' · ', $selections['shown']));?><?php if ($selections['more']) { ?> · <?php echo hsc(ConfigboxSelectionList::getMoreText($selections['more']));?><?php } ?>
						</div>
					<?php } ?>
				</div>
				<div class="cbx-order-mail-line-amount" style="display:inline-block;width:150px;vertical-align:top;text-align:right;font-size:14px;line-height:1.5;font-weight:600;white-space:nowrap;"><?php echo hsc(cbdocprice($line->line_total_net, $this->order));?></div>
			</td>
		</tr>
	<?php } ?>
</table>
