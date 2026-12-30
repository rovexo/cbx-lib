<?php
defined('CB_VALID_ENTRY') or die();
/**
 * What the update to the new permissions changed in this store (Access\Staff\UpdateNotice), until somebody has read it.
 *
 * @var $this ConfigboxViewAdmindashboard
 */
if (!$this->permissionPoints) {
	return;
}
?>
<section class="cb-dash-card cb-dash-permissions" data-cb-permissions-notice aria-labelledby="cb-dash-permissions-title">
	<div class="cb-dash-card-header"><h2 class="cb-dash-card-title" id="cb-dash-permissions-title"><?php echo hsc(KText::_('PERMISSIONS_NOTICE_TITLE', 'Permissions are new in this version'));?></h2></div>
	<div class="cb-dash-permissions-body">
		<p><?php echo hsc(KText::_('PERMISSIONS_NOTICE_TEXT', 'CBX now has roles for the catalogue, quotes, orders, payments and more. Please look through these points once.'));?></p>
		<ul class="cb-dash-permissions-points">
			<?php foreach ($this->permissionPoints as $point) { ?>
				<li><span><?php echo hsc($point['what']);?></span> <a class="text-decoration-none" href="<?php echo hsc(KLink::getRoute('index.php?option=com_configbox&controller='.$point['controller'].($point['screen'] !== '' ? '&screen='.$point['screen'] : ''), false));?>"><?php echo hsc($point['todo']);?></a></li>
			<?php } ?>
		</ul>
		<div class="d-flex flex-wrap gap-2">
			<a class="btn btn-primary" href="<?php echo hsc(KLink::getRoute('index.php?option=com_configbox&controller=adminpermissions', false));?>"><?php echo hsc(KText::_('PERMISSIONS_NOTICE_OPEN', 'Open Permissions'));?></a>
			<button type="button" class="btn btn-outline-secondary" data-cb-permissions-notice-read><?php echo hsc(KText::_('PERMISSIONS_NOTICE_READ', 'I have seen this'));?></button>
		</div>
	</div>
</section>
