<?php
defined('CB_VALID_ENTRY') or die();
/**
 * The dialog "Add to a quote" the configurator page opens: one of the open quotes, or a new one made right
 * here, with a reference and a note if they like (quotedialog_reference.php). Somebody of a sales partner chooses
 * among the company's quotes and says which customer a new one is for (quotedialog_customer.php); everybody else
 * has their own quotes, told apart by their reference, and says whether they buy as a private person or
 * a company (quotedialog_buyertype.php - the checkout's block). Rendered on request (ConfigboxControllerCommerce2Partner::getQuoteDialog),
 * driven by assets/javascript/commerce2quotedialog.js.
 *
 * More than ten open quotes come with a search field; the list then scrolls by itself, so "A new quote"
 * stays in view. While a search is on, the quote chosen stays in sight at the top under "Selected", not among the
 * matches; Enter in the search field sends nothing.
 *
 * @var $this ConfigboxViewCommerce2Partner
 */
$hasQuotes = (count($this->dialogQuotes) > 0);
$searchesQuotes = (count($this->dialogQuotes) > 10);
$searchLabel = $this->dialogAsksCustomer
	? KText::_('COMMERCE2_PARTNER_QUOTE_DIALOG_SEARCH', 'Number or customer')
	: KText::_('QUOTE_DIALOG_SEARCH_OWN', 'Number or reference');
