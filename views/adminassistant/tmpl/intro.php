<?php
defined('CB_VALID_ENTRY') or die();
/**
 * The empty state: it answers "what do I type?" with three suggestions for THIS screen. One block per family of
 * $this->suggestionSets; the script shows the one whose data-suggestions-for (a JSON list of controller,
 * controller:step or adminhelp:<folder>) names the screen under the panel, else the one with an empty list.
 * A suggestion with data-send="1" is sent at once; the others are put into the box to be finished.
 *
 * Hooks: .cb-assistant-intro, [data-suggestions-for], .cb-assistant-suggestion[data-prompt][data-send].
 *
 * @var ConfigboxViewAdminassistant $this
 */
$first = true;
?>
<div class="cb-assistant-intro">
	<?php foreach ($this->suggestionSets as $key => $set) { ?>
	<div class="cb-assistant-intro-set" data-set="<?php echo hsc($key);?>" data-suggestions-for="<?php echo hsc(json_encode(array_values($set['screens'])));?>"<?php echo ($set['screens'] || !$first) ? ' hidden' : '';?>>

		<span class="cb-assistant-intro-icon"><?php echo ConfigboxViewAdminassistant::getIcon($set['icon']);?></span>
		<h2 class="cb-assistant-intro-title"><?php echo hsc($set['title']);?></h2>
		<p class="cb-assistant-intro-lead"><?php echo $this->isInBuilder
			? hsc(KText::_('BUILDER_INTRO', 'What I add stays hidden until you release it. Before I change something visitors already see, I ask: directly, with a backup, or on a hidden working copy.'))
			: hsc(KText::_('ASSISTANT_INTRO_LEAD', 'I can explain this screen, change it for you, and write texts from what your store already knows. I show every step and take a backup before I change anything.'));?></p>

		<p class="cb-assistant-label"><?php echo hsc(KText::_('ASSISTANT_FOR_THIS_SCREEN', 'For this screen'));?></p>
		<div class="cb-assistant-suggestions">
			<?php foreach ($set['suggestions'] as $suggestion) { ?>
			<button type="button" class="cb-assistant-suggestion" data-prompt="<?php echo hsc($suggestion['prompt']);?>" data-send="<?php echo !empty($suggestion['send']) ? '1' : '0';?>">
				<?php echo ConfigboxViewAdminassistant::getIcon($suggestion['icon']);?>
				<span class="cb-assistant-suggestion-text">
					<span class="cb-assistant-suggestion-title"><?php echo hsc($suggestion['title']);?></span>
					<?php if ($suggestion['sub'] !== '') { ?><span class="cb-assistant-suggestion-sub"><?php echo hsc($suggestion['sub']);?></span><?php } ?>
				</span>
			</button>
			<?php } ?>
		</div>

	</div>
	<?php if (!$set['screens']) { $first = false; } } ?>
	<?php if ($this->mayConnectApp) { ?>
	<p class="cb-assistant-intro-app"><button type="button" class="cb-assistant-link cb-assistant-connect-app-open"><?php echo hsc(KText::_('ASSISTANT_APP_INTRO', 'Or work here from your own Claude app'));?></button></p>
	<?php } ?>
</div>
