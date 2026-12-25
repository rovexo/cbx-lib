<?php
defined('CB_VALID_ENTRY') or die();
/** @var ConfigboxViewAdminchatrecommendations $this */

/*
 * The page of one recommendation: the way back and to its neighbours, then what every save puts in place
 * again (part `detail`).
 */
$isVendor = ($this->section === 'vendor');
$listUrl = $this->getScreenUrl($this->getFilterQuery());
$steps = array(
	array($this->neighbours['previous'], 'fa-chevron-left', KText::_('RECOMMENDATION_PREVIOUS', 'Previous recommendation'), 'previous'),
	array($this->neighbours['next'], 'fa-chevron-right', KText::_('RECOMMENDATION_NEXT', 'Next recommendation'), 'next'),
);
?>
<nav class="cbr-crumbs" aria-label="<?php echo hsc(KText::_('Recommendations'));?>">
	<a class="btn btn-link cbr-button cbr-back" data-cbr-back href="<?php echo hsc($listUrl);?>"><span class="fa fa-chevron-left" aria-hidden="true"></span> <?php echo $isVendor ? KText::_('RECOMMENDATIONS_TAB_VENDOR', 'For the software vendor') : KText::_('Recommendations');?></a>
	<?php if ($this->neighbours['position'] > 0 && $this->neighbours['total'] > 1) { ?>
		<span class="cbr-muted cbr-position"><?php echo hsc(sprintf(KText::_('RECOMMENDATION_POSITION', '%1$s of %2$s'), $this->neighbours['position'], $this->neighbours['total']));?></span>
		<?php foreach ($steps as $step) { ?>
			<?php if ($step[0] !== '') { ?>
				<a class="btn btn-outline-secondary cbr-button cbr-button--icon" data-cbr-neighbour="<?php echo $step[3];?>" href="<?php echo hsc($step[0]);?>" aria-label="<?php echo hsc($step[2]);?>"><span class="fa <?php echo $step[1];?>" aria-hidden="true"></span></a>
			<?php } else { ?>
				<span class="btn btn-outline-secondary cbr-button cbr-button--icon disabled" aria-hidden="true"><span class="fa <?php echo $step[1];?>"></span></span>
			<?php } ?>
		<?php } ?>
	<?php } ?>
</nav>

<div data-cbr-detail>
	<?php echo $this->renderDetail((int) $this->detail->id);?>
</div>
