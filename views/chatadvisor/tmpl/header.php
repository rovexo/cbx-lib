<?php
defined('CB_VALID_ENTRY') or die();
/**
 * The chat window's title bar: title, move, expand, close.
 *
 * Can be overridden alone: `data/customization/templates/chatadvisor/header.php`. A button the script finds by
 * its class (`chatadvisor-side`, `-expand`, `-close`) can be left out; Escape closes the window too.
 *
 * @var ConfigboxViewChatadvisor $this
 */
?>
<div class="chatadvisor-header">
	<span class="chatadvisor-title"><?php echo hsc(KText::_('Product advisor'));?></span>

	<?php // THE GEOMETRY PAIR. Both buttons toggle, so each carries BOTH of its labels as data
	      // attributes and chatadvisor.js swaps them - the alternative is translated strings in
	      // JavaScript, which this component has no way to do. The rendered label is the state the
	      // panel starts in; applyLayout corrects it at once for a visitor who left it in the
	      // other one, and the stylesheet turns the icons with it.
	      //
	      // Kept out of the way of the close button's meaning: these change the panel's shape,
	      // it dismisses the panel, and the visitor should never hit one meaning the other. ?>
	<button type="button" class="chatadvisor-side"
		data-label-left="<?php echo hsc(KText::_('Move the advisor to the left'));?>"
		data-label-right="<?php echo hsc(KText::_('Move the advisor to the right'));?>"
		aria-label="<?php echo hsc(KText::_('Move the advisor to the left'));?>"
		title="<?php echo hsc(KText::_('Move the advisor to the left'));?>">
		<?php echo ConfigboxStorefrontIconHelper::get('arrow-right');?>
	</button>

	<?php // aria-pressed, not aria-expanded: this does not reveal anything, it resizes what is
	      // already revealed. aria-expanded belongs to the toggle, and using it twice in one
	      // panel for two different things would be a lie to whoever is listening. ?>
	<button type="button" class="chatadvisor-expand" aria-pressed="false"
		data-label-expand="<?php echo hsc(KText::_('Expand the advisor to full height'));?>"
		data-label-restore="<?php echo hsc(KText::_('Restore the advisor size'));?>"
		aria-label="<?php echo hsc(KText::_('Expand the advisor to full height'));?>"
		title="<?php echo hsc(KText::_('Expand the advisor to full height'));?>">
		<?php // One of the two shows, by aria-pressed (chatadvisor.css)
		echo ConfigboxStorefrontIconHelper::get('expand').ConfigboxStorefrontIconHelper::get('collapse');?>
	</button>

	<?php // The toggle below the window closes it too, but it neither looks nor reads like a
	      // close control - so the panel had no obvious way out. This is that way out. And on a
	      // phone, and under the expanded rail, it is the ONLY way out: the toggle stands down
	      // while either of those covers the corner it lives in. ?>
	<button type="button" class="chatadvisor-close" aria-label="<?php echo hsc(KText::_('Close the product advisor'));?>">
		<?php echo ConfigboxStorefrontIconHelper::get('close');?>
	</button>
</div>
