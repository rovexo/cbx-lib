<?php
defined('CB_VALID_ENTRY') or die();
/**
 * "Try it" at a carrier account (ConfigboxModelCarrierAccounts, property `services`): asks the carrier for one parcel
 * with the settings as they are typed (admincarrieraccounts.tryCarrier), lists the services with their prices, and the
 * ticks there write the codes of the services offered into the field. Script: configbox/adminCarriers.
 *
 * Override: properties/tmpl/carriertry.php in the customization folder.
 *
 * @var $this KenedoPropertyString
 */
use Rovexo\CbxCore\Cbx;
use Rovexo\CbxCore\Sales\Shipping\Carriers\CarrierReadiness;
use Rovexo\CbxCore\Sales\Shipping\Carriers\CarrierTrial;
use Rovexo\CbxCore\Sales\Shipping\Carriers\ShipFrom;

$from = Cbx::get(ShipFrom::class)->getAddress();
$start = Cbx::get(CarrierReadiness::class)->getStartText();
$parcel = Cbx::get(CarrierTrial::class)->getParcel((string) CbSettings::getInstance()->get('dimensionunits'));
$parcelText = $parcel['length'].' × '.$parcel['width'].' × '.$parcel['height'].' '.$parcel['unit'];
$weightUnit = (string) CbSettings::getInstance()->get('weightunits');
$codes = (string) $this->data->{$this->propertyName};
$countryCode = $from ? $from->countryCode : '';
?>
<div class="cb-carrier-try" data-cb-carrier-try
	data-text-failed="<?php echo hsc(KText::_('GEOLOCATION_REQUEST_FAILED', 'That did not work. Check your connection and try it again.'));?>"
	data-text-day="<?php echo hsc(KText::_('CBX_CARRIER_TRY_DAY', 'One day'));?>"
	data-text-days="<?php echo hsc(KText::_('CBX_CARRIER_TRY_DAYS', '%s days'));?>"
	data-text-all="<?php echo hsc(KText::_('CBX_CARRIER_SERVICES_ALL', 'Buyers can choose every service the carrier has a price for.'));?>"
	data-text-some="<?php echo hsc(KText::_('CBX_CARRIER_SERVICES_SOME', 'Buyers can choose the ticked services only (%s). Try another address, for example one abroad, to see more services.'));?>">

	<div class="cb-carrier-try-fields">
		<div class="cb-carrier-try-field">
			<label class="form-label" for="carrier-try-country"><?php echo hsc(KText::_('Country'));?></label>
			<select id="carrier-try-country" class="form-select chosen-dropdown" data-cb-carrier-try-country>
				<?php foreach (ConfigboxCountryHelper::getCountries() as $country) { ?>
					<option value="<?php echo intval($country->id);?>"<?php echo ($country->country_2_code === $countryCode) ? ' selected' : '';?>><?php echo hsc($country->country_name);?></option>
				<?php } ?>
			</select>
		</div>
		<div class="cb-carrier-try-field">
			<label class="form-label" for="carrier-try-zipcode"><?php echo hsc(KText::_('Postal code'));?></label>
			<input type="text" id="carrier-try-zipcode" class="form-control" value="<?php echo hsc($from ? $from->postalCode : '');?>" autocomplete="off" data-cb-carrier-try-zipcode>
		</div>
		<div class="cb-carrier-try-field">
			<label class="form-label" for="carrier-try-city"><?php echo hsc(KText::_('City'));?></label>
			<input type="text" id="carrier-try-city" class="form-control" value="<?php echo hsc($from ? $from->city : '');?>" autocomplete="off" data-cb-carrier-try-city>
		</div>
		<div class="cb-carrier-try-field">
			<label class="form-label" for="carrier-try-weight"><?php echo hsc(KText::_('Weight'));?></label>
			<div class="input-group">
				<input type="text" inputmode="decimal" id="carrier-try-weight" class="form-control" value="5" autocomplete="off" data-cb-carrier-try-weight>
				<span class="input-group-text"><?php echo hsc($weightUnit);?></span>
			</div>
		</div>
	</div>

	<div class="cb-carrier-try-line">
		<button type="button" class="btn btn-primary" data-cb-carrier-try-run>
			<span class="cb-idle"><?php echo hsc(KText::_('CBX_CARRIER_TRY_RUN', 'Get prices'));?></span>
			<span class="cb-busy-label"><span class="spinner-border spinner-border-sm" aria-hidden="true"></span> <?php echo hsc(KText::_('CBX_CARRIER_TRY_RUNNING', 'Asking the carrier…'));?></span>
		</button>
		<span class="form-text"><?php echo hsc(($start !== '')
			? sprintf(KText::_('CBX_CARRIER_TRY_PARCEL', 'One parcel of %1$s, from %2$s. Uses the settings above as they are now, saved or not.'), $parcelText, $start)
			: KText::_('CBX_CARRIER_CHECK_NO_START', 'Store Information has no address yet. Carriers need to know where your parcels start.'));?></span>
	</div>

	<div role="status" aria-live="polite" data-cb-carrier-try-message></div>

	<div class="table-responsive" hidden data-cb-carrier-try-result>
		<table class="table cb-carrier-try-table">
			<thead><tr>
				<th scope="col"><?php echo hsc(KText::_('CBX_CARRIER_TRY_SERVICE', 'Service'));?></th>
				<th scope="col"><?php echo hsc(KText::_('CBX_CARRIER', 'Carrier'));?></th>
				<th scope="col"><?php echo hsc(KText::_('CBX_CARRIER_TRY_TIME', 'Delivery time'));?></th>
				<th scope="col"><?php echo hsc(KText::_('CBX_CARRIER_TRY_PRICE', 'Price of the carrier'));?></th>
				<th scope="col"><?php echo hsc(KText::_('CBX_CARRIER_TRY_SELLS', 'Buyers pay, before tax'));?></th>
			</tr></thead>
			<tbody data-cb-carrier-try-rates></tbody>
		</table>
	</div>

	<p class="cb-carrier-services-state" data-cb-carrier-services-state></p>

	<button type="button" class="btn btn-link cb-disclosure-inline cb-carrier-codes-toggle" aria-expanded="false" aria-controls="cb-carrier-codes"><?php echo hsc(KText::_('CBX_CARRIER_SERVICES_CODES', 'Enter the codes of the services'));?></button>
	<div id="cb-carrier-codes" class="cb-carrier-codes" hidden>
		<label class="form-label" for="<?php echo hsc($this->propertyName);?>"><?php echo hsc($this->getPropertyDefinition('label'));?></label>
		<textarea class="form-control" rows="4" id="<?php echo hsc($this->propertyName);?>" name="<?php echo hsc($this->propertyName);?>" spellcheck="false"><?php echo hsc($codes);?></textarea>
		<div class="form-text"><?php echo hsc($this->getPropertyDefinition('tooltip'));?></div>
	</div>
</div>
