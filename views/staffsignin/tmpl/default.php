<?php
defined('CB_VALID_ENTRY') or die();
/**
 * The staff sign-in on the page Approvals: one step at a time.
 *
 * @var $this \Rovexo\CbxCore\Access\Views\StaffSignInView
 */
?>
<div <?php echo $this->getViewAttributes();?>>
	<section class="cb-card c2p-card cb-staff-signin" data-part="<?php echo hsc($this->part);?>">
		<?php if ($this->notice !== '') { ?><p class="cb-notice cb-staff-signin-notice" role="status"><?php echo hsc($this->notice);?></p><?php } ?>
		<?php $this->renderView($this->part);?>
	</section>
</div>
