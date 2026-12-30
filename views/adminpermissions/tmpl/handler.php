<?php
defined('CB_VALID_ENTRY') or die();
/**
 * @var $this \Rovexo\CbxCore\Access\Views\Admin\PermissionsView
 */
?>
<p class="cb-permissions-back"><a href="<?php echo hsc($this->getUrl('handles'));?>"><span aria-hidden="true">‹</span> <?php echo hsc(KText::_('PERMISSIONS_TAB_HANDLES', 'Who handles what'));?></a></p>
<h1 class="cb-permissions-title"><?php echo hsc($this->handler['label']);?></h1>
<form method="post" action="<?php echo hsc($this->getUrl('handles'));?>" class="cb-permissions-form cb-permissions-narrow" data-task="storeHandler">
	<input type="hidden" name="handler" value="<?php echo hsc($this->handler['key']);?>" />
	<?php if ($this->handlerFields) { ?>
		<?php foreach ($this->handlerFields as $field) { ?><?php echo $field->getPropertyFormOutput($this->settings);?><?php } ?>
	<?php } else { ?>
		<?php if ($this->managerFirst !== null) { ?>
			<div class="form-check form-switch mb-4">
				<input type="hidden" name="manager_first" value="0" />
				<input class="form-check-input" type="checkbox" role="switch" name="manager_first" value="1" id="cb-manager-first"<?php echo $this->managerFirst ? ' checked="checked"' : '';?> />
				<label class="form-check-label" for="cb-manager-first"><?php echo hsc(KText::_('PERMISSIONS_MANAGER_FIRST', 'Ask the regional manager first'));?><span class="form-text d-block mt-0"><?php echo hsc(KText::_('PERMISSIONS_MANAGER_FIRST_TEXT', 'When the customer belongs to one. Without a manager the people named here decide.'));?></span></label>
			</div>
		<?php } ?>
		<h2><?php echo hsc(KText::_('PERMISSIONS_WHO_DECIDES', 'People who decide'));?></h2>
		<p class="form-text"><?php echo hsc(KText::_('PERMISSIONS_WHO_DECIDES_TEXT', 'Each of them gets an e-mail for a new request. The first decision counts.'));?></p>
		<?php $this->renderView('handlerpeople');?>
		<div class="alert alert-info mt-3">
			<p class="fw-semibold mb-1"><?php echo hsc(KText::_('PERMISSIONS_NAMING_TITLE', 'Naming somebody gives them this decision only.'));?></p>
			<p class="mb-0"><?php echo hsc(KText::_('PERMISSIONS_NAMING_TEXT', 'Whoever has the right in a role may decide all of these requests, named or not.').' '.$this->handler['alsoText'].'.');?></p>
		</div>
	<?php } ?>
	<?php $this->renderView('buttons');?>
</form>
