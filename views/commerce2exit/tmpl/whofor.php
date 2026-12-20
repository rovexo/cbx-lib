<?php
defined('CB_VALID_ENTRY') or die();
/**
 * @var $this ConfigboxViewCommerce2Exit
 *
 * "Who is this for?" - for somebody who can make the cart a quote or order for a customer AND for themselves (a sales
 * partner's person, staff): two large choices, a radio group, and only the chosen part below it (agent.php, self.php).
 * The customer part is chosen to begin with ($this->exitChoice).
 *
 * Switching needs no script: the stylesheet shows the part of the checked radio (commerce2-exit.css). The script
 * (configbox/commerce2exit::initWhoFor) keeps what was typed into the reference and the note when switching - only one of
 * each is on the screen - and remembers the choice while the person adds an address and comes back.
 */
$choices = array(
	'customer' => array(
		'title' => KText::_('COMMERCE2_EXIT_FOR_CUSTOMER', 'A customer'),
		'hint'  => KText::_('COMMERCE2_EXIT_FOR_CUSTOMER_HINT', 'A quote or order in your customer\'s name'),
	),
	'self' => array(
		'title' => KText::_('COMMERCE2_EXIT_FOR_YOURSELF', 'Yourself'),
		'hint'  => KText::_('COMMERCE2_EXIT_FOR_YOURSELF_HINT', 'For your own company'),
	),
);
?>
<div class="commerce2-exit-whofor" data-exit-choice="<?php echo hsc($this->exitChoice);?>">

	<fieldset class="commerce2-exit-choice">
		<legend class="cb-section-title commerce2-exit-choice-title" id="commerce2-exit-choice-title"><?php echo KText::_('COMMERCE2_EXIT_WHO_FOR', 'Who is this for?');?></legend>
		<div class="cb-options commerce2-exit-choice-options" role="radiogroup" aria-labelledby="commerce2-exit-choice-title">
			<?php foreach ($this->exitChoices as $choice) { ?>
				<label class="cb-option commerce2-exit-choice-option commerce2-exit-choice-<?php echo hsc($choice);?>">
					<input type="radio" name="commerce2_exit_for" value="<?php echo hsc($choice);?>" aria-controls="commerce2-exit-for-<?php echo hsc($choice);?>"<?php echo ($choice === $this->exitChoice) ? ' checked="checked"' : '';?> />
					<span class="cb-option-text">
						<span class="cb-option-title"><?php echo hsc($choices[$choice]['title']);?></span>
						<span class="cb-option-hint"><?php echo hsc($choices[$choice]['hint']);?></span>
					</span>
				</label>
			<?php } ?>
		</div>
	</fieldset>

	<?php foreach ($this->exitChoices as $choice) { ?>
		<div class="commerce2-exit-for commerce2-exit-for-<?php echo hsc($choice);?><?php echo ($choice === $this->exitChoice) ? ' is-chosen' : '';?>" id="commerce2-exit-for-<?php echo hsc($choice);?>" data-exit-for="<?php echo hsc($choice);?>" role="group" aria-label="<?php echo hsc($choices[$choice]['title']);?>">
			<?php $this->renderView(($choice === 'customer') ? 'agent' : 'self'); ?>
		</div>
	<?php } ?>

</div>
