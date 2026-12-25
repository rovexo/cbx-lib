<?php
/**
 * Type hints for the IDE. Not loaded at runtime - PhpStorm reads this file while indexing and
 * uses it to resolve what the factory methods below actually hand back.
 *
 * KenedoModel::getModel(), KenedoView::getView() and KenedoController::getController() all take
 * the class name of the thing they return, so the argument *is* the type. That is what
 * map(['' => '@']) says: "no special case matched - the argument's value names the class". It
 * works for both call styles, ConfigboxModelPages::class and the older 'ConfigboxModelPages'.
 *
 * Do not go back to listing every class here. The previous version of this file did, went stale
 * as models were renamed (the admin prefix removal, the CB4 element->question rename), and there
 * is no generator maintaining it. The fallback covers new classes the day they are written.
 *
 * The explicit entries are only for names that do NOT match their class - the legacy aliases
 * getModel() rewrites internally, and the condition/term factories, which build a class name from
 * a short type keyword.
 *
 * @see \KenedoModel::getModel(), \KenedoView::getView(), \KenedoController::getController()
 * @see \ConfigboxCondition::getCondition(), \ConfigboxCalcTerm::getTerm()
 */
namespace PHPSTORM_META {

	override(\KenedoModel::getModel(0), map([
		// Legacy names getModel() rewrites - see the shim block at the top of the method.
		'CbcheckoutModelOrder' => \ConfigboxModelOrderRecord::class,
		'ConfigboxModelGrandorder' => \ConfigboxModelCart::class,
		'ConfigboxModelOrder' => \ConfigboxModelCartPosition::class,
		'ConfigboxModelAdminoptions' => \ConfigboxModelAnswers::class,
		'ConfigboxModelAdminoptionassignments' => \ConfigboxModelAnswers::class,
		'ConfigboxModelAdminxrefelementoptions' => \ConfigboxModelAnswers::class,
		'ConfigboxModelAdminelements' => \ConfigboxModelQuestions::class,
		// The argument names the class.
		'' => '@',
	]));

	override(\KenedoView::getView(0), map([
		'' => '@',
	]));

	override(\KenedoController::getController(0), map([
		'' => '@',
	]));

	// These two build 'ConfigboxCondition'.ucfirst($type) / 'ConfigboxCalcTerm'.ucfirst($type),
	// falling back to a Custom... class, so the argument is a keyword rather than a class name.
	override(\ConfigboxCondition::getCondition(0), map([
		'Calculation' => \ConfigboxConditionCalculation::class,
		'CustomerGroup' => \ConfigboxConditionCustomerGroup::class,
		'DateDifference' => \ConfigboxConditionDateDifference::class,
		'Negation' => \ConfigboxConditionNegation::class,
		'QuestionProperty' => \ConfigboxConditionQuestionProperty::class,
	]));

	override(\ConfigboxCalcTerm::getTerm(0), map([
		'Calculation' => \ConfigboxCalcTermCalculation::class,
		'CustomerGroup' => \ConfigboxCalcTermCustomerGroup::class,
		'Function' => \ConfigboxCalcTermFunction::class,
		'Number' => \ConfigboxCalcTermNumber::class,
		'Operator' => \ConfigboxCalcTermOperator::class,
		'QuestionProperty' => \ConfigboxCalcTermQuestionProperty::class,
	]));

}
