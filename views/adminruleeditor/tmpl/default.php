<?php
defined('CB_VALID_ENTRY') or die();
/**
 * @var $this ConfigboxViewAdminRuleeditor
 */
?>

<div <?php echo $this->getViewAttributes();?>>

	<div class="cb-editor-canvas">

	<div id="buttons">

		<div class="floatright">
			<a class="btn btn-outline-secondary cb-rule-btn-limit-width"><?php echo KText::_('Limit condition width');?></a>
			<a class="btn btn-outline-secondary cb-rule-btn-brackets"><?php echo KText::_('RULE_EDITOR_MAKE_PARENTHESES');?></a>
			<a class="btn btn-outline-secondary cb-rule-btn-remove"><?php echo KText::_('Remove selected');?></a>
			<a class="btn btn-outline-secondary cb-rule-btn-cancel"><?php echo KText::_('Cancel');?></a>
			<a class="btn btn-primary cb-rule-btn-store"><?php echo KText::_('Save');?></a>
		</div>

	</div>

	<div class="cb-editor-heading">
		<select class="cb-rule-negated form-select">
			<option value="0" data-prefix-rule-text="<?php echo hsc($this->ruleTextPrefixNormal);?>" <?php echo ($this->isNegatedRule == false) ? ' selected':'';?>><?php echo hsc($this->editorHeadingNormal);?></option>
			<option value="1" data-prefix-rule-text="<?php echo hsc($this->ruleTextPrefixNegated);?>"<?php echo ($this->isNegatedRule == true) ? ' selected':'';?>><?php echo hsc($this->editorHeadingNegated);?></option>
		</select>
	</div>

	<div class="cb-rule-area">
		<?php if ($this->ruleIsSet) { ?>
			<?php echo $this->ruleHtml;?>
		<?php } else { ?>
			<span class="cb-editor-drop-area initial"><?php echo KText::_('Drag conditions from below into this area.');?></span>
		<?php } ?>
	</div>

	<div class="cb-editor-combinators">
		<div id="combinator-blueprints">
			<span class="item combinator" data-type="combinator" data-kind="AND"><?php echo hsc(KText::_('RULE_COMBINATOR_AND', 'AND'));?></span>
			<span class="item combinator" data-type="combinator" data-kind="OR"><?php echo hsc(KText::_('RULE_COMBINATOR_OR', 'OR'));?></span>
		</div>
		<div class="cb-editor-hint-combinators"><?php echo KText::_('Drag in combinators to combine conditions');?></div>
		<div class="cb-editor-hint-combinators cb-editor-hint-operators"><span class="fa fa-info-circle" aria-hidden="true"></span> <?php echo KText::_('RULE_EDITOR_HINT_OPERATORS');?></div>
	</div>

	</div>

	<div id="condition-picker" class="cb-editor-picker">

		<h3 class="cb-editor-heading-conditions"><?php echo KText::_('Conditions');?></h3>

		<div class="row">

			<div class="cb-editor-subject-picker cb-editor-question-picker col-4 col-lg-3">

				<div class="cb-editor-panel">

				<div class="cb-editor-note-pick"><?php echo KText::_('Pick a question to see its conditions');?></div>

				<?php if ($this->showQuestionFilters) { ?>
					<div class="cb-editor-page-filter"><?php echo $this->pageFilterHtml;?></div>
					<input type="text" id="question-filter" class="form-control" autocomplete="off" placeholder="<?php echo (CbSettings::getInstance()->get('use_internal_question_names')) ? KText::_('Internal name') : KText::_('Filter by title');?>" />
				<?php } ?>

				<ul class="cb-editor-subject-list cb-editor-question-list">
					<?php foreach ($this->questions as $questionId => $question) { ?>
						<?php $shown = ($this->showQuestionFilters == false || empty($this->selectedPageId) || $question->page_id == $this->selectedPageId); ?>
						<li class="page-<?php echo intval($question->page_id);?><?php echo ($shown) ? ' shown' : '';?>" data-question-id="<?php echo intval($questionId);?>" data-group="question-<?php echo intval($questionId);?>"><span><?php echo hsc($question->title);?></span></li>
					<?php } ?>
				</ul>

				<?php if (count($this->otherConditions)) { ?>
					<div class="cb-editor-note-pick cb-editor-note-other"><?php echo KText::_('Other conditions');?></div>
					<ul class="cb-editor-subject-list cb-editor-other-list">
						<?php foreach ($this->otherConditions as $typeName => $other) { ?>
							<li class="shown" data-group="type-<?php echo hsc($typeName);?>"><span><?php echo hsc($other['title']);?></span></li>
						<?php } ?>
					</ul>
				<?php } ?>

				</div>

			</div>

			<div class="cb-editor-groups col-8 col-lg-9">

				<div class="cb-editor-panel">

				<div class="cb-editor-note-drag"><?php echo KText::_('Drag the conditions you need into the rule area above.');?></div>

				<?php foreach ($this->questions as $questionId => $question) { ?>
					<div class="cb-editor-group" id="cb-editor-group-question-<?php echo intval($questionId);?>">
						<?php echo $this->questionConditionsHtml[$questionId];?>
					</div>
				<?php } ?>

				<?php foreach ($this->otherConditions as $typeName => $other) { ?>
					<div class="cb-editor-group cb-editor-group-<?php echo strtolower(hsc($typeName));?>" id="cb-editor-group-type-<?php echo hsc($typeName);?>">
						<?php echo $other['html'];?>
					</div>
				<?php } ?>

				</div>

			</div>

		</div>

	</div>

	<div id="cb-editor-operator-picker-blueprint">

		<div class="cb-editor-operator-picker cb-editor-operator-picker--full">
			<div data-operator="<?php echo htmlentities('<');?>" class="operator cb-editor-op--lt"><?php echo KText::_('is below');?></div>
			<div data-operator="<?php echo htmlentities('<=');?>" class="operator cb-editor-op--lte"><?php echo KText::_('is or below');?></div>
			<div data-operator="<?php echo htmlentities('==');?>" class="operator cb-editor-op--is"><?php echo KText::_('is');?></div>
			<div data-operator="<?php echo htmlentities('!=');?>" class="operator cb-editor-op--is-not"><?php echo KText::_('is not');?></div>
			<div data-operator="<?php echo htmlentities('>=');?>" class="operator cb-editor-op--gte"><?php echo KText::_('is or above');?></div>
			<div data-operator="<?php echo htmlentities('>');?>" class="operator cb-editor-op--gt"><?php echo KText::_('is above');?></div>
		</div>

		<div class="cb-editor-operator-picker cb-editor-operator-picker--short">
			<div data-operator="<?php echo htmlentities('==');?>" class="operator cb-editor-op--is"><?php echo KText::_('is');?></div>
			<div data-operator="<?php echo htmlentities('!=');?>" class="operator cb-editor-op--is-not"><?php echo KText::_('is not');?></div>
		</div>

	</div>

	<div class="cb-editor-hidden-helpers">
		<div class="cb-editor-textfield-autosize"><span id="width-tester"></span></div>
	</div>

</div>
