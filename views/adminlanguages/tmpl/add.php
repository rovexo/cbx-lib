<?php
defined('CB_VALID_ENTRY') or die();
/**
 * Adding a language: which, what of the catalogue, the tone, who translates, a sample. The same form changes what was
 * chosen for one that is there. Parts: kinds, billed.
 *
 * @var $this ConfigboxViewAdminlanguages
 */
$plan = $this->plan;
$isNew = ($this->language === null);
$byAgent = ($plan->translator === 'agent' || ($isNew && !$this->modelIsUsable && $this->mayConnect));
?>
<div class="cb-toolbar">
	<h1 class="cb-title"><?php echo hsc($isNew ? KText::_('CBX_TRANSLATE_ADD', 'Add a language') : $this->language['name']);?></h1>
</div>
<?php if ($isNew) { ?><p class="cb-languages-intro"><?php echo hsc(KText::_('CBX_TRANSLATE_ADD_INTRO', 'AI translates your catalogue. Your customers see nothing of it until you switch the language on.'));?></p><?php } ?>

<form class="cb-languages-form" method="post" action="#" data-tokens-per-character="<?php echo hsc((string) $this->getTokensPerCharacter());?>">
	<ol class="cb-languages-steps">

		<li class="cb-languages-step">
			<h2><?php echo hsc(KText::_('CBX_TRANSLATE_STEP_LANGUAGE', 'Choose the language'));?></h2>
			<div class="row g-3 cb-languages-narrow">
				<div class="col-md-6">
					<label class="form-label" for="cb-languages-to"><?php echo hsc(KText::_('CBX_TRANSLATE_NEW_LANGUAGE', 'New language'));?></label>
					<select class="form-select" id="cb-languages-to" name="language" data-languages-select<?php echo $isNew ? '' : ' disabled';?>>
						<?php if ($isNew) { ?><option value=""><?php echo hsc(KText::_('CBX_TRANSLATE_PLEASE_CHOOSE', 'Please choose'));?></option><?php } ?>
						<?php foreach ($this->addable as $tag => $name) { ?>
							<option value="<?php echo hsc($tag);?>"<?php echo ($plan->to === $tag) ? ' selected' : '';?><?php echo isset($this->notInWebsite[$tag]) ? ' data-not-in-website="1"' : '';?>><?php echo hsc($name);?> (<?php echo hsc($tag);?>)</option>
						<?php } ?>
					</select>
				</div>
				<div class="col-md-6">
					<label class="form-label" for="cb-languages-from"><?php echo hsc(KText::_('CBX_TRANSLATE_FROM', 'Translate from'));?></label>
					<select class="form-select" id="cb-languages-from" name="from" data-languages-select>
						<?php foreach ($this->sources as $tag => $name) { ?>
							<option value="<?php echo hsc($tag);?>"<?php echo ($plan->from === $tag) ? ' selected' : '';?>><?php echo hsc($name);?></option>
						<?php } ?>
					</select>
				</div>
			</div>
			<?php if (count($this->sources) > 1) { ?><p class="text-muted"><?php echo hsc(KText::_('CBX_TRANSLATE_READ_ALONG', 'Your other languages are read along, so words with two meanings come out right.'));?></p><?php } ?>
			<p class="alert alert-info cb-languages-not-in-website" hidden="hidden"><?php echo hsc(KText::_('CBX_TRANSLATE_WEBSITE_LACKS_IT', 'Your website does not have this language yet. You can translate now. To switch it on for customers, install it in your website first.'));?></p>
		</li>

		<li class="cb-languages-step">
			<h2><?php echo hsc(KText::_('CBX_TRANSLATE_STEP_WHAT', 'Choose what to translate'));?></h2>
			<?php $this->renderView('kinds');?>
			<p class="text-muted"><?php echo hsc(KText::_('CBX_TRANSLATE_NO_PICTURES', 'Pictures stay as they are, also when there is writing in them.'));?></p>
		</li>

		<li class="cb-languages-step">
			<h2><?php echo hsc(KText::_('CBX_TRANSLATE_STEP_TONE', 'Say how it should sound'));?></h2>
			<fieldset class="cb-languages-choice">
				<legend class="form-label"><?php echo hsc(KText::_('CBX_TRANSLATE_TONE', 'How customers are addressed'));?></legend>
				<?php foreach (array('1' => KText::_('CBX_TRANSLATE_FORMAL', 'Formally'), '0' => KText::_('CBX_TRANSLATE_INFORMAL', 'Informally')) as $value => $label) { ?>
					<div class="form-check form-check-inline">
						<input class="form-check-input" type="radio" name="formal" id="cb-languages-formal-<?php echo $value;?>" value="<?php echo $value;?>"<?php echo ($plan->isFormal === ((string) $value === '1')) ? ' checked' : '';?>>
						<label class="form-check-label" for="cb-languages-formal-<?php echo $value;?>"><?php echo hsc($label);?></label>
					</div>
				<?php } ?>
			</fieldset>
			<div class="cb-languages-narrow">
				<label class="form-label" for="cb-languages-about"><?php echo hsc(KText::_('CBX_TRANSLATE_ABOUT', 'About your shop and your customers (optional)'));?></label>
				<textarea class="form-control" id="cb-languages-about" name="about" rows="2" maxlength="2000"><?php echo hsc($plan->about);?></textarea>
			</div>
			<p class="text-muted"><?php echo hsc(KText::_('CBX_TRANSLATE_WORDS_HINT', 'Brand names and fixed terms come from'));?> <a href="<?php echo hsc($this->getUrl('words'));?>"><?php echo hsc(KText::_('CBX_TRANSLATE_YOUR_WORDS', 'Your words'));?></a>.</p>
		</li>

		<li class="cb-languages-step">
			<h2><?php echo hsc(KText::_('CBX_TRANSLATE_STEP_WHO', 'Choose who translates'));?></h2>
			<div class="cb-languages-who">
				<label class="cb-languages-who-choice">
					<input class="form-check-input" type="radio" name="translator" value="agent"<?php echo $byAgent ? ' checked' : '';?>>
					<span><strong><?php echo hsc(KText::_('CBX_TRANSLATE_BY_AGENT', 'Your own AI agent'));?></strong><br>
					<span class="text-muted"><?php echo hsc(KText::_('CBX_TRANSLATE_BY_AGENT_HINT', 'Claude, for example. It works with your subscription, so your store pays nothing for it. You start it with one message.'));?></span></span>
				</label>
				<label class="cb-languages-who-choice">
					<input class="form-check-input" type="radio" name="translator" value="cbx"<?php echo $byAgent ? '' : ' checked';?>>
					<span><strong>CBX</strong><br>
					<span class="text-muted"><?php echo hsc(sprintf(KText::_('CBX_TRANSLATE_BY_CBX_HINT', 'With %s, on the AI key of your store. It starts here and goes on by itself. Your AI provider bills it by tokens.'), $this->modelName));?></span></span>
				</label>
			</div>
			<div class="alert alert-warning cb-languages-no-key" data-languages-for="cbx"<?php echo ($this->modelIsUsable || $byAgent) ? ' hidden="hidden"' : '';?><?php echo $this->modelIsUsable ? ' data-never="1"' : '';?>>
				<?php echo hsc(sprintf(KText::_('CBX_TRANSLATE_NEEDS_KEY', 'CBX needs a key from the provider of %s to translate. Your own AI agent needs none.'), $this->modelName));?>
				<a href="<?php echo hsc($this->urlModel);?>"><?php echo hsc(KText::_('CBX_TRANSLATE_CONNECT_PROVIDER', 'Connect an AI provider'));?></a>
			</div>
		</li>

		<li class="cb-languages-step">
			<h2><?php echo hsc(KText::_('CBX_TRANSLATE_STEP_START', 'Try it, then start'));?></h2>
			<div data-languages-for="cbx"<?php echo $byAgent ? ' hidden="hidden"' : '';?>>
				<dl class="cb-languages-facts">
					<div><dt><?php echo hsc(KText::_('CBX_TRANSLATE_TEXTS', 'Texts'));?></dt><dd data-languages-sum data-text="<?php echo hsc(KText::_('CBX_TRANSLATE_SUM', '%1$s, about %2$s characters'));?>"></dd></div>
					<div><dt><?php echo hsc(KText::_('CBX_TRANSLATE_MODEL', 'AI model'));?></dt><dd><?php echo hsc($this->modelName);?> · <a href="<?php echo hsc($this->urlModel);?>"><?php echo hsc(KText::_('CBX_TRANSLATE_CHANGE_MODEL', 'Change the model'));?></a></dd></div>
					<div><dt><?php echo hsc(KText::_('CBX_TRANSLATE_COST', 'Cost'));?></dt><dd data-languages-tokens data-text="<?php echo hsc(KText::_('CBX_TRANSLATE_TOKENS', 'Billed by your AI provider, roughly %s tokens'));?>"></dd></div>
				</dl>
				<div class="cb-languages-sample" hidden="hidden">
					<h3><?php echo hsc(KText::_('CBX_TRANSLATE_SAMPLE', 'A few of your texts'));?></h3>
					<dl></dl>
				</div>
			</div>
			<p data-languages-for="agent"<?php echo $byAgent ? '' : ' hidden="hidden"';?>><?php echo hsc(KText::_('CBX_TRANSLATE_AGENT_NEXT', 'The next page has the message you send to your agent.'));?></p>
			<div class="d-flex flex-wrap gap-2">
				<button type="submit" class="btn btn-primary" data-languages-start data-languages-once-ready disabled="disabled">
					<span class="spinner-border spinner-border-sm me-1" aria-hidden="true" hidden="hidden"></span>
					<span data-languages-for="cbx" data-languages-start-text data-text="<?php echo hsc(KText::_('CBX_TRANSLATE_N_TEXTS', 'Translate %s texts'));?>"<?php echo $byAgent ? ' hidden="hidden"' : '';?>></span>
					<span data-languages-for="agent"<?php echo $byAgent ? '' : ' hidden="hidden"';?>><?php echo hsc(KText::_('CBX_TRANSLATE_GO_TO_AGENT', 'Go on to your agent'));?></span>
				</button>
				<button type="button" class="btn btn-outline-secondary" data-languages-try data-languages-once-ready disabled="disabled" data-languages-for="cbx"<?php echo $byAgent ? ' hidden="hidden"' : '';?>>
					<span class="spinner-border spinner-border-sm me-1" aria-hidden="true" hidden="hidden"></span>
					<span><?php echo hsc(KText::_('CBX_TRANSLATE_TRY', 'Try it with a few texts'));?></span>
				</button>
				<a class="btn btn-link" href="<?php echo hsc($this->getUrl());?>"><?php echo hsc(KText::_('CBX_TRANSLATE_CANCEL', 'Cancel'));?></a>
			</div>
		</li>
	</ol>
</form>
