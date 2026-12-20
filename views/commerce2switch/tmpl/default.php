<?php
defined('CB_VALID_ENTRY') or die();
/** @var $this ConfigboxViewCommerce2Switch */

// The three modes in display order, each with a short explanation + the button style / label to switch to it.
$modes = array(
	'off'  => array('desc' => 'COMMERCE2_SWITCH_DESC_OFF',  'btn' => 'btn-default', 'cta' => 'COMMERCE2_SWITCH_CTA_OFF'),
	'eval' => array('desc' => 'COMMERCE2_SWITCH_DESC_EVAL', 'btn' => 'btn-primary', 'cta' => 'COMMERCE2_SWITCH_CTA_EVAL'),
	'live' => array('desc' => 'COMMERCE2_SWITCH_DESC_LIVE', 'btn' => 'btn-success', 'cta' => 'COMMERCE2_SWITCH_CTA_LIVE'),
);
?>
<div <?php echo $this->getViewAttributes();?>>

	<h1 class="page-title"><?php echo hsc($this->getPageTitle());?></h1>

	<div class="cb-dash-box commerce2-switch-current">
		<p class="commerce2-switch-current-line">
			<?php echo KText::_('COMMERCE2_SWITCH_CURRENT_MODE');?>:
			<strong class="commerce2-mode commerce2-mode-<?php echo hsc($this->currentMode);?>">
				<?php echo hsc(isset($this->modeLabels[$this->currentMode]) ? $this->modeLabels[$this->currentMode] : $this->currentMode);?>
			</strong>
		</p>
		<p class="commerce2-switch-state">
			<?php echo KText::sprintf('COMMERCE2_SWITCH_STATE_COUNTS', (int) $this->nativeQuotes, (int) $this->nativeOrders);?>
			<?php if ($this->switchedAt) { ?>
				<br /><?php echo KText::sprintf('COMMERCE2_SWITCH_SWITCHED_AT', hsc($this->switchedAt));?>
			<?php } ?>
		</p>
		<p class="commerce2-switch-note"><?php echo KText::_('COMMERCE2_SWITCH_REVERSIBLE_NOTE');?></p>
	</div>

	<div class="commerce2-switch-options">
		<?php foreach ($modes as $key => $info) {
			$isCurrent = ($key === $this->currentMode); ?>
			<div class="cb-dash-box commerce2-switch-option commerce2-switch-option-<?php echo hsc($key);?><?php echo $isCurrent ? ' is-current' : '';?>">
				<h2>
					<?php echo hsc(isset($this->modeLabels[$key]) ? $this->modeLabels[$key] : $key);?>
					<?php if ($isCurrent) { ?><span class="commerce2-current-badge"><?php echo KText::_('COMMERCE2_SWITCH_CURRENT_BADGE');?></span><?php } ?>
				</h2>
				<p><?php echo KText::_($info['desc']);?></p>
				<?php if ($key === 'eval') { ?>
					<form method="post" action="<?php echo $this->urlClassicCartButtons;?>" class="commerce2-switch-classic-form">
						<?php echo ConfigboxFormTokenHelper::getHiddenField();?>
						<input type="hidden" name="classic_cart_buttons" value="<?php echo $this->classicCartButtons ? '0' : '1';?>" />
						<p class="commerce2-switch-classic-state">
							<?php echo hsc($this->classicCartButtons
								? KText::_('COMMERCE2_SWITCH_CLASSIC_STATE_ON', 'The cart offers the classic buttons (Save cart, Request quote, Checkout) next to the Commerce 2 one.')
								: KText::_('COMMERCE2_SWITCH_CLASSIC_STATE_OFF', 'The cart offers only the Commerce 2 button.'));?>
						</p>
						<button type="submit" class="btn btn-default btn-sm button-commerce2-classic-buttons">
							<?php echo hsc($this->classicCartButtons
								? KText::_('COMMERCE2_SWITCH_CLASSIC_HIDE', 'Offer only the Commerce 2 button')
								: KText::_('COMMERCE2_SWITCH_CLASSIC_SHOW', 'Offer the classic buttons too'));?>
						</button>
					</form>
				<?php } ?>
				<?php if (!$isCurrent) { ?>
					<form method="post" action="<?php echo $this->urlSwitch;?>" class="commerce2-switch-form">
						<?php echo ConfigboxFormTokenHelper::getHiddenField();?>
						<input type="hidden" name="mode" value="<?php echo hsc($key);?>" />
						<button type="submit" class="btn <?php echo hsc($info['btn']);?> button-commerce2-switch-<?php echo hsc($key);?>"><?php echo KText::_($info['cta']);?></button>
					</form>
				<?php } ?>
			</div>
		<?php } ?>
	</div>

</div>
