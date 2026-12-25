<?php
defined('CB_VALID_ENTRY') or die();
/**
 * @var $this ConfigboxViewCommerce2Exit
 *
 * The buyer's own cart: a card to check out ($this->mayOrder) and a card to request a quote ($this->mayQuote). A
 * visitor's request holds their details ($this->isGuest, $this->guestDetailsHtml) in place of the saved addresses. The
 * request asks "I'm buying as" first (part 'buyertype'), under the checkout's error summary (commerce2checkout part
 * 'errorsummary', filled by configbox/buyertype when the choice is missing); "A quote is non-binding" stands under its
 * button.
 */

// Under a title "For yourself" of its own the cards' titles are one level lower; under "Who is this for?" the choice
// names the part, so it has no title
$hasSectionTitle = ($this->isAgent && !$this->asksWhoFor);
$cardHeading = $hasSectionTitle ? 'h3' : 'h2';
// With one way only, the page's title names it already (getPageTitle()), so the card has no title of its own
$hasCardTitles = ($this->mayOrder && $this->mayQuote);
?>
<section class="commerce2-exit-path commerce2-exit-self"<?php echo $hasSectionTitle ? ' aria-labelledby="commerce2-exit-self-title"' : '';?>>

	<?php if ($hasSectionTitle) { ?>
		<h2 class="cb-section-title" id="commerce2-exit-self-title"><?php echo KText::_('COMMERCE2_STORE_FOR_YOURSELF');?></h2>
	<?php } ?>

	<?php // For an agent agent.php says it ?>
	<?php if ($this->noTotalSentence !== '' && !$this->showPricesOnRequestNote && !$this->isAgent) { ?>
		<p class="cb-notice commerce2-exit-no-total"><?php echo hsc($this->noTotalSentence);?></p>
	<?php } ?>

	<?php if ($this->mayOrder) { ?>
		<?php // Leads to the checkout, which asks for the addresses itself ?>
		<div class="cb-card commerce2-exit-card commerce2-exit-checkout">
			<?php if ($hasCardTitles) { ?>
				<<?php echo $cardHeading;?> class="cb-title commerce2-exit-card-title"><?php echo KText::_('COMMERCE2_CHECKOUT_TITLE');?></<?php echo $cardHeading;?>>
			<?php } ?>
			<p class="commerce2-exit-card-text"><?php echo KText::_('COMMERCE2_EXIT_CHECKOUT_HINT', 'You choose the addresses and the payment in the next step.');?></p>
			<div class="commerce2-exit-actions">
				<a class="cb-btn cb-btn-primary cb-btn-lg cb-btn-block button-commerce2-checkout" href="<?php echo $this->urlCheckout;?>">
					<span class="cb-btn-label-idle"><?php echo KText::_('COMMERCE2_STORE_EXIT_CHECKOUT');?></span>
					<span class="cb-btn-label-busy" data-label="<?php echo hsc(KText::_('COMMERCE2_STORE_EXIT_CHECKOUT'));?>"></span>
				</a>
			</div>
		</div>
	<?php } ?>

	<?php if ($this->mayQuote) { ?>
		<form method="post" action="<?php echo $this->urlSelfQuote;?>" class="cb-card commerce2-exit-card commerce2-exit-form"<?php echo $this->isGuest ? ' novalidate="novalidate" data-kept="'.hsc(json_encode((object) $this->keptEntries)).'"' : '';?>>
			<?php echo ConfigboxFormTokenHelper::getHiddenField();?>
			<?php if ($hasCardTitles) { ?>
				<<?php echo $cardHeading;?> class="cb-title commerce2-exit-card-title"><?php echo KText::_('COMMERCE2_STORE_EXIT_SELF_QUOTE');?></<?php echo $cardHeading;?>>
			<?php } ?>
			<?php if (!$this->mayOrder && $this->showPricesOnRequestNote) { ?>
				<p class="cb-notice commerce2-exit-prices-on-request cb-prices-on-request"><?php echo hsc(KText::_('PRICES_ON_REQUEST_NOTE', 'Prices on request – you receive them with your quote.'));?></p>
			<?php } ?>
			<?php // What is missing when the request is sent ("Please check 1 thing"), the checkout's box: it takes the focus ?>
			<?php $this->renderPartOf('commerce2checkout', 'errorsummary'); ?>
			<?php // "I'm buying as" before the addresses, as in the checkout (part 'buyertype') ?>
			<?php $this->renderView('buyertype'); ?>
			<?php // A visitor gives their details; the addresses are for somebody who has some saved ?>
			<?php if ($this->isGuest) { echo $this->guestDetailsHtml; } else { $this->renderView('addressfields'); } ?>
			<?php $this->formPrefix = 'commerce2-exit-self'; $this->renderView('referencefields'); ?>
			<div class="commerce2-exit-actions">
				<button type="submit" class="cb-btn cb-btn-primary cb-btn-lg cb-btn-block button-commerce2-self-quote">
					<span class="cb-btn-label-idle"><?php echo KText::_('COMMERCE2_STORE_EXIT_SELF_QUOTE');?></span>
					<span class="cb-btn-label-busy" data-label="<?php echo hsc(KText::_('COMMERCE2_EXIT_QUOTE_BUSY', 'Creating the quote…'));?>"></span>
				</button>
			</div>
			<?php // What a quote is, under the button that asks for it ?>
			<p class="commerce2-exit-card-text commerce2-exit-quote-hint"><?php echo KText::_('COMMERCE2_EXIT_QUOTE_HINT', 'A quote is non-binding. You accept it when you are ready.');?></p>
		</form>
		<?php // The sign-in of "Your details" has forms of its own: they cannot stand in the form above ?>
		<?php echo $this->isGuest ? $this->guestSignInFormsHtml : ''; ?>
	<?php } ?>
</section>
