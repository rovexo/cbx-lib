<?php
defined('CB_VALID_ENTRY') or die();
/**
 * @var $this KenedoPropertyRule
 */

// The product whose questions the editor lists is the MODEL's to say - a question's page, an
// answer's question, a materials row's product. @see KenedoModel::getRuleScopeProductId
$productId = $this->model->getRuleScopeProductId($this->data);

// The page the editor's question filter opens on. A nicety for the two records that sit on a page;
// anything else starts on "all pages".
if (!empty($this->data->page_id)) {
	$pageId = (int) $this->data->page_id;
}
elseif (!empty($this->data->question_id)) {
	$pageId = (int) ConfigboxAssignmentsHelper::getPageIdForQuestion($this->data->question_id);
}
else {
	$pageId = 0;
}

// What the editor's heading calls the thing the rule governs. The property definition says it
// (editorHeadingNormal / editorHeadingNegated); without that, the editor falls back to its
// question / answer wording by usageIn.
$type = (!empty($this->data->question_id)) ? 'answer' : ((!empty($this->data->page_id)) ? 'question' : '');
$headingNormal = (string) $this->getPropertyDefinition('editorHeadingNormal', '');
$headingNegated = (string) $this->getPropertyDefinition('editorHeadingNegated', '');

// Tells if there is a rule already
$ruleIsSet = !empty($this->data->{$this->propertyName}) && $this->data->{$this->propertyName} != '[]';

// Prepare the URL for the editor
$editUrl = KLink::getRoute('index.php?option=com_configbox&controller=adminruleeditor&output_mode=view_only', false);

// There is a piece of JS in the admin.js that handles showing the editor

?>

<div class="rule-wrapper <?php echo ($ruleIsSet) ? 'has-rule' : 'has-no-rule';?>">

	<input class="data-field"
	       data-editor-url="<?php echo $editUrl;?>"
	       data-product-id="<?php echo intval($productId);?>"
	       data-page-id="<?php echo intval($pageId);?>"
	       data-usage-in="<?php echo hsc($type);?>"
	       data-heading-normal="<?php echo hsc($headingNormal);?>"
	       data-heading-negated="<?php echo hsc($headingNegated);?>"
	       type="hidden"
	       name="<?php echo $this->propertyName;?>"
	       id="<?php echo $this->propertyName;?>"
	       value="<?php echo hsc($this->data->{$this->propertyName}); ?>" />

	<span class="trigger-edit-rule">
		<span class="rule-html" id="rule-text-<?php echo $this->propertyName;?>"><?php echo ($ruleIsSet) ? ConfigboxRulesJsonHelper::getRuleHtml($this->data->{$this->propertyName}, false) : '';?></span>
		<span class="pseudo-rule-no-conds"><?php echo hsc($this->getPropertyDefinition('textWhenNoRule', ''));?></span>
	</span>

	<a class="btn btn-sm btn-outline-secondary trigger-edit-rule"><?php echo KText::_('BTN_RULE_CHANGE')?></a>
	<a class="btn btn-sm btn-outline-secondary trigger-delete-rule"><?php echo KText::_('BTN_RULE_DELETE');?></a>
	<a class="btn btn-sm btn-outline-secondary trigger-copy-rule"><?php echo KText::_('BTN_RULE_COPY');?></a>
	<a class="btn btn-sm btn-outline-secondary trigger-paste-rule"><?php echo KText::_('BTN_RULE_PASTE');?></a>

	<div class="modal rule-editor-modal" role="dialog">
		<div class="modal-dialog">
			<div class="modal-content">

			</div>
		</div>
	</div>

</div>