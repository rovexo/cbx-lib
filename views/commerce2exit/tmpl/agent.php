<?php
defined('CB_VALID_ENTRY') or die();
/**
 * @var $this ConfigboxViewCommerce2Exit
 *
 * A sales partner's person or staff: a quote or order for one of their customers. Who it is for - the searchable select,
 * or the chosen customer with "Change", and "Add a customer" - is the view commerce2customerpicker
 * ($this->customerPickerHtml). Below it the reference and the note, then "Create quote for customer" (the main button)
 * and "Create order for customer"; they wait until a customer is chosen.
 */
$hasBound = ($this->boundCustomerPartyId > 0);
?>
<section class="commerce2-exit-path commerce2-exit-agent"<?php echo $this->asksWhoFor ? '' : ' aria-labelledby="commerce2-exit-agent-title"';?>>
	<?php if (!$this->asksWhoFor) { ?>
		<h2 class="cb-section-title" id="commerce2-exit-agent-title"><?php echo KText::_('COMMERCE2_STORE_FOR_A_CUSTOMER');?></h2>
	<?php } ?>

	<?php if ($this->noTotalSentence !== '' && !$this->showPricesOnRequestNote) { ?>
		<p class="cb-notice commerce2-exit-no-total"><?php echo hsc($this->noTotalSentence);?></p>
	<?php } ?>

	<div class="cb-card commerce2-exit-card">

		<?php echo $this->customerPickerHtml; ?>

		<?php if (!empty($this->customers)) { ?>
			<?php // One form: the button pressed says what is made (target_type), the reference and the note go with both ?>
			<form method="post" action="<?php echo $this->urlAgentQuote;?>" class="commerce2-exit-form commerce2-exit-part commerce2-exit-agent-form">
				<?php echo ConfigboxFormTokenHelper::getHiddenField();?>
				<?php $this->formPrefix = 'commerce2-exit-agent'; $this->renderView('referencefields'); ?>
				<?php if (!$hasBound) { ?>
					<p class="cb-hint commerce2-pick-customer-hint" id="commerce2-pick-customer-hint"><?php echo KText::_('COMMERCE2_STORE_PICK_CUSTOMER_FIRST');?></p>
				<?php } ?>
				<div class="commerce2-exit-actions">
					<?php if ($this->mayQuote) { ?>
						<button type="submit" name="target_type" value="quote" class="cb-btn cb-btn-primary cb-btn-lg cb-btn-block button-commerce2-agent-quote"<?php echo $hasBound ? '' : ' disabled="disabled" aria-describedby="commerce2-pick-customer-hint"';?>>
							<span class="cb-btn-label-idle"><?php echo KText::_('COMMERCE2_STORE_EXIT_AGENT_QUOTE');?></span>
							<span class="cb-btn-label-busy" data-label="<?php echo hsc(KText::_('COMMERCE2_EXIT_QUOTE_BUSY', 'Creating the quote…'));?>"></span>
						</button>
					<?php } ?>
					<?php if ($this->mayOrder) { ?>
						<button type="submit" name="target_type" value="order" class="cb-btn <?php echo $this->mayQuote ? 'cb-btn-outline' : 'cb-btn-primary';?> cb-btn-lg cb-btn-block button-commerce2-agent-order"<?php echo $hasBound ? '' : ' disabled="disabled" aria-describedby="commerce2-pick-customer-hint"';?>>
							<span class="cb-btn-label-idle"><?php echo KText::_('COMMERCE2_STORE_EXIT_AGENT_ORDER');?></span>
							<span class="cb-btn-label-busy" data-label="<?php echo hsc(KText::_('COMMERCE2_EXIT_ORDER_BUSY', 'Creating the order…'));?>"></span>
						</button>
					<?php } ?>
				</div>
			</form>
		<?php } ?>
	</div>
</section>
