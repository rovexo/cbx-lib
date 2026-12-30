<?php
defined('CB_VALID_ENTRY') or die();
/**
 * The store's languages, and how far each is.
 *
 * @var $this ConfigboxViewAdminlanguages
 */
?>
<div class="cb-toolbar">
	<h1 class="cb-title"><?php echo hsc($this->getPageTitle());?></h1>
	<div class="cb-task-buttons">
		<a class="btn btn-primary" href="<?php echo hsc($this->getUrl('add'));?>"><?php echo hsc(KText::_('CBX_TRANSLATE_ADD', 'Add a language'));?></a>
	</div>
</div>
<?php $this->renderView('tabs');?>

<div class="table-responsive">
	<table class="table align-middle cb-languages-table">
		<thead>
			<tr>
				<th scope="col"><?php echo hsc(KText::_('CBX_TRANSLATE_LANGUAGE', 'Language'));?></th>
				<th scope="col"><?php echo hsc(KText::_('CBX_TRANSLATE_IN_YOUR_SHOP', 'In your shop'));?></th>
				<th scope="col"><?php echo hsc(KText::_('CBX_TRANSLATE_TEXTS_TRANSLATED', 'Texts translated'));?></th>
				<th scope="col"><?php echo hsc(KText::_('CBX_TRANSLATE_TO_DO', 'To do'));?></th>
				<th scope="col"><span class="visually-hidden"><?php echo hsc(KText::_('CBX_TRANSLATE_NEXT_STEP', 'Next step'));?></span></th>
			</tr>
		</thead>
		<tbody>
			<?php foreach ($this->languages as $language) {
				$counts = $language['counts'];
				$plan = $language['plan'];
				$open = $counts['open'] ?? 0;
				$look = $this->getLookCount($counts);
				$isRunning = ($language['hasPlan'] && $plan->status !== 'ready' && $open > 0);
				$urlProgress = $this->getUrl($plan->translator === 'agent' ? 'agent' : 'progress', $language['tag']);
				?>
				<tr data-language="<?php echo hsc($language['tag']);?>">
					<th scope="row">
						<?php if ($language['isMain']) { ?>
							<?php echo hsc($language['name']);?><br><span class="text-muted fw-normal"><?php echo hsc(KText::_('CBX_TRANSLATE_MAIN_LANGUAGE', 'Main language'));?>, <?php echo hsc($language['tag']);?></span>
						<?php } else { ?>
							<a href="<?php echo hsc($isRunning ? $urlProgress : $this->getUrl('review', $language['tag']));?>"><?php echo hsc($language['name']);?></a><br><span class="text-muted fw-normal"><?php echo hsc($language['tag']);?></span>
						<?php } ?>
					</th>
					<td>
						<?php if ($language['isLive']) { ?>
							<span class="cb-languages-badge is-ok"><?php echo hsc(KText::_('CBX_TRANSLATE_LIVE', 'Live'));?></span>
						<?php } elseif ($isRunning) { ?>
							<span class="cb-languages-badge is-run"><?php echo hsc($plan->status === 'paused' ? KText::_('CBX_TRANSLATE_PAUSED', 'Paused') : KText::_('CBX_TRANSLATE_BEING_TRANSLATED', 'Being translated'));?></span>
						<?php } else { ?>
							<span class="cb-languages-badge is-warn"><?php echo hsc(KText::_('CBX_TRANSLATE_NOT_LIVE', 'Not live yet'));?></span>
						<?php } ?>
					</td>
					<td>
						<?php if (!$language['isMain']) {
							$done = $counts['total'] - $open;
							echo hsc($this->formatShare($done, $counts['total']));
							if ($isRunning) { ?>
								<progress class="cb-languages-bar" max="<?php echo (int) $counts['total'];?>" value="<?php echo (int) $done;?>" aria-label="<?php echo hsc(KText::_('CBX_TRANSLATE_TEXTS_TRANSLATED', 'Texts translated'));?>"></progress>
							<?php }
						} ?>
					</td>
					<td>
						<?php
						$todo = array();
						if (!$isRunning && $open - ($counts['outdated'] ?? 0) - ($counts['again'] ?? 0) > 0) {
							$todo[] = sprintf(KText::_('CBX_TRANSLATE_N_NEW', '%s new texts'), $this->formatNumber($open - $counts['outdated'] - $counts['again']));
						}
						if (!$isRunning && ($counts['outdated'] ?? 0) > 0) {
							$todo[] = sprintf(KText::_('CBX_TRANSLATE_N_CHANGED', '%s changed'), $this->formatNumber($counts['outdated']));
						}
						if (($counts['again'] ?? 0) > 0) {
							$todo[] = sprintf(KText::_('CBX_TRANSLATE_N_AGAIN', '%s to be translated again'), $this->formatNumber($counts['again']));
						}
						if ($look > 0) {
							$todo[] = sprintf(KText::_('CBX_TRANSLATE_N_LOOK', '%s worth a look'), $this->formatNumber($look));
						}
						echo hsc(implode(', ', $todo));
						?>
					</td>
					<td class="text-end">
						<?php if ($language['isMain']) {
							// The original: nothing to do
						} elseif ($isRunning) { ?>
							<a class="btn btn-outline-secondary btn-sm" href="<?php echo hsc($urlProgress);?>"><?php echo hsc(KText::_('CBX_TRANSLATE_SHOW_PROGRESS', 'Show progress'));?></a>
						<?php } elseif ($open > 0 && $language['hasPlan'] && $plan->translator === 'agent') { ?>
							<a class="btn btn-outline-secondary btn-sm" href="<?php echo hsc($urlProgress);?>"><?php echo hsc(sprintf(KText::_('CBX_TRANSLATE_N_TEXTS', 'Translate %s texts'), $this->formatNumber($open)));?></a>
						<?php } elseif ($open > 0) { ?>
							<a class="btn btn-outline-secondary btn-sm" href="<?php echo hsc($this->getUrl('add', $language['tag']));?>"><?php echo hsc(sprintf(KText::_('CBX_TRANSLATE_N_TEXTS', 'Translate %s texts'), $this->formatNumber($open)));?></a>
						<?php } else { ?>
							<a class="btn btn-outline-secondary btn-sm" href="<?php echo hsc($this->getUrl('review', $language['tag']));?>"><?php echo hsc(KText::_('CBX_TRANSLATE_CHECK_TEXTS', 'Check the texts'));?></a>
						<?php } ?>
					</td>
				</tr>
			<?php } ?>
		</tbody>
	</table>
</div>
<p class="text-muted"><?php echo hsc(sprintf(KText::_('CBX_TRANSLATE_FALLBACK', 'Where a text has no translation, your shop shows the one in its main language, %s.'), reset($this->languages)['name']));?></p>
