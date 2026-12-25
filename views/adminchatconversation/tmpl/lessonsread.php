<?php
defined('CB_VALID_ENTRY') or die();
/** @var ConfigboxViewAdminchatconversation $this */

/*
 * What was learned: two sentences, the recommendations it counts towards, and folded away the single findings under the
 * group that can act on them - the same groups, in the same order, as on the Recommendations screen.
 */
$recommendations = array();
foreach ($this->lessons['categories'] as $category) {
	foreach ($category['findings'] as $finding) {
		if ($finding['recommendation']) {
			$recommendations[$finding['recommendation']['id']] = $finding['recommendation'] + array('group' => $category['title']);
		}
	}
	foreach ($category['recommendations'] as $recommendation) {
		$recommendations[$recommendation['id']] = $recommendation + array('group' => $category['title']);
	}
}
?>
<p class="cadv-lessons-summary"><?php echo hsc($this->lessons['summary']);?></p>

<?php if ($recommendations) { ?>
	<ul class="cbc-learned-list">
		<?php foreach ($recommendations as $recommendation) { ?>
			<li><a class="cadv-lesson-recommendation" href="<?php echo hsc($recommendation['url']);?>"><?php echo hsc($recommendation['title']);?></a> <span class="cbc-muted"><?php echo hsc($recommendation['group']);?></span></li>
		<?php } ?>
	</ul>
<?php } ?>

<?php if (!$this->lessons['categories']) { ?>
	<p class="cbc-muted cadv-lessons-none"><?php echo KText::_('CHAT_LESSONS_NO_FINDINGS', 'Nothing to act on came out of this conversation.');?></p>
<?php } else { ?>
	<details class="cbc-fold cbc-learned-more" data-cbc-findings>
		<summary><span class="fa fa-chevron-right cbc-chevron" aria-hidden="true"></span> <?php echo hsc(($this->lessons['count'] === 1) ? KText::_('CHAT_LESSONS_FINDING_ONE', 'The finding behind it') : sprintf(KText::_('CHAT_LESSONS_FINDINGS', 'The %s findings behind it'), (int) $this->lessons['count']));?></summary>
		<div class="cbc-fold-body">
			<?php foreach ($this->lessons['categories'] as $key => $category) { ?>
				<section class="cadv-lesson-category" data-cadv-lesson-category="<?php echo hsc($key);?>">
					<h3 class="cbc-box-title"><?php echo hsc($category['title']);?></h3>
					<ul class="cadv-lesson-findings">
						<?php foreach ($category['findings'] as $finding) { ?>
							<li class="cadv-lesson-finding">
								<strong class="cadv-lesson-headline"><?php echo hsc($finding['headline']);?></strong>
								<?php if (!empty($finding['detail'])) { ?><p class="cadv-lesson-detail"><?php echo hsc($finding['detail']);?></p><?php } ?>
								<?php if (!empty($finding['quote'])) { ?><blockquote class="cadv-lesson-quote"><?php echo hsc(sprintf(KText::_('CHAT_JOURNAL_QUOTED', '“%s”'), $finding['quote']));?></blockquote><?php } ?>
							</li>
						<?php } ?>
					</ul>
				</section>
			<?php } ?>
		</div>
	</details>
<?php } ?>
