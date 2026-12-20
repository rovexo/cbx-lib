<?php
defined('CB_VALID_ENTRY') or die();
/**
 * The page layout field: a preset, then per screen size the blocks - shown or not, where, in which
 * order - the column widths and a small picture of the result. Rendered complete here; the script
 * (configbox/properties/pageLayout) keeps the controls, the picture and the hidden JSON in step, and
 * switches the preset to Custom as soon as anything is changed by hand.
 *
 * @var $this KenedoPropertyPagelayout
 */

$name = $this->propertyName;
$allowStoreDefault = (bool) $this->getPropertyDefinition('allowStoreDefault', false);

$current = ConfigboxPageLayout::normalize(isset($this->data->{$name}) ? $this->data->{$name} : '', $allowStoreDefault);
$storeDefault = ConfigboxPageLayout::expand(ConfigboxPageLayout::getStoreDefault());

// What the controls show: the arrangement in effect - the store's for "Store default"
$shown = ($current['preset'] === ConfigboxPageLayout::PRESET_STORE_DEFAULT) ? $storeDefault : ConfigboxPageLayout::expand($current);

$presetLabels = ConfigboxPageLayout::getPresetLabels();

$options = array();
if ($allowStoreDefault) {
	$defaultName = isset($presetLabels[$storeDefault['preset']]) ? $presetLabels[$storeDefault['preset']] : $storeDefault['preset'];
	$options[ConfigboxPageLayout::PRESET_STORE_DEFAULT] = sprintf(KText::_('PAGE_LAYOUT_PRESET_STORE_DEFAULT', 'Store default (%s)'), $defaultName);
}
$options += $presetLabels;

$presets = ConfigboxPageLayout::getPresets();
$presets[ConfigboxPageLayout::PRESET_STORE_DEFAULT] = $storeDefault;

$blockLabels = array(
	'visualization' => KText::_('PAGE_LAYOUT_BLOCK_VISUALIZATION', 'Product picture'),
	'overview' => KText::_('PAGE_LAYOUT_BLOCK_OVERVIEW', 'Configuration overview'),
	'configurator' => KText::_('PAGE_LAYOUT_BLOCK_CONFIGURATOR', 'Questions'),
);

$placeLabels = array(
	'top' => KText::_('PAGE_LAYOUT_PLACE_TOP', 'Full width, on top'),
	'left' => KText::_('PAGE_LAYOUT_PLACE_LEFT', 'Left column'),
	'right' => KText::_('PAGE_LAYOUT_PLACE_RIGHT', 'Right column'),
);

$breakpoints = array(
	'desktop' => array(KText::_('PAGE_LAYOUT_DESKTOP', 'Desktop'), KText::_('PAGE_LAYOUT_DESKTOP_RANGE', 'from 992 px wide')),
	'tablet' => array(KText::_('PAGE_LAYOUT_TABLET', 'Tablet'), KText::_('PAGE_LAYOUT_TABLET_RANGE', '768 to 991 px wide')),
	'phone' => array(KText::_('PAGE_LAYOUT_PHONE', 'Phone'), KText::_('PAGE_LAYOUT_PHONE_RANGE', 'below 768 px, always one column')),
);

