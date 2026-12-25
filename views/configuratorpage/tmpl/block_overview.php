<?php
defined('CB_VALID_ENTRY') or die();
/**
 * The page layout's overview block: the selections and their prices (ConfigboxViewBlockpricing). The
 * price bar's "View your configuration" link points at its id on a phone. Rendered only when the
 * layout shows it at some screen size (ConfigboxPageLayout::showsBlock()).
 *
 * @var $this ConfigboxViewConfiguratorpage
 */
?>
<section class="cb-card cb-configurator-summary wrapper-selections" id="cb-configurator-summary" aria-labelledby="cb-configurator-summary-title">
	<div class="cb-summary-head">
		<?php // A key of its own: "SELECTIONS" is also a back-office text, and a page that loads the back-office texts (a SEF page's first load) showed the back office's wording here. ?>
		<h2 class="cb-title selections-title" id="cb-configurator-summary-title"><?php echo hsc(KText::_('CONFIGURATOR_SELECTIONS_TITLE', 'Your configuration'));?></h2>
	</div>
	<?php echo $this->selectionsHtml;?>
	<?php echo $this->overviewHasConfigurationLinks() ? $this->getConfigurationLinksHtml() : '';?>
</section>
