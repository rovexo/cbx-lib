<?php
defined('CB_VALID_ENTRY') or die();
/**
 * The dashboard's first card where Commerce and sales partners are on: the territory map
 * (ConfigboxViewSalesPartnerMap, embedded), opened on the sales trends. Its own screen has the table of
 * assigned territories.
 *
 * Uses $this->territoryMapHtml, urlTerritoryMap.
 *
 * @var $this ConfigboxViewAdmindashboard
 */
?>
<div class="cb-dash-card cb-dash-territories">
	<div class="cb-dash-card-header">
		<h2 class="cb-dash-card-title"><?php echo KText::_('DASHBOARD_TERRITORIES_TITLE', 'Sales by territory');?></h2>
		<a class="cb-dash-card-more cb-dash-territories-open" href="<?php echo hsc($this->urlTerritoryMap);?>"><?php echo KText::_('DASHBOARD_TERRITORIES_OPEN', 'Open the map');?></a>
	</div>
	<?php echo $this->territoryMapHtml;?>
</div>
