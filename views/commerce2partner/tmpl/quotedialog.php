<?php
defined('CB_VALID_ENTRY') or die();
/**
 * The dialog "Add to a quote" the configurator page opens for somebody of a sales partner: one of
 * the company's open quotes, or a new one - made right here, for a customer the company keeps or
 * one named on the spot. Rendered on request (ConfigboxControllerCommerce2Partner::getQuoteDialog),
 * driven by assets/javascript/commerce2quotedialog.js.
 *
 * @var $this ConfigboxViewCommerce2Partner
 */
$hasQuotes = (count($this->dialogQuotes) > 0);
$hasCustomers = (count($this->dialogCustomers) > 0);
?>
<div class="modal commerce2-quote-dialog" tabindex="-1" aria-labelledby="commerce2-quote-dialog-title" aria-hidden="true">
	<div class="modal-dialog modal-dialog-centered modal-dialog-scrollable">
		<form class="modal-content commerce2-quote-dialog-form" novalidate>
			<?php echo ConfigboxFormTokenHelper::getHiddenField();?>

			<div class="modal-header">
				<h2 class="modal-title h5" id="commerce2-quote-dialog-title"><?php echo KText::_('COMMERCE2_PARTNER_QUOTE_DIALOG_TITLE', 'Add this configuration to a quote');?></h2>
				<button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="<?php echo hsc(KText::_('COMMERCE2_PARTNER_QUOTE_DIALOG_CANCEL', 'Cancel'));?>"></button>
			</div>

			<div class="modal-body">

				<div class="alert alert-danger commerce2-quote-dialog-error" role="alert" hidden></div>

				<?php if ($hasQuotes) { ?>
					<fieldset class="commerce2-quote-dialog-quotes mb-3">
						<legend class="h6"><?php echo KText::_('COMMERCE2_PARTNER_QUOTE_DIALOG_EXISTING', 'One of your open quotes');?></legend>
						<?php foreach ($this->dialogQuotes as $n => $quote) {
							$for = !empty($quote->customer_undisclosed) ? KText::_('COMMERCE2_PDF_CUSTOMER_UNDISCLOSED', 'Not disclosed') : (string) $quote->customer_name;
							$items = ((int) $quote->line_count === 1) ? KText::_('COMMERCE2_PARTNER_QUOTE_DIALOG_ONE_ITEM', '1 item') : sprintf(KText::_('COMMERCE2_PARTNER_QUOTE_DIALOG_ITEMS', '%s items'), (int) $quote->line_count);
							?>
							<div class="form-check commerce2-quote-dialog-choice">
								<input class="form-check-input" type="radio" name="quote_id" id="commerce2-quote-dialog-quote-<?php echo (int) $quote->id;?>" value="<?php echo (int) $quote->id;?>"<?php echo ($n === 0) ? ' checked' : '';?>>
								<label class="form-check-label" for="commerce2-quote-dialog-quote-<?php echo (int) $quote->id;?>">
									<strong><?php echo hsc($quote->quote_number);?></strong>
									<?php if ($for !== '') { ?><span class="commerce2-quote-dialog-for"> &middot; <?php echo hsc($for);?></span><?php } ?>
									<span class="text-muted d-block small"><?php echo hsc($items);?><?php if ($this->dialogShowsPrices) { ?> &middot; <?php echo cbdocprice($quote->total_net, $quote);?><?php } ?></span>
								</label>
							</div>
						<?php } ?>
					</fieldset>
				<?php } ?>

				<fieldset class="commerce2-quote-dialog-new">
					<?php if ($hasQuotes) { ?>
						<div class="form-check commerce2-quote-dialog-choice">
							<input class="form-check-input" type="radio" name="quote_id" id="commerce2-quote-dialog-quote-new" value="0">
							<label class="form-check-label" for="commerce2-quote-dialog-quote-new"><strong><?php echo KText::_('COMMERCE2_PARTNER_QUOTE_DIALOG_NEW', 'A new quote');?></strong></label>
						</div>
					<?php } else { ?>
						<input type="hidden" name="quote_id" value="0">
						<p class="commerce2-quote-dialog-none"><?php echo KText::_('COMMERCE2_PARTNER_QUOTE_DIALOG_NONE', 'You have no open quote yet - this starts a new one.');?></p>
					<?php } ?>

					<div class="commerce2-quote-dialog-new-fields"<?php echo $hasQuotes ? ' hidden' : '';?>>

						<div class="mb-3">
							<label class="form-label" for="commerce2-quote-dialog-customer"><?php echo KText::_('COMMERCE2_PARTNER_QUOTE_DIALOG_CUSTOMER', 'Who is the quote for?');?></label>
							<select class="form-select" name="customer_id" id="commerce2-quote-dialog-customer">
								<?php if ($hasCustomers) { ?>
									<option value=""><?php echo KText::_('COMMERCE2_PARTNER_QUOTE_DIALOG_CHOOSE_CUSTOMER', 'Choose a customer');?></option>
									<?php foreach ($this->dialogCustomers as $customer) { ?>
										<option value="<?php echo (int) $customer->id;?>"><?php echo hsc($customer->display_name);?></option>
									<?php } ?>
								<?php } ?>
								<option value="new"<?php echo $hasCustomers ? '' : ' selected';?>><?php echo KText::_('COMMERCE2_PARTNER_QUOTE_DIALOG_NEW_CUSTOMER', 'A new customer');?></option>
								<?php if ($this->dialogCustomerOptional) { ?>
									<option value="0"><?php echo KText::_('COMMERCE2_PARTNER_QUOTE_DIALOG_NO_CUSTOMER', 'Without naming a customer');?></option>
								<?php } ?>
							</select>
						</div>

						<div class="mb-1 commerce2-quote-dialog-customer-name"<?php echo $hasCustomers ? ' hidden' : '';?>>
							<label class="form-label" for="commerce2-quote-dialog-customer-name"><?php echo KText::_('COMMERCE2_PARTNER_QUOTE_DIALOG_CUSTOMER_NAME', 'Name of the new customer');?></label>
							<input class="form-control" type="text" name="customer_name" id="commerce2-quote-dialog-customer-name" maxlength="255" autocomplete="off">
							<div class="form-text"><?php echo KText::_('COMMERCE2_PARTNER_QUOTE_DIALOG_CUSTOMER_NAME_HINT', 'You can add the address and contact details later, under Customers in the partner area.');?></div>
						</div>

					</div>
				</fieldset>

			</div>

			<div class="modal-footer">
				<button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal"><?php echo KText::_('COMMERCE2_PARTNER_QUOTE_DIALOG_CANCEL', 'Cancel');?></button>
				<button type="submit" class="btn btn-primary button-commerce2-quote-dialog-submit">
					<span class="spinner-border spinner-border-sm commerce2-quote-dialog-spinner" aria-hidden="true" hidden></span>
					<span><?php echo KText::_('COMMERCE2_PARTNER_QUOTE_DIALOG_SUBMIT', 'Add to the quote');?></span>
				</button>
			</div>

		</form>
	</div>
</div>
