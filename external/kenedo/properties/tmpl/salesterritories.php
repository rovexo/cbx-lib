<?php
defined('CB_VALID_ENTRY') or die();
/**
 * @var $this KenedoPropertySalesterritories
 *
 * The partner's territories as chips, what they share with other partners above them, and a
 * country / state picker to assign one more. Nothing here is sent on its own: each chip carries a
 * hidden `<name>[]`, so the set travels with the form (assets/javascript/properties/salesTerritories.js
 * adds and removes chips and asks the server what the set overlaps with).
 */

$partnerId = !empty($this->data->id) ? (int) $this->data->id : 0;
$codes = isset($this->data->{$this->propertyName}) ? KenedoPropertySalesterritories::cleanCodes($this->data->{$this->propertyName}) : array();
$described = ConfigboxCommerce2Territory::describeTerritories($partnerId, $codes);

$base = 'index.php?option=com_configbox&controller=companies';
$urlRegions = KLink::getRoute($base.'&task=regions&output_mode=view_only&format=raw', false);
$urlOverlaps = KLink::getRoute($base.'&task=territoryOverlaps&output_mode=view_only&format=raw', false);
$urlMap = $partnerId ? KLink::getRoute('index.php?option=com_configbox&controller=salespartnermap&partner='.$partnerId.'&in_modal=1&tmpl=component', false) : '';

$name = $this->propertyName;
$removeText = KText::_('Remove');
?>
<div class="cb-sales-partner-territories"
     data-name="<?php echo hsc($name);?>"
     data-partner-id="<?php echo $partnerId;?>"
     data-url-regions="<?php echo hsc($urlRegions);?>"
     data-url-overlaps="<?php echo hsc($urlOverlaps);?>"
     data-text-remove="<?php echo hsc($removeText);?>">

	<input type="hidden" name="<?php echo hsc($name);?>_submitted" value="1" />

	<div class="cb-territory-warnings">
		<?php foreach ($described['warnings'] as $warning) { ?>
			<div class="alert alert-warning py-2 px-3 mb-2 cb-territory-warning" role="status">⚠ <?php echo hsc($warning);?></div>
		<?php } ?>
	</div>

	<div class="cb-territory-list">
		<?php foreach ($described['territories'] as $territory) { ?>
			<span class="cb-territory-chip<?php echo $territory['overlapping'] ? ' cb-territory-overlapping' : '';?>" data-code="<?php echo hsc($territory['code']);?>" data-country="<?php echo hsc($territory['country_code']);?>" data-region="<?php echo hsc($territory['region_code']);?>">
				<input type="hidden" name="<?php echo hsc($name);?>[]" value="<?php echo hsc($territory['code']);?>" />
				<?php if ($territory['overlapping']) { ?><span class="cb-territory-overlap-mark" aria-hidden="true">⚠</span><?php } ?>
				<span class="cb-territory-label"><?php echo hsc($territory['label']);?></span>
				<button type="button" class="cb-remove-territory" title="<?php echo hsc($removeText);?>" aria-label="<?php echo hsc($removeText.': '.$territory['label']);?>">×</button>
			</span>
		<?php } ?>
	</div>

	<div class="cb-no-territories"<?php echo $described['territories'] ? ' hidden' : '';?>><?php echo KText::_('COMMERCE2_TERRITORY_NONE', 'No territory yet. Choose a country - and, if the company only sells in part of it, a state or province.');?></div>

	<div class="cb-add-territory-form">
		<div class="cb-territory-pick">
			<label class="form-label" for="cb-territory-country-<?php echo $partnerId;?>"><?php echo KText::_('COMMERCE2_PARTNER_FIELD_COUNTRY_NAME', 'Country');?></label>
			<select class="form-select cb-territory-country" id="cb-territory-country-<?php echo $partnerId;?>">
				<option value=""><?php echo KText::_('COMMERCE2_TERRITORY_SELECT_COUNTRY', 'Select a country');?></option>
				<?php foreach (ConfigboxCommerce2Territory::getCountries() as $code => $countryName) { ?>
					<option value="<?php echo hsc($code);?>"><?php echo hsc($countryName);?></option>
				<?php } ?>
			</select>
		</div>
		<div class="cb-territory-pick">
			<label class="form-label" for="cb-territory-region-<?php echo $partnerId;?>"><?php echo KText::_('COMMERCE2_TERRITORY_LABEL_REGION', 'State or province');?></label>
			<select class="form-select cb-territory-region" id="cb-territory-region-<?php echo $partnerId;?>" data-label-all="<?php echo hsc(KText::_('COMMERCE2_TERRITORY_WHOLE_COUNTRY', 'The whole country'));?>">
				<option value=""><?php echo KText::_('COMMERCE2_TERRITORY_WHOLE_COUNTRY', 'The whole country');?></option>
			</select>
		</div>
		<button type="button" class="btn btn-outline-primary cb-add-territory" disabled="disabled">
			<span class="spinner-border spinner-border-sm d-none" aria-hidden="true"></span>
			<?php echo KText::_('COMMERCE2_TERRITORY_ADD', 'Assign territory');?>
		</button>
	</div>

	<div class="cb-territory-foot">
		<span class="cb-territory-unsaved" role="status" hidden><?php echo KText::_('COMMERCE2_TERRITORY_UNSAVED', 'Not saved yet - the territories are kept when you save the company.');?></span>
		<?php if ($urlMap) { ?>
			<a class="trigger-open-modal cb-territories-map-link" data-modal-width="1200" data-modal-height="760" href="<?php echo $urlMap;?>"><?php echo KText::_('COMMERCE2_TERRITORY_SHOW_MAP', 'Show on the map');?></a>
		<?php } ?>
	</div>

</div>
