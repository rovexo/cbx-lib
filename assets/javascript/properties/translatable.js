/**
 * Property-specific JS for the Kenedo "translatable" property type.
 *
 * Declared by KenedoPropertyTranslatable via getJsInitCallsOnce()/getJsInitCallsEach(). The Kenedo view stamps those
 * calls onto the view wrapper's data-init-calls-* attributes and the AMD loader in assets/main.js dispatches them - on
 * the initial page load and after every XHR view injection (cbViewInjected). See KenedoProperty for the contract.
 *
 * - initOnce registers the language-switcher tab handler via document delegation (survives XHR injection).
 * - initEach hands the view to configbox/htmleditor, which boots TinyMCE on any USE_HTMLEDITOR fields in it. That
 *   module owns the editor - its configuration, and the image upload behind it; this one owns the language switcher.
 * - configbox/translateField folds the languages after the first four and fills in translations.
 *
 * @module configbox/properties/translatable
 */
import cbj from 'cbj';
import htmleditor from 'configbox/htmleditor';
import translateField from 'configbox/translateField';

/**
 * @exports configbox/properties/translatable
 */
const translatable = {

	/**
	 * Runs once per page load. Registers the delegated language-switcher handler. Clicking a language tab shows that
	 * language's translation input and hides the siblings.
	 */
	initOnce: function() {

		cbj(document).on('click', '.property-type-translatable .cb-lang-switcher', function(e) {
			e.preventDefault();
			cbj(this).siblings().removeClass('active').attr('aria-pressed', 'false');
			cbj(this).addClass('active').attr('aria-pressed', 'true');

			const target = cbj(this).data('target');
			const wrapper = cbj(this).closest('.cb-field');
			wrapper.find('#translation-' + target).show().siblings().hide();
		});

		translateField.initOnce();

	},

	/**
	 * Runs each time a view containing a translatable property is shown (page load + every XHR injection). The
	 * editor module boots TinyMCE on any not-yet-initialised HTML-editor textareas it finds in the view.
	 * @param {jQuery} view
	 */
	initEach: function(view) {
		htmleditor.initEach(view);
		translateField.initEach(view);
	}

};

export default translatable;
