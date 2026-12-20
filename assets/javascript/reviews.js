/* global define: false */
/**
 * @module configbox/reviews
 *
 * A product's reviews (views/reviews) and the form to write one (views/reviewform), on the product page or on the page
 * of their own:
 *
 *  - The line under the product's name ("12 reviews", "Write the first review") leads down to the section.
 *  - "Write a review" opens the form above the reviews, "Show all" shows the rest of them - in place; nothing above moves.
 *  - The form says what is missing under each field (configbox/fielderrors) and is sent without leaving the page. Cancelled or refused it keeps
 *    what was typed; sent, it makes room for the thank-you.
 *
 * Events, native and bubbling: cbReviewFormToggle on .view-reviews (detail.isOpen) when the form opens or closes, and
 * cbReviewSent on the form (detail.productId) when a review was taken.
 *
 * Everything hangs on class names and is bound to the document, so a template override of either view that keeps them
 * keeps working - one of the old form (.trigger-send-review, no <form>) too.
 */
define(['cbj', 'configbox/server', 'configbox/fielderrors', 'configbox/tomselect'], function(cbj, server, fieldErrors, tomselect) {

	"use strict";

	const prefersReducedMotion = () => window.matchMedia('(prefers-reduced-motion: reduce)').matches;

	/**
	 * @param {Element} element
	 * @param {string} block 'start', or 'nearest' to move only when it is not in view
	 */
	const scrollTo = function(element, block) {
		element.scrollIntoView({ block: block, behavior: prefersReducedMotion() ? 'auto' : 'smooth' });
	};

	/**
	 * @param {Element} element
	 * @param {string} name
	 * @param {Object} detail
	 */
	const tell = (element, name, detail) => element.dispatchEvent(new CustomEvent(name, { detail: detail, bubbles: true }));

	/**
	 * @param {Element} section .view-reviews
	 */
	const openForm = function(section) {

		const wrapper = section.querySelector('.wrapper-review-form');

		if (!wrapper) {
			return;
		}

		wrapper.classList.add('is-open');
		section.querySelectorAll('.trigger-show-review-form').forEach((button) => button.setAttribute('aria-expanded', 'true'));
		section.querySelector('.cb-review-thanks')?.setAttribute('hidden', '');

		const field = wrapper.querySelector('input[type="radio"]:checked') ?? wrapper.querySelector('input[type="radio"], textarea, input[type="text"]');
		field?.focus({ preventScroll: true });
		scrollTo(wrapper, 'nearest');
		tell(section, 'cbReviewFormToggle', { isOpen: true });
	};

	/**
	 * @param {Element} section .view-reviews
	 */
	const closeForm = function(section) {
		section.querySelector('.wrapper-review-form')?.classList.remove('is-open');
		section.querySelectorAll('.trigger-show-review-form').forEach((button) => button.setAttribute('aria-expanded', 'false'));
		tell(section, 'cbReviewFormToggle', { isOpen: false });
	};

	/**
	 * @param {HTMLFormElement} form
	 * @param {string} name rating, comment, name or a field of the store's own
	 * @returns {?Element} The field; of the stars the first, which carries their message
	 */
	const getField = (form, name) => form.querySelector(`.cb-form-field [name="${name}"]`);

	/**
	 * @param {HTMLFormElement} form
	 * @param {Element} field
	 * @returns {string} What is wrong with the field, '' when nothing. Stars and check boxes: whether one is chosen.
	 */
	const getProblem = function(form, field) {

		if (field.type !== 'radio' && field.type !== 'checkbox') {
			return fieldErrors.getProblem(field);
		}

		const isMissing = field.dataset.required && !form.querySelector(`[name="${field.name}"]:checked`);
		return isMissing ? (field.dataset.messageMissing ?? '') : '';
	};

	/**
	 * @param {HTMLFormElement} form
	 */
	const check = function(form) {
		const names = new Set(Array.from(form.querySelectorAll('.cb-form-field [name]'), (field) => field.name));
		names.forEach(function(name) {
			const field = getField(form, name);
			fieldErrors.setMark(field, getProblem(form, field));
		});
	};

	/**
	 * @param {HTMLFormElement} form
	 */
	const send = async function(form) {

		const button = form.querySelector('[type="submit"]');
		const problem = form.querySelector('.cb-review-form-problem');

		if (button.classList.contains('is-busy')) {
			return;
		}

		problem.textContent = '';

		check(form);

		if (fieldErrors.focusFirstInvalid(form)) {
			return;
		}

		button.classList.add('is-busy');
		button.setAttribute('aria-busy', 'true');

		try {

			const response = await server.request('reviews', 'storeReview', Object.fromEntries(new FormData(form)));

			if (response.ok) {
				showThanks(form);
				return;
			}

			response.validationIssues.forEach(function(issue) {
				const field = getField(form, issue.field);
				if (field) {
					fieldErrors.setMark(field, issue.message);
				}
			});

			if (!fieldErrors.focusFirstInvalid(form)) {
				problem.textContent = response.errors[0] ?? problem.dataset.messageOffline;
			}

		}
		catch (error) {
			problem.textContent = problem.dataset.messageOffline;
		}
		finally {
			button.classList.remove('is-busy');
			button.removeAttribute('aria-busy');
		}
	};

	/**
	 * @param {HTMLFormElement} form
	 */
	const showThanks = function(form) {

		const section = form.closest('.view-reviews');
		const region = section?.querySelector('.cb-review-sent');

		tell(form, 'cbReviewSent', { productId: parseInt(form.querySelector('[name="productId"]').value, 10) });

		form.reset();
		// reset() brings back what the server rendered, a refused review's text included
		form.querySelectorAll('[name="rating"]').forEach((input) => { input.checked = false; });
		form.querySelectorAll('textarea').forEach((textarea) => { textarea.value = ''; });

		if (!region) {
			return;
		}

		closeForm(section);
		region.querySelector('.cb-review-thanks').removeAttribute('hidden');
		region.focus({ preventScroll: true });
		scrollTo(region, 'nearest');
	};

	/**
	 * A template override with the form as it was before it became a <form>: fields by id, stars to click, a link to
	 * send, one line for the answer.
	 */
	const initFormerForm = function() {

		cbj(document).on('click', '.review-form .rating-star', function() {
			const stars = cbj(this).closest('.rating-stars');
			stars.find('.rating-star').removeClass('full-star');
			cbj(this).prevAll('.rating-star').addBack().addClass('full-star');
			stars.data('rating', cbj(this).index() + 1);
		});

		cbj(document).on('click', '.trigger-send-review', async function() {

			const button = cbj(this);
			const wrapper = button.closest('.view-reviewform');
			const feedback = wrapper.find('.feedback-message');

			if (button.hasClass('processing')) {
				return;
			}

			button.addClass('processing');
			feedback.text('');

			try {
				const response = await server.request('reviews', 'storeReview', {
					name: wrapper.find('#review-name').val(),
					comment: wrapper.find('#review-comment').val(),
					rating: wrapper.find('.rating-stars').data('rating'),
					productId: wrapper.find('#review-product-id').val()
				});
				const problems = response.validationIssues.map((issue) => issue.message);
				feedback.text((response.ok ? response.messages : (problems.length ? problems : response.errors)).join(' '));
				if (response.ok) {
					wrapper.find('.review-form').hide();
				}
			}
			catch (error) {
				feedback.text(error.message);
			}
			finally {
				button.removeClass('processing');
			}

		});

	};

	/**
	 * @exports configbox/reviews
	 */
	const module = {

		initReviewsPage: function() {

			// The line under the product's name: down to the section, where it is on this page
			cbj(document).on('click', '.cb-rating-link', function(event) {

				const section = document.querySelector('.view-reviews');

				if (!section || event.ctrlKey || event.metaKey || event.shiftKey || section.contains(this) || this.closest('.view-productlist')) {
					return;
				}

				event.preventDefault();

				if (this.classList.contains('trigger-show-review-form')) {
					openForm(section);
					return;
				}

				scrollTo(section.querySelector('.cb-reviews') ?? section, 'start');
				section.querySelector('.cb-reviews-title')?.focus({ preventScroll: true });
			});

			cbj(document).on('click', '.view-reviews .trigger-show-review-form', function(event) {
				event.preventDefault();
				openForm(this.closest('.view-reviews'));
			});

			cbj(document).on('click', '.view-reviews .trigger-cancel-review', function() {
				const section = this.closest('.view-reviews');
				closeForm(section);
				const button = section.querySelector('.trigger-show-review-form');
				button?.focus({ preventScroll: true });
				if (button) {
					scrollTo(button, 'nearest');
				}
			});

			cbj(document).on('click', '.trigger-toggle-all-reviews', function() {

				const button = cbj(this);
				const list = this.closest('.view-reviews').querySelector('.review-list');
				const topBefore = this.getBoundingClientRect().top;
				const showsAll = list.classList.toggle('show-all');

				if (button.data('text-more') === undefined) {
					button.data('text-more', button.text());
				}

				button.text(showsAll ? button.data('text-less') : button.data('text-more'));
				this.setAttribute('aria-expanded', showsAll ? 'true' : 'false');

				// Fewer again: the reviews go away above the button, so the page follows it
				if (!showsAll) {
					window.scrollBy({ top: this.getBoundingClientRect().top - topBefore, behavior: 'instant' });
				}
			});

			cbj(document).on('keydown', '.view-reviews a.trigger-show-review-form', function(event) {
				if (event.key === ' ') {
					event.preventDefault();
					this.click();
				}
			});

			// Came here by "Write the first review" on another page
			const section = document.querySelector('.view-reviews');
			if (section && window.location.hash === '#write-review') {
				openForm(section);
			}

		},

		/** For every reviews section that comes to the page, later ones too */
		initReviewsPageEach: function() {

			// Which button opens the form is said from here on: without this script they are links
			document.querySelectorAll('.view-reviews .trigger-show-review-form').forEach(function(button) {
				const isOpen = button.closest('.view-reviews').querySelector('.wrapper-review-form')?.classList.contains('is-open');
				button.setAttribute('role', 'button');
				button.setAttribute('aria-controls', 'write-review');
				button.setAttribute('aria-expanded', isOpen ? 'true' : 'false');
			});

		},

		/** A long list among a store's own fields can be searched */
		initReviewFormEach: function() {

			document.querySelectorAll('.cb-review-form select[data-searchable]').forEach((select) => tomselect.enhance(select));
		},

		initReviewForm: function() {

			cbj(document).on('submit', '.cb-review-form', function(event) {
				event.preventDefault();
				send(this);
			});

			// A field's message goes as soon as the field is touched
			cbj(document).on('input change', '.cb-review-form .cb-form-field [name]', function() {
				fieldErrors.clearMark(getField(this.form, this.name));
			});

			initFormerForm();

		}

	};

	return module;

});
