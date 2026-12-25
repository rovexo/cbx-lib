<?php
defined('CB_VALID_ENTRY') or die();
/**
 * The line above the shop in the tab "View as a visitor" opens: what is shown there, and the way back to building.
 *
 * @var $this ConfigboxViewAdminbuilder
 */
?>
<div class="cb-builder-preview" role="region" aria-label="<?php echo hsc(KText::_('BUILDER_BAR', 'Builder'));?>">
	<span><?php echo hsc($this->draftCount
		? KText::_('BUILDER_PREVIEW_HIDDEN', 'Preview: visitors see it like this once you release it')
		: KText::_('BUILDER_VISITOR_VIEW_ON', 'You see what visitors see'));?></span>
	<button type="button" class="cb-builder-plain cb-builder-preview-close"><?php echo hsc(KText::_('BUILDER_BACK_TO_BUILDING', 'Back to building'));?></button>
</div>
