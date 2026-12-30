<?php
defined('CB_VALID_ENTRY') or die();
/**
 * @var $this \Rovexo\CbxCore\Customer\Views\WelcomeView
 */
if (count($this->steps) < 2) {
	return;
}
?>
<ol class="cb-welcome-steps">
	<?php foreach ($this->steps as $i => $step) { $state = $this->getStepState($step); ?>
		<li class="cb-welcome-step <?php echo hsc($state);?>"<?php echo ($state === 'is-current') ? ' aria-current="step"' : '';?>><?php echo ($i + 1).'. '.hsc($this->getStepTitle($step));?></li>
	<?php } ?>
</ol>