?>
<div class="modal fade commerce2-quote-dialog" tabindex="-1" aria-labelledby="commerce2-quote-dialog-title" aria-hidden="true">
	<div class="modal-dialog modal-dialog-centered modal-dialog-scrollable">
		<form class="modal-content commerce2-quote-dialog-form" method="post" data-failed="<?php echo hsc(KText::_('COMMERCE2_PARTNER_QUOTE_ADD_FAILED', 'The configuration could not be put in a quote. Please try again.'));?>" novalidate>
			<?php echo ConfigboxFormTokenHelper::getHiddenField();?>

			<div class="modal-header">
				<h2 class="modal-title" id="commerce2-quote-dialog-title"><?php echo ($this->dialogGuestDetailsHtml !== '') ? KText::_('COMMERCE2_STORE_EXIT_SELF_QUOTE') : KText::_('COMMERCE2_PARTNER_QUOTE_DIALOG_TITLE', 'Add this configuration to a quote');?></h2>
				<button type="button" class="cb-icon-btn" data-bs-dismiss="modal" aria-label="<?php echo hsc(KText::_('COMMERCE2_PARTNER_QUOTE_DIALOG_CANCEL', 'Cancel'));?>"><?php echo ConfigboxStorefrontIconHelper::get('close');?></button>
			</div>

			<div class="modal-body cb-float-fields">

				<?php if ($hasQuotes) { ?>
					<fieldset class="commerce2-quote-dialog-quotes">
						<legend class="cb-label"><?php echo KText::_('COMMERCE2_PARTNER_QUOTE_DIALOG_EXISTING', 'One of your open quotes');?></legend>

						<?php if ($searchesQuotes) { ?>
							<input class="cb-field cb-field-search commerce2-quote-dialog-search" type="search" autocomplete="off" placeholder="<?php echo hsc($searchLabel);?>" aria-label="<?php echo hsc($searchLabel);?>">
						<?php } ?>

						<div class="cb-options<?php echo $searchesQuotes ? ' commerce2-quote-dialog-list' : '';?>">
							<?php if ($searchesQuotes) { ?>
								<?php // While a search is on, the quote chosen stays in sight - under this label, above the matches, so it is not taken for one ?>
								<p class="cb-hint commerce2-quote-dialog-selected-label" hidden><?php echo KText::_('COMMERCE2_PARTNER_QUOTE_DIALOG_SELECTED', 'Selected');?></p>
							<?php } ?>
							<?php foreach ($this->dialogQuotes as $n => $quote) {
								if ($this->dialogAsksCustomer == false) {
									$for = (string) $quote->customer_reference;
								}
								else {
									$for = !empty($quote->customer_undisclosed) ? KText::_('COMMERCE2_PDF_CUSTOMER_UNDISCLOSED', 'Not disclosed') : (string) $quote->customer_name;
								}
								$items = ((int) $quote->line_count === 1) ? KText::_('COMMERCE2_PARTNER_QUOTE_DIALOG_ONE_ITEM', '1 item') : sprintf(KText::_('COMMERCE2_PARTNER_QUOTE_DIALOG_ITEMS', '%s items'), (int) $quote->line_count);
								?>
								<label class="cb-option commerce2-quote-dialog-choice" for="commerce2-quote-dialog-quote-<?php echo (int) $quote->id;?>">
									<input type="radio" name="quote_id" id="commerce2-quote-dialog-quote-<?php echo (int) $quote->id;?>" value="<?php echo (int) $quote->id;?>"<?php echo ($n === 0) ? ' checked' : '';?>>
									<span class="cb-option-text">
										<span class="commerce2-quote-dialog-title"><strong><?php echo hsc($quote->quote_number);?></strong><?php if ($for !== '') { ?> <span class="commerce2-quote-dialog-for">&middot; <?php echo hsc($for);?></span><?php } ?></span>
										<span class="cb-option-hint"><?php echo hsc($items);?><?php if ($this->dialogShowsPrices) { ?> &middot; <?php echo cbdocprice($quote->total_net, $quote);?><?php } ?></span>
									</span>
								</label>
							<?php } ?>
							<?php if ($searchesQuotes) { ?>
								<p class="cb-hint commerce2-quote-dialog-no-match" role="status" hidden><?php echo KText::_('COMMERCE2_PARTNER_QUOTE_DIALOG_NO_MATCH', 'No open quote found');?></p>
							<?php } ?>
						</div>

						<?php if ($this->dialogQuotesCut) { ?>
							<p class="cb-hint"><?php echo hsc(sprintf(KText::_('COMMERCE2_PARTNER_QUOTE_DIALOG_NEWEST', 'Your newest %s open quotes are listed.'), count($this->dialogQuotes)));?></p>
						<?php } ?>
					</fieldset>

					<label class="cb-option commerce2-quote-dialog-choice" for="commerce2-quote-dialog-quote-new">
						<input type="radio" name="quote_id" id="commerce2-quote-dialog-quote-new" value="0">
						<span class="cb-option-text"><strong><?php echo KText::_('COMMERCE2_PARTNER_QUOTE_DIALOG_NEW', 'A new quote');?></strong></span>
					</label>
				<?php } elseif ($this->dialogGuestDetailsHtml !== '') { ?>
					<input type="hidden" name="quote_id" value="0">
					<?php // A visitor: their details, the way to the sign-in above them (configbox/guestdetails) ?>
					<?php echo $this->dialogGuestDetailsHtml;?>
				<?php } else { ?>
					<input type="hidden" name="quote_id" value="0">
					<?php // Also where there are quotes that can no longer change (ready to accept, accepted): none of them takes a line ?>
					<p class="commerce2-quote-dialog-none"><?php echo KText::_('COMMERCE2_PARTNER_QUOTE_DIALOG_NONE_TO_ADD', 'You have no quote you can still add to - this starts a new one.');?></p>
				<?php } ?>

				<?php if ($this->dialogAsksCustomer || $this->dialogAsksReference || $this->dialogBuyerTypeHtml !== '') { ?>
					<div class="commerce2-quote-dialog-new-fields"<?php echo $hasQuotes ? ' hidden' : '';?>>
						<?php
						// "I'm buying as" for a new quote of the buyer's own (an open quote keeps its own)
						if ($this->dialogBuyerTypeHtml !== '') {
							$this->renderView('quotedialog_buyertype');
						}
						if ($this->dialogAsksCustomer) {
							$this->renderView('quotedialog_customer');
						}
						if ($this->dialogAsksReference) {
							$this->renderView('quotedialog_reference');
						}
						?>
					</div>
				<?php } ?>

				<div class="cb-notice cb-notice-danger commerce2-quote-dialog-error" role="alert" hidden></div>

			</div>

			<div class="modal-footer">
				<button type="button" class="cb-btn cb-btn-outline" data-bs-dismiss="modal"><?php echo KText::_('COMMERCE2_PARTNER_QUOTE_DIALOG_CANCEL', 'Cancel');?></button>
				<button type="submit" class="cb-btn cb-btn-primary button-commerce2-quote-dialog-submit">
					<span class="cb-btn-label-idle"><?php echo ($this->dialogGuestDetailsHtml !== '') ? KText::_('COMMERCE2_STORE_EXIT_SELF_QUOTE') : KText::_('COMMERCE2_PARTNER_QUOTE_DIALOG_SUBMIT', 'Add to the quote');?></span>
					<span class="cb-btn-label-busy" data-label="<?php echo hsc(KText::_('XHRFORM_SAVING', 'Saving...'));?>"></span>
				</button>
			</div>

		</form>
		<?php // The sign-in of the visitor's "Your details" has forms of its own: they cannot stand in the form above ?>
		<?php echo $this->dialogGuestSignInFormsHtml; ?>
	</div>
</div>
