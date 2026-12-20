<?php
defined('CB_VALID_ENTRY') or die();
/** @var $this ConfigboxViewConfiguratorpage */
?>
<div <?php echo $this->getViewAttributes();?>>

	<?php if ($this->canQuickEdit) { ?>
		<?php echo $this->pageEditButtonsHtml;?>
	<?php } ?>

	<?php if ($this->structuredData) { ?>
		<script type="application/ld+json"><?php echo $this->structuredData;?></script>
	<?php } ?>

	<?php echo $this->getViewOutput('agenthandoff');?>

	<?php // The page layout (ConfigboxPageLayout), in Bootstrap columns: a row, its areas as columns, in them each block (a sub-template, block_*.php) in a column of its own ?>
	<div class="<?php echo hsc($this->pageLayout->getContainerClasses());?>">
		<?php foreach ($this->pageLayout->getAreas() as $area => $blocks) { ?>
			<div class="<?php echo hsc($this->pageLayout->getAreaClasses($area));?>">
				<?php foreach ($blocks as $block) { ?>
					<div class="<?php echo hsc($this->pageLayout->getBlockClasses($block));?>">
						<?php echo $this->getViewOutput('block_'.$block);?>
					</div>
				<?php } ?>
			</div>
		<?php } ?>
	</div>

	<?php if ($this->showProductDetailPanes) { ?>
		<div class="product-detail-panes-wrapper"><?php echo $this->productDetailPanes; ?></div>
	<?php } ?>

	<?php echo $this->getViewOutput('pricebar');?>

	<div id="configurator-data" data-json="<?php echo hsc($this->configuratorDataJson);?>"></div>

	<?php if ($this->useGaEnhancedTracking) $this->renderView('metadata'); ?>

</div>
