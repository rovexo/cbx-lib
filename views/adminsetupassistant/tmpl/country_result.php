<?php
defined('CB_VALID_ENTRY') or die();
/**
 * The result of the country step: the features by what the rules say (required, recommended, your choice, not needed,
 * built in, not for your country). Required and recommended stay open; the others are folded behind one line that
 * says how many they hold and which are on. Each row: part country_row.
 *
 * @var $this ConfigboxViewAdminsetupassistant
 */
$compliance = $this->compliance;
?>
<section class="card cb-sa-result">
	<div class="card-body">

		<h3 class="cb-sa-result-heading"><?php echo KText::_('SETUP_ASSISTANT_RESULT_TITLE', 'What your store needs');?></h3>

		<?php if ($compliance['iso'] === '') { ?>
			<p class="cb-sa-result-intro"><?php echo KText::_('SETUP_ASSISTANT_RESULT_NO_COUNTRY', 'Choose the country of your business to see the list.');?></p>
		<?php } else { ?>
			<?php if (!empty($compliance['switchedOff'])) { ?>
				<?php // Features still on from a country they were for: saving switches them off - said before it happens ?>
				<div class="alert alert-info cb-sa-switched-off" role="note"><?php echo hsc(sprintf(KText::_('SETUP_ASSISTANT_NOT_FOR_COUNTRY_OFF', 'These are switched on but are for EU shops only, and your business is in %1$s: %2$s. Saving this step switches them off.'), $compliance['countryName'], implode(', ', $compliance['switchedOff'])));?></div>
			<?php } ?>
			<?php if ($compliance['noRules']) { ?>
				<div class="alert alert-warning cb-compliance-no-rules" role="note"><?php echo hsc(sprintf(KText::_('COMPLIANCE_NO_RULES', 'We have no rules on file for %s yet. Everything is listed as your choice – please decide with your adviser.'), $compliance['countryName']));?></div>
			<?php } ?>

			<?php foreach ($compliance['levels'] as $level => $group) {
				// What needs a decision stays open (required, recommended); your choice and built in are folded, the
				// line saying how many they hold and which are on.
				$folded = in_array($level, array(ConfigboxComplianceRules::LEVEL_CHOICE, ConfigboxComplianceRules::LEVEL_BUILTIN, ConfigboxComplianceRules::LEVEL_NOT_NEEDED, ConfigboxComplianceRules::LEVEL_NOT_FOR_COUNTRY), true);
				$groupId = 'cb-sa-result-'.preg_replace('/[^a-z_]/', '', $level);
				if ($folded) {
					if ($level === ConfigboxComplianceRules::LEVEL_BUILTIN) {
						$foldHint = implode(', ', array_map(function ($row) { return $row['title']; }, $group['rows']));
					}
					else {
						// "3 features, 1 switched on" / "3 features, none switched on"
						$on = count(array_filter($group['rows'], function ($row) { return (int) $row['value'] === 1; }));
						$count = count($group['rows']);
						$countText = ($count === 1) ? KText::_('SETUP_RESULT_FOLD_ONE', '1 feature') : sprintf(KText::_('SETUP_RESULT_FOLD_MANY', '%d features'), $count);
						$onText = ($on === 0) ? KText::_('SETUP_RESULT_FOLD_NONE_ON', 'none switched on') : (($on === $count && $count > 1) ? KText::_('SETUP_RESULT_FOLD_ALL_ON', 'all switched on') : sprintf(KText::_('SETUP_RESULT_FOLD_ON', '%d switched on'), $on));
						$foldHint = $countText.', '.$onText;
					}
				}
				?>
				<?php if ($folded) { ?>
					<button type="button" class="cb-disclosure cb-sa-result-fold" data-level="<?php echo hsc($level);?>" aria-expanded="false" aria-controls="<?php echo hsc($groupId);?>">
						<span class="cb-sa-result-fold-title"><?php echo hsc($group['heading']);?></span>
						<span class="cb-sa-result-fold-hint">· <?php echo hsc($foldHint);?></span>
					</button>
					<div class="cb-sa-result-group" id="<?php echo hsc($groupId);?>" data-level="<?php echo hsc($level);?>" hidden>
				<?php } else { ?>
					<h4 class="cb-sa-result-level" data-level="<?php echo hsc($level);?>"><?php echo hsc($group['heading']);?></h4>
					<div class="cb-sa-result-group" data-level="<?php echo hsc($level);?>">
				<?php } ?>
				<?php
				// A dependent is drawn indented under its parent only where the parent is the row list above it in
				// this group; under another heading it stands as a row of its own
				$shown = array();
				foreach ($group['rows'] as $row) {
					$this->complianceRow = $row;
					$this->complianceRowIndented = ($row['parent'] !== '' && in_array($row['parent'], $shown, true));
					$this->renderView('country_row');
					$shown[] = $row['feature'];
				}
				?>
				</div>
			<?php } ?>
		<?php } ?>

	</div>
</section>
