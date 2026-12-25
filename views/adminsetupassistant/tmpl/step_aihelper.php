<?php
defined('CB_VALID_ENTRY') or die();
/**
 * Your AI helper ($this->stepData, ConfigboxSetupStepAihelper::prepare()): the provider as cards (the first three,
 * the rest behind "more providers"), the key with "Check the key", where to get one, and what the helper does in the
 * setup. A store whose key works already sees it connected, with the switch for the back-office assistant. Without the
 * AI add-on only the explanation shows (and the footer's one button, Continue - step continueOnly).
 *
 * Hooks: input[name=ai_provider], input[name=ai_key], .cb-sa-ai-check (checks without saving), .cb-sa-ai-result.
 *
 * @var $this ConfigboxViewAdminsetupassistant
 */
$data = $this->stepData;
$current = $data['current'];
$more = array_diff(array_keys($data['providers']), $data['prominent']);
$moreOpen = in_array($current, $more, true);
$disabled = $this->mayAct ? '' : ' disabled';
?>
<div class="cb-sa-ai" data-connected="<?php echo $data['connected'] ? '1' : '0';?>">

	<?php if (!$data['licensed']) { ?>
		<?php // Without the AI add-on: what it is and that the setup goes on without it - no providers, no key (the footer's one button is Continue) ?>
		<div class="alert alert-info cb-sa-ai-licence" role="note">
			<p class="mb-1"><strong><?php echo hsc(ConfigboxLicense::getAddonMissingNote());?></strong> – <?php echo KText::_('SETUP_STEP_AIHELPER_NEEDS_AI', 'The AI helper comes with the AI add-on.');?></p>
			<p class="mb-1 cb-sa-ai-licence-on"><?php echo KText::_('SETUP_STEP_AIHELPER_WITHOUT_ADDON', 'Everything in this setup works without it. Continue takes you to the next step; with the AI add-on you can connect the helper later in Settings › AI.');?></p>
			<?php if ($data['tryUrl'] !== '') { ?>
				<a class="btn btn-outline-primary btn-sm" href="<?php echo hsc($data['tryUrl']);?>" target="_blank" rel="noopener"><?php echo KText::_('LICENCE_BUTTON_TRY_FREE', 'Try free for 4 weeks');?><span class="visually-hidden"> <?php echo KText::_('SETUP_ASSISTANT_NEW_TAB', '(opens in a new tab)');?></span></a>
			<?php } ?>
		</div>
	</div>
	<?php return; ?>
	<?php } ?>

	<?php if ($data['connected']) {
		$provider = $data['providers'][$current];
		?>
		<div class="cb-sa-success cb-sa-ai-connected" role="status">
			<span class="fa fa-check-circle" aria-hidden="true"></span>
			<div>
				<p class="cb-sa-success-title"><?php echo hsc(str_replace(array('{provider}', '{model}'), array($provider['name'], $provider['modelLabel']), KText::_('SETUP_STEP_AIHELPER_WORKS', 'Your key from Settings › AI works – {model} answers')));?></p>
				<p class="cb-sa-success-text"><?php echo KText::_('SETUP_STEP_AIHELPER_STORED_IN', 'It is stored in Settings › AI and serves the assistant on your website too.');?><?php if ($provider['keyEnding'] !== '') { ?> <?php echo hsc(str_replace('{ending}', $provider['keyEnding'], KText::_('SETUP_STEP_LICENCE_STORED', 'Stored – ends in …{ending}')));?><?php } ?></p>
			</div>
		</div>
		<input type="hidden" name="ai_provider" value="<?php echo hsc($current);?>">
		<div class="form-check form-switch cb-sa-switch">
			<input type="hidden" name="ai_admin_enabled" value="0">
			<input class="form-check-input" type="checkbox" role="switch" name="ai_admin_enabled" value="1" id="cb-sa-ai-enabled"<?php echo $data['enabled'] ? ' checked' : '';?><?php echo $disabled;?>>
			<label class="form-check-label" for="cb-sa-ai-enabled"><?php echo KText::_('SETUP_STEP_AIHELPER_SWITCH', 'Back-office assistant');?></label>
		</div>
		<button type="button" class="btn btn-link cb-disclosure cb-sa-ai-replace" aria-expanded="false" aria-controls="cb-sa-ai-replace-body">
			<?php echo KText::_('SETUP_REPLACE_KEY', 'Replace the key');?>
		</button>
		<div id="cb-sa-ai-replace-body" hidden>
	<?php } ?>

	<fieldset class="cb-sa-choice-cards" data-field="ai_provider">
		<legend class="cb-sa-legend"><?php echo KText::_('SETUP_STEP_AIHELPER_PROVIDER', 'AI provider');?></legend>
		<div class="cb-sa-cards">
			<?php foreach ($data['prominent'] as $index => $id) { $provider = $data['providers'][$id]; ?>
				<label class="cb-sa-card-choice" for="cb-sa-ai-provider-<?php echo hsc($id);?>">
					<input class="form-check-input" type="radio" name="ai_provider" value="<?php echo hsc($id);?>" id="cb-sa-ai-provider-<?php echo hsc($id);?>" data-data-note="<?php echo hsc($provider['dataNote']);?>"<?php echo ($id === $current && !$data['connected']) ? ' checked' : '';?><?php echo $disabled;?>>
					<span class="cb-sa-card-choice-text">
						<span class="cb-sa-card-choice-title"><?php echo hsc($provider['name']);?></span>
						<span class="cb-sa-card-choice-sub"><?php echo hsc($provider['modelLabel']);?><?php if ($index === 0 && $provider['modelRecommended']) { ?> · <?php echo KText::_('SETUP_RECOMMENDED', 'recommended');?><?php } ?></span>
					</span>
				</label>
			<?php } ?>
		</div>
		<?php if ($more) { ?>
			<button type="button" class="btn btn-link cb-disclosure cb-sa-ai-more" aria-expanded="<?php echo $moreOpen ? 'true' : 'false';?>" aria-controls="cb-sa-ai-more-body">
				<?php // No number: "1 more providers" was wrong, and plural rules differ by language - the panel's own wording ?>
				<?php echo hsc(KText::_('ASSISTANT_MORE_PROVIDERS', 'More providers'));?>
				<span class="cb-disclosure-hint">– <?php echo hsc(implode(', ', array_map(function ($id) use ($data) { return $data['providers'][$id]['name']; }, $more)));?></span>
			</button>
			<div class="cb-sa-cards cb-sa-cards--more" id="cb-sa-ai-more-body"<?php echo $moreOpen ? '' : ' hidden';?>>
				<?php foreach ($more as $id) { $provider = $data['providers'][$id]; ?>
					<label class="cb-sa-card-choice" for="cb-sa-ai-provider-<?php echo hsc($id);?>">
						<input class="form-check-input" type="radio" name="ai_provider" value="<?php echo hsc($id);?>" id="cb-sa-ai-provider-<?php echo hsc($id);?>" data-data-note="<?php echo hsc($provider['dataNote']);?>"<?php echo ($id === $current && !$data['connected']) ? ' checked' : '';?><?php echo $disabled;?>>
						<span class="cb-sa-card-choice-text">
							<span class="cb-sa-card-choice-title"><?php echo hsc($provider['name']);?></span>
							<span class="cb-sa-card-choice-sub"><?php echo hsc($provider['modelLabel']);?></span>
						</span>
					</label>
				<?php } ?>
			</div>
		<?php } ?>
		<div class="cb-sa-field-error text-danger" id="cb-sa-error-ai_provider" role="alert"></div>
	</fieldset>

	<div class="cb-sa-field" data-property="ai_key" data-label="<?php echo hsc(KText::_('SETUP_STEP_AIHELPER_KEY', 'Your key'));?>">
		<label class="form-label property-label" for="cb-sa-ai-key"><?php echo KText::_('SETUP_STEP_AIHELPER_KEY', 'Your key');?></label>
		<div class="cb-sa-inline">
			<input class="form-control" type="password" name="ai_key" id="cb-sa-ai-key" autocomplete="off" spellcheck="false" aria-describedby="cb-sa-error-ai_key cb-sa-ai-note"<?php echo $disabled;?>>
			<button type="button" class="btn btn-outline-secondary cb-sa-ai-check"<?php echo $disabled;?>>
				<span class="cb-sa-idle"><?php echo KText::_('SETUP_CHECK_KEY', 'Check the key');?></span>
				<span class="cb-sa-busy"><span class="spinner-border spinner-border-sm" aria-hidden="true"></span> <?php echo KText::_('SETUP_ASSISTANT_CHECKING', 'Checking…');?></span>
			</button>
		</div>
		<div class="cb-sa-ai-result" role="status"></div>
		<div class="cb-sa-field-error text-danger" id="cb-sa-error-ai_key" role="alert"></div>
		<p class="form-text cb-sa-ai-note" id="cb-sa-ai-note">
			<?php foreach ($data['providers'] as $id => $provider) { ?>
				<span class="cb-sa-ai-note-for" data-provider="<?php echo hsc($id);?>"<?php echo ($id === $current) ? '' : ' hidden';?>>
					<?php echo ConfigboxHelpHelper::getArticleLinkHtml('ai-assistant/choose-your-ai-provider.md', KText::_('SETUP_WHERE_KEY', 'Where do I get a key?'), 'steps');?> –
					<?php echo hsc($provider['dataNote']);?>
				</span>
			<?php } ?>
		</p>
	</div>

	<?php if ($data['connected']) { ?>
		</div>
	<?php } ?>

	<aside class="cb-sa-ai-does">
		<p class="cb-sa-ai-does-title"><span class="fa fa-magic" aria-hidden="true"></span> <?php echo KText::_('SETUP_STEP_AIHELPER_DOES', 'What it does for you in this setup');?></p>
		<ul>
			<li><?php echo KText::_('SETUP_STEP_AIHELPER_DOES_1', 'Answers your questions on every step, in your words');?></li>
			<li><?php echo KText::_('SETUP_STEP_AIHELPER_DOES_2', 'Drafts legal texts and fills in what you describe – you check and save');?></li>
			<li><?php echo KText::_('SETUP_STEP_AIHELPER_DOES_3', 'Builds a first product with you once the store is set up');?></li>
		</ul>
		<p class="cb-sa-ai-does-note"><?php echo KText::_('SETUP_STEP_AIHELPER_PAY', 'You pay the provider directly for what it answers. A setup costs a few cents.');?></p>
	</aside>

</div>
