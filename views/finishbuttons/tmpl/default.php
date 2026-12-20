<?php
defined('CB_VALID_ENTRY') or die();
/**
 * Each label twice, idle and busy: while the button's round-trip runs it shows the busy one
 * (configurator.setBtnState; storefront.css hides the other). The busy label is drawn from its
 * data-label by CSS, so the button's text stays its name alone - for assistive technology (which
 * hears the busy state from aria-busy) and for anything reading the button's text.
 *
 * The <template> holds the buttons somebody who is not signed in does not have now and may have afterwards; it
 * shows nothing itself.
 *
 * @var ConfigboxViewFinishbuttons $this
 */
?>
<?php if ($this->showQuote) { $this->renderView('quotebutton'); } ?>
<?php if ($this->showCart) { $this->renderView('cartbutton'); } ?>
<?php if ($this->blockedMessage !== '') { ?>
	<span class="cb-finish-blocked" data-testid="finish-blocked"><?php echo hsc($this->blockedMessage);?>
		<?php if ($this->showSignIn) { ?>
			<button type="button" class="cb-link trigger-finish-sign-in"><?php echo KText::_('COMMERCE2_PARTNER_ACCOUNT_SIGN_IN', 'Sign in');?></button>
		<?php } ?>
	</span>
<?php } ?>
<?php if ($this->offerQuoteAfterSignIn || $this->offerCartAfterSignIn) { ?>
	<template class="cb-finish-after-sign-in">
		<?php if ($this->offerQuoteAfterSignIn) { $this->renderView('quotebutton'); } ?>
		<?php if ($this->offerCartAfterSignIn) { $this->renderView('cartbutton'); } ?>
	</template>
<?php } ?>
