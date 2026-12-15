<?php
defined('CB_VALID_ENTRY') or die();
/**
 * @var $this ConfigboxViewAdmincalcformula_calculation
 */
?>

<div class="<?php $this->renderViewCssClasses();?>" data-view-id="<?php echo hsc($this->view);?>">

	<ul class="conditions-list">
		<?php if (count($this->calculations) <= 1) { ?>
			<li class="no-conditions"><?php echo KText::_('This product has no other calculations yet.');?></li>
		<?php } ?>
		<?php foreach ($this->calculations as $calculation) {
			// Avoid showing itself as calculation
			if ($calculation->id == $this->calculationId) {
				continue;
			}
			$termData = array(
				'type'=>'Calculation',
				'value' => $calculation->id,
			);

			echo '<li>';
			echo ConfigboxCalcTerm::getTerm('Calculation')->getTermHtml($termData);
			echo '</li>';
		}
		?>
	</ul>

</div>

