<?php
defined('CB_VALID_ENTRY') or die();
/**
 * What has to be at Google, folded away. A line's data-keys are the entries it stands for; configbox/googleSetup puts
 * the states in and creates what is missing one by one.
 *
 * @var $this ConfigboxViewAdmingooglesetup
 */
$heads = array(
	'ga4' => array('Google Analytics 4', $this->hasTargets ? sprintf(KText::_('GOOGLE_SETUP_IN_PROPERTY', 'Property: %s'), $this->connection->property_name) : ''),
	'gtm' => array('Google Tag Manager', $this->hasTargets ? sprintf(KText::_('GOOGLE_SETUP_IN_CONTAINER', 'Container: %1$s, in the workspace %2$s'), $this->connection->container_name, ConfigboxGoogleSetup::WORKSPACE_NAME) : ''),
);
?>
<details class="cb-tracking-raw cb-google-entry-list">
	<summary><?php echo hsc(sprintf(KText::_('GOOGLE_SETUP_SHOW_ENTRIES', 'Show the entries (%s)'), count($this->definitions)));?></summary>
<?php foreach ($heads as $system => $head) { ?>
	<div class="card mb-3"><div class="card-body">
		<h3 class="h6 d-inline me-2"><?php echo hsc($head[0]);?></h3><span class="small text-body-secondary"><?php echo hsc($head[1]);?></span>
		<div class="table-responsive">
			<table class="table cb-google-entries">
				<thead><tr>
					<th scope="col"><?php echo hsc(KText::_('GOOGLE_SETUP_COL_NAME', 'Name'));?></th>
					<th scope="col"><?php echo hsc(KText::_('GOOGLE_SETUP_COL_PARAMETER', 'Parameter'));?></th>
					<th scope="col"><?php echo hsc(KText::_('GOOGLE_SETUP_COL_KIND', 'Kind'));?></th>
					<th scope="col" class="text-end"><?php echo hsc(KText::_('GOOGLE_SETUP_COL_STATE', 'State'));?></th>
				</tr></thead>
				<tbody>
					<?php foreach ($this->lines[$system] as $line) { ?>
						<tr data-system="<?php echo hsc($system);?>" data-keys="<?php echo hsc(implode(' ', $line['keys']));?>">
							<td class="cb-google-entry-title"><?php echo hsc($line['title']);?></td>
							<td><code><?php echo hsc($line['parameter']);?></code></td>
							<td><?php echo hsc($line['kind']);?></td>
							<td class="text-end"><span class="badge cb-google-state"></span></td>
						</tr>
					<?php } ?>
				</tbody>
			</table>
		</div>
	</div></div>
<?php } ?>
</details>
