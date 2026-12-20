<?php
defined('CB_VALID_ENTRY') or die();
/** @var $this ConfigboxViewSalesPartnerMap */

$currency = $this->mapData['currency'];
$money = function($value) use ($currency) { return ConfigboxCurrencyHelper::getFormattedIn($value, $currency, 0); };
?>
<div <?php echo $this->getViewAttributes();?>>

	<?php if (!$this->inDialog && !$this->embedded) { ?>
		<div class="cb-toolbar">
			<h1 class="cb-title"><?php echo hsc($this->getPageTitle());?></h1>
		</div>
	<?php } ?>

	<?php if (!$this->territoriesEnabled) { ?>
		<div class="alert alert-info cb-map-territories-off">
			<?php echo KText::_('COMMERCE2_MAP_TERRITORIES_OFF', 'Sales territories are switched off, so partners cannot be assigned to countries or regions. The map still shows where orders came from.');?>
			<?php if (ConfigboxBackOfficePermissions::canEditSettings()) { ?><a class="<?php echo $this->inDialog ? '' : 'ajax-target-link ';?>cb-map-open-settings"<?php echo $this->inDialog ? ' target="_top"' : '';?> href="<?php echo $this->urlSettings;?>"><?php echo KText::_('COMMERCE2_MAP_TERRITORIES_OFF_LINK', 'Switch them on in Settings, under Sales partners.');?></a><?php } ?>
		</div>
	<?php } ?>

	<div class="cb-partner-map" data-mode="<?php echo hsc($this->initialMode);?>" data-level="country" data-doc="orders"
		data-url-world="<?php echo hsc($this->urlWorld);?>"
		data-url-regions="<?php echo hsc($this->urlRegions);?>"
		data-url-figures="<?php echo hsc($this->urlFigures);?>"
		data-url-data="<?php echo hsc($this->urlData);?>"
		data-url-assign="<?php echo hsc($this->urlAssign);?>">

		<script type="application/json" class="cb-partner-map-data"><?php echo json_encode($this->mapData, JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_UNICODE);?></script>

		<div class="cb-map-toolbar">

			<div class="cb-map-control">
				<span class="cb-map-control-label" id="cb-map-mode-label"><?php echo KText::_('COMMERCE2_MAP_MODE_LABEL', 'Show');?></span>
				<div class="btn-group btn-group-sm" role="group" aria-labelledby="cb-map-mode-label">
					<button type="button" class="btn btn-outline-secondary cb-map-mode<?php echo ($this->initialMode === 'territories') ? ' active' : '';?>" data-mode="territories" aria-pressed="<?php echo ($this->initialMode === 'territories') ? 'true' : 'false';?>"><?php echo KText::_('COMMERCE2_MAP_MODE_TERRITORIES', 'Territories');?></button>
					<button type="button" class="btn btn-outline-secondary cb-map-mode<?php echo ($this->initialMode === 'partner') ? ' active' : '';?>" data-mode="partner" aria-pressed="<?php echo ($this->initialMode === 'partner') ? 'true' : 'false';?>"><?php echo KText::_('COMMERCE2_MAP_THROUGH_PARTNERS', 'Through partners');?></button>
					<button type="button" class="btn btn-outline-secondary cb-map-mode<?php echo ($this->initialMode === 'direct') ? ' active' : '';?>" data-mode="direct" aria-pressed="<?php echo ($this->initialMode === 'direct') ? 'true' : 'false';?>"><?php echo KText::_('COMMERCE2_MAP_OWN_SALES', 'Own sales');?></button>
					<button type="button" class="btn btn-outline-secondary cb-map-mode<?php echo ($this->initialMode === 'trend') ? ' active' : '';?>" data-mode="trend" aria-pressed="<?php echo ($this->initialMode === 'trend') ? 'true' : 'false';?>"><?php echo KText::_('COMMERCE2_MAP_MODE_TREND', 'Trend');?></button>
				</div>
			</div>

			<div class="cb-map-control">
				<span class="cb-map-control-label" id="cb-map-level-label"><?php echo KText::_('COMMERCE2_MAP_LEVEL_LABEL', 'Select by');?></span>
				<div class="btn-group btn-group-sm" role="group" aria-labelledby="cb-map-level-label">
					<button type="button" class="btn btn-outline-secondary cb-map-level active" data-level="country" aria-pressed="true"><?php echo KText::_('COMMERCE2_MAP_LEVEL_COUNTRY', 'Country');?></button>
					<button type="button" class="btn btn-outline-secondary cb-map-level" data-level="region" aria-pressed="false"><?php echo KText::_('COMMERCE2_MAP_LEVEL_REGION', 'State');?></button>
					<button type="button" class="btn btn-outline-secondary cb-map-level" data-level="partner" aria-pressed="false"><?php echo KText::_('COMMERCE2_MAP_LEVEL_PARTNER', 'Partner territory');?></button>
				</div>
			</div>

			<div class="cb-map-control">
				<span class="cb-map-control-label" id="cb-map-doc-label"><?php echo KText::_('COMMERCE2_MAP_DOC_LABEL', 'Figures');?></span>
				<div class="btn-group btn-group-sm" role="group" aria-labelledby="cb-map-doc-label">
					<button type="button" class="btn btn-outline-secondary cb-map-doc active" data-doc="orders" aria-pressed="true"><?php echo KText::_('COMMERCE2_MAP_ORDERS_WORD', 'Orders');?></button>
					<button type="button" class="btn btn-outline-secondary cb-map-doc" data-doc="quotes" aria-pressed="false"><?php echo KText::_('COMMERCE2_MAP_QUOTES_WORD', 'Quotes');?></button>
				</div>
			</div>

			<?php // The period picker is the shared one - the Conversation Journal filters with it too. ?>
			<?php echo ConfigboxPeriodPickerHelper::render(array(
				'shortcuts' => $this->periodShortcuts,
				'titles'    => $this->periods,
				'active'    => $this->period,
				'note'      => KText::_('COMMERCE2_MAP_PERIOD_NOTE', 'Both days are included. Compared with the same number of days before.'),
				'busyLabel' => KText::_('COMMERCE2_MAP_FIGURES_LOADING', 'Loading the figures'),
				'id'        => 'cb-map-period',
				'class'     => 'cb-map-control cb-map-period-control',
			));?>

		</div>

		<div class="alert alert-warning py-2 px-3 small cb-map-figures-error" hidden="hidden" role="alert"></div>

		<div class="cb-map-body">

			<div class="cb-map-main">

			<div class="cb-map-stage">

				<div class="cb-map-loading">
					<span class="spinner-border spinner-border-sm" aria-hidden="true"></span>
					<?php echo KText::_('COMMERCE2_MAP_LOADING', 'Loading the map…');?>
				</div>

				<svg class="cb-map-svg" xmlns="http://www.w3.org/2000/svg" preserveAspectRatio="xMidYMid meet" role="group" aria-label="<?php echo hsc($this->getPageTitle());?>">
					<defs>
						<pattern id="cb-map-hatch" patternUnits="userSpaceOnUse" width="7" height="7" patternTransform="rotate(45)">
							<rect class="cb-map-hatch-ground" width="7" height="7"></rect>
							<rect class="cb-map-hatch-line" width="3" height="7"></rect>
						</pattern>
					</defs>
					<g class="cb-map-viewport">
						<g class="cb-map-countries"></g>
						<g class="cb-map-regions"></g>
					</g>
				</svg>

				<div class="cb-map-tooltip" hidden="hidden" role="tooltip">
					<div class="cb-map-tooltip-title"></div>
					<div class="cb-map-tooltip-line"></div>
					<div class="cb-map-tooltip-hint" hidden="hidden"></div>
				</div>

				<div class="btn-group-vertical btn-group-sm cb-map-zoom" role="group" aria-label="<?php echo hsc(KText::_('COMMERCE2_MAP_ZOOM_LABEL', 'Zoom'));?>">
					<button type="button" class="btn btn-outline-primary cb-map-zoom-in" title="<?php echo hsc(KText::_('COMMERCE2_MAP_ZOOM_IN', 'Zoom in'));?>" aria-label="<?php echo hsc(KText::_('COMMERCE2_MAP_ZOOM_IN', 'Zoom in'));?>">+</button>
					<button type="button" class="btn btn-outline-primary cb-map-zoom-out" title="<?php echo hsc(KText::_('COMMERCE2_MAP_ZOOM_OUT', 'Zoom out'));?>" aria-label="<?php echo hsc(KText::_('COMMERCE2_MAP_ZOOM_OUT', 'Zoom out'));?>">−</button>
					<button type="button" class="btn btn-outline-primary cb-map-zoom-reset" title="<?php echo hsc(KText::_('COMMERCE2_MAP_ZOOM_RESET', 'Show the whole world'));?>" aria-label="<?php echo hsc(KText::_('COMMERCE2_MAP_ZOOM_RESET', 'Show the whole world'));?>">⤢</button>
				</div>

			</div>

			<p class="cb-map-touch-hint"><?php echo KText::_('COMMERCE2_MAP_TOUCH_HINT', 'Use two fingers to move and zoom the map.');?></p>

			<div class="cb-map-legend" aria-live="polite"></div>

			</div>

			<aside class="cb-map-panel" aria-live="polite">
				<div class="cb-map-panel-body"></div>
			</aside>

		</div>

	</div>

	<?php // Its rows are written by the map's script (renderTable), so they follow what is assigned on this page. ?>
	<?php if (!$this->embedded) { ?>
	<section class="cb-map-table mt-4" hidden="hidden">
		<?php // Not an <h2>: the admin's heading styles would outweigh the section title's. ?>
		<div class="cb-map-section-title" role="heading" aria-level="2"><?php echo KText::_('COMMERCE2_MAP_TABLE_TITLE_ALL', 'All assigned territories');?></div>
		<div class="table-responsive">
			<table class="table table-sm align-middle">
				<thead>
					<tr>
						<th><?php echo KText::_('COMMERCE2_TERRITORY', 'Territory');?></th>
						<th><?php echo KText::_('COMMERCE2_MAP_ASSIGNED', 'Sales partner');?></th>
						<th class="text-end"><?php echo KText::_('COMMERCE2_MAP_THROUGH_PARTNERS', 'Through partners');?></th>
						<th class="text-end"><?php echo KText::_('COMMERCE2_MAP_OWN_SALES', 'Own sales');?></th>
					</tr>
				</thead>
				<tbody class="cb-map-table-rows"></tbody>
			</table>
		</div>
		<p class="small text-body-secondary mb-0"><span class="cb-map-table-period"></span> <?php echo KText::_('COMMERCE2_MAP_FIGURES_NOTE_2', 'Net value and, in brackets, the number of documents, by the country and region of the billing address. Cancelled orders and declined or expired quotes are left out.');?></p>
	</section>
	<?php } ?>

</div>
