<?php
defined('CB_VALID_ENTRY') or die();
/**
 * What the person said, and the facts of the request.
 *
 * @var $this ConfigboxViewApprovals
 */
$item = $this->item;
?>
<div class="cb-request-told">
	<?php if ($item->said !== '') { ?><p class="cb-request-said cb-approval-item-said">&ldquo;<?php echo nl2br(hsc($item->said));?>&rdquo;</p><?php } ?>
	<dl class="cb-request-facts">
		<?php foreach ($item->facts as $label => $text) { ?>
			<dt><?php echo hsc($label);?></dt>
			<dd><?php echo hsc($text);?></dd>
		<?php } ?>
	</dl>
	<?php if ($item->link !== '') { ?><a class="cb-link cb-approval-item-open" href="<?php echo hsc($this->linkTo($item->link));?>"><?php echo KText::_('APPROVALS_LOOK_CLOSER', 'Look at it in full');?></a><?php } ?>
</div>
