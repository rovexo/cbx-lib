<?php
defined('CB_VALID_ENTRY') or die();
/**
 * @var $this ConfigboxViewCommerce2Buyertype
 *
 * A returning customer's choice - in the checkout one line ("You buy as a company", the company name and the VAT ID
 * under it), in the customer area's card the type with the company and its VAT ID as a list ($this->knownTypeLabel) -
 * and "Change", which opens the options in place (aria-expanded, aria-controls the block's edit part).
 */
$buyer = $this->buyer;
?>
<div class="cb-buyer-type-known" data-cb-buyer-known>
	<div class="cb-buyer-type-known-text">
		<p class="cb-buyer-type-known-title"><?php echo hsc($this->knownTitle);?></p>
		<?php if ($this->knownTypeLabel !== '' && $this->chosen === ConfigboxBuyerType::TYPE_COMPANY) { ?>
			<dl class="cb-buyer-type-known-list">
				<dt><?php echo KText::_('BUYER_TYPE_CARD_COMPANY', 'Company');?></dt>
				<dd><?php echo hsc($buyer->companyName);?></dd>
				<dt><?php echo KText::_('BUYER_TYPE_VAT_ID', 'VAT ID');?></dt>
				<dd>
					<?php echo ($buyer->vatId !== '') ? hsc($buyer->vatId) : KText::_('BUYER_TYPE_CARD_NO_VAT_ID', 'None – VAT is charged');?>
					<?php if ($this->knownVatConfirmed) { ?>
						<span class="cb-badge cb-badge-quiet cb-buyer-type-vat-chip"><?php echo KText::_('BUYER_TYPE_CARD_VAT_CONFIRMED', 'Confirmed');?></span>
					<?php } ?>
				</dd>
			</dl>
		<?php } ?>
		<?php if ($this->knownDetails !== '') { ?>
			<p class="cb-hint cb-buyer-type-known-details"><?php echo hsc($this->knownDetails);?></p>
		<?php } ?>
	</div>
	<button type="button" class="<?php echo ($this->context === 'account') ? 'cb-btn cb-btn-outline' : 'cb-link';?> cb-buyer-type-change" data-cb-buyer-change aria-expanded="false" aria-controls="<?php echo hsc($this->getId('edit'));?>">
		<?php echo hsc($this->changeLabel);?>
		<?php if ($this->context !== 'account') { echo ConfigboxStorefrontIconHelper::get('chevron-down'); } ?>
	</button>
</div>
