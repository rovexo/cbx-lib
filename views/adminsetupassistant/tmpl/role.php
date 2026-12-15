<?php
defined('CB_VALID_ENTRY') or die();
/**
 * @var $this ConfigboxViewAdminsetupassistant
 *
 * One role of a step (ConfigboxSetupAssistant::getRoleView()): who decides requests, who prices quotes.
 * The first row is answered with You / Somebody else / (Keep as it is) / Decide later; further rows
 * (a kind of approval with people of its own) sit behind a button, each a list with "Same as above".
 *
 * Posted as roles[<role>__<row>] (an account id or a choice word); "Somebody else" posts `other`
 * and the account in roles_other[<role>__<row>].
 *
 * The recommendations' role (ROLE_RECOMMENDATIONS) differs in three ways: the first row (the
 * supervisor) also offers "No supervisor", its group rows are always shown and offer "Nobody yet"
 * instead of "Same as above", and an account that cannot open the back office is marked - the
 * recommendations are worked there.
 */

$roleView = $this->roleView;
$role = $roleView['role'];
$candidates = $roleView['candidates'];
$youAccount = null;
$others = array();

foreach ($candidates as $id => $candidate) {
	if ($candidate->isYou) {
		$youAccount = $candidate;
	}
	else {
		$others[$id] = $candidate;
	}
}

$isRecommendations = ($role === ConfigboxSetupAssistant::ROLE_RECOMMENDATIONS);
$noBackOfficeText = KText::_('ACCOUNT_LIST_NO_BACKOFFICE', 'Cannot open the back office');

$accountLabel = function ($candidate) use ($noBackOfficeText) {
	return $candidate->name.($candidate->email !== '' ? ' ('.$candidate->email.')' : '')
		.(!empty($candidate->noBackOffice) ? ' - '.$noBackOfficeText : '');
};

