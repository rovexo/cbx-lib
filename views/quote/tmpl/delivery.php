<?php
defined('CB_VALID_ENTRY') or die();
/**
 * The quote's delivery. A buyer who asks for a quote chooses no delivery method: the person who prices the quote adds
 * it here - one of the store's methods for the quote's delivery address and weight, or a delivery in their own words
 * with a net price - and it becomes a line of the quote (the table above shows it; its price is set here). The
 * buyer's checkout of the quote shows it fixed, "As quoted".
 *
 * Uses $this->quoteDelivery (the delivery as it stands), $this->deliveryChoices, $this->deliveryPlace,
 * $this->urlSetDelivery, $this->showsPriceForm. Posts to quotes::setDelivery (delivery_key: a method's key, custom
 * with delivery_title and delivery_net, or none). Script: configbox/adminQuoteDelivery shows the two fields of
 * "Another delivery" ([data-cbx-quote-delivery-custom]) while that entry is chosen.
 *
 * @var $this ConfigboxViewQuote
 */
$current = $this->quoteDelivery;
if (!$this->showsPriceForm && !$current) {
	return;
}
$formId = 'cb-quote-delivery-'.(int) $this->quote['quoteId'];
$currentKey = $current ? (($current->kind === 'custom') ? 'custom' : $current->key) : '';
?>
<section class="cb-doc-box mt-3 mb-3 cb-quote-delivery" data-cbx-quote-delivery>
	<h3 class="cb-doc-heading"><?php echo hsc(KText::_('CHECKOUT_DELIVERY_LABEL', 'Delivery'));?></h3>

	<?php if ($current) { ?>
		<p class="mb-2 cb-quote-delivery-current">
			<span class="fw-semibold"><?php echo hsc($current->title);?></span>
			<?php if ($current->carrier !== '') { ?><span class="text-body-secondary"> · <?php echo hsc($current->carrier);?></span><?php } ?>
			<span class="text-body-secondary"> · <?php echo hsc(sprintf(KText::_('CBX_DELIVERY_COST_NET', '%s net'), ConfigboxCurrencyHelper::getFormattedIn($current->net, $this->quote['currency'])));?></span>
		</p>
	<?php } else { ?>
		<p class="mb-2 text-body-secondary cb-quote-delivery-none"><?php echo hsc(KText::_('CBX_DELIVERY_QUOTE_NONE', 'The quote has no delivery yet. The buyer chose none when asking for it.'));?></p>
	<?php } ?>

	<?php if ($this->showsPriceForm) { ?>
		<form method="post" action="<?php echo $this->urlSetDelivery;?>" id="<?php echo $formId;?>" class="cb-quote-delivery-form">
			<?php echo ConfigboxFormTokenHelper::getHiddenField();?>
			<input type="hidden" name="id" value="<?php echo (int) $this->quote['quoteId'];?>" />
			<div class="row g-2 align-items-end">
				<div class="col-12 col-xl-5">
					<label class="form-label" for="<?php echo $formId;?>-key"><?php echo hsc(KText::_('CBX_DELIVERY_QUOTE_METHOD', 'Delivery method'));?></label>
					<select class="form-select" id="<?php echo $formId;?>-key" name="delivery_key" data-cbx-quote-delivery-key>
						<?php foreach ($this->deliveryChoices as $key => $label) { ?>
							<option value="<?php echo hsc($key);?>"<?php echo ($key === $currentKey) ? ' selected="selected"' : '';?>><?php echo hsc($label);?></option>
						<?php } ?>
						<option value="custom"<?php echo ($currentKey === 'custom' || !$this->deliveryChoices) ? ' selected="selected"' : '';?>><?php echo hsc(KText::_('CBX_DELIVERY_QUOTE_CUSTOM', 'Another delivery, in my own words'));?></option>
						<?php if ($current) { ?>
							<option value="none"><?php echo hsc(KText::_('CBX_DELIVERY_QUOTE_NO_DELIVERY', 'No delivery on this quote'));?></option>
						<?php } ?>
					</select>
				</div>
				<div class="col-12 col-sm-7 col-xl-3" data-cbx-quote-delivery-custom>
					<label class="form-label" for="<?php echo $formId;?>-title"><?php echo hsc(KText::_('CBX_DELIVERY_QUOTE_TITLE', 'Called on the quote'));?></label>
					<input type="text" class="form-control" id="<?php echo $formId;?>-title" name="delivery_title" maxlength="200" value="<?php echo hsc(($currentKey === 'custom') ? $current->title : '');?>" />
				</div>
				<div class="col-12 col-sm-5 col-xl-2" data-cbx-quote-delivery-custom>
					<label class="form-label" for="<?php echo $formId;?>-net"><?php echo hsc(KText::_('CBX_DELIVERY_QUOTE_NET', 'Net price'));?> (<?php echo hsc($this->quote['currency']);?>)</label>
					<input type="text" inputmode="decimal" class="form-control text-end" id="<?php echo $formId;?>-net" name="delivery_net" value="<?php echo hsc(($currentKey === 'custom') ? Commerce2QuoteService::decimal($current->net) : '');?>" />
				</div>
				<div class="col-12 col-xl-auto">
					<button type="submit" class="btn btn-outline-primary text-nowrap cb-quote-delivery-save" data-cbx-busy-label="<?php echo hsc(KText::_('CBX_DELIVERY_QUOTE_SAVING', 'Saving…'));?>"><?php echo hsc($current ? KText::_('CBX_DELIVERY_QUOTE_CHANGE', 'Change the delivery') : KText::_('CBX_DELIVERY_QUOTE_ADD', 'Add the delivery'));?></button>
				</div>
			</div>
			<div class="form-text cb-quote-delivery-hint">
				<?php echo hsc(($this->deliveryPlace !== '')
					? sprintf(KText::_('CBX_DELIVERY_QUOTE_HINT', 'The methods for %s. The delivery becomes a line of the quote, and the buyer sees it fixed when ordering.'), $this->deliveryPlace)
					: KText::_('CBX_DELIVERY_QUOTE_HINT_NO_ADDRESS', 'The quote has no delivery address, so no method can be looked up. Add a delivery in your own words.'));?>
			</div>
		</form>
	<?php } ?>
</section>
