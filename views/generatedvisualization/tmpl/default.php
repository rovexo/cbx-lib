<?php
defined('CB_VALID_ENTRY') or die();
/**
 * configbox/visualization works on [data-cb-visualization] and the classes in it: -stage gets the 3D model, -image the
 * picture, -busy shows while a new one is made, -note when there is none.
 *
 * @var $this ConfigboxViewGeneratedvisualization
 */
?>
<div <?php echo $this->getViewAttributes();?>>
	<div class="cb-visualization<?php echo $this->isGenerated ? ' cb-visualization-generated' : '';?>"
		data-cb-visualization
		data-position-id="<?php echo (int) $this->cartPositionId;?>"
		data-state="<?php echo hsc($this->picture->state);?>"
		data-image-url="<?php echo hsc($this->picture->imageUrl);?>"
		data-model-url="<?php echo hsc($this->picture->modelUrl);?>"
		data-product-image-url="<?php echo hsc($this->product->prod_image_href);?>"
		data-alt="<?php echo hsc($this->product->title);?>">
		<div class="cb-visualization-stage">
			<img class="cb-visualization-image"<?php echo ($this->imageUrl !== '') ? ' src="'.hsc($this->imageUrl).'"' : ' hidden';?> alt="<?php echo hsc($this->product->title);?>" />
		</div>
		<?php $this->renderView('status');?>
	</div>
</div>
