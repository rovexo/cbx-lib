/**
 * @module configbox/productmedia
 *
 * The product media slideshow (views/productmedia). Markup and texts come from the server; this
 * module adds the behaviour:
 *
 *  - previous / next buttons, the row of small pictures, the keyboard (arrow keys, Home, End while
 *    the focus is inside the slideshow). The small pictures are one tab stop (roving tabindex: the
 *    current one); on one of them the arrow keys move on from THAT picture, the focus along.
 *  - swiping is the browser's own scroll-snap - this module follows where the row came to rest
 *  - the ARIA carousel pattern: only the current slide is exposed (the others are aria-hidden and
 *    inert), the small pictures say which one is current, the live region announces "2 of 5"
 *  - nothing plays by itself. A video file is paused, a YouTube video is told to pause and an
 *    embedded page is unloaded the moment its slide is left
 *  - YouTube and embeds are click-to-load: the other site is not contacted before the visitor
 *    presses play (the still is a copy on this site)
 *  - the large view of a picture: a Bootstrap dialog in the storefront's dialog skin, copied from the
 *    <template> the view renders (texts translated there). Its arrows and arrow keys move through the
 *    pictures - the slideshow behind follows, so closing it leaves the visitor on the picture they
 *    looked at last. The enlarge button only shows on a picture's slide. With several pictures it
 *    has a row of small ones too (buttons; the current one is aria-current and the row's tab stop,
 *    and the arrow keys move on from the focused one, the focus along). On opening, the focus goes
 *    to the close button - not to the dialog itself, which would ring the whole dialog.
 *  - prefers-reduced-motion: no smooth scrolling
 *
 * One instance per [data-cb-gallery] element; initGalleries() is idempotent.
 */
