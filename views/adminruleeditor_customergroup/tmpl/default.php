<?php
defined('CB_VALID_ENTRY') or die();
/**
 * @var $this ConfigboxViewAdminRuleeditor_customergroup
 */
?>

<div class="<?php $this->renderViewCssClasses();?>" data-view-id="<?php echo hsc($this->view);?>">

	<ul class="cb-rule-conditions-list">
		<?php
		// Which group the customer is in, then the group's custom fields
		$conditionData = array(
			'type'=>'CustomerGroup',
			'fieldName' => 'id',
			'operator' => '==',
			'value' => '',
		);

		echo '<li>';
		echo ConfigboxCondition::getCondition('CustomerGroup')->getConditionHtml($conditionData);
		echo '</li>';

		for ($i = 1; $i <= 4; $i++) {
			$conditionData = array(
				'type'=>'CustomerGroup',
				'fieldName' => 'custom_'.$i,
				'operator' => '==',
				'value' => '',
			);

			echo '<li>';
			echo ConfigboxCondition::getCondition('CustomerGroup')->getConditionHtml($conditionData);
			echo '</li>';
		}
		?>
	</ul>

</div>

