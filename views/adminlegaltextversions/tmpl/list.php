<?php
defined('CB_VALID_ENTRY') or die();
/**
 * @var $this ConfigboxViewAdminlegaltextversions
 *
 * The version history of one text, newest first: the date it was saved (the one in force marked "Current"), who
 * saved it, how many orders accepted it, a link to read it. The language is named when more than one has versions.
 * Read-only.
 */
?>
<div class="cb-legal-versions-history">
	<div class="cb-legal-versions-title"><?php echo hsc(sprintf(KText::_('LEGAL_VERSIONS_HISTORY_TITLE', '%s – version history'), $this->textLabel));?></div>
	<table class="table table-sm mb-1 cb-legal-versions-list">
		<thead>
			<tr>
				<th scope="col"><?php echo hsc(KText::_('LEGAL_VERSIONS_DATE', 'Version of'));?></th>
				<?php if ($this->showLanguage) { ?>
					<th scope="col"><?php echo hsc(KText::_('LEGAL_VERSIONS_LANGUAGE', 'Language'));?></th>
				<?php } ?>
				<th scope="col"><?php echo hsc(KText::_('LEGAL_VERSIONS_AUTHOR', 'Saved by'));?></th>
				<th scope="col" class="text-end"><?php echo hsc(KText::_('LEGAL_VERSIONS_ORDERS', 'Orders'));?></th>
				<th scope="col"><span class="visually-hidden"><?php echo hsc(KText::_('LEGAL_VERSIONS_VIEW', 'View'));?></span></th>
			</tr>
		</thead>
		<tbody>
			<?php foreach ($this->versions as $version) { ?>
				<tr class="cb-legal-versions-row<?php echo $version->isCurrent ? ' cb-legal-versions-row-current' : '';?>" data-version-id="<?php echo (int) $version->id;?>">
					<td>
						<?php echo hsc($version->date);?>
						<?php if ($version->isCurrent) { ?>
							<span class="badge text-bg-success cb-legal-versions-current-badge"><?php echo hsc(KText::_('LEGAL_VERSIONS_CURRENT_BADGE', 'Current'));?></span>
						<?php } ?>
					</td>
					<?php if ($this->showLanguage) { ?>
						<td><?php echo hsc($version->languageName);?></td>
					<?php } ?>
					<td><?php echo hsc($version->author);?></td>
					<td class="text-end cb-legal-versions-orders"><?php echo (int) $version->orderCount;?></td>
					<td class="text-end"><a class="cb-legal-versions-view" href="<?php echo hsc($version->viewUrl);?>" target="_blank" rel="noopener"><?php echo hsc(KText::_('LEGAL_VERSIONS_VIEW', 'View'));?></a></td>
				</tr>
			<?php } ?>
		</tbody>
	</table>
	<p class="form-text mt-0 cb-legal-versions-note"><?php echo hsc(KText::_('LEGAL_VERSIONS_NOTE', 'Saving a changed text starts a new version. Old versions stay, so every order keeps the text its customer accepted.'));?></p>
</div>
