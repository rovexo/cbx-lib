/**
 * Keeps the component's Bootstrap to the component's own markup.
 *
 * Bootstrap's data attributes (data-bs-toggle, data-bs-dismiss) are served by listeners on the document,
 * so a copy of Bootstrap answers every such element on the page, not only its own. The host often has a
 * copy too (Joomla's back office and its Cassiopeia template, many WordPress themes): on a click on the
 * host's menu both copies toggled it, the second one closing what the first had just opened - the menu
 * looked dead. The component's styles for Bootstrap stand under .cb-content; with this module its scripts
 * keep to the same rule: an element outside .cb-content is the host's.
 *
 * How: the module is imported right before the library ('configbox/bootstrap' does both) and, while the
 * library is evaluated, takes the delegating listeners it puts on the document - Bootstrap marks those
 * with the property delegationSelector - and lets them see only events from inside the scope. Listeners
 * the library adds later, and those of any other script, are left alone.
 *
 * A store with Bootstrap markup of its own outside .cb-content widens the scope, at any time:
 *   import scope from 'configbox/bootstrapScope';
 *   scope.selector += ', .my-own-wrapper';
 */
const scope = {

	/** {string} Selector of the wrappers whose content the component's Bootstrap serves */
	selector: '.cb-content',

	/**
	 * @param {Event} event
	 * @returns {boolean} Whether the event comes from inside the scope
	 */
	covers(event) {
		return Boolean(event.target?.closest?.(scope.selector));
	},

	/** Starts taking the document's delegating listeners. Called on import. */
	begin() {
		document.addEventListener = function(type, listener, options) {
			if (typeof listener === 'function' && typeof listener.delegationSelector === 'string') {
				const delegating = listener;
				listener = function(event) {
					return scope.covers(event) ? delegating.call(this, event) : undefined;
				};
			}
			return Document.prototype.addEventListener.call(this, type, listener, options);
		};
	},

	/** Gives the document its own addEventListener back. Called when the library is evaluated. */
	end() {
		delete document.addEventListener;
	}

};

scope.begin();

export default scope;
