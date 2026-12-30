<?php
defined('CB_VALID_ENTRY') or die();
/**
 * Before a language is shown to customers: what is done and what is open. When it is live: taking it out again.
 *
 * @var $this ConfigboxViewAdminlanguages
 */
$name = $this->language['name'];
$isLive = $this->language['isLive'];
?>
<div class="cb-toolbar"><h1 class="cb-title"><?php echo hsc($isLive ? sprintf(KText::_('CBX_TRANSLATE_IS_LIVE', '%s is live'), $name) : sprintf(KText::_('CBX_TRANSLATE_SWITCH_ON_NAME', 'Switch %s on'), $name));?></h1></div>
<p><?php echo hsc($isLive ? KText::_('CBX_TRANSLATE_LIVE_HINT', 'Customers can choose it in your shop. Every text field in the back office has a line for it too.') : KText::_('CBX_TRANSLATE_SWITCH_ON_HINT', 'From then on customers can choose it in your shop.'));?></p>

<ul class="cb-languages-checks">
	<?php foreach ($this->checks as $check) { ?>
		<li class="<?php echo $check['isDone'] ? 'is-done' : 'is-open';?>">
			<span class="cb-languages-mark" role="img" aria-label="<?php echo hsc($check['isDone'] ? KText::_('CBX_TRANSLATE_DONE', 'Done') : KText::_('CBX_TRANSLATE_OPEN', 'Open'));?>"><?php echo $check['isDone'] ? '✓' : '!';?></span>
			<div><strong><?php echo hsc($check['title']);?></strong><br><span class="text-muted"><?php echo hsc($check['about']);?></span></div>
			<?php if (!$check['isDone'] && $check['url'] !== '') {
				if ($check['opensShop']) { ?>
					<button type="button" class="btn btn-outline-secondary btn-sm" data-languages-shop><?php echo hsc($check['action']);?></button>
				<?php } else { ?>
					<a class="btn btn-outline-secondary btn-sm" href="<?php echo hsc($check['url']);?>"><?php echo hsc($check['action']);?></a>
				<?php }
			} ?>
		</li>
	<?php } ?>
</ul>

<?php if ($isLive) { ?>
	<details class="cb-languages-off">
		<summary><?php echo hsc(sprintf(KText::_('CBX_TRANSLATE_SWITCH_OFF_NAME', 'Switch %s off'), $name));?></summary>
		<p><?php echo hsc(KText::_('CBX_TRANSLATE_SWITCH_OFF_HINT', 'Customers can no longer choose it. The translations are kept for when you switch it on again.'));?></p>
		<button type="button" class="btn btn-danger" data-languages-task="switchOff"><?php echo hsc(sprintf(KText::_('CBX_TRANSLATE_SWITCH_OFF_NAME', 'Switch %s off'), $name));?></button>
	</details>
<?php } else { ?>
	<div class="d-flex flex-wrap gap-2">
		<button type="button" class="btn btn-primary" data-languages-task="switchOn"<?php echo $this->canSwitchOn ? '' : ' disabled';?>><?php echo hsc(sprintf(KText::_('CBX_TRANSLATE_SWITCH_ON_NAME', 'Switch %s on'), $name));?></button>
		<a class="btn btn-link" href="<?php echo hsc($this->getUrl('review', $this->plan->to));?>"><?php echo hsc(KText::_('CBX_TRANSLATE_NOT_YET', 'Not yet'));?></a>
	</div>
<?php } ?>
