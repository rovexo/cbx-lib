<?php
defined('CB_VALID_ENTRY') or die();
/**
 * The chat advisor panel - the ONE copy of it, for every page that has it. ConfigboxViewChatadvisor prints the
 * wrapper around it (stylesheets, script, colour scheme, the store's corner). Rendered only when
 * ConfigboxChatAdvisorHelper::isConfigured(); the host controllers check that before they render this view. All
 * behaviour lives in assets/javascript/chatadvisor.js; this is just the shell.
 *
 * Everything that differs between the surfaces arrives through the view's setters - see
 * ConfigboxViewChatadvisor, which also explains why only the cart supplies a binding.
 *
 * Overriding it: `data/customization/templates/chatadvisor/<part>.php`, for the parts `toggle` (the button),
 * `header`, `notice` (that it is an AI, who processes the messages, the privacy policy, the "I agree" step) and
 * `form`, or `default.php` for the whole panel.
 *
 * @var ConfigboxViewChatadvisor $this
 */
?>
<div class="chatadvisor-panel" data-chatadvisor-surface="<?php echo hsc($this->getSurface());?>"<?php echo $this->asksForConsent() ? ' data-chatadvisor-ask-consent="1"' : '';?><?php

	// THE BINDING, on the pages that carry one. The cart has no configurator view for the panel to
	// read a cart position and product from, so it hands them over here; `lines` is the cart's own
	// position => product map, which lets the panel tell a stored conversation that still matches
	// this cart from one about a line that has since gone.
	if ($this->hasBinding()) { ?>

	data-chatadvisor-cart-position-id="<?php echo (int) $this->getCartPositionId();?>"
	data-chatadvisor-product-id="<?php echo (int) $this->getProductId();?>"
	data-chatadvisor-lines="<?php echo hsc(json_encode($this->getCartLines()));?>"<?php
	}

	// WHAT IS CHECKED OUT, on the checkout and the quote request
	if ($this->isOnCheckout()) { ?>

	data-chatadvisor-cart-id="<?php echo (int) $this->getCartId();?>"
	data-chatadvisor-quote-id="<?php echo (int) $this->getQuoteId();?>"
	data-chatadvisor-way="<?php echo hsc($this->getWay());?>"
	data-chatadvisor-text-not-sent="<?php echo hsc(KText::_('AI_QUOTE_NOT_SENT', 'The request was not sent.'));?>"<?php
	}

	// WHERE THE PANEL IS, in the host page's own words (product finder) - see setPageContext().
	if ($this->getPageContext() !== '') { ?>

	data-chatadvisor-page-context="<?php echo hsc($this->getPageContext());?>"<?php
	} ?>>

	<?php $this->renderView('toggle'); ?>

	<?php // A dialog, but explicitly NOT a modal one: the advisor's whole job is to change the
	      // configuration behind it, so the visitor must stay free to touch the page underneath.
	      // aria-modal="false" says so, and is why nothing here traps focus. ?>
	<div class="chatadvisor-window" id="chatadvisor-window" role="dialog" aria-modal="false"
		aria-label="<?php echo hsc(KText::_('Product advisor'));?>">

		<?php $this->renderView('header'); ?>

		<?php // What the visitor is told before they type: an AI, who processes it, the privacy policy - and, when the
		      // store asks for it, the "I agree" step (chatadvisor.js keeps the input off until then). ?>
		<?php $this->renderView('notice'); ?>

		<?php // Replies arrive without the visitor acting, so they have to be announced. "polite"
		      // rather than "assertive": an answer is not an alert and must not cut off what a
		      // screen reader is already saying. ?>
		<div class="chatadvisor-messages" aria-live="polite">
			<div class="chatadvisor-message chatadvisor-message-assistant"><?php echo hsc($this->getGreeting());?></div>
		</div>

		<div class="chatadvisor-typing" aria-hidden="true">
			<span></span><span></span><span></span>
		</div>

		<?php $this->renderView('form'); ?>

		<?php // THE WIDTH HANDLE. A grab strip down the window's inner edge; chatadvisor.js does the
		      // dragging and keeps the width in the same stored layout as the other two controls.
		      //
		      // `separator` with an orientation is the role a window splitter has, and it is focusable
		      // on purpose - the arrow keys resize it. A control that can only be DRAGGED is a control
		      // that does not exist for anyone working by keyboard, and "choose your own width" would
		      // then quietly mean "if you can hold a mouse". aria-valuenow and its bounds are written
		      // by applyLayout, which is the only thing that knows the viewport. ?>
		<div class="chatadvisor-resize" role="separator" aria-orientation="vertical" tabindex="0"
			aria-label="<?php echo hsc(KText::_('Resize the advisor width'));?>"
			title="<?php echo hsc(KText::_('Drag to resize the advisor, or double-click to reset its width'));?>"></div>

	</div>

</div>
