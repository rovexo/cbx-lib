<?php
defined('CB_VALID_ENTRY') or die();
/** @var ConfigboxViewAdminchatrecommendations $this */

/*
 * The shortcuts over the list with their numbers, the button to the other filters and those in use.
 */
$resetUrl = $this->getScreenUrl(array('section' => ($this->section === 'todo') ? '' : $this->section), '');
?>
<div class="cbr-pills" role="group" aria-label="<?php echo hsc(KText::_('RECOMMENDATIONS_PILLS_LABEL', 'Show'));?>">
	<div class="cbr-pills-list">
		<?php foreach ($this->pills as $pill) { ?>
			<a class="cbr-pill<?php echo $pill['active'] ? ' cbr-pill--active' : '';?>" data-cbr-callout="<?php echo hsc($pill['key']);?>" href="<?php echo hsc($pill['url']);?>"<?php echo $pill['active'] ? ' aria-current="true"' : '';?>>
				<?php echo hsc($pill['label']);?> <span class="cbr-pill-count"><?php echo (int) $pill['count'];?></span>
			</a>
		<?php } ?>
	</div>
	<button type="button" class="btn btn-outline-secondary cbr-button cbr-filters-open" data-cbr-filters-open data-cbr-dialog="#cbr-filters"><span class="fa fa-filter" aria-hidden="true"></span> <?php echo KText::_('RECOMMENDATIONS_FILTERS', 'Filters');?></button>
</div>

<?php if ($this->chips) { ?>
	<div class="cbr-chips" data-cbr-chips>
		<?php foreach ($this->chips as $chip) { ?>
			<a class="cbr-pill cbr-pill--active cbr-chip" href="<?php echo hsc($chip['url']);?>" aria-label="<?php echo hsc(sprintf(KText::_('RECOMMENDATIONS_FILTER_REMOVE', 'Remove the filter %s'), $chip['label']));?>"><?php echo hsc($chip['label']);?> <span class="fa fa-times" aria-hidden="true"></span></a>
		<?php } ?>
		<a class="btn btn-link cbr-button" data-cbr-filters-reset href="<?php echo hsc($resetUrl);?>"><?php echo KText::_('RECOMMENDATIONS_RESET', 'Reset');?></a>
	</div>
<?php } ?>
