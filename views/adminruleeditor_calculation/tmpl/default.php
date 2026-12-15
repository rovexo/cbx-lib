<?php
defined('CB_VALID_ENTRY') or die();
/**
 * @var $this ConfigboxViewAdminRuleeditor_calculation
 */
?>

<div class="<?php $this->renderViewCssClasses();?>" data-view-id="<?php echo hsc($this->view);?>">

	<ul class="cb-rule-conditions-list">
		<?php if (!count($this->calculations)) { ?>
			<li class="no-conditions"><?php echo KText::_('This product has no calculations yet.');?></li>
		<?php } ?>
		<?php foreach ($this->calculations as $calculation) {
			$conditionData = array(
				'type'=>'Calculation',
				'calcId' => $calculation->id,
				'operator' => '==',
				'value' => '',
			);

			echo '<li>';
			echo ConfigboxCondition::getCondition('Calculation')->getConditionHtml($conditionData);
			echo '</li>';
		}
		?>
	</ul>

</div>

