<?php
defined('CB_VALID_ENTRY') or die();
/**
 * "More about this", closed until asked for: the rest of what the purpose line would say (introMore), what the step is for, what setting it up later means, the words it
 * uses, and the guide at the step's section (it opens beside the step, in the help drawer). Next to it "Ask the
 * assistant about this", where the back office has the assistant.
 *
 * @var $this ConfigboxViewAdminsetupassistant
 */
$step = $this->step;
$hasMore = ($step['introMore'] !== '' || $step['about'] !== '' || $step['skip'] !== '' || $this->helpLinkHtml !== '' || $this->stepTerms);
if (!$hasMore && !$this->hasAssistantTab) {
	return;
}
?>
<div class="cb-sa-more" data-help-anchor="<?php echo hsc($step['help']);?>">
	<div class="cb-sa-more-links">
		<?php if ($hasMore) { ?>
			<button type="button" class="btn btn-link cb-disclosure cb-sa-more-toggle" aria-expanded="false" aria-controls="cb-sa-more-body">
				<?php echo KText::_('SETUP_MORE_ABOUT', 'More about this');?>
			</button>
		<?php } ?>
		<?php if ($this->hasAssistantTab) { ?>
			<button type="button" class="btn btn-link cb-sa-ask" data-ask="<?php echo hsc(sprintf(KText::_('SETUP_ASK_ABOUT', 'Help me with the setup step %s.'), $step['title']));?>">
				<span class="fa fa-magic" aria-hidden="true"></span> <?php echo KText::_('SETUP_ASK_ABOUT_THIS', 'Ask the assistant about this');?>
			</button>
		<?php } ?>
	</div>
	<?php if ($hasMore) { ?>
		<div class="cb-sa-more-body cb-sa-explain" id="cb-sa-more-body" hidden>
			<?php if ($step['introMore'] !== '') { ?>
				<p class="cb-sa-explain-about"><?php echo hsc($step['introMore']);?></p>
			<?php } ?>
			<?php if ($step['about'] !== '') { ?>
				<p class="cb-sa-explain-about"><?php echo hsc($step['about']);?></p>
			<?php } ?>
			<?php if ($step['skip'] !== '') { ?>
				<p class="cb-sa-explain-skip"><strong><?php echo KText::_('SETUP_IF_LATER', 'If you set it up later');?></strong> – <?php echo hsc($step['skip']);?></p>
			<?php } ?>
			<?php if ($this->stepTerms) { ?>
				<dl class="cb-sa-terms" id="cb-sa-terms">
					<?php foreach ($this->stepTerms as $termKey => $term) { ?>
						<div class="cb-sa-term" data-term="<?php echo hsc($termKey);?>">
							<dt><?php echo hsc($term['term']);?></dt>
							<dd><?php echo hsc($term['text']);?></dd>
						</div>
					<?php } ?>
				</dl>
			<?php } ?>
			<?php if ($this->helpLinkHtml !== '') { ?>
				<p class="cb-sa-explain-more"><?php echo $this->helpLinkHtml;?></p>
			<?php } ?>
		</div>
	<?php } ?>
</div>