$mainRows = array();
$kindRows = array();
foreach ($roleView['rows'] as $row) {
	if ($row['main']) {
		$mainRows[] = $row;
	}
	else {
		$kindRows[] = $row;
	}
}
$kindsId = 'cb-sa-role-kinds-'.$role;
// "Somebody else" and the kinds' lists search every account of the site as the owner types.
$searchUrl = $isRecommendations ? ConfigboxBackOfficeAccounts::getSearchUrl() : KLink::getRoute('index.php?option=com_configbox&controller=adminpicker&task=accounts&output_mode=view_only', false);
$searchAttributes = ' data-picker-search-url="'.hsc($searchUrl).'" data-picker-min-chars="0"';
// Open when a kind names people of its own already, so the page does not hide what is set. The
// recommendations' groups are part of the question and always shown.
$kindsOpen = $isRecommendations;
foreach ($kindRows as $row) {
	if ($row['selected'] !== ConfigboxSetupAssistant::CHOICE_SAME) {
		$kindsOpen = true;
	}
}
?>
<fieldset class="cb-sa-role" data-role="<?php echo hsc($role);?>">

	<?php // The legend repeats nothing: where the step is about this role alone, its heading says it already. ?>
	<legend class="cb-sa-role-title<?php echo ($roleView['title'] === $this->step['title']) ? ' visually-hidden' : '';?>"><?php echo hsc($roleView['title']);?></legend>

	<p class="form-text cb-sa-role-grant">
		<?php if ($isRecommendations) { ?>
			<?php echo KText::_('SETUP_ROLE_RECOMMENDATIONS_GRANT', 'You can choose any account of your website - type a name or e-mail address. The people you choose see their recommendations in the back office and on their dashboard, and get an e-mail when there is something for them.');?>
			<?php echo hsc(ConfigboxBackOfficeAccounts::getOfferedNote());?>
		<?php } elseif ($roleView['cannotGive'] === '') { ?>
			<?php echo hsc(sprintf(($role === ConfigboxSetupAssistant::ROLE_PRICERS)
				? KText::_('SETUP_ROLE_GRANT_PRICERS_LIST', 'You can choose any account of your website - type a name or e-mail address. Whoever you choose can price quotes, in the back office and on your website, and is put into the website group "%s", which shows them the menu item.')
				: KText::_('SETUP_ROLE_GRANT_APPROVALS_LIST', 'You can choose any account of your website - type a name or e-mail address. Whoever you choose can decide these requests, in the back office and on the Approvals page of your website, and is put into the website group "%s", which shows them the menu item.'), $roleView['groupTitle']));?>
		<?php } else { ?>
			<?php echo hsc(($role === ConfigboxSetupAssistant::ROLE_PRICERS)
				? KText::_('SETUP_ROLE_GRANT_PRICERS_NOGROUP', 'You can choose any account of your website - type a name or e-mail address. Whoever you choose can price quotes, in the back office and on your website.')
				: KText::_('SETUP_ROLE_GRANT_APPROVALS_NOGROUP', 'You can choose any account of your website - type a name or e-mail address. Whoever you choose can decide these requests, in the back office and on the Approvals page of your website.'));?>
		<?php } ?>
	</p>

	<?php foreach ($mainRows as $row) {
		$field = $role.'__'.$row['key'];
		$fieldId = 'cb-sa-role-'.$field;
		$selected = $row['selected'];
		$selectedOther = isset($others[$selected]) ? $selected : '';
		?>
		<div class="cb-sa-field cb-sa-role-row" data-property="<?php echo hsc('role-'.$field);?>">

			<?php if (count($roleView['rows']) > 1) { ?>
				<div class="property-label"><?php echo hsc($row['label']);?></div>
			<?php } ?>
			<?php if ($isRecommendations) { ?>
				<p class="form-text mt-0"><?php echo KText::_('SETUP_ROLE_RECOMMENDATIONS_SUPERVISOR_TEXT', 'One person who gets every new recommendation first, hands each to somebody with a deadline, and completes it when the work is ready for review.');?></p>
			<?php } ?>

			<div class="cb-sa-choices" role="radiogroup" aria-label="<?php echo hsc($roleView['title']);?>">

				<?php if ($youAccount) { ?>
					<label class="cb-sa-choice">
						<input class="cb-sa-choice-input" type="radio" name="<?php echo hsc('roles['.$field.']');?>" value="<?php echo hsc($youAccount->id);?>"<?php echo ((string) $selected === (string) $youAccount->id) ? ' checked' : '';?>>
						<span class="cb-sa-choice-title"><?php echo KText::_('SETUP_ROLE_YOU', 'You');?></span>
						<span class="cb-sa-choice-text"><?php echo hsc($accountLabel($youAccount));?></span>
					</label>
				<?php } ?>

				<div class="cb-sa-choice cb-sa-choice--other">
						<label class="cb-sa-choice-other-label">
							<input class="cb-sa-choice-input" type="radio" name="<?php echo hsc('roles['.$field.']');?>" value="other"<?php echo ($selectedOther !== '') ? ' checked' : '';?>>
							<span class="cb-sa-choice-title"><?php echo KText::_('SETUP_ROLE_SOMEBODY_ELSE', 'Somebody else');?></span>
						</label>
						<select class="form-select cb-sa-choice-select" name="<?php echo hsc('roles_other['.$field.']');?>" id="<?php echo hsc($fieldId.'-other');?>" aria-label="<?php echo hsc(KText::_('SETUP_ROLE_SOMEBODY_ELSE', 'Somebody else'));?>"<?php echo $searchAttributes;?> placeholder="<?php echo hsc(KText::_('ACCOUNT_LIST_PICK', 'Type a name or e-mail address'));?>">
							<?php if ($selectedOther === '') { ?>
								<option value=""><?php echo KText::_('ACCOUNT_LIST_PICK', 'Type a name or e-mail address');?></option>
							<?php } ?>
							<?php foreach ($others as $id => $candidate) { ?>
								<option value="<?php echo hsc($id);?>"<?php echo ((string) $id === (string) $selectedOther) ? ' selected' : '';?>><?php echo hsc($accountLabel($candidate));?></option>
							<?php } ?>
						</select>
				</div>

				<?php if ($row['keepLabel'] !== '') { ?>
					<label class="cb-sa-choice">
						<input class="cb-sa-choice-input" type="radio" name="<?php echo hsc('roles['.$field.']');?>" value="<?php echo hsc(ConfigboxSetupAssistant::CHOICE_KEEP);?>"<?php echo ($selected === ConfigboxSetupAssistant::CHOICE_KEEP) ? ' checked' : '';?>>
						<span class="cb-sa-choice-title"><?php echo KText::_('SETUP_ROLE_KEEP', 'Keep as it is');?></span>
						<span class="cb-sa-choice-text"><?php echo hsc($row['keepLabel']);?></span>
					</label>
				<?php } ?>

				<?php if ($isRecommendations) { ?>
					<label class="cb-sa-choice">
						<input class="cb-sa-choice-input" type="radio" name="<?php echo hsc('roles['.$field.']');?>" value="<?php echo hsc(ConfigboxSetupAssistant::CHOICE_NONE);?>"<?php echo ($selected === ConfigboxSetupAssistant::CHOICE_NONE) ? ' checked' : '';?>>
						<span class="cb-sa-choice-title"><?php echo KText::_('SETUP_ROLE_RECOMMENDATIONS_NONE', 'No supervisor');?></span>
						<span class="cb-sa-choice-text"><?php echo KText::_('SETUP_ROLE_RECOMMENDATIONS_NONE_TEXT', 'Each group gets its own recommendations directly - the people chosen below.');?></span>
					</label>
				<?php } ?>

				<label class="cb-sa-choice">
					<input class="cb-sa-choice-input" type="radio" name="<?php echo hsc('roles['.$field.']');?>" value="<?php echo hsc(ConfigboxSetupAssistant::CHOICE_LATER);?>"<?php echo ($selected === ConfigboxSetupAssistant::CHOICE_LATER) ? ' checked' : '';?>>
					<span class="cb-sa-choice-title"><?php echo KText::_('SETUP_ROLE_LATER', 'Decide later');?></span>
					<span class="cb-sa-choice-text"><?php echo KText::_('SETUP_ROLE_LATER_TEXT', 'Nobody is chosen now. The step counts as skipped, and the dashboard keeps reminding you.');?></span>
				</label>

			</div>

			<div class="cb-sa-field-error text-danger" role="alert"></div>
		</div>
	<?php } ?>

	<?php if ($kindRows) { ?>
		<div class="cb-sa-role-kinds">
			<?php if ($isRecommendations) { ?>
				<div class="property-label fw-semibold cb-sa-role-groups-title"><?php echo KText::_('SETUP_ROLE_RECOMMENDATIONS_GROUPS', 'The people for each group');?></div>
				<p class="form-text mt-0"><?php echo KText::_('SETUP_ROLE_RECOMMENDATIONS_GROUPS_TEXT', 'Without a supervisor they get the recommendations of their group directly. With one, they are who the supervisor hands them to first. You can add more people per group in the Settings.');?></p>
			<?php } else { ?>
			<button type="button" class="btn btn-link cb-sa-role-kinds-toggle" aria-expanded="<?php echo $kindsOpen ? 'true' : 'false';?>" aria-controls="<?php echo hsc($kindsId);?>">
				<span class="fa fa-chevron-right cb-sa-role-kinds-chevron" aria-hidden="true"></span>
				<?php echo hsc(sprintf(KText::_('SETUP_ROLE_KINDS_TOGGLE', 'Somebody else for one kind of request (%d kinds)'), count($kindRows)));?>
			</button>
			<?php } ?>
			<div class="cb-sa-role-kinds-body" id="<?php echo hsc($kindsId);?>"<?php echo $kindsOpen ? '' : ' hidden';?>>
				<?php foreach ($kindRows as $row) {
					$field = $role.'__'.$row['key'];
					$fieldId = 'cb-sa-role-'.$field;
					?>
					<div class="cb-sa-field cb-sa-role-kind" data-property="<?php echo hsc('role-'.$field);?>">
						<label class="property-label" for="<?php echo hsc($fieldId);?>"><?php echo hsc($row['label']);?></label>
						<select class="form-select" name="<?php echo hsc('roles['.$field.']');?>" id="<?php echo hsc($fieldId);?>"<?php echo $searchAttributes;?>>
							<?php if ($isRecommendations) { ?>
								<option value="<?php echo hsc(ConfigboxSetupAssistant::CHOICE_NOBODY);?>"<?php echo ($row['selected'] === ConfigboxSetupAssistant::CHOICE_NOBODY) ? ' selected' : '';?>><?php echo KText::_('SETUP_ROLE_RECOMMENDATIONS_NOBODY', 'Nobody yet');?></option>
							<?php } else { ?>
								<option value="<?php echo hsc(ConfigboxSetupAssistant::CHOICE_SAME);?>"<?php echo ($row['selected'] === ConfigboxSetupAssistant::CHOICE_SAME) ? ' selected' : '';?>><?php echo KText::_('SETUP_ROLE_SAME', 'The same as for every kind');?></option>
							<?php } ?>
							<?php if ($row['keepLabel'] !== '') { ?>
								<option value="<?php echo hsc(ConfigboxSetupAssistant::CHOICE_KEEP);?>"<?php echo ($row['selected'] === ConfigboxSetupAssistant::CHOICE_KEEP) ? ' selected' : '';?>><?php echo hsc(KText::_('SETUP_ROLE_KEEP', 'Keep as it is').': '.$row['keepLabel']);?></option>
							<?php } ?>
							<?php foreach ($candidates as $id => $candidate) { ?>
								<option value="<?php echo hsc($id);?>"<?php echo ((string) $row['selected'] === (string) $id) ? ' selected' : '';?>><?php echo hsc($candidate->isYou ? KText::_('SETUP_ROLE_YOU', 'You').' - '.$accountLabel($candidate) : $accountLabel($candidate));?></option>
							<?php } ?>
						</select>
						<div class="cb-sa-field-error text-danger" role="alert"></div>
					</div>
				<?php } ?>
			</div>
		</div>
	<?php } ?>

</fieldset>
