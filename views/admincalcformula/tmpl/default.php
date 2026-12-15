<?php
defined('CB_VALID_ENTRY') or die();
/** @var $this ConfigboxViewAdmincalcformula */
?>
<div <?php echo $this->getViewAttributes();?>>
<div class="<?php $this->renderViewCssClasses();?>" data-view-id="<?php echo hsc($this->view);?>">

	<div id="calc-editor">

		<div class="cb-editor-canvas">

		<div id="buttons">

			<div class="floatright">
				<a class="cb-calc-btn-limit-width btn btn-sm btn-outline-secondary"><?php echo KText::_('Limit term width');?></a>
				<a class="cb-calc-btn-brackets btn btn-sm btn-outline-secondary"><?php echo KText::_('FORMULA_EDITOR_MAKE_PARENTHESES');?></a>
				<a class="cb-calc-btn-remove btn btn-sm btn-outline-secondary"><?php echo KText::_('Remove selected');?></a>
			</div>

		</div>

		<input type="hidden" id="calc" name="calc" value="<?php echo hsc($this->calcJson);?>" />

		<div id="compability-rule">
			<h2><?php echo KText::_('Calculation');?></h2>

			<div id="terms" data-empty-text="<?php echo hsc(KText::_('Drag a term from below into this area'));?>">

				<?php if (empty($this->calcJson)) { ?>
					<span class="cb-editor-drop-area initial"><?php echo KText::_('Drag a term from below into this area');?></span>
				<?php } else { ?>
					<?php echo ConfigboxCalculation::getCalculationHtml($this->calcJson, true);?>
				<?php } ?>

			</div>

		</div>

		</div>

		<div id="item-picker" class="cb-editor-picker">
			<h2><?php echo KText::_('Calculation Terms');?></h2>

			<div id="operator-blueprints">
				<?php
				foreach ($this->operatorData as $operatorData) {
					echo ConfigboxCalcTerm::getTerm('Operator')->getTermHtml($operatorData);
				}
				?>

			</div>

			<div id="custom-term-blueprints">
				<?php echo ConfigboxCalcTerm::getTerm('Number')->getTermHtml(array('type'=>'Number', 'value'=>'')); ?>
			</div>

			<div class="row">

				<div class="cb-editor-subject-picker cb-editor-question-picker col-4 col-lg-3">

					<div class="cb-editor-panel">

					<div class="cb-editor-note-pick"><?php echo KText::_('Pick a question to see its terms');?></div>

					<?php if ($this->showQuestionFilters) { ?>
						<div class="cb-editor-page-filter"><?php echo $this->pageFilterHtml;?></div>
						<input type="text" id="question-filter" class="form-control" autocomplete="off" placeholder="<?php echo ($this->useInternalQuestionNames) ? KText::_('Question internal name') : KText::_('Filter by question title');?>" />
					<?php } ?>

					<ul class="cb-editor-subject-list cb-editor-question-list">
						<?php foreach ($this->questions as $questionId => $question) { ?>
							<li class="page-<?php echo intval($question->page_id);?> shown" data-question-id="<?php echo intval($questionId);?>" data-group="question-<?php echo intval($questionId);?>"><span><?php echo hsc($question->title);?></span></li>
						<?php } ?>
					</ul>

					<div class="cb-editor-note-pick cb-editor-note-other"><?php echo KText::_('Other terms');?></div>
					<ul class="cb-editor-subject-list cb-editor-other-list">
						<li class="shown" data-group="regarding"><span><?php echo KText::_('Regarding Question');?><?php echo KenedoHtml::getTooltip('<span class="fa fa-question-circle"></span>', KText::_('HELP_TEXT_REGARDING_QUESTION'));?></span></li>
						<?php foreach ($this->otherTerms as $typeName => $other) { ?>
							<li class="shown" data-group="type-<?php echo hsc($typeName);?>"><span><?php echo hsc($other['title']);?></span></li>
						<?php } ?>
					</ul>

					</div>

				</div>

				<div class="cb-editor-groups col-8 col-lg-9">

					<div class="cb-editor-panel">

					<div class="cb-editor-note-drag"><?php echo KText::_('Drag terms into the calculation area');?></div>

					<?php foreach ($this->questions as $questionId => $question) { ?>
						<div class="cb-editor-group" id="cb-editor-group-question-<?php echo intval($questionId);?>">
							<?php if (trim((string) $this->questionTermsHtml[$questionId]) === '') { ?>
								<div class="cb-editor-no-terms"><?php echo KText::_('CALC_EDITOR_QUESTION_HAS_NO_TERMS');?></div>
							<?php } else { ?>
								<?php echo $this->questionTermsHtml[$questionId];?>
							<?php } ?>
						</div>
					<?php } ?>

					<div class="cb-editor-group" id="cb-editor-group-regarding">
						<?php echo $this->regardingTermsHtml;?>
					</div>

					<?php foreach ($this->otherTerms as $typeName => $other) { ?>
						<div class="cb-editor-group cb-editor-group-<?php echo strtolower(hsc($typeName));?>" id="cb-editor-group-type-<?php echo hsc($typeName);?>">
							<?php echo $other['html'];?>
						</div>
					<?php } ?>

					</div>

				</div>

			</div>

		</div>

		<div class="cb-editor-hidden-helpers">
			<div class="cb-editor-textfield-autosize"><span id="width-tester"></span></div>
		</div>

	</div>
</div>
</div>
