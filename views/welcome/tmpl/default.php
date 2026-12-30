<?php
defined('CB_VALID_ENTRY') or die();
/**
 * @var $this \Rovexo\CbxCore\Customer\Views\WelcomeView
 */
?>
<div <?php echo $this->getViewAttributes();?>>
	<?php $this->renderView('steps');?>
	<section class="cb-card c2p-card cb-welcome-card cb-welcome-<?php echo hsc($this->step);?>">
		<h1 class="page-title"><?php echo hsc($this->getPageTitle());?></h1>
		<?php $this->renderView($this->step);?>
	</section>
</div>
