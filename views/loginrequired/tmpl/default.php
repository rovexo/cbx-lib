<?php
defined('CB_VALID_ENTRY') or die();
/** @var $this ConfigboxViewLoginrequired */
?>
<div <?php echo $this->getViewAttributes();?>>

	<p class="loginrequired-note"><?php echo KText::_('Please sign in to configure this product.');?></p>

	<?php if ($this->loginUrl) { ?>
		<a class="btn btn-primary loginrequired-login" href="<?php echo hsc($this->loginUrl);?>"><?php echo KText::_('Sign in');?></a>
	<?php } ?>

</div>
