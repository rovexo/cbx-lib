<?php
defined('CB_VALID_ENTRY') or die();
/**
 * The page layout's visualization block: the product picture, or the composite / 3D visualization.
 * Rendered only when the layout shows it at some screen size (ConfigboxPageLayout::showsBlock()).
 *
 * @var $this ConfigboxViewConfiguratorpage
 */
?>
<div class="cb-configurator-visual wrapper-visualization">
	<div class="visualization">
		<?php if ($this->showVisualization) { ?>
			<?php echo $this->visualizationHtml; ?>
		<?php } else { ?>
			<img src="<?php echo $this->product->prod_image_href;?>" alt="<?php echo hsc($this->product->title);?>" />
		<?php } ?>
	</div>
</div>
