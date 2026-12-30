<?php
defined('CB_VALID_ENTRY') or die();
/**
 * One's own connected Claude apps.
 *
 * @var $this \Rovexo\CbxCore\Api\Views\Admin\MyKeysView
 */
?>
<section class="card my-3 cb-keys-apps" aria-labelledby="cb-keys-apps-title">
	<div class="card-body">
		<h2 class="h5" id="cb-keys-apps-title"><?php echo hsc(KText::_('KEYS_MY_APPS', 'My Claude apps'));?></h2>
		<p class="text-body-secondary"><?php echo hsc(KText::_('KEYS_MY_APPS_TEXT', 'Connect an app from the assistant\'s panel. It works with your rights.'));?></p>
		<?php KenedoView::getView('ConfigboxViewAdminassistantapp')->prepareList($this->getUserId())->renderView('list');?>
	</div>
</section>
