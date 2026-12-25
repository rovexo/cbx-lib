<?php
defined('CB_VALID_ENTRY') or die();
/** @var ConfigboxViewAdminchatrecommendations $this */

/*
 * How much it helps and how much work it is, 1 to 5 each ($this->meterItem). The analysis or the person who
 * wrote it said so; a missing one is not drawn.
 */
$meters = array(
	array('helps', KText::_('RECOMMENDATION_METER_HELPS', 'Helps'), (int) $this->meterItem->effect),
	array('work', KText::_('RECOMMENDATION_METER_WORK', 'Work'), (int) $this->meterItem->effort),
);
?>
<?php foreach ($meters as $meter) {
	if (!$meter[2]) {
		continue;
	} ?>
	<span class="cbr-meter cbr-meter--<?php echo $meter[0];?>" data-cbr-meter="<?php echo $meter[0];?>" data-value="<?php echo $meter[2];?>" role="img" aria-label="<?php echo hsc(sprintf(KText::_('RECOMMENDATION_METER_LABEL', '%1$s: %2$s of 5'), $meter[1], $meter[2]));?>">
		<span class="cbr-meter-name" aria-hidden="true"><?php echo hsc($meter[1]);?></span>
		<?php for ($i = 1; $i <= 5; $i++) { ?><span class="cbr-meter-step<?php echo ($i <= $meter[2]) ? ' cbr-meter-step--on' : '';?>"></span><?php } ?>
	</span>
<?php } ?>
