<?php
defined('CB_VALID_ENTRY') or die();
/**
 * @var $this \Rovexo\CbxCore\Access\Views\Admin\PermissionsView
 */
$tables = array(
	array('title' => KText::_('PERMISSIONS_REQUESTS', 'Requests'), 'what' => KText::_('PERMISSIONS_REQUEST', 'Request'), 'who' => KText::_('PERMISSIONS_TOLD', 'Told, and decides'), 'also' => KText::_('PERMISSIONS_ALSO_DECIDE', 'May decide as well'), 'rows' => $this->requests),
	array('title' => KText::_('PERMISSIONS_CHAT', 'What visitors ask for in the AI chat'), 'what' => KText::_('PERMISSIONS_WHAT', 'What'), 'who' => KText::_('PERMISSIONS_GOES_TO', 'Goes to'), 'also' => KText::_('PERMISSIONS_ALSO_SEE', 'May see it as well'), 'rows' => $this->conversations),
);
?>
<h1 class="cb-permissions-title"><?php echo hsc(KText::_('PERMISSIONS_TITLE', 'Permissions'));?></h1>
<?php $this->renderView('tabs');?>
<p class="cb-permissions-intro"><?php echo hsc(KText::_('PERMISSIONS_HANDLES_INTRO', 'Some things wait for a person at your store. Choose who is told about them and decides.'));?></p>
<?php foreach ($tables as $table) { ?>
	<h2><?php echo hsc($table['title']);?></h2>
	<div class="table-responsive"><table class="table align-middle cb-permissions-list cb-permissions-stacked">
		<thead><tr><th scope="col"><?php echo hsc($table['what']);?></th><th scope="col"><?php echo hsc($table['who']);?></th><th scope="col"><?php echo hsc($table['also']);?></th><th scope="col"><span class="visually-hidden"><?php echo hsc(KText::_('PERMISSIONS_CHANGE', 'Change'));?></span></th></tr></thead>
		<tbody>
			<?php foreach ($table['rows'] as $row) { ?>
				<tr data-handler="<?php echo hsc($row['key']);?>">
					<th scope="row"><?php echo hsc($row['label']);?></th>
					<td data-label="<?php echo hsc($table['who']);?>">
						<?php if ($row['first'] !== '') { ?><span class="d-block"><?php echo hsc($row['first']);?></span><?php } ?>
						<?php if ($row['people']) { foreach ($row['people'] as $person) { $obstacle = $this->getObstacle($person); ?><span class="cb-permissions-pill<?php echo ($obstacle !== '') ? ' is-warning' : '';?>"><?php echo hsc($person['name'].($obstacle !== '' ? ': '.$obstacle : ''));?></span> <?php } } else { ?><span class="cb-permissions-pill is-warning"><?php echo hsc(KText::_('PERMISSIONS_NOBODY_TOLD', 'Nobody is told'));?></span><?php } ?>
						<?php if ($row['inherited'] && $row['people']) { ?><span class="cb-permissions-covers"><?php echo hsc(KText::_('PERMISSIONS_FROM_DEFAULT', 'From the first row'));?></span><?php } ?>
					</td>
					<td data-label="<?php echo hsc($table['also']);?>"><?php echo hsc($row['alsoText']);?></td>
					<td class="cb-permissions-change"><?php if ($row['mayChange']) { ?><a class="btn btn-sm btn-outline-secondary" href="<?php echo hsc($this->getUrl('handler', '&handler='.rawurlencode($row['key'])));?>" aria-label="<?php echo hsc(KText::_('PERMISSIONS_CHANGE', 'Change').': '.$row['label']);?>"><?php echo hsc(KText::_('PERMISSIONS_CHANGE', 'Change'));?></a><?php } ?></td>
				</tr>
			<?php } ?>
		</tbody>
	</table></div>
<?php } ?>
<?php if ($this->websiteSignIn !== null) { $this->renderView('websitesignin'); } ?>
