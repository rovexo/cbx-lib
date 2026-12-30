<?php
defined('CB_VALID_ENTRY') or die();
/**
 * "Ready to go?" in Settings, Shipping - shown while the store offers delivery methods in the checkout: what the
 * store owner should know before buyers meet the Delivery section. One line each
 * (Rovexo\CbxCore\Sales\Delivery\DeliveryReadiness::getLines(), a DeliveryCheckLine): how many methods are active and
 * for how many countries, the countries the store sells to that have no method, the products without a weight.
 *
 * A line is a sentence with a mark for its state (ok, attention, info), optionally a link after it and a list that
 * opens below it: with DeliveryCheckLine::$itemsToggle the sentence is followed by a small button ("Show them"),
 * without it the sentence itself is the button, a row with a chevron (configbox/disclosure). A list of more than
 * ten names has a search box (configbox/adminDeliveryCheck).
 *
 * A store adds or changes lines in the event onCbxDeliveryReadiness, and overrides this template in its
 * customization folder: properties/tmpl/deliverycheck.php.
 *
 * @var $this KenedoPropertyNote
 */

$lines = \Rovexo\CbxCore\Cbx::get(\Rovexo\CbxCore\Sales\Delivery\DeliveryReadiness::class)->getLines();
if (!$lines) {
	return;
}

// Where "Save" and "Cancel" of a form opened from here lead back to: the settings with this group open
$return = KLink::base64UrlEncode(ConfigboxCommerce2SettingsFields::getSettingsLink('shipping_start'));
$route = function($url) use ($return) {
	$url = (string) $url;
	return (strpos($url, 'index.php?') === 0) ? KLink::getRoute($url.'&return='.$return, false) : $url;
};
$icons = array('ok' => 'fa-check', 'attention' => 'fa-exclamation-triangle', 'info' => 'fa-info-circle');
// More than this many names in a list get a search box
$searchFrom = 10;
?>
<div class="cbx-delivery-check" data-cbx-delivery-check>
	<ul class="cbx-delivery-check-lines">
		<?php foreach ($lines as $index => $line) {
			$state = isset($icons[$line->state]) ? $line->state : 'info';
			$panelId = 'cbx-delivery-check-panel-'.$index;
			$hasItems = (count($line->items) !== 0);
			$isRow = ($hasItems && $line->itemsToggle === '');
			?>
			<li class="cbx-delivery-check-line cbx-delivery-check-line--<?php echo hsc($state);?><?php echo $isRow ? ' cbx-delivery-check-line--row' : '';?>" data-cbx-delivery-check-line="<?php echo hsc($line->key);?>">

				<?php if ($isRow) { ?>
					<?php // The sentence opens the list: a row that says so (chevron, hover, focus ring, aria-expanded) ?>
					<button type="button" class="cb-disclosure cbx-delivery-check-row" aria-expanded="false" aria-controls="<?php echo hsc($panelId);?>">
						<span class="cbx-delivery-check-text"><?php echo hsc($line->text);?></span>
					</button>
				<?php } else { ?>
					<p class="cbx-delivery-check-sentence">
						<span class="fa <?php echo hsc($icons[$state]);?> cbx-delivery-check-icon" aria-hidden="true"></span>
						<span class="cbx-delivery-check-text"><?php echo hsc($line->text);?></span>
						<?php if ($line->linkText !== '' && $line->linkUrl !== '') { ?>
							<a class="cbx-delivery-check-link" href="<?php echo hsc($route($line->linkUrl));?>"><?php echo hsc($line->linkText);?></a>
						<?php } ?>
						<?php if ($hasItems) { ?>
							<button type="button" class="btn btn-link cb-disclosure-inline cbx-delivery-check-toggle" aria-expanded="false" aria-controls="<?php echo hsc($panelId);?>" data-cbx-delivery-check-toggle><?php echo hsc($line->itemsToggle);?></button>
						<?php } ?>
					</p>
				<?php } ?>

				<?php if ($hasItems) { ?>
					<div class="cbx-delivery-check-panel" id="<?php echo hsc($panelId);?>" hidden data-cbx-delivery-check-panel>
						<?php if (count($line->items) > $searchFrom) {
							$searchLabel = ($line->itemsSearch !== '') ? $line->itemsSearch : KText::_('Type to search'); ?>
							<div class="input-group cbx-delivery-check-search">
								<span class="input-group-text"><span class="fa fa-search" aria-hidden="true"></span></span>
								<input type="search" class="form-control" placeholder="<?php echo hsc($searchLabel);?>" aria-label="<?php echo hsc($searchLabel);?>" autocomplete="off" data-cbx-delivery-check-search />
							</div>
						<?php } ?>
						<ul class="cbx-delivery-check-items" data-cbx-delivery-check-items>
							<?php foreach ($line->items as $item) { ?>
								<li class="cbx-delivery-check-item" data-cbx-delivery-check-item>
									<?php if ($item['url'] !== '') { ?>
										<a href="<?php echo hsc($route($item['url']));?>"><?php echo hsc($item['text']);?></a>
									<?php } else { ?>
										<?php echo hsc($item['text']);?>
									<?php } ?>
								</li>
							<?php } ?>
						</ul>
						<p class="cbx-delivery-check-no-match" role="status" hidden data-cbx-delivery-check-no-match><?php echo hsc(KText::_('TOMSELECT_NO_RESULTS', 'No matches'));?></p>
						<?php if ($line->itemsNote !== '' || $line->itemsLinkText !== '') { ?>
							<p class="cbx-delivery-check-note">
								<?php echo hsc($line->itemsNote);?>
								<?php if ($line->itemsLinkText !== '' && $line->itemsLinkUrl !== '') { ?>
									<a class="cbx-delivery-check-link" href="<?php echo hsc($route($line->itemsLinkUrl));?>"><?php echo hsc($line->itemsLinkText);?></a>
								<?php } ?>
							</p>
						<?php } ?>
					</div>
				<?php } ?>

			</li>
		<?php } ?>
	</ul>
</div>