define(['cbj', 'bootstrap', 'configbox/dialogHost'], function(cbj, bootstrap, dialogHost) {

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
			this.dialog = null;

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
				this.expandButton.addEventListener('click', () => this.openDialog());
			}

			// A click on the picture itself enlarges it too (the button is the keyboard's way).
			this.slides.forEach((slide) => {
				const image = slide.querySelector('.cb-gallery-image');
				if (image && this.expandButton) {
					image.addEventListener('click', () => this.openDialog());
				}
			});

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
				thumb.tabIndex = (i === this.index) ? 0 : -1;
			});

			this.keepThumbInView(this.thumbs[this.index]);

			if (this.counter) {
				this.counter.textContent = String(this.index + 1);
			}

			if (this.expandButton) {
				this.expandButton.hidden = !this.isImage(this.index);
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
			const note = container.querySelector('.cb-gallery-play-note');
			if (note) {
				note.hidden = true;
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
			const note = container.querySelector('.cb-gallery-play-note');
			if (note) {
				note.hidden = false;
			}

		}

		/**
		 * @param {KeyboardEvent} event
		 */
		onKeyDown(event) {

			// The large view takes the arrow keys while it is open (openDialog()).
			if (this.dialog) {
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

			// On a small picture the keys move on from that one, not from the current slide.
			const fromThumb = !!target?.classList?.contains('cb-gallery-thumb');
			const from = fromThumb ? parseInt(target.getAttribute('data-index'), 10) : this.index;

			let index = null;

			switch (event.key) {
				case 'ArrowLeft':
					index = from - 1;
					break;
				case 'ArrowRight':
					index = from + 1;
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

			this.go(index);

			// Moving through the small pictures moves the focus along with the selection.
			if (fromThumb && this.thumbs[this.index]) {
				this.thumbs[this.index].focus();
			}

		}

		/**
		 * @param {number} index
		 * @returns {boolean} Whether that slide is a picture
		 */
		isImage(index) {
			return this.slides[index]?.getAttribute('data-type') === 'image';
		}

		/**
		 * Shows the current picture large, in a dialog.
		 */
		openDialog() {

			const template = document.getElementById(this.root.id + '-dialog');

			if (this.dialog || !template || !this.isImage(this.index)) {
				return;
			}

			const host = template.content.firstElementChild.cloneNode(true);
			const element = host.querySelector('.modal');
			const opener = document.activeElement;

			dialogHost.add(host);

			const modal = new bootstrap.Modal(element);
			this.dialog = { host: host, element: element };

			this.showInDialog(this.index);

			host.querySelector('.cb-gallery-prev')?.addEventListener('click', () => this.stepInDialog(-1));
			host.querySelector('.cb-gallery-next')?.addEventListener('click', () => this.stepInDialog(1));

			host.querySelectorAll('.cb-gallery-dialog-thumb').forEach((thumb) => {
				thumb.addEventListener('click', () => {
					const index = parseInt(thumb.getAttribute('data-index'), 10);
					this.go(index);
					this.showInDialog(index);
				});
			});

			// The keys on the document, not the dialog: until Bootstrap's fade-in has moved the focus into
			// the dialog, an arrow key would reach the slideshow behind it instead (onKeyDown steps aside
			// while the dialog is open), and Escape would get lost - Bootstrap only hears it in the dialog,
			// and not at all while the dialog is still fading in. Escape pressed then closes it once it is in.
			let isShown = false;
			let closeWhenShown = false;

			const onKey = (event) => {
				if (event.altKey || event.ctrlKey || event.metaKey) {
					return;
				}
				if (event.key === 'ArrowLeft' || event.key === 'ArrowRight') {
					event.preventDefault();
					// On a small picture the keys move on from that one, not from the picture shown.
					const thumb = document.activeElement?.closest('.cb-gallery-dialog-thumb');
					const onThumb = !!thumb && host.contains(thumb);
					const from = onThumb ? parseInt(thumb.getAttribute('data-index'), 10) : this.index;
					// At the end of the row the focused picture itself is shown (as the slideshow does).
					if (!this.stepInDialog(event.key === 'ArrowLeft' ? -1 : 1, from) && onThumb) {
						this.go(from);
						this.showInDialog(from);
					}
					// Moving through the small pictures moves the focus along with the selection.
					if (onThumb) {
						host.querySelector('.cb-gallery-dialog-thumb[aria-current="true"]')?.focus();
					}
				}
				else if (event.key === 'Escape' && !isShown) {
					closeWhenShown = true;
				}
				else if (event.key === 'Escape' && !element.contains(document.activeElement)) {
					modal.hide();
				}
			};

			document.addEventListener('keydown', onKey);

			// Bootstrap's events are native ones with dots in their names - not for jQuery.
			element.addEventListener('shown.bs.modal', () => {
				isShown = true;
				// Bootstrap has just focused the dialog element itself; the close button is where the
				// keyboard starts (the arrow keys work anywhere in the dialog).
				host.querySelector('[data-bs-dismiss="modal"]')?.focus();
				// Before the dialog was shown its row of small pictures had no size to scroll in.
				host.querySelector('.cb-gallery-dialog-thumb[aria-current="true"]')?.scrollIntoView({ block: 'nearest', inline: 'nearest' });
				if (closeWhenShown) {
					modal.hide();
				}
			});

			element.addEventListener('hidden.bs.modal', () => {
				document.removeEventListener('keydown', onKey);
				modal.dispose();
				host.remove();
				this.dialog = null;
				const back = (opener && document.contains(opener) && !opener.hidden) ? opener : this.expandButton;
				back?.focus();
			});

			modal.show();

		}

		/**
		 * Moves the dialog to the next picture in a direction; the slideshow behind follows.
		 * @param {number} direction -1 or 1
		 * @param {number} from The slide to move on from - the current one, or a focused small picture's
		 * @returns {boolean} Whether there was a picture in that direction
		 */
		stepInDialog(direction, from = this.index) {

			for (let i = from + direction; i >= 0 && i < this.count; i += direction) {
				if (this.isImage(i)) {
					this.go(i);
					this.showInDialog(i);
					return true;
				}
			}

			return false;

		}

		/**
		 * Puts a slide's picture, caption and place into the open dialog.
		 * @param {number} index
		 */
		showInDialog(index) {

			if (!this.dialog) {
				return;
			}

			const slide = this.slides[index];
			const source = slide.querySelector('.cb-gallery-image');
			const caption = slide.querySelector('.cb-gallery-caption');
			const host = this.dialog.host;
			const image = host.querySelector('.cb-gallery-dialog-image');
			const pictures = this.slides.filter((s, i) => this.isImage(i));
			const position = pictures.indexOf(slide);

			// The stage keeps its size; a picture that is still loading shows the spinner behind it. Once
			// it is in, its shape sizes its box (productmedia.css: as large as the stage allows).
			const loaded = () => {
				if (image.naturalWidth && image.naturalHeight) {
					image.style.setProperty('--cb-gallery-dialog-picture-ratio', String(image.naturalWidth / image.naturalHeight));
				}
				image.classList.remove('is-loading');
			};

			image.classList.add('is-loading');
			image.addEventListener('load', loaded, { once: true });
			image.setAttribute('alt', source.getAttribute('alt') || '');
			image.setAttribute('src', source.currentSrc || source.getAttribute('src'));

			if (image.complete) {
				loaded();
			}

			const captionText = caption ? caption.textContent.trim() : '';
			const dialogCaption = host.querySelector('.cb-gallery-dialog-caption');
			if (dialogCaption) {
				dialogCaption.textContent = captionText;
				dialogCaption.hidden = (captionText === '');
			}

			host.querySelectorAll('.cb-gallery-dialog-thumb').forEach((thumb) => {
				if (parseInt(thumb.getAttribute('data-index'), 10) === index) {
					thumb.setAttribute('aria-current', 'true');
					thumb.tabIndex = 0;
					thumb.scrollIntoView({ block: 'nearest', inline: 'nearest', behavior: prefersReducedMotion() ? 'auto' : 'smooth' });
				}
				else {
					thumb.removeAttribute('aria-current');
					thumb.tabIndex = -1;
				}
			});
			host.querySelector('.cb-gallery-dialog-counter').textContent = (pictures.length > 1) ? (position + 1) + ' / ' + pictures.length : '';

			// Not `disabled`: a focused button that becomes disabled drops the focus on the page.
			host.querySelector('.cb-gallery-prev')?.setAttribute('aria-disabled', position === 0 ? 'true' : 'false');
			host.querySelector('.cb-gallery-next')?.setAttribute('aria-disabled', position === pictures.length - 1 ? 'true' : 'false');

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
