<?php
defined('CB_VALID_ENTRY') or die();
/** @var $this ConfigboxViewAdmincalccode */
?>
<div <?php echo $this->getViewAttributes();?>>
	<?php if ($this->lockedNote !== '') { ?>
		<div class="alert alert-info cb-calccode-locked"><?php echo hsc($this->lockedNote);?></div>
	<?php } ?>
	<div class="cb-fields">

		<?php
		foreach($this->properties as $property) {
			$property->setData($this->record);
			if ($property->usesWrapper()) {
				?>
				<div class="<?php echo $property->renderCssClasses();?>">
					<?php if ($property->doesShowAdminLabel()) { ?>
						<div class="property-label"><?php echo $property->getLabelAdmin(); ?> <?php if ($property->isRequired()) { echo '<span class="required-flag">*</span>'; }?></div>
						<div class="property-body"><?php echo $property->getBodyAdmin();?></div>
					<?php } else { ?>
						<div class="property-body"><?php echo $property->getBodyAdmin();?></div>
					<?php } ?>
				</div>
				<?php
			} else {
				echo $property->getBodyAdmin();
			}
		}
		?>

		<div class="cb-calccode-notes">
			<h2><?php echo KText::_('Notes')?></h2>
			<p class="cb-calccode-syntax"><?php echo KText::_('Always use a dot as decimal symbol and add a space before and after a placeholder.')?></p>
			<p><?php echo KText::_('You can select up to 4 questions - text-field questions with numbers-only validation are optimal - and use their values with the placeholders A,B,C and D in your formula. Always keep a space character before and after a placeholder. They get replaced with the value the customer entered in the respective textfield.');?></p>
			<h3><?php echo KText::_('Keywords');?></h3>
			<p><?php echo KText::_('You can use keywords to use data from the current configuration for price calculation.');?></p>
			<ul>
				<li><strong>Total</strong>: <?php echo KText::_('The total of the order. It can only be used once for a product.');?></li>
				<li><strong>TotalRecurring</strong>: <?php echo KText::_('The recurring total of the order. It can only be used once for a product.');?></li>
				<li><strong>QuestionPrice(id)</strong>: <?php echo KText::_('The current question price. Enter the ID of the question in the brackets.');?></li>
				<li><strong>QuestionPriceRecurring(id)</strong>: <?php echo KText::_('The current recurring question price. Enter the ID of the question in the brackets.');?></li>
				<li><strong>QuestionProperty(id.path)</strong>: <?php echo KText::_('HELP_TEXT_FORMULA_EDITOR_ELEMENT_ATTRIBUTE');?></li>
				<li><strong>QuestionSelection(id)</strong>: <?php echo KText::_('The text entry the customer has made in this field. This keyword does exactly what the question placeholders do. Only numbers are accepted, so we recommend to set validation to numbers only. If empty, a value of 0 is assumed.');?></li>
				<li><strong>Calculation(id)</strong>: <?php echo KText::_('Use this keyword to use the result of another calculation in your formula. You can see the IDs of the calculations in the listing of calculations.');?></li>
				</ul>
			<h3>QuestionProperty</h3>
			<p><?php echo KText::_('There are many attributes in a question and its assigned answers. This is a list of supported attributes which are not subject to change in future versions of CBX. As example we use question ID 22.');?></p>
			<ul>
				<li><strong>QuestionProperty(22.selectedAnswer.weight)</strong>: <?php echo KText::_('The weight of the currently selected answer.');?></li>
				<li><strong>QuestionProperty(22.question_custom_1) - QuestionProperty(22.question_custom_4)</strong>: <?php echo KText::_('The custom value found in the question screen under Custom Fields.');?></li>
				<li><strong>QuestionProperty(22.selectedAnswer.assignment_custom_1) - QuestionProperty(22.selectedAnswer.assignment_custom_4)</strong>: <?php echo KText::_('The custom value found in the answer screen.');?></li>
				<li><strong>QuestionProperty(22.selectedAnswer.option_custom_1) - QuestionProperty(22.selectedAnswer.option_custom_4)</strong>: <?php echo KText::_('The custom value found in the global answer fields on the answer screen.');?></li>

			</ul>
			<h3>RegardingQuestion, RegardingQuestion(regardingAnswer.xxx)</h3>
			<p><?php echo KText::_('To quickly access the question or answer you attached the formula to, you can use the keyword RegardingQuestion and regardingAnswer.xxx. Examples:');?></p>
			<ul>
				<li><strong>RegardingQuestion(regardingAnswer.assignment_custom_1)</strong>: <?php echo KText::_('The custom field of the assignment answer that uses this formula.');?></li>
				<li><strong>RegardingQuestion(regardingAnswer.weight)</strong>: <?php echo KText::_('The weight of the assignment answer that uses this formula.');?></li>
				<li><strong>RegardingQuestion(question_custom_1)</strong>: <?php echo KText::_('The custom field value 1 of the question that uses this formula.');?></li>
			</ul>
			<p><?php echo KText::_('Please note that you need to assign any calculation model to an answer or question to make it calculate. You can reuse an calculation model for multiple questions/answers.');?></p>
			<p><strong><?php echo KText::_('Important: Please write a dot for a decimal mark and use no thousands separators or similar.');?></strong></p>
		</div>

		<div class="clear"></div>
	</div> <!-- .cb-fields -->
</div> <!-- view wrapper -->