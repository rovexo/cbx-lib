<?php
defined('CB_VALID_ENTRY') or die();
/**
 * The builder's bar at the top of the shop: what is hidden, how clicks work, and releasing.
 *
 * @var $this ConfigboxViewAdminbuilder
 */
?>
<div class="cb-builder-bar" role="region" aria-label="<?php echo hsc(KText::_('BUILDER_BAR', 'Builder'));?>" data-cb-obstruction="top" data-hidden-products="<?php echo hsc(implode(',', $this->hiddenProductIds));?>">

	<div class="cb-builder-bar-state">
		<strong class="cb-builder-bar-title"><?php echo hsc($this->title !== '' ? $this->title : KText::_('BUILDER_BAR', 'Builder'));?></strong>

		<?php if ($this->workingCopyOf) { ?>
			<span class="cb-builder-badge" data-cb-builder-state="copy"><?php echo hsc(KText::_('BUILDER_WORKING_COPY', 'Working copy'));?><span class="cb-builder-badge-more"> · <?php echo hsc(KText::_('BUILDER_WORKING_COPY_HINT', 'visitors still see the product as it was'));?></span></span>
		<?php } elseif ($this->workingCopyUrl) { ?>
			<span class="cb-builder-badge" data-cb-builder-state="public"><?php echo hsc(KText::_('BUILDER_PUBLIC', 'Public'));?><span class="cb-builder-badge-more"> · <?php echo hsc(KText::_('BUILDER_HAS_WORKING_COPY', 'you are changing a working copy'));?></span></span>
		<?php } elseif ($this->isNew) { ?>
			<span class="cb-builder-badge" data-cb-builder-state="hidden"><?php echo hsc(KText::_('BUILDER_HIDDEN', 'Hidden'));?><span class="cb-builder-badge-more"> · <?php echo hsc(KText::_('BUILDER_ONLY_YOU', 'only you see it'));?></span></span>
		<?php } elseif ($this->draftCount) { ?>
			<span class="cb-builder-badge" data-cb-builder-state="changes"><?php echo hsc(KText::_('BUILDER_PUBLIC', 'Public'));?><span class="cb-builder-badge-more"> · <?php echo hsc(sprintf(KText::_('BUILDER_HIDDEN_PARTS', '%s hidden'), $this->draftCount));?></span></span>
		<?php } elseif ($this->productId) { ?>
			<span class="cb-builder-badge" data-cb-builder-state="public"><?php echo hsc(KText::_('BUILDER_PUBLIC', 'Public'));?></span>
		<?php } ?>
	</div>

	<div class="cb-builder-bar-actions">

		<div class="cb-builder-modes" role="group" aria-label="<?php echo hsc(KText::_('BUILDER_MODES', 'What a click does'));?>">
			<button type="button" class="cb-builder-mode" data-mode="try" aria-pressed="true"><?php echo ConfigboxStorefrontIconHelper::get('check');?><span><?php echo hsc(KText::_('BUILDER_TRY_IT', 'Try it'));?></span></button>
			<button type="button" class="cb-builder-mode" data-mode="point" aria-pressed="false" title="<?php echo hsc(KText::_('BUILDER_POINT_AT_IT_HINT', 'Click a question, an answer or a product to say what you mean'));?>"><?php echo ConfigboxStorefrontIconHelper::get('pointer');?><span><?php echo hsc(KText::_('BUILDER_POINT_AT_IT', 'Point at it'));?></span></button>
		</div>

		<a class="cb-builder-plain cb-builder-visitor-view" href="#" target="_blank" rel="noopener"><?php echo hsc(KText::_('BUILDER_VIEW_AS_VISITOR', 'View as a visitor'));?></a>

		<?php if ($this->workingCopyOf) { ?>
			<button type="button" class="cb-builder-plain cb-builder-discard-copy" data-text="<?php echo hsc(KText::_('BUILDER_DISCARD_TEXT', 'Everything changed in the working copy is lost. The public product stays as it is.'));?>"><?php echo hsc(KText::_('BUILDER_DISCARD_COPY', 'Discard'));?></button>
		<?php } elseif ($this->workingCopyUrl) { ?>
			<a class="cb-btn cb-btn-primary cb-builder-open-copy" href="<?php echo hsc($this->workingCopyUrl);?>"><?php echo hsc(KText::_('BUILDER_OPEN_COPY', 'Open the working copy'));?></a>
		<?php } elseif ($this->productId && !$this->isNew) { ?>
			<button type="button" class="cb-builder-plain cb-builder-start-copy" title="<?php echo hsc(KText::_('BUILDER_START_COPY_HINT', 'Change a hidden copy in peace. Visitors keep seeing the product as it is until you release it.'));?>"><?php echo hsc(KText::_('BUILDER_START_COPY', 'Work on a copy'));?></button>
		<?php } ?>

		<?php if ($this->draftCount && !$this->workingCopyUrl) { ?>
			<button type="button" class="cb-btn cb-btn-primary cb-builder-release"><?php echo hsc(KText::_('BUILDER_RELEASE', 'Release…'));?></button>
		<?php } ?>

		<button type="button" class="cb-builder-plain cb-builder-close" title="<?php echo hsc(KText::_('BUILDER_CLOSE', 'Close the builder'));?>" aria-label="<?php echo hsc(KText::_('BUILDER_CLOSE', 'Close the builder'));?>"><?php echo ConfigboxStorefrontIconHelper::get('close');?></button>

	</div>
</div>
