<?php
defined('CB_VALID_ENTRY') or die();
/**
 * The chat advisor panel - the ONE copy of it, rendered by the configurator page and the cart page
 * alike. Rendered only when ConfigboxChatAdvisorHelper::isConfigured(); the host controllers check
 * that before they render this view. All behaviour lives in assets/javascript/chatadvisor.js; this
 * is just the shell.
 *
 * Everything that differs between the two surfaces arrives through the view's setters - see
 * ConfigboxViewChatadvisor, which also explains why only the cart supplies a binding.
 *
 * Overriding it: `data/customization/templates/chatadvisor/default.php` (it used to be two files,
 * one per host view, so a customization that overrode `templates/cart/chatadvisor.php` or
 * `templates/configuratorpage/chatadvisor.php` moves here - and now only has to be written once).
 *
 * @var ConfigboxViewChatadvisor $this
 */
?>
<div class="chatadvisor-panel" data-chatadvisor-surface="<?php echo hsc($this->getSurface());?>"<?php

	// THE BINDING, on the pages that carry one. The cart has no configurator view for the panel to
	// read a cart position and product from, so it hands them over here; `lines` is the cart's own
	// position => product map, which lets the panel tell a stored conversation that still matches
	// this cart from one about a line that has since gone.
	if ($this->hasBinding()) { ?>

	data-chatadvisor-cart-position-id="<?php echo (int) $this->getCartPositionId();?>"
	data-chatadvisor-product-id="<?php echo (int) $this->getProductId();?>"
	data-chatadvisor-lines="<?php echo hsc(json_encode($this->getCartLines()));?>"<?php
	}

	// WHERE THE PANEL IS, in the host page's own words (product finder) - see setPageContext().
	if ($this->getPageContext() !== '') { ?>

	data-chatadvisor-page-context="<?php echo hsc($this->getPageContext());?>"<?php
	} ?>>

	<?php // Disabled until the panel module binds its handlers (chatadvisor.js initPanel) - a click
	      // before that would silently do nothing, for test runners and fast humans alike. ?>
	<button type="button" class="chatadvisor-toggle btn btn-primary" disabled
		aria-expanded="false" aria-controls="chatadvisor-window"
		aria-label="<?php echo hsc(KText::_('Chat with our product advisor'));?>">
		<span class="chatadvisor-toggle-icon fa fa-comments" aria-hidden="true"></span>
		<span class="chatadvisor-toggle-label"><?php echo hsc(KText::_('Product advisor'));?></span>
	</button>

	<?php // A dialog, but explicitly NOT a modal one: the advisor's whole job is to change the
	      // configuration behind it, so the visitor must stay free to touch the page underneath.
	      // aria-modal="false" says so, and is why nothing here traps focus. ?>
	<div class="chatadvisor-window card" id="chatadvisor-window" role="dialog" aria-modal="false"
		aria-label="<?php echo hsc(KText::_('Product advisor'));?>">

		<div class="chatadvisor-header card-header">
			<span class="chatadvisor-title"><?php echo hsc(KText::_('Product advisor'));?></span>

			<?php // THE GEOMETRY PAIR. Both buttons toggle, so each carries BOTH of its labels as data
			      // attributes and chatadvisor.js swaps them - the alternative is translated strings in
			      // JavaScript, which this component has no way to do. The rendered label and icon are
			      // the state the panel starts in; applyLayout corrects them at once for a visitor who
			      // left it in the other one.
			      //
			      // Kept out of the way of the close button's meaning: these change the panel's shape,
			      // it dismisses the panel, and the visitor should never hit one meaning the other. ?>
			<button type="button" class="chatadvisor-side"
				data-label-left="<?php echo hsc(KText::_('Move the advisor to the left'));?>"
				data-label-right="<?php echo hsc(KText::_('Move the advisor to the right'));?>"
				aria-label="<?php echo hsc(KText::_('Move the advisor to the left'));?>"
				title="<?php echo hsc(KText::_('Move the advisor to the left'));?>">
				<span class="chatadvisor-side-icon fa fa-arrow-left" aria-hidden="true"></span>
			</button>

			<?php // aria-pressed, not aria-expanded: this does not reveal anything, it resizes what is
			      // already revealed. aria-expanded belongs to the toggle, and using it twice in one
			      // panel for two different things would be a lie to whoever is listening. ?>
			<button type="button" class="chatadvisor-expand" aria-pressed="false"
				data-label-expand="<?php echo hsc(KText::_('Expand the advisor to full height'));?>"
				data-label-restore="<?php echo hsc(KText::_('Restore the advisor size'));?>"
				aria-label="<?php echo hsc(KText::_('Expand the advisor to full height'));?>"
				title="<?php echo hsc(KText::_('Expand the advisor to full height'));?>">
				<span class="chatadvisor-expand-icon fa fa-expand" aria-hidden="true"></span>
			</button>

			<?php // The toggle below the window closes it too, but it neither looks nor reads like a
			      // close control - so the panel had no obvious way out. This is that way out. And on a
			      // phone, and under the expanded rail, it is the ONLY way out: the toggle stands down
			      // while either of those covers the corner it lives in. ?>
			<button type="button" class="chatadvisor-close" aria-label="<?php echo hsc(KText::_('Close the product advisor'));?>">
				<span class="fa fa-times" aria-hidden="true"></span>
			</button>
		</div>

		<?php // Replies arrive without the visitor acting, so they have to be announced. "polite"
		      // rather than "assertive": an answer is not an alert and must not cut off what a
		      // screen reader is already saying. ?>
		<div class="chatadvisor-messages" aria-live="polite">
			<div class="chatadvisor-message chatadvisor-message-assistant"><?php echo hsc($this->getGreeting());?></div>
		</div>

		<div class="chatadvisor-typing" aria-hidden="true">
			<span></span><span></span><span></span>
		</div>

		<form class="chatadvisor-form">
			<input type="text" class="chatadvisor-input form-control" maxlength="2000"
				placeholder="<?php echo hsc(KText::_('Type your question…'));?>"
				aria-label="<?php echo hsc(KText::_('Your message to the product advisor'));?>">
			<?php // type="button", not "submit": on Magento the panel is injected INSIDE the
			      // product add-to-cart form, where a nested <form> is dropped by the HTML
			      // parser - a submit button would then submit the OUTER form. The panel JS
			      // sends on click/Enter instead (initPanel). ?>
			<button type="button" class="chatadvisor-send btn btn-primary" aria-label="<?php echo hsc(KText::_('Send'));?>">
				<span class="fa fa-paper-plane" aria-hidden="true"></span>
			</button>
		</form>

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
