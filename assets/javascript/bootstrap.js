/**
 * Bootstrap 5 as scripts import it: `import bootstrap from 'bootstrap'`.
 *
 * The library itself is the module 'bootstrap.library'. Nothing else imports that name: this module puts
 * the library's data attribute listeners under the component's scope (see configbox/bootstrapScope).
 *
 * It also changes one thing in the library: hide() of a dialog that is still fading in (see below).
 *
 * The order of the two imports matters - the scope has to stand before the library is evaluated.
 */
import scope from 'configbox/bootstrapScope';
import bootstrap from 'bootstrap.library';

scope.end();

/**
 * A dialog told to close while it still fades in closes as soon as it is there. The library ignores such a call: whoever
 * pressed a button that fast saw nothing happen, and what waited for the dialog to be gone was never done. Holds for every
 * way of closing: hide(), a button with data-bs-dismiss, Escape, the backdrop.
 */
const hideShownModal = bootstrap.Modal.prototype.hide;

bootstrap.Modal.prototype.hide = function() {

	if (this._isShown && this._isTransitioning) {
		this._element.addEventListener('shown.bs.modal', () => this.hide(), { once: true });
		return;
	}

	hideShownModal.call(this);
};

export default bootstrap;
