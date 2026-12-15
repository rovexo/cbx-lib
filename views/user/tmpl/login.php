<?php
defined('CB_VALID_ENTRY') or die();
/**
 * ConfigBox's sign-in page. The card itself is the layout loginform - the sign-in modal shows the
 * same one (see that template).
 *
 * The wrapper attributes carry the JS init calls - without them the form is not sent by the script.
 *
 * @var $this ConfigboxViewUser
 */
?>
<div <?php echo $this->getViewAttributes();?>>
<div id="layout-login">
	<?php echo $this->getViewOutput('loginform');?>
</div>
</div>
