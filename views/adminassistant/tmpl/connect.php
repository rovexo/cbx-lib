<?php
defined('CB_VALID_ENTRY') or die();
/**
 * No key yet: the panel opens anyway. Whoever may change the settings connects a provider right here - the same as
 * the setup assistant's step "Your AI helper" (task adminassistant.connectProvider); the key is stored in Settings › AI.
 * Everybody else is told who can, with a note to copy.
 *
 * Hooks: .cb-assistant-connect, input[name=cb-assistant-provider], .cb-assistant-connect-key, .cb-assistant-connect-go,
 * .cb-assistant-connect-result, .cb-assistant-connect-more, .cb-assistant-copy-note[data-note][data-url].
 *
 * @var ConfigboxViewAdminassistant $this
 */
$more = array_diff(array_keys($this->providers), $this->prominentProviders);
$current = $this->prominentProviders ? $this->prominentProviders[0] : '';
?>
<?php if (!$this->mayConnect) { ?>
<div class="cb-assistant-card cb-assistant-card-warning cb-assistant-connect-refused" role="status">
	<p class="cb-assistant-card-title"><?php echo ConfigboxViewAdminassistant::getIcon('lock');?> <?php echo hsc(KText::_('ASSISTANT_NOT_SET_UP', 'The assistant is not set up yet'));?></p>
	<p><?php echo hsc(KText::_('ASSISTANT_NOT_SET_UP_TEXT', 'Only somebody who may change the settings can connect it.'));?></p>
	<div class="cb-assistant-card-actions">
		<button type="button" class="cb-assistant-btn cb-assistant-btn-outline cb-assistant-copy-note"
			data-note="<?php echo hsc(KText::_('ASSISTANT_NOTE_TEXT', 'Please connect an AI provider in Settings › AI, so the back-office assistant works: %s'));?>"
			data-url="<?php echo hsc(KLink::getRoute('index.php?option=com_configbox&controller=adminconfig', false));?>">
			<?php echo ConfigboxViewAdminassistant::getIcon('copy');?> <span><?php echo hsc(KText::_('ASSISTANT_COPY_NOTE', 'Copy a note for them'));?></span>
		</button>
	</div>
</div>
<?php } else { ?>
<form class="cb-assistant-connect" novalidate>

	<span class="cb-assistant-intro-icon"><?php echo ConfigboxViewAdminassistant::getIcon('key');?></span>
	<h2 class="cb-assistant-intro-title"><?php echo hsc(KText::_('ASSISTANT_CONNECT_TITLE', 'Connect an AI provider'));?></h2>
	<p class="cb-assistant-intro-lead"><?php echo hsc(KText::_('ASSISTANT_CONNECT_TEXT', 'The assistant needs a key from an AI provider. It is stored in Settings › AI, the same place as for the chat on your website.'));?></p>

	<fieldset class="cb-assistant-providers">
		<legend class="visually-hidden"><?php echo hsc(KText::_('SETUP_STEP_AIHELPER_PROVIDER', 'AI provider'));?></legend>
		<?php foreach ($this->providers as $id => $provider) { ?>
		<label class="cb-assistant-provider"<?php echo in_array($id, $more, true) ? ' data-more hidden' : '';?>>
			<input type="radio" name="cb-assistant-provider" value="<?php echo hsc($id);?>"<?php echo ($id === $current) ? ' checked' : '';?>
				data-key-label="<?php echo hsc(sprintf(KText::_('ASSISTANT_PROVIDER_KEY', '%s key'), $provider['name']));?>"
				data-console="<?php echo hsc($provider['consoleUrl']);?>" data-note="<?php echo hsc($provider['dataNote']);?>">
			<span class="cb-assistant-provider-name"><?php echo hsc($provider['name']);?></span>
			<?php // A model name never breaks at its hyphen ("GPT- / 6.2"): non-breaking hyphens ?>
			<span class="cb-assistant-provider-model"><?php echo hsc(str_replace('-', "\u{2011}", (string) $provider['modelLabel']));?></span>
		</label>
		<?php } ?>
	</fieldset>

	<?php if ($more) { ?>
	<button type="button" class="cb-assistant-link cb-assistant-connect-more" aria-expanded="false">
		<?php echo ConfigboxViewAdminassistant::getIcon('chevron');?>
		<?php // No number: "1 more providers" was wrong, and plural rules differ by language ?>
		<span><?php echo hsc(KText::_('ASSISTANT_MORE_PROVIDERS', 'More providers'));?></span>
	</button>
	<?php } ?>

	<?php $first = $current !== '' ? $this->providers[$current] : array('name' => '', 'consoleUrl' => '', 'dataNote' => ''); ?>
	<label class="cb-assistant-field-label" for="cb-assistant-connect-key"><?php echo hsc(sprintf(KText::_('ASSISTANT_PROVIDER_KEY', '%s key'), $first['name']));?></label>
	<input type="password" class="cb-assistant-field cb-assistant-connect-key" id="cb-assistant-connect-key" autocomplete="off" spellcheck="false" placeholder="sk-…">
	<p class="cb-assistant-connect-note">
		<a class="cb-assistant-connect-console" href="<?php echo hsc($first['consoleUrl']);?>" target="_blank" rel="noopener"><?php echo hsc(KText::_('ASSISTANT_WHERE_KEY', 'Where do I get one?'));?></a>
		· <span class="cb-assistant-connect-data"><?php echo hsc($first['dataNote']);?></span>
	</p>
	<p class="cb-assistant-connect-result" role="alert" hidden></p>

	<button type="submit" class="cb-assistant-btn cb-assistant-btn-primary cb-assistant-connect-go">
		<span class="cb-assistant-idle"><?php echo hsc(KText::_('ASSISTANT_CONNECT_GO', 'Check and connect'));?></span>
		<span class="cb-assistant-busy-label"><span class="cb-assistant-spinner" aria-hidden="true"></span> <?php echo hsc(KText::_('SETUP_ASSISTANT_CHECKING', 'Checking…'));?></span>
	</button>

</form>
<?php } ?>
