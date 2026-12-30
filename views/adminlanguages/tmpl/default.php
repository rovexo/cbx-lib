<?php
defined('CB_VALID_ENTRY') or die();
/**
 * The frame of the screens of "Languages". Each is a part of its own: list, add, progress, agent, review, switchon, words.
 *
 * @var $this ConfigboxViewAdminlanguages
 */
?>
<div <?php echo $this->getViewAttributes();?>>
	<div class="cb-languages" data-screen="<?php echo hsc($this->screen);?>" data-language="<?php echo hsc($this->plan ? $this->plan->to : '');?>" data-texts="<?php echo hsc(json_encode($this->getScriptTexts()));?>">
		<?php if (!in_array($this->screen, array('list', 'words'), true)) { ?>
			<p class="cb-languages-back"><a href="<?php echo hsc($this->getUrl());?>"><span aria-hidden="true">‹</span> <?php echo hsc(KText::_('CBX_TRANSLATE_LANGUAGES', 'Languages'));?></a></p>
		<?php } ?>
		<?php $this->renderView($this->screen);?>
		<div class="alert alert-danger cb-languages-error" role="alert" hidden="hidden"></div>
	</div>
</div>