$domId = 'cb-page-layout-'.$name;
$value = ($current['preset'] === ConfigboxPageLayout::PRESET_STORE_DEFAULT) ? '' : json_encode($current, JSON_UNESCAPED_SLASHES);
?>
<div class="cb-page-layout" id="<?php echo hsc($domId);?>"
	data-presets="<?php echo hsc(json_encode($presets, JSON_UNESCAPED_SLASHES));?>"
	data-texts="<?php echo hsc(json_encode(array(
		'widths' => KText::_('PAGE_LAYOUT_WIDTHS_PERCENT', 'Left %s % · right %s %'),
		'short' => array(
			'visualization' => KText::_('PAGE_LAYOUT_SHORT_VISUALIZATION', 'Picture'),
			'overview' => KText::_('PAGE_LAYOUT_SHORT_OVERVIEW', 'Overview'),
			'configurator' => KText::_('PAGE_LAYOUT_SHORT_CONFIGURATOR', 'Questions'),
		),
	)));?>">

	<input type="hidden" class="cb-page-layout-value" name="<?php echo hsc($name);?>" value="<?php echo hsc($value);?>" />

	<div class="cb-page-layout-preset-row">
		<label class="form-label" for="<?php echo hsc($domId.'-preset');?>"><?php echo hsc(KText::_('PAGE_LAYOUT_PRESET', 'Arrangement'));?></label>
		<select class="form-select cb-page-layout-preset" id="<?php echo hsc($domId.'-preset');?>">
			<?php foreach ($options as $preset => $label) { ?>
				<option value="<?php echo hsc($preset);?>"<?php echo ($preset === $current['preset']) ? ' selected' : '';?>><?php echo hsc($label);?></option>
			<?php } ?>
		</select>
		<div class="form-text"><?php echo hsc(KText::_('PAGE_LAYOUT_ARRANGEMENT_HINT', 'Pick an arrangement, or change any screen size below - the arrangement then becomes Custom. The questions are always shown. Whether the price bar stays at the bottom of the screen is set in Settings, Configurator.'));?></div>
	</div>

	<div class="cb-page-layout-sizes">
		<?php foreach ($breakpoints as $breakpoint => $titles) {
			$settings = $shown[$breakpoint];
			$columns = ($breakpoint !== 'phone');
			$headingId = $domId.'-'.$breakpoint.'-title';
			?>
			<section class="cb-page-layout-size card" data-breakpoint="<?php echo hsc($breakpoint);?>" aria-labelledby="<?php echo hsc($headingId);?>">
				<div class="card-body">
					<h3 class="cb-page-layout-size-title" id="<?php echo hsc($headingId);?>"><?php echo hsc($titles[0]);?> <span class="cb-page-layout-size-range"><?php echo hsc($titles[1]);?></span></h3>

					<div class="cb-page-layout-preview cb-page-layout-preview-<?php echo hsc($breakpoint);?>" aria-hidden="true"></div>

					<ol class="cb-page-layout-blocks">
						<?php foreach ($settings['blocks'] as $entry) {
							$block = $entry['block'];
							$rowId = $domId.'-'.$breakpoint.'-'.$block;
							$fixed = ($block === 'configurator');
							?>
							<li class="cb-page-layout-block" data-block="<?php echo hsc($block);?>">
								<span class="cb-page-layout-show">
									<input type="checkbox" class="cb-page-layout-visible" id="<?php echo hsc($rowId.'-visible');?>"<?php echo ($entry['visible']) ? ' checked' : '';?><?php echo ($fixed) ? ' disabled' : '';?> />
									<label for="<?php echo hsc($rowId.'-visible');?>"><?php echo hsc($blockLabels[$block]);?></label>
									<?php if ($fixed) { ?>
										<span class="cb-page-layout-always"><?php echo hsc(KText::_('PAGE_LAYOUT_ALWAYS_SHOWN', 'always shown'));?></span>
									<?php } ?>
								</span>
								<?php if ($columns) { ?>
									<select class="form-select form-select-sm cb-page-layout-place" aria-label="<?php echo hsc(sprintf(KText::_('PAGE_LAYOUT_PLACE_OF', 'Where: %s'), $blockLabels[$block]));?>">
										<?php foreach ($placeLabels as $place => $label) { ?>
											<option value="<?php echo hsc($place);?>"<?php echo ($place === $entry['place']) ? ' selected' : '';?>><?php echo hsc($label);?></option>
										<?php } ?>
									</select>
								<?php } ?>
								<span class="cb-page-layout-move btn-group btn-group-sm">
									<button type="button" class="btn btn-outline-secondary cb-page-layout-up" aria-label="<?php echo hsc(sprintf(KText::_('PAGE_LAYOUT_MOVE_UP', 'Move %s up, %s'), $blockLabels[$block], $titles[0]));?>" title="<?php echo hsc(KText::_('PAGE_LAYOUT_MOVE_UP_SHORT', 'Move up'));?>"><span aria-hidden="true">&uarr;</span></button>
									<button type="button" class="btn btn-outline-secondary cb-page-layout-down" aria-label="<?php echo hsc(sprintf(KText::_('PAGE_LAYOUT_MOVE_DOWN', 'Move %s down, %s'), $blockLabels[$block], $titles[0]));?>" title="<?php echo hsc(KText::_('PAGE_LAYOUT_MOVE_DOWN_SHORT', 'Move down'));?>"><span aria-hidden="true">&darr;</span></button>
								</span>
							</li>
						<?php } ?>
					</ol>

					<?php if ($columns) { ?>
						<div class="cb-page-layout-widths">
							<label class="form-label" for="<?php echo hsc($domId.'-'.$breakpoint.'-left');?>"><?php echo hsc(KText::_('PAGE_LAYOUT_WIDTHS', 'Column widths'));?></label>
							<div class="cb-page-layout-widths-control">
								<?php $widthsText = ConfigboxPageLayout::getWidthsText(KText::_('PAGE_LAYOUT_WIDTHS_PERCENT', 'Left %s % · right %s %'), $settings['left']); ?>
								<input type="range" class="form-range cb-page-layout-left" id="<?php echo hsc($domId.'-'.$breakpoint.'-left');?>" min="<?php echo ConfigboxPageLayout::MIN_LEFT;?>" max="<?php echo ConfigboxPageLayout::MAX_LEFT;?>" step="1" value="<?php echo intval($settings['left']);?>" aria-valuetext="<?php echo hsc($widthsText);?>" aria-describedby="<?php echo hsc($domId.'-'.$breakpoint.'-left-value');?>" />
								<output class="cb-page-layout-widths-value" id="<?php echo hsc($domId.'-'.$breakpoint.'-left-value');?>" for="<?php echo hsc($domId.'-'.$breakpoint.'-left');?>"><?php echo hsc($widthsText);?></output>
							</div>
						</div>
					<?php } ?>

					<?php if ($breakpoint === 'tablet') { ?>
						<p class="form-text cb-page-layout-gap<?php echo ConfigboxPageLayout::canLeaveTabletGap($shown) ? ' is-shown' : '';?>" role="status"><span><?php echo hsc(KText::_('PAGE_LAYOUT_TABLET_GAP_HINT', 'The columns hold other parts than on the desktop. An empty space can show between the two parts that share a column here. To avoid it, arrange the columns as on the desktop.'));?></span></p>
					<?php } ?>
				</div>
			</section>
		<?php } ?>
	</div>

</div>
