<?php
defined('CB_VALID_ENTRY') or die();
/**
 * The mail "order shipped": carrier and tracking number of each parcel ($this->shipments), or the order's own; what is
 * in it, and what follows, for an order packed in CBX ($this->parcelContents, $this->restFollows).
 *
 * @var $this ConfigboxViewCommerce2ordermail
 */
$texts = \Rovexo\CbxCore\Cbx::get(\Rovexo\CbxCore\Sales\Shipping\Shipments\ShipmentTexts::class);
$parcels = array();
foreach ($this->shipments as $shipment) {
	$parcels[] = array('carrier' => $shipment->carrier, 'number' => $shipment->trackingNumber, 'url' => $texts->getUrl($shipment));
}
if (!$parcels && ($this->carrier !== '' || $this->trackingNumber !== '')) {
	$parcels[] = array('carrier' => $this->carrier, 'number' => $this->trackingNumber, 'url' => $this->trackingUrl);
}
// Contents by number; a parcel without a number has no shipment and stands for itself
$contents = array();
foreach ($this->parcelContents as $packed) {
	if ($packed['number'] !== '') {
		$contents[$packed['number']] = $packed['items'];
	}
	else {
		$parcels[] = array('carrier' => $packed['carrier'], 'number' => '', 'url' => '', 'items' => $packed['items']);
	}
}
$labelStyle = 'padding:2px 16px 2px 0;color:'.$this->muted.';opacity:0.85;';
foreach ($parcels as $parcel) { ?>
	<table role="presentation" class="cbx-order-mail-shipment" style="border-collapse:collapse;margin:0 0 24px 0;">
		<?php if ($parcel['carrier'] !== '') { ?>
			<tr><td style="<?php echo $labelStyle;?>"><?php echo hsc(KText::_('ORDER_MAIL_CARRIER', 'Carrier'));?></td><td style="padding:2px 0;font-weight:600;"><?php echo hsc($parcel['carrier']);?></td></tr>
		<?php } ?>
		<?php if ($parcel['number'] !== '') { ?>
			<tr><td style="<?php echo $labelStyle;?>"><?php echo hsc(KText::_('ORDER_MAIL_TRACKING', 'Tracking number'));?></td><td style="padding:2px 0;font-weight:600;"><?php if ($parcel['url'] !== '') { ?><a class="cbx-order-mail-tracking-link" href="<?php echo hsc($parcel['url']);?>" style="color:<?php echo ConfigboxMailHelper::ACCENT;?>;text-decoration:underline;"><?php echo hsc($parcel['number']);?></a><?php } else { echo hsc($parcel['number']); } ?></td></tr>
		<?php } ?>
		<?php $items = isset($parcel['items']) ? $parcel['items'] : (isset($contents[$parcel['number']]) ? $contents[$parcel['number']] : ''); if ($items !== '') { ?>
			<tr><td style="<?php echo $labelStyle;?>vertical-align:top;"><?php echo hsc(KText::_('ORDER_MAIL_PARCEL_CONTENTS', 'Contents'));?></td><td style="padding:2px 0;"><?php echo hsc($items);?></td></tr>
		<?php } ?>
	</table>
<?php }
if ($this->restFollows !== '') { ?>
	<p class="cbx-order-mail-rest" style="margin:0 0 24px 0;"><strong><?php echo hsc(KText::_('ORDER_MAIL_REST_FOLLOWS', 'The rest follows:'));?></strong> <?php echo hsc($this->restFollows);?></p>
<?php }
