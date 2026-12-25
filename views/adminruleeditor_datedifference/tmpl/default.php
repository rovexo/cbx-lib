<?php
defined('CB_VALID_ENTRY') or die();
/**
 * @var $this ConfigboxViewAdminRuleeditor_datedifference
 */
?>

<div class="<?php $this->renderViewCssClasses();?>" data-view-id="<?php echo hsc($this->view);?>">

	<p class="form-text"><?php echo hsc(KText::_('DATE_DIFFERENCE_PANEL_HINT', 'Drag a condition into the rule, then pick the two dates and enter the number of days. The number is negative when the second date is earlier. The condition is not met while one of the dates is not picked.'));?></p>

	<ul class="cb-rule-conditions-list">
		<?php foreach ($this->conditions as $conditionData) { ?>
			<li><?php echo ConfigboxCondition::getCondition('DateDifference')->getConditionHtml($conditionData);?></li>
		<?php } ?>
	</ul>

</div>
