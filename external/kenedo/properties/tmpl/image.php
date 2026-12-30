<?php
defined('CB_VALID_ENTRY') or die();
/**
 * @var $this KenedoPropertyImage
 */

$filename = $this->data->{$this->propertyName};
$pathUrl = $this->getPropertyDefinition('urlBase');
$pathFilesystem = $this->getPropertyDefinition('dirBase');
$fileMissing = ($filename && !is_file($pathFilesystem.'/'.$filename));
$fileSet = ($filename);
$optionTags = $this->getPropertyDefinition('optionTags');
$canDelete = ($fileSet && empty($optionTags['NODELETEFILE']) && ($this->isRequired() == false) && $this->data->id != 0);
?>

<div class="cb-file-wrapper">

	<div class="cb-file-current">
		<?php if ($filename) { ?>

			<?php if (!empty($pathUrl)) { ?>
				<span><?php echo KText::_('Current file:');?></span> <a title="<?php echo hsc($pathFilesystem.'/'.$filename);?>" class="kenedo-new-tab cb-file-link" href="<?php echo hsc($pathUrl.'/'.$filename);?>"><?php echo hsc($filename);?></a>
			<?php } else { ?>
				<span><?php echo KText::_('Current file:');?></span> <span title="<?php echo hsc($pathFilesystem.'/'.$filename);?>"><?php echo hsc($filename);?></span>
			<?php } ?>

			<?php if ($fileMissing) { ?>
				<span class="cb-file-missing"><?php echo KText::_('File missing');?></span>
			<?php } ?>

		<?php } else { ?>
			<span class="cb-file-none"><?php echo KText::_('No file stored yet');?></span>
		<?php } ?>
	</div>

	<?php if ($canDelete) { ?>
		<div class="cb-file-delete">
			<input type="checkbox" name="<?php echo $this->propertyName;?>-delete" value="1" id="<?php echo $this->propertyName;?>-delete" class="cb-file-delete-checkbox" />
			<label class="cb-file-delete-label" for="<?php echo $this->propertyName;?>-delete"><?php echo KText::_('Delete file at save');?></label>
		</div>
	<?php } ?>

	<div class="cb-file-upload">
		<a class="trigger-show-file-uploader"><?php echo ($filename) ? KText::_('Replace file') : KText::_('Upload a file');?></a>
	</div>

	<div class="cb-file-uploader">

		<?php
		$dims = $this->getPropertyDefinition('minimumDimensions', array());
		$extensions = $this->getPropertyDefinition('allowedExtensions', array());
		?>

		<?php if (!empty($dims['width'])) { ?>
			<div><?php echo KText::_('Minimum Width');?>: <?php echo intval($dims['width']);?>px</div>
		<?php } ?>

		<?php if (!empty($dims['height'])) { ?>
			<div><?php echo KText::_('Minimum Height');?>: <?php echo intval($dims['height']);?>px</div>
		<?php } ?>

		<?php if (count($extensions)) { ?>
			<div class="cb-file-valid-extensions">
				<?php echo KText::_('Valid image types');?>: <?php echo implode(', ', $extensions);?>
			</div>
		<?php } ?>

		<input class="cb-file-upload-field" type="file" name="<?php echo $this->propertyName;?>" />
		<a class="trigger-file-upload-cancel"><?php echo KText::_('Cancel');?></a>

	</div>

</div>