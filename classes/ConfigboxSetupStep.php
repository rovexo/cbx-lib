<?php
defined('CB_VALID_ENTRY') or die();

/**
 * A step of the setup assistant that is a class of its own: what it asks, how it knows it is done, and how it stores
 * what was answered. The steps that only show Settings fields are plain definitions in
 * ConfigboxSetupAssistant::getSteps(); a step with a form of its own (the licence, the business, the prices) is one
 * of these.
 *
 * WHERE THEY LIVE
 *
 *   classes/setup_steps/<key>.php                      class ConfigboxSetupStep<Key>   (shipped)
 *   <customization>/setup_steps/<key>.php              class CustomSetupStep<Key>      (a store's own)
 *
 * A store's file with the key of a shipped step REPLACES that step - unlike question types, on purpose: a store that
 * asks for its business data differently should not have to remove the shipped step through the event first. The
 * key is the file's name: lower case letters, digits and underscores.
 *
 * WHAT IS SHOWN
 *
 * The step's body is the template part getPart() names (step_<key> by default), looked up like every part of the
 * view: the store's templates/adminsetupassistant/<part>.php first, then the view's tmpl/. Prepare what the part
 * needs in prepare(): renderView() passes no local variables on, so it goes onto the view - the convention is
 * $view->stepData, an array this step owns.
 *
 * WHAT IS STORED
 *
 * store() gets the posted values (KRequest, the form's own names) and stores them; for a field that does not pass,
 * it throws a KenedoValidationException whose errors name the field (`field`) - the assistant puts the message under
 * that field and links to it from the summary at the top. The step is then marked done by the assistant.
 *
 * @see ConfigboxSetupStepRegistry
 * @see docs/customization/com_configbox_customization_setup_steps.md
 */
abstract class ConfigboxSetupStep {

	/** @var string The step's key, the file's name */
	public $key = '';

	/**
	 * What the step is. The keys of a step definition (ConfigboxSetupAssistant::getSteps()); the ones a class
	 * normally gives:
	 *
	 *   phase     the phase it belongs to (ConfigboxSetupAssistant::getPhases(): store, legal, selling, people, ai,
	 *             live - or a phase the store added through the event)
	 *   position  its place in the phase; shipped steps use 10, 20, 30 ... so a store's step fits between
	 *   title     the step's heading
	 *   intro     the one purpose line under the heading
	 *   about     what "More about this" says ('' for none)
	 *   skip      what happens when it is set up later ('' = it cannot be set up later)
	 *   features  the features it serves (ConfigboxSetupAssistant::FEATURE_*), or [EVERY_STORE]
	 *   required  whether the store cannot sell without it
	 *   since     the CBX version that brought the step, for "New since your version" ('' = always there)
	 *
	 * @return array
	 */
	abstract public function getDefinition();

	/**
	 * Whether the shop's data already answer the step - for a store that set this up before the assistant (an
	 * upgrade from CBX 3), or somewhere else (the Settings). True shows the step as done, "from your shop" while it
	 * was not saved in the assistant; false keeps it open even after it was saved once; null leaves it to the
	 * assistant (done once saved).
	 *
	 * @return bool|null
	 */
	public function isDoneFromData() {
		return null;
	}

	/**
	 * What is still missing, for the box under the heading and the dashboard's Store setup card. Each: title (what
	 * is missing, plain words), problem (one sentence more, may be ''), field (the form field that fixes it, '' for
	 * none), legalText (optional: the key of a legal text - terms, privacy, withdrawal, deliveryinfo, accessibility, … -
	 * whose writing fixes it; its button opens the text in the editor dialog over the step).
	 *
	 * @return array[]
	 */
	public function getMissing() {
		return array();
	}

	/**
	 * Short lines saying what the shop has set, for the upgrader's welcome ("Already set from your shop") and the
	 * step's summary when it is done. Each line a plain string.
	 *
	 * @return string[]
	 */
	public function getSummary() {
		return array();
	}

	/**
	 * Whether the step can be done on this platform and install at all (a step for the host's checkout is not on
	 * Magento, for one).
	 *
	 * @return bool
	 */
	public function isAvailable() {
		return true;
	}

	/**
	 * The template part that draws the step's body.
	 *
	 * @return string
	 */
	public function getPart() {
		return 'step_'.$this->key;
	}

	/**
	 * Puts on the view what the part needs ($view->stepData).
	 *
	 * @param ConfigboxViewAdminsetupassistant $view
	 */
	public function prepare($view) {
	}

	/**
	 * A fields step, after its record is loaded ($view->record) and before its fields are drawn: proposes values
	 * for empty fields (Your business: the website from the site's own address) and puts what its parts need on
	 * the view. Nothing is stored here.
	 *
	 * @param ConfigboxViewAdminsetupassistant $view
	 */
	public function prepareFields($view) {
	}

	/**
	 * Checks the posted values before anything of the step is stored (after onConfigboxSetupStepBeforeStore, before
	 * the needed fields are checked). Refuses with a KenedoValidationException naming the field (fieldError()); may
	 * also leave a note for the answer (Your business: VIES could not be reached).
	 *
	 * @throws KenedoValidationException
	 */
	public function validate() {
	}

	/**
	 * Stores the posted values.
	 *
	 * @throws KenedoValidationException With errors naming the field (`field`) that did not pass
	 * @throws Exception
	 */
	public function store() {
	}

	/**
	 * Stores what one of the step's dialogs posted (task storeStepDialog; markup: a .cb-sa-dialog with a
	 * .cb-sa-dialog-submit button, data-task="storeStepDialog" and an input named dialog). Read the dialog's fields
	 * with KRequest. A step without dialogs refuses.
	 *
	 * @param string $dialog The dialog's name, as the posted input dialog gives it
	 * @return array What the answer carries: message (the toast) and anything the page's handler of
	 *               cbx:setup-dialog-done wants
	 * @throws KenedoValidationException With errors naming the field (fieldError())
	 * @throws Exception
	 */
	public function storeDialog($dialog) {
		throw new KenedoSystemException('The setup step '.get_class($this).' has no dialog '.$dialog.'.');
	}

	/**
	 * A KenedoValidationException for one field, the way store() throws it.
	 *
	 * @param string $field   The form field's name
	 * @param string $label   The field's label, as the summary at the top names it
	 * @param string $message What is wrong, in the owner's words
	 * @return KenedoValidationException
	 */
	protected function fieldError($field, $label, $message) {
		return new KenedoValidationException($message, array(array('field' => $field, 'label' => $label, 'message' => $message)));
	}

}
