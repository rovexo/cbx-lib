<?php
defined('CB_VALID_ENTRY') or die();
/**
 * The bar at the top of the shop while a translation is checked.
 *
 * @var $this ConfigboxViewAdmintranslationtexts
 */
?>
<div class="cb-translation-bar" role="region" aria-label="<?php echo hsc(KText::_('CBX_TRANSLATE_PREVIEW', 'Preview'));?>" data-cb-obstruction="top">
	<strong class="cb-translation-bar-title"><?php echo hsc(sprintf(KText::_('CBX_TRANSLATE_PREVIEW_IN', 'Preview in %s'), $this->languageName));?></strong>
	<span class="cb-translation-only-you"><?php echo hsc(KText::_('CBX_TRANSLATE_ONLY_YOU', 'Only you see it'));?></span>
	<div class="cb-translation-modes" role="group" aria-label="<?php echo hsc(KText::_('CBX_TRANSLATE_CLICK_DOES', 'What a click does'));?>">
		<button type="button" data-translation-mode="check" aria-pressed="true"><?php echo hsc(KText::_('CBX_TRANSLATE_MODE_CHECK', 'Check texts'));?></button>
		<button type="button" data-translation-mode="use" aria-pressed="false"><?php echo hsc(KText::_('CBX_TRANSLATE_MODE_USE', 'Use the shop'));?></button>
	</div>
	<button type="button" data-translation-original="<?php echo $this->showsOriginal ? '0' : '1';?>"><?php echo hsc(sprintf(KText::_('CBX_TRANSLATE_SHOW_LANGUAGE', 'Show %s'), $this->showsOriginal ? $this->languageName : $this->sourceName));?></button>
	<?php if ($this->way['number'] > 0) { ?>
		<nav class="cb-translation-products" aria-label="<?php echo hsc(KText::_('CBX_TRANSLATE_PRODUCTS', 'Products'));?>">
			<?php if ($this->way['previous'] !== '') { ?><a href="<?php echo hsc($this->way['previous']);?>" aria-label="<?php echo hsc(KText::_('CBX_TRANSLATE_PREVIOUS_PRODUCT', 'Previous product'));?>">‹</a><?php } ?>
			<span><?php echo hsc(sprintf(KText::_('CBX_TRANSLATE_PRODUCT_N', 'Product %1$s of %2$s'), $this->way['number'], $this->way['count']));?></span>
			<?php if ($this->way['next'] !== '') { ?><a href="<?php echo hsc($this->way['next']);?>" aria-label="<?php echo hsc(KText::_('CBX_TRANSLATE_NEXT_PRODUCT', 'Next product'));?>">›</a><?php } ?>
		</nav>
	<?php } ?>
	<button type="button" class="is-main" data-translation-approve-page><?php echo hsc(KText::_('CBX_TRANSLATE_APPROVE_PAGE', 'Approve this page'));?></button>
	<button type="button" class="cb-translation-close" data-translation-close aria-label="<?php echo hsc(KText::_('CBX_TRANSLATE_CLOSE_PREVIEW', 'Close the preview'));?>">×</button>
</div>
