<?php
defined('CB_VALID_ENTRY') or die();
/** @var $this ConfigboxViewQuestion */
?>
<?php if ($this->question->el_image) { ?>
	<img class="<?php echo hsc($this->imageCssClasses);?>" src="<?php echo $this->imageSrc;?>" alt="<?php echo hsc($this->question->title);?>"<?php echo $this->imagePreloadAttributes;?> />
<?php } ?>