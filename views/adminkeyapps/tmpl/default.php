<?php
defined('CB_VALID_ENTRY') or die();
/**
 * Everybody's connected Claude apps.
 *
 * @var $this \Rovexo\CbxCore\Api\Views\Admin\KeyAppsView
 */
?>
<div <?php echo $this->getViewAttributes();?>>
	<div class="cb-keys">
		<h1 class="cb-title"><?php echo hsc($this->pageTitle);?></h1>
		<?php $this->renderPartOf('adminapitokens', 'tabs');?>
		<?php KenedoView::getView('ConfigboxViewAdminassistantapp')->prepareList()->renderView('list');?>
	</div>
</div>
