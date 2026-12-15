/**
 * @module configbox/productmedia
 *
 * The product media slideshow (views/productmedia). Markup and texts come from the server; this
 * module adds the behaviour:
 *
 *  - previous / next buttons, the row of small pictures, the keyboard (arrow keys, Home, End while
 *    the focus is inside the slideshow; Escape closes the large view)
 *  - swiping is the browser's own scroll-snap - this module follows where the row came to rest
 *  - the ARIA carousel pattern: only the current slide is exposed (the others are aria-hidden and
 *    inert), the small pictures say which one is current, the live region announces "2 of 5"
 *  - nothing plays by itself. A video file is paused, a YouTube video is told to pause and an
 *    embedded page is unloaded the moment its slide is left
 *  - YouTube and embeds are click-to-load: the other site is not contacted before the visitor
 *    presses play (the still is a copy on this site)
 *  - the large view: the same slideshow, fixed over the page, with the focus kept inside it
 *  - prefers-reduced-motion: no smooth scrolling
 *
 * One instance per [data-cb-gallery] element; initGalleries() is idempotent.
 */
define(['cbj'], function(cbj) {

	'use strict';

	const YOUTUBE_ORIGIN = 'https://www.youtube-nocookie.com';

	/** How long a programmatic move may take before scroll events count as the visitor's again. */
	const PROGRAMMATIC_SCROLL_TIMEOUT = 1200;

	const prefersReducedMotion = function() {
		return !!(window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches);
	};

	class Gallery {

		/**
		 * @param {HTMLElement} root The [data-cb-gallery] element
		 */
		constructor(root) {

			this.root = root;
			this.viewport = root.querySelector('.cb-gallery-viewport');
			this.slides = Array.from(root.querySelectorAll('.cb-gallery-slide'));
			this.thumbs = Array.from(root.querySelectorAll('.cb-gallery-thumb'));
			this.thumbRow = root.querySelector('.cb-gallery-thumbs');
			this.prevButton = root.querySelector('.cb-gallery-prev');
			this.nextButton = root.querySelector('.cb-gallery-next');
			this.expandButton = root.querySelector('.cb-gallery-expand');
			this.counter = root.querySelector('.cb-gallery-counter-current');

			this.index = 0;
			this.targetIndex = null;
			this.targetTimer = null;
			this.scrollFrame = null;
			this.expanded = false;
			this.focusBeforeExpand = null;

			this.bind();
			this.updateControls();
			this.warmNeighbours(0);

			root.setAttribute('data-cb-gallery-ready', '1');

		}

		bind() {

			if (this.prevButton) {
				this.prevButton.addEventListener('click', () => this.go(this.index - 1));
			}

			if (this.nextButton) {
				this.nextButton.addEventListener('click', () => this.go(this.index + 1));
			}

			this.thumbs.forEach((thumb) => {
				thumb.addEventListener('click', () => this.go(parseInt(thumb.getAttribute('data-index'), 10)));
			});

			if (this.expandButton) {
				this.expandButton.addEventListener('click', () => this.setExpanded(!this.expanded));
			}

			this.root.querySelectorAll('.cb-gallery-play').forEach((button) => {
				button.addEventListener('click', () => this.loadEmbed(button.closest('.cb-gallery-embed')));
			});

			// The visitor takes over: whatever the buttons started is no longer the target.
			['pointerdown', 'wheel', 'touchstart'].forEach((type) => {
				this.viewport.addEventListener(type, () => this.clearTarget(), { passive: true });
			});

			this.viewport.addEventListener('scroll', () => {
				if (this.scrollFrame === null) {
					this.scrollFrame = window.requestAnimationFrame(() => {
						this.scrollFrame = null;
						this.onScroll();
					});
				}
			}, { passive: true });

			this.root.addEventListener('keydown', (event) => this.onKeyDown(event));

			if (typeof window.ResizeObserver === 'function') {
				this.resizeObserver = new window.ResizeObserver(() => this.snapTo(this.index));
				this.resizeObserver.observe(this.viewport);
			}
			else {
				window.addEventListener('resize', () => this.snapTo(this.index));
			}

		}

		/** @returns {number} */
		get count() {
			return this.slides.length;
		}

		/**
		 * Moves to a slide - by scrolling the row, smoothly unless the visitor asked for less motion.
		 * @param {number} index
		 */
		go(index) {

			if (this.count < 2) {
				return;
			}

			index = Math.max(0, Math.min(this.count - 1, index));

			this.targetIndex = index;
			window.clearTimeout(this.targetTimer);
			this.targetTimer = window.setTimeout(() => this.clearTarget(), PROGRAMMATIC_SCROLL_TIMEOUT);

			this.viewport.scrollTo({
				left: index * this.viewport.clientWidth,
				behavior: prefersReducedMotion() ? 'auto' : 'smooth',
			});

			this.setCurrent(index);

		}

		/**
		 * Puts the row exactly on a slide without animation (after a resize or opening the large view).
		 * @param {number} index
		 */
		snapTo(index) {
			const left = index * this.viewport.clientWidth;
			if (Math.abs(this.viewport.scrollLeft - left) > 1) {
				this.targetIndex = index;
				this.viewport.scrollLeft = left;
				window.clearTimeout(this.targetTimer);
				this.targetTimer = window.setTimeout(() => this.clearTarget(), 100);
			}
		}

		clearTarget() {
			this.targetIndex = null;
			window.clearTimeout(this.targetTimer);
		}

		onScroll() {

			const width = this.viewport.clientWidth;

			if (!width) {
				return;
			}

			const index = Math.max(0, Math.min(this.count - 1, Math.round(Math.abs(this.viewport.scrollLeft) / width)));

			// A move started by a button passes the slides in between - they are not "current".
			if (this.targetIndex !== null) {
				if (index === this.targetIndex) {
					this.clearTarget();
				}
				return;
			}

			this.setCurrent(index);

		}

		/**
		 * Makes a slide the current one: the slide left behind stops playing, ARIA and controls follow.
		 * @param {number} index
		 */
		setCurrent(index) {

			if (index === this.index) {
				return;
			}

			const previous = this.slides[this.index];
			const current = this.slides[index];

			this.stopMedia(previous);

			previous.classList.remove('is-current');
			previous.setAttribute('aria-hidden', 'true');
			previous.setAttribute('inert', '');

			current.classList.add('is-current');
			current.removeAttribute('aria-hidden');
			current.removeAttribute('inert');

			this.index = index;

			this.updateControls();
			this.warmNeighbours(index);

			this.root.dispatchEvent(new CustomEvent('cbGallerySlideChange', { detail: { index: index }, bubbles: true }));

		}

		updateControls() {

			this.thumbs.forEach((thumb, i) => {
				if (i === this.index) {
					thumb.setAttribute('aria-current', 'true');
				}
				else {
					thumb.removeAttribute('aria-current');
				}
			});

			this.keepThumbInView(this.thumbs[this.index]);

			if (this.counter) {
				this.counter.textContent = String(this.index + 1);
			}

			// Not `disabled`: a focused button that becomes disabled drops the focus on the page.
			if (this.prevButton) {
				this.prevButton.setAttribute('aria-disabled', this.index === 0 ? 'true' : 'false');
			}

			if (this.nextButton) {
				this.nextButton.setAttribute('aria-disabled', this.index === this.count - 1 ? 'true' : 'false');
			}

		}

		/**
		 * Scrolls the row of small pictures so the current one is visible - the row only, never the page.
		 * @param {HTMLElement|undefined} thumb
		 */
		keepThumbInView(thumb) {

			if (!thumb || !this.thumbRow) {
				return;
			}

			const row = this.thumbRow;
			const left = thumb.offsetLeft - row.offsetLeft;
			const right = left + thumb.offsetWidth;

			if (left < row.scrollLeft) {
				row.scrollLeft = left - 8;
			}
			else if (right > row.scrollLeft + row.clientWidth) {
				row.scrollLeft = right - row.clientWidth + 8;
			}

		}

		/**
		 * The pictures next to the current slide start loading now, so a move does not show a blank.
		 * @param {number} index
		 */
		warmNeighbours(index) {
			[index - 1, index + 1].forEach((i) => {
				const slide = this.slides[i];
				if (slide) {
					slide.querySelectorAll('img[loading="lazy"]').forEach((img) => img.setAttribute('loading', 'eager'));
				}
			});
		}

		/**
		 * Stops whatever plays in a slide.
		 * @param {HTMLElement} slide
		 */
		stopMedia(slide) {

			if (!slide) {
				return;
			}

			slide.querySelectorAll('video').forEach((video) => {
				if (!video.paused) {
					video.pause();
				}
			});

			slide.querySelectorAll('.cb-gallery-embed').forEach((container) => {

				const iframe = container.querySelector('iframe');

				if (!iframe) {
					return;
				}

				if (container.getAttribute('data-embed-kind') === 'youtube') {
					// The IFrame Player API's command message - no script from YouTube needed for it.
					try {
						iframe.contentWindow.postMessage(JSON.stringify({ event: 'command', func: 'pauseVideo', args: '' }), YOUTUBE_ORIGIN);
					}
					catch (e) {
						this.unloadEmbed(container);
					}
					return;
				}

				// An embedded page has no common "pause" - unloading it is the one stop that always works.
				this.unloadEmbed(container);

			});

		}

		/**
		 * Replaces the play button with the player. Only ever on the visitor's click.
		 * @param {HTMLElement|null} container .cb-gallery-embed
		 */
		loadEmbed(container) {

			if (!container || container.querySelector('iframe')) {
				return;
			}

			const url = container.getAttribute('data-embed-url');

			if (!url || url.indexOf('https://') !== 0) {
				return;
			}

			const iframe = document.createElement('iframe');
			iframe.setAttribute('src', url);
			iframe.setAttribute('title', container.getAttribute('data-embed-title') || '');
			iframe.setAttribute('allow', 'autoplay; encrypted-media; picture-in-picture; fullscreen');
			iframe.setAttribute('allowfullscreen', '');
			iframe.setAttribute('referrerpolicy', 'strict-origin-when-cross-origin');

			const sandbox = container.getAttribute('data-embed-sandbox');
			if (sandbox) {
				iframe.setAttribute('sandbox', sandbox);
			}

			const button = container.querySelector('.cb-gallery-play');
			if (button) {
				button.hidden = true;
			}

			container.appendChild(iframe);
			iframe.focus();

		}

		/**
		 * Takes the player away again and puts the play button back.
		 * @param {HTMLElement} container .cb-gallery-embed
		 */
		unloadEmbed(container) {

			const iframe = container.querySelector('iframe');

			if (iframe) {
				iframe.setAttribute('src', 'about:blank');
				iframe.remove();
			}

			const button = container.querySelector('.cb-gallery-play');
			if (button) {
				button.hidden = false;
			}

		}

		/**
		 * @param {KeyboardEvent} event
		 */
		onKeyDown(event) {

			if (event.key === 'Escape' && this.expanded) {
				event.preventDefault();
				this.setExpanded(false);
				return;
			}

			if (event.key === 'Tab' && this.expanded) {
				this.trapFocus(event);
				return;
			}

			// A video's own controls use the arrow keys to seek, form fields to move the caret.
			const target = event.target;
			if (target && target.closest && target.closest('video, input, textarea, select, [contenteditable="true"]')) {
				return;
			}

			if (event.altKey || event.ctrlKey || event.metaKey) {
				return;
			}

			let index = null;

			switch (event.key) {
				case 'ArrowLeft':
					index = this.index - 1;
					break;
				case 'ArrowRight':
					index = this.index + 1;
					break;
				case 'Home':
					index = 0;
					break;
				case 'End':
					index = this.count - 1;
					break;
				default:
					return;
			}

			event.preventDefault();

			const fromThumb = target && target.classList && target.classList.contains('cb-gallery-thumb');

			this.go(index);

			// Moving through the small pictures moves the focus along with the selection.
			if (fromThumb && this.thumbs[this.index]) {
				this.thumbs[this.index].focus();
			}

		}

		/**
		 * Keeps Tab and Shift+Tab inside the large view.
		 * @param {KeyboardEvent} event
		 */
		trapFocus(event) {

			const focusable = Array.from(this.root.querySelectorAll('button, [href], iframe, video, [tabindex]:not([tabindex="-1"])'))
				.filter((el) => !el.hidden && !el.closest('[inert]') && el.offsetParent !== null);

			if (!focusable.length) {
				return;
			}

			const first = focusable[0];
			const last = focusable[focusable.length - 1];

			if (event.shiftKey && document.activeElement === first) {
				event.preventDefault();
				last.focus();
			}
			else if (!event.shiftKey && document.activeElement === last) {
				event.preventDefault();
				first.focus();
			}

		}

		/**
		 * Opens or closes the large view.
		 * @param {boolean} expanded
		 */
		setExpanded(expanded) {

			if (expanded === this.expanded) {
				return;
			}

			this.expanded = expanded;

			if (expanded) {
				this.focusBeforeExpand = document.activeElement;
				this.root.classList.add('is-expanded');
				this.root.setAttribute('role', 'dialog');
				this.root.setAttribute('aria-modal', 'true');
				document.documentElement.classList.add('cb-gallery-open');
			}
			else {
				this.root.classList.remove('is-expanded');
				this.root.removeAttribute('role');
				this.root.removeAttribute('aria-modal');
				document.documentElement.classList.remove('cb-gallery-open');
			}

			if (this.expandButton) {
				const label = this.expandButton.getAttribute(expanded ? 'data-label-close' : 'data-label-open');
				this.expandButton.setAttribute('aria-label', label);
				this.expandButton.setAttribute('aria-expanded', expanded ? 'true' : 'false');
			}

			// The row changed width: put it back on the current slide, without a visible slide-by.
			this.snapTo(this.index);
			window.requestAnimationFrame(() => {
				this.snapTo(this.index);
				this.keepThumbInView(this.thumbs[this.index]);
			});

			if (expanded) {
				if (this.expandButton) {
					this.expandButton.focus();
				}
			}
			else if (this.focusBeforeExpand && typeof this.focusBeforeExpand.focus === 'function') {
				this.focusBeforeExpand.focus();
			}

		}

	}

	/**
	 * @exports configbox/productmedia
	 */
	const module = {

		Gallery: Gallery,

		/**
		 * Sets up every slideshow on the page that is not set up yet.
		 */
		initGalleries: function() {
			document.querySelectorAll('[data-cb-gallery]:not([data-cb-gallery-ready])').forEach((root) => {
				root.cbGallery = new Gallery(root);
			});
		},

	};

	cbj(document).on('cbViewInjected', function() {
		module.initGalleries();
	});

	return module;

});
