<?php
defined('CB_VALID_ENTRY') or die();
/**
 * The filters in use, each with a way to take it off.
 *
 * @var $this ConfigboxViewAdmintrackingevents
 */
if (!$this->listFilterResetUrl) {
	return;
}
?>
<div class="cb-tracking-active">
	<?php foreach ($this->activeFilters as $name => $filter) { ?>
		<a class="cb-tracking-chip" data-cb-tracking-active="<?php echo hsc($name);?>" href="<?php echo hsc($filter['url']);?>" aria-label="<?php echo hsc(sprintf(KText::_('TRACKING_FILTER_REMOVE', 'Remove the filter %s'), $filter['label']));?>">
			<?php echo hsc($filter['label']);?> <i class="fa fa-times" aria-hidden="true"></i>
		</a>
	<?php } ?>
	<a class="cb-tracking-filter-clear" href="<?php echo hsc($this->urlReset);?>"><?php echo hsc(KText::_('TRACKING_FILTER_CLEAR', 'Clear filters'));?></a>
</div>
