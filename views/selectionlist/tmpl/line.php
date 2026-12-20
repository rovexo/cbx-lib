<?php
defined('CB_VALID_ENTRY') or die();
/** @var $this ConfigboxViewSelectionlist */

// A Commerce 2 line's selections (ConfigboxSelectionList::renderLineDetails()): the answers as one quiet line
// (part line_summary), then $this->heading ("Your Selections"; the back office says "Selections") - a disclosure (configbox/disclosure) that opens every question
// with its answer (part line_details). Printed closed, so nothing jumps when the script arrives; without
// JavaScript the <noscript> style shows the list open.
?>
<div <?php echo $this->getViewAttributes();?>>
	<?php echo $this->getNoScriptStyle();?>
	<div class="cb-line-selections">
		<?php $this->renderView('line_summary');?>
		<button type="button" class="cb-disclosure cb-line-selections-toggle" aria-expanded="false" aria-controls="<?php echo hsc($this->targetId);?>"><?php echo hsc(($this->heading !== '') ? $this->heading : KText::_('Your Selections'));?></button>
		<div class="cb-line-selections-panel" id="<?php echo hsc($this->targetId);?>" hidden="hidden">
			<?php $this->renderView('line_details');?>
		</div>
	</div>
</div>
