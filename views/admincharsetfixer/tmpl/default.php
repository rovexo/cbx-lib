<?php
defined('CB_VALID_ENTRY') or die();
/** @var $this ConfigboxViewAdmincharsetfixer */

$count = count($this->nonConformingTables);
?>

<div <?php echo $this->getViewAttributes();?>>

	<div class="cb-toolbar">
		<h1 class="cb-title"><?php echo KText::_('Database Character Set');?></h1>
		<?php if ($count) { ?>
			<div class="cb-task-buttons">
				<button type="button" class="btn btn-primary trigger-charset-run"><?php echo KText::sprintf('Convert %s tables to %s', $count, hsc($this->targetCollation));?></button>
			</div>
		<?php } ?>
	</div>

	<div class="cb-charset-fixer"
		 data-total="<?php echo (int)$count;?>"
		 data-target="<?php echo hsc($this->targetCollation);?>">

		<div class="cb-charset-intro">
			<p><?php echo KText::sprintf('CBX works best when all of its tables share one character set and collation: %s. utf8mb4 stores the full range of Unicode (including 4-byte characters like emoji), and a single collation avoids "illegal mix of collations" errors in queries that join CBX tables.', '<strong>'.hsc($this->targetCollation).'</strong>');?></p>
			<p><?php echo KText::sprintf('%s of your %s CBX tables are not yet on the target. The conversion runs one table at a time and is safe to re-run — if it is interrupted, just start it again and it continues where it left off.', '<strong>'.(int)$count.'</strong>', (int)$this->totalTables);?></p>
		</div>

		<!-- Progress (revealed by JS while running) -->
		<div class="cb-charset-progress" hidden>
			<div class="progress" role="progressbar" aria-label="<?php echo hsc(KText::_('Conversion progress'));?>">
				<div class="progress-bar cb-charset-progress-bar" style="width:0%"></div>
			</div>
			<div class="cb-charset-progress-text"></div>
		</div>

		<!-- Success (revealed by JS or shown when nothing to do) -->
		<div class="cb-charset-alldone"<?php echo ($count ? ' hidden' : '');?>>
			<span class="fa fa-check-circle" aria-hidden="true"></span>
			<?php echo KText::sprintf('All CBX tables are on %s.', hsc($this->targetCollation));?>
		</div>

		<!-- Error (revealed by JS on failure) -->
		<div class="cb-charset-error" hidden></div>

		<?php if ($count) { ?>
			<h3 class="cb-charset-list-heading"><?php echo KText::_('Tables to convert');?></h3>
			<ul class="cb-charset-list">
				<?php foreach ($this->nonConformingTables as $tableName) { ?>
					<li class="cb-charset-list-item" data-table="<?php echo hsc($tableName);?>"><?php echo hsc($tableName);?></li>
				<?php } ?>
			</ul>
		<?php } ?>

	</div>

</div>
