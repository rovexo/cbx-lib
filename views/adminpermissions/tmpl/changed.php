<?php
defined('CB_VALID_ENTRY') or die();
/**
 * The role was changed elsewhere since this page was opened: both versions. Saving again keeps what was chosen here.
 *
 * @var $this \Rovexo\CbxCore\Access\Views\Admin\PermissionsView
 */
?>
<div class="alert alert-warning" role="alert">
	<p class="fw-semibold mb-1"><?php echo hsc(KText::_('PERMISSIONS_CHANGED_TITLE', 'Somebody changed this role in the meantime. Nothing was saved yet.'));?></p>
	<p><?php echo hsc(KText::_('PERMISSIONS_CHANGED_TEXT', 'Press Save again to keep what you chose here, or open the page again to see the role as it is now.'));?></p>
	<?php if ($this->differences) { ?>
		<table class="table table-sm mb-0">
			<thead><tr><th scope="col"><?php echo hsc(KText::_('PERMISSIONS_AREA_OR_RIGHT', 'Area or right'));?></th><th scope="col"><?php echo hsc(KText::_('PERMISSIONS_CHANGED_THERE', 'Now'));?></th><th scope="col"><?php echo hsc(KText::_('PERMISSIONS_CHANGED_HERE', 'You chose'));?></th></tr></thead>
			<tbody><?php foreach ($this->differences as $difference) { ?><tr><th scope="row"><?php echo hsc($difference['label']);?></th><td><?php echo hsc($difference['there']);?></td><td><?php echo hsc($difference['chosen']);?></td></tr><?php } ?></tbody>
		</table>
	<?php } ?>
</div>
