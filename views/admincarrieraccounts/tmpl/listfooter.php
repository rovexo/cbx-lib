<?php
defined('CB_VALID_ENTRY') or die();
/**
 * "Before carriers can give a price", under the list of carriers: $this->checkLines (DeliveryCheckLine), from
 * Rovexo\CbxCore\Sales\Shipping\Carriers\CarrierReadiness. A store adds lines in the event onCbxCarrierReadiness.
 * Looks and lists that open as in "Ready to go?" of the settings (configbox/adminDeliveryCheck, configbox/disclosure).
 * Override alone: templates/admincarrieraccounts/listfooter.php.
 *
 * @var $this ConfigboxViewAdmincarrieraccounts
 */
if (!$this->checkLines) {
	return;
}
$return = KLink::base64UrlEncode('index.php?option=com_configbox&controller=admincarrieraccounts');
$route = function($url) use ($return) {
	return (strpos($url, 'index.php?') === 0) ? KLink::getRoute($url.'&return='.$return, false) : $url;
};
$icons = array('ok' => 'fa-check', 'attention' => 'fa-exclamation-triangle', 'info' => 'fa-info-circle');
?>
<div class="card cb-carriers-check">
	<div class="card-body">
		<h2 class="h5"><?php echo hsc(KText::_('CBX_CARRIER_CHECK_TITLE', 'Before carriers can give a price'));?></h2>
		<div class="cbx-delivery-check" data-cbx-delivery-check>
			<ul class="cbx-delivery-check-lines">
				<?php foreach ($this->checkLines as $index => $line) {
					$state = isset($icons[$line->state]) ? $line->state : 'info';
					$panelId = 'cb-carriers-check-panel-'.$index;
					?>
					<li class="cbx-delivery-check-line cbx-delivery-check-line--<?php echo hsc($state);?>" data-cbx-delivery-check-line="<?php echo hsc($line->key);?>">
						<p class="cbx-delivery-check-sentence">
							<span class="fa <?php echo hsc($icons[$state]);?> cbx-delivery-check-icon" aria-hidden="true"></span>
							<span class="cbx-delivery-check-text"><?php echo hsc($line->text);?></span>
							<?php if ($line->linkText !== '' && $line->linkUrl !== '') { ?>
								<a class="cbx-delivery-check-link" href="<?php echo hsc($route($line->linkUrl));?>"><?php echo hsc($line->linkText);?></a>
							<?php } ?>
							<?php if ($line->items) { ?>
								<button type="button" class="btn btn-link cb-disclosure-inline cbx-delivery-check-toggle" aria-expanded="false" aria-controls="<?php echo hsc($panelId);?>" data-cbx-delivery-check-toggle><?php echo hsc($line->itemsToggle !== '' ? $line->itemsToggle : KText::_('CBX_DELIVERY_CHECK_SHOW_THEM', 'Show them'));?></button>
							<?php } ?>
						</p>
						<?php if ($line->items) { ?>
							<div class="cbx-delivery-check-panel" id="<?php echo hsc($panelId);?>" hidden data-cbx-delivery-check-panel>
								<?php if (count($line->items) > 10) {
									$searchLabel = ($line->itemsSearch !== '') ? $line->itemsSearch : KText::_('Type to search'); ?>
									<div class="input-group cbx-delivery-check-search">
										<span class="input-group-text"><span class="fa fa-search" aria-hidden="true"></span></span>
										<input type="search" class="form-control" placeholder="<?php echo hsc($searchLabel);?>" aria-label="<?php echo hsc($searchLabel);?>" autocomplete="off" data-cbx-delivery-check-search />
									</div>
								<?php } ?>
								<ul class="cbx-delivery-check-items" data-cbx-delivery-check-items>
									<?php foreach ($line->items as $item) { ?>
										<li class="cbx-delivery-check-item" data-cbx-delivery-check-item><?php if ($item['url'] !== '') { ?><a href="<?php echo hsc($route($item['url']));?>"><?php echo hsc($item['text']);?></a><?php } else { echo hsc($item['text']); } ?></li>
									<?php } ?>
								</ul>
								<p class="cbx-delivery-check-no-match" role="status" hidden data-cbx-delivery-check-no-match><?php echo hsc(KText::_('TOMSELECT_NO_RESULTS', 'No matches'));?></p>
							</div>
						<?php } ?>
					</li>
				<?php } ?>
			</ul>
		</div>
	</div>
</div>
