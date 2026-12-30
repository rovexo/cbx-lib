<?php
defined('CB_VALID_ENTRY') or die();
/**
 * The packed parcels, by who takes them (part `group`).
 *
 * @var $this ConfigboxViewAdmindispatch
 */
?>
<?php if (!$this->groups) { ?>
	<p class="cb-dispatch-empty" data-cb-dispatch-empty><?php echo hsc(KText::_('CBX_DISPATCH_NOTHING_WAITS', 'No parcel waits. Pack an order under “To ship”, and it appears here.'));?></p>
<?php } ?>
<?php foreach (array_keys($this->groups) as $group) {
	$this->group = (string) $group;
	$this->renderView('group');
} ?>
<?php if ($this->groups) { ?>
	<section class="card cb-dispatch-card">
		<div class="card-body">
			<h2 class="cb-dispatch-heading"><?php echo hsc(KText::_('CBX_DISPATCH_HANDOVER_WHAT', 'When you press “Handed over”'));?></h2>
			<ul>
				<li><?php echo hsc(KText::_('CBX_DISPATCH_HANDOVER_STATUS', 'The orders become Shipped, or Partly shipped when something is still open.'));?></li>
				<li><?php echo hsc(KText::_('CBX_DISPATCH_HANDOVER_MAIL', 'With the tick, each customer gets one e-mail with all tracking numbers.'));?></li>
				<?php if ($this->features->hasTracking()) { ?><li><?php echo hsc(KText::_('CBX_DISPATCH_HANDOVER_TRACK', 'Parcels of a connected carrier move to “On the way”, and the carrier is asked where they are.'));?></li><?php } ?>
			</ul>
		</div>
	</section>
<?php } ?>
