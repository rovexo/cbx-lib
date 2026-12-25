/* global define, cbrequire: false */
/**
 * The chat advisor panel: a floating button in the corner the store chose, and the chat window it opens.
 *
 * On the product list, the product page, the configurator, the cart and - while a conversation is open - the
 * website's own pages (ConfigboxChatAdvisorHelper::getPageScript()), talking to ConfigboxControllerChatadvisor. The
 * assistant makes selections SERVER-SIDE in the visitor's own session (see
 * ConfigboxChatAdvisorHelper); whenever a reply reports stateChanged, this module re-renders the
 * page through the configurator's own switchPage() - the same full-refresh path a page switch
 * uses - so selections, prices and rule effects appear exactly as if the visitor had clicked
 * them. On addedToCart it follows the cart redirect.
 *
 * The conversation PERSISTS across page loads in sessionStorage, keyed to the cart position and
 * product - a page refresh (including the one switchPage performs) keeps the transcript, while a
 * new configuration or another product starts clean. A link to a page of this site in a reply opens a new
 * tab with the conversation in it (writeLinkRecord()); nothing about it goes into the address.
 *
 * The panel only exists when the server rendered it (the view checks
 * ConfigboxChatAdvisorHelper::isConfigured()), so this module can assume its markup.
 *
 * @module configbox/chatadvisor
 */
define(['cbj', 'configbox/server', 'configbox/configurator'], function(cbj, server, configurator) {

	'use strict';

	const chatadvisor = {};

	/** Conversation history as {role, content} pairs, newest last. Mirrored to sessionStorage. */
	chatadvisor.messages = [];

	/** The journal reference (CADV-…) the server handed out - echoed on every message. */
	chatadvisor.conversationRef = '';

	/** True while a request is running - the input is locked meanwhile. */
	chatadvisor.busy = false;

	/** True while a product the assistant was asked to buy is on its way to the cart (buyProduct()). */
	chatadvisor.buying = false;

	/** True once the handlers are bound: initPanel runs for every panel that comes onto the page. */
	chatadvisor.handlersBound = false;

	/**
	 * ONE conversation, whatever page the panel is on.
	 *
	 * The product finder, the configurator and the cart share this key, so a visitor who is advised
	 * towards a product, opens its configurator and puts the result in the cart has ONE transcript
	 * the whole way - the panel on each page shows what was said on the previous one, and the server
	 * sees the whole exchange (it re-grounds every turn in the page the message is sent from, so the
	 * earlier turns are context, never instructions).
	 *
	 * The finder used to keep its transcript under a key of its own (`cbChatAdvisorCatalog`), on the
	 * reasoning that its job ended at the handover. Watched with real visitors, that is where the
	 * experience broke: "I'll take you straight to the configurator" was followed by a product page
	 * with an empty advisor that knew nothing of the two metres and the shop window just discussed.
	 * What the separate key protected against - a configurator transcript being thrown away by the
	 * finder's stale check, or shown on the wrong configurator - is handled by the stale rules in
	 * restoreConversation() instead, which know which surface a stored transcript came from.
	 */
	const STORAGE_KEY = 'cbChatAdvisor';

	/** The finder's former key - read once more so a transcript started before this change is not lost. */
	const LEGACY_STORAGE_KEY_CATALOG = 'cbChatAdvisorCatalog';

	/** The storage key - the same on every surface. A function still, so every reader goes through one place. */
	const storageKey = function() {
		return STORAGE_KEY;
	};

	/**
	 * The DOM event announcing that a conversation handed over by the product finder has arrived on
	 * the configurator it was handed over TO. Dispatched on `document`, bubbling, once per handover,
	 * with `detail.productId` and `detail.cartPositionId`. A host page whose configurator sits behind
	 * something - a collapsed band, a tab, a "Configure" button - listens for it and opens that up,
	 * because the visitor just said "yes, open it" and the assistant answered "opening it for you":
	 * landing them on a page where it is still folded away is the promise broken by one click.
	 */
	const HANDOVER_EVENT = 'cbChatAdvisorHandover';

	/**
	 * The DOM event for a window that was opened or closed, by the visitor or the script, or that arrived open with
	 * the page. Dispatched on the panel, bubbling, with `detail.open` (boolean) and `detail.surface` ('configurator', 'cart',
	 * 'productlist', 'checkout' or 'quoterequest').
	 */
	const TOGGLE_EVENT = 'cbChatAdvisorToggle';

	/**
	 * The panel's GEOMETRY - expanded, and which edge - kept deliberately apart from the conversation
	 * above, on two counts.
	 *
	 * WHAT IT IS STORED IN. The conversation is about one configuration and belongs to the tab that is
	 * having it, so sessionStorage is right for it. A visitor who moved the panel out of the way of
	 * the questions did not mean "for this tab" - they meant "this is where I want it", and it should
	 * still be there tomorrow. Hence localStorage.
	 *
	 * WHY NOT A FIELD IN THE CONVERSATION BLOB. restoreConversation() removes the whole record when a
	 * transcript turns out to be about another product, and setOpen() only mirrors it once there are
	 * messages - so a layout kept in there would be thrown away by switching products, and would never
	 * be written at all by a visitor who expanded the panel before typing. Neither is a bug in those
	 * rules; they are just the wrong rules for a preference.
	 */
	const LAYOUT_KEY = 'cbChatAdvisorLayout';

	/**
	 * Links to this site the visitor has just opened from a reply (writeLinkRecord), with the conversation
	 * for the new tab. In localStorage, because a new tab starts without this tab's sessionStorage. The key,
	 * the lifetime and the matching rule are also in ConfigboxChatAdvisorHelper::getPageScript().
	 */
	const LINKS_KEY = 'cbChatAdvisorLinks';

	/**
	 * localStorage key: '1' once the visitor clicked "I agree" in the notice (the store's setting "Ask visitors to
	 * agree before the first message", panel attribute data-chatadvisor-ask-consent). Per browser, for this site;
	 * removing it asks again. Every message carries consent=1 while it is set - the endpoint refuses one without.
	 */
	const CONSENT_KEY = 'cbChatAdvisorConsent';

	/** How long a new tab may take to arrive, in milliseconds. The record is removed after that. */
	const LINK_LIFETIME = 60000;

	/** Narrowest useful panel. Below this the bubbles stop being lines and start being columns. */
	const MIN_WIDTH = 300;

	/** The panel's shipped width, and what a double-click on the handle goes back to. */
	const DEFAULT_WIDTH = 360;

	/** How far one arrow-key press moves the edge. Big enough to get somewhere, small enough to aim. */
	const WIDTH_STEP = 20;

	/**
	 * The narrowest page the open panel may leave beside itself (see updatePageRoom). Below this the
	 * page would stop being a page - the configurator's two columns fold into one at about this width.
	 */
	const MIN_PAGE_WIDTH = 720;

	/** Between the page's content and the panel's inner edge. */
	const PAGE_ROOM_GAP = 16;

	/**
	 * Between the floating button and what it keeps clear of: a button of the page, the page's last line.
	 * The token --cbadv-clearance on the panel, measured (it may be a calc() of other tokens); 8px without it.
	 *
	 * @param {HTMLElement} panel
	 * @returns {number} in pixels
	 */
	const getClearance = (panel) => {
		if (!window.getComputedStyle(panel).getPropertyValue('--cbadv-clearance').trim()) {
			return 8;
		}
		const ruler = document.createElement('div');
		ruler.className = 'chatadvisor-clearance-ruler';
		panel.appendChild(ruler);
		const value = ruler.offsetWidth;
		ruler.remove();
		return value;
	};

	/**
	 * What belongs to the site's header for a button in a top corner, besides <header>: the breadcrumbs, and what a
	 * template marks with data-chatadvisor-header.
	 */
	const HEADER_PARTS = '[data-chatadvisor-header], nav[aria-label*="breadcrumb" i], .breadcrumb, .breadcrumbs';

	/**
	 * Where the panel stops being a window and becomes a bottom sheet. The same edge the stylesheet
	 * uses - the two must agree, because the behaviour below is decided here and the shape is decided
	 * there, and a panel that autofocuses like a window while looking like a sheet is the bug this
	 * constant exists to prevent.
	 */
	const SHEET_QUERY = '(max-width: 575.98px)';

	chatadvisor.initPanel = function() {

		const panel = cbj('.chatadvisor-panel');

		if (panel.length === 0) {
			return;
		}

		chatadvisor.takeLinkRecord();
		chatadvisor.restoreConversation();

		// Before the open/closed decision below, so a panel that comes back open comes back in the
		// shape it was left in rather than snapping into it a frame later.
		chatadvisor.applyLayout(chatadvisor.readLayout());

		// A panel the visitor left OPEN comes back open, whatever moved the page - the advisor putting
		// the configuration in the cart, reopening a line, a copy, or the visitor's own click through
		// to the next page. The last thing the advisor said is usually the REASON the page changed,
		// and it belongs on screen rather than behind a toggle.
		//
		// This used to be spelled out per arrival, and the arrivals that were not spelled out stayed
		// shut: copy_cart_line and an edit_configuration that named no question both land in the
		// configurator with nothing stashed, so the visitor got a new page, no explanation, and a
		// conversation they had to go looking for. The rule does not actually vary by surface - it is
		// "come back as you left it" - so it is stated once.
		//
		// `wasOpen` is honest about a CLOSED panel too, because setOpen mirrors it: without that, a
		// visitor who closed the panel and then clicked on would have it forced open again, over an
		// explicit dismissal.
		const stored = chatadvisor.readStored();

		if (stored && stored.wasOpen && chatadvisor.messages.length !== 0) {
			panel.addClass('chatadvisor-open');
			chatadvisor.scrollToBottom(false);
		}

		chatadvisor.bindHandlers();
		chatadvisor.applyConsentState();
		chatadvisor.syncToggles();
		chatadvisor.trackViewport();

		// The panel may have come back open (here, or in restoreConversation): the page makes room. The
		// button appears with this - placed, and with its handlers bound.
		chatadvisor.fitButton();
		chatadvisor.updatePageRoom();
		panel.addClass('chatadvisor-ready');

		if (panel.hasClass('chatadvisor-open')) {
			chatadvisor.announceToggle(true);
		}

		// A page that arrives in the middle of a conversation: the visitor goes on typing
		chatadvisor.focusInput();

		// Arriving FROM the cart because the advisor reopened the line item: point at the question
		// the visitor wanted changed (edit_configuration stashed it before navigating). Consumed
		// once - a later reload of the page must not scroll again.
		if (chatadvisor.getSurface() === 'configurator' && stored && stored.pendingScrollQuestionId) {
			const pendingQuestionId = stored.pendingScrollQuestionId;
			chatadvisor.stashPendingScroll(0);
			chatadvisor.scrollToQuestion(pendingQuestionId);
		}

	};

	/**
	 * The handlers, delegated and bound once: they look the panel up when they run, so they serve a panel
	 * the host renders anew as well.
	 */
	chatadvisor.bindHandlers = function() {

		if (chatadvisor.handlersBound) {
			return;
		}

		chatadvisor.handlersBound = true;

		cbj(document).on('click', '.chatadvisor-toggle', function() {
			chatadvisor.setOpen(!cbj('.chatadvisor-panel').hasClass('chatadvisor-open'));
		});

		cbj(document).on('click', '.chatadvisor-close', function() {
			chatadvisor.setOpen(false);
		});

		cbj(document).on('click', '.chatadvisor-expand', function() {
			const layout = chatadvisor.readLayout();
			layout.tall = !layout.tall;
			chatadvisor.storeLayout(layout);
			chatadvisor.applyLayout(layout);
		});

		cbj(document).on('click', '.chatadvisor-side', function() {
			const layout = chatadvisor.readLayout();
			layout.side = cbj('.chatadvisor-panel').hasClass('chatadvisor-side-left') ? 'right' : 'left';
			chatadvisor.storeLayout(layout);
			chatadvisor.applyLayout(layout);
		});

		// THE WIDTH DRAG. Pointer events rather than mouse events, so one code path serves a mouse,
		// a trackpad, a pen and a touch screen.
		//
		// `setPointerCapture` is what makes the drag survive leaving the 10px strip - which it does
		// on the first pixel of movement. Without it the handle would drop the drag the moment the
		// cursor crossed onto the page, or onto an iframe, and the panel would stick at whatever
		// width it happened to have reached.
		cbj(document).on('pointerdown', '.chatadvisor-resize', function(event) {

			const handle = this;
			const panel = cbj('.chatadvisor-panel');
			const startX = event.clientX;
			const startWidth = Math.round(panel.find('.chatadvisor-window').outerWidth() || DEFAULT_WIDTH);
			const isLeft = panel.hasClass('chatadvisor-side-left');

			// Otherwise the browser starts a text selection or an image drag under the pointer, and
			// the first thing the visitor sees when they try to resize is the page highlighting.
			event.preventDefault();

			handle.setPointerCapture(event.pointerId);
			panel.addClass('chatadvisor-resizing');
			cbj(document.body).addClass('chatadvisor-resizing');

			// The INNER edge is the one being pulled, so which direction widens the panel depends on
			// which side it is docked to: pull left to widen a right-hand panel, right to widen a
			// left-hand one.
			const widthAt = function(clientX) {
				const delta = isLeft ? (clientX - startX) : (startX - clientX);
				return chatadvisor.clampWidth(startWidth + delta);
			};

			cbj(handle).on('pointermove.cbChatAdvisorDrag', function(moveEvent) {
				// Applied live, stored only on release - a drag across the screen would otherwise be
				// a few hundred localStorage writes for one decision.
				chatadvisor.applyLayout({tall: panel.hasClass('chatadvisor-tall'), side: isLeft ? 'left' : 'right', width: widthAt(moveEvent.clientX)});
			});

			cbj(handle).on('pointerup.cbChatAdvisorDrag pointercancel.cbChatAdvisorDrag', function(endEvent) {

				cbj(handle).off('.cbChatAdvisorDrag');
				panel.removeClass('chatadvisor-resizing');
				cbj(document.body).removeClass('chatadvisor-resizing');

				// pointercancel carries no useful position - the gesture was taken away rather than
				// finished - so keep what is on screen instead of jumping to a coordinate.
				const layout = chatadvisor.readLayout();
				layout.width = (endEvent.type === 'pointercancel')
					? Math.round(panel.find('.chatadvisor-window').outerWidth())
					: widthAt(endEvent.clientX);

				chatadvisor.storeLayout(layout);
				chatadvisor.applyLayout(layout);

			});

		});

		// Arrow keys, because a drag-only control does not exist for anyone working by keyboard.
		cbj(document).on('keydown', '.chatadvisor-resize', function(event) {

			if (event.key !== 'ArrowLeft' && event.key !== 'ArrowRight') {
				return;
			}

			const panel = cbj('.chatadvisor-panel');
			const isLeft = panel.hasClass('chatadvisor-side-left');
			const towardsWider = isLeft ? (event.key === 'ArrowRight') : (event.key === 'ArrowLeft');
			const current = Math.round(panel.find('.chatadvisor-window').outerWidth() || DEFAULT_WIDTH);

			// The arrow keys would otherwise scroll the page out from under the panel being resized.
			event.preventDefault();

			const layout = chatadvisor.readLayout();
			layout.width = chatadvisor.clampWidth(current + (towardsWider ? WIDTH_STEP : -WIDTH_STEP));
			chatadvisor.storeLayout(layout);
			chatadvisor.applyLayout(layout);

		});

		// Double-click the handle to go back to the shipped width - the usual way out of a resize
		// nobody meant to keep, and cheaper than dragging back to a number you cannot see.
		cbj(document).on('dblclick', '.chatadvisor-resize', function() {
			const layout = chatadvisor.readLayout();
			layout.width = 0;
			chatadvisor.storeLayout(layout);
			chatadvisor.applyLayout(layout);
		});

		// A window that got narrower changes what the handle may report and what the button fits beside.
		// Re-applied, never re-stored: see the note in applyLayout.
		cbj(window).on('resize', function() {
			chatadvisor.applyLayout(chatadvisor.readLayout());
			chatadvisor.trackViewport();
			chatadvisor.fitButton();
		});

		// THE VISUAL VIEWPORT - the keyboard, in other words. See chatadvisor.trackViewport.
		//
		// Bound with raw listeners rather than through cbj: `window.visualViewport` is its own event
		// target and jQuery has no business wrapping it.
		//
		// BOTH events, and they do different jobs. `resize` is the keyboard opening or closing;
		// `scroll` is Safari panning the visual viewport to reveal the focused input, which it does
		// WITHOUT a resize, and which is the half that actually pushes the sheet's header off screen.
		if (window.visualViewport) {

			// The keyboard changed the room the sheet has, so the newest message has to be put
			// back in view - it is the one the visitor is answering.
			window.visualViewport.addEventListener('resize', function() {
				chatadvisor.trackViewport();
				chatadvisor.scrollToBottom(false);
			});

			// Deliberately NO scrollToBottom here: a pan is not a resize, and yanking the log to
			// the bottom every time the page moves would fight a visitor reading back through it.
			window.visualViewport.addEventListener('scroll', chatadvisor.trackViewport);

		}

		chatadvisor.watchPage();

		// A link to this site in a reply: the tab it opens gets the conversation. `auxclick` is the middle
		// button; `contextmenu` is the only sign of "open in a new tab" from the browser's menu.
		cbj(document).on('click auxclick contextmenu', '.chatadvisor-message-assistant .chatadvisor-link', function() {
			if (isOwnSiteUrl(this.href)) {
				chatadvisor.writeLinkRecord(this.href);
			}
		});

		// Escape closes, but only from inside the panel: the configurator has its own dismissible
		// things (the dropdowns, the colour picker), and a document-wide Escape handler would close
		// the advisor from underneath someone who meant to dismiss one of those.
		cbj(document).on('keydown', '.chatadvisor-panel', function(event) {
			if (event.key === 'Escape' && cbj('.chatadvisor-panel').hasClass('chatadvisor-open')) {
				event.stopPropagation();
				chatadvisor.setOpen(false);
			}
		});

		cbj(document).on('submit', '.chatadvisor-form', function(event) {
			event.preventDefault();
			chatadvisor.send();
		});

		// The submit delegation above never fires on Magento: the panel is injected INSIDE the
		// product add-to-cart form, and the HTML parser DROPS a nested <form> - the input and
		// button end up as loose children of the outer form and no submit event ever reaches
		// .chatadvisor-form. Send on the button click and on Enter in the input instead (the
		// send button ships as type="button" for the same reason - a submit button inside the
		// outer Magento form would submit THAT form). preventDefault in the keydown keeps
		// platforms with an intact form from firing send() twice via their native submit.
		cbj(document).on('click', '.chatadvisor-send', function(event) {
			event.preventDefault();
			chatadvisor.send();
		});

		// "I agree" in the notice (tmpl/notice.php): remembered, the input comes on, and the page hears it -
		// `cbChatAdvisorConsentGiven` bubbles from the panel.
		cbj(document).on('click', '.chatadvisor-notice-agree', function(event) {
			event.preventDefault();
			chatadvisor.giveConsent();
		});

		cbj(document).on('keydown', '.chatadvisor-input', function(event) {
			if (event.key === 'Enter') {
				event.preventDefault();
				chatadvisor.send();
			}
		});

		// The configurator brought another page in: it may carry a button of its own for the panel, and it
		// puts the focus on its heading - the conversation goes on in the input.
		cbj(document).on('cbPageSwitchEnd', chatadvisor.syncToggles);
		cbj(document).on('cbPageShown', chatadvisor.focusInput);

	};

	/**
	 * Opens or closes the panel, and puts focus where the visitor would expect to find it.
	 *
	 * OPENING moves focus to the input: opening is a deliberate act, the visitor's next intention is
	 * to type, and the input is the reason the panel exists. (On page LOAD only a panel that comes back
	 * open in the middle of a conversation takes it: see initPanel.)
	 *
	 * CLOSING returns focus to the toggle that owns the panel. Without that, dismissing it drops
	 * focus onto <body> and the next Tab starts again from the top of the document, which for anyone
	 * navigating by keyboard means losing their place on a long configurator page.
	 *
	 * @param {boolean} open
	 */
	chatadvisor.setOpen = function(open) {

		const panel = cbj('.chatadvisor-panel');

		if (panel.length === 0) {
			return;
		}

		const wasOpen = panel.hasClass('chatadvisor-open');

		panel.toggleClass('chatadvisor-open', open);

		chatadvisor.updatePageRoom();

		chatadvisor.syncToggles();

		if (wasOpen !== open) {
			chatadvisor.announceToggle(open);
		}

		// Opening and closing is state the next page has to know about, and storeConversation was the
		// only writer of it - which runs on send and on reply, never here. So a panel closed after the
		// last message still travelled as `wasOpen: true`, and the arrival would reopen it against the
		// visitor's own dismissal. Mirror it now, while there is a conversation for it to describe.
		if (chatadvisor.messages.length !== 0) {
			chatadvisor.storeConversation();
		}

		if (open) {

			chatadvisor.scrollToBottom(false);

			chatadvisor.focusInput();

			return;
		}

		const toggle = cbj('.chatadvisor-toggle:visible').get(0);

		if (toggle) {
			toggle.focus({preventScroll: true});
		}

	};

	/** @param {boolean} open Whether the window is open now (TOGGLE_EVENT) */
	chatadvisor.announceToggle = function(open) {
		document.querySelector('.chatadvisor-panel').dispatchEvent(new CustomEvent(TOGGLE_EVENT, {
			bubbles: true,
			detail: {open, surface: chatadvisor.getSurface()},
		}));
	};

	/**
	 * Puts the cursor into the input, so the visitor can go on typing: after a reply, after the page under the
	 * conversation changed, and when the panel opens. Not when the panel is closed, not while a dialog is
	 * open, and not while the visitor is typing in a field of the page.
	 *
	 * NOT ON A PHONE either. Focusing the input summons the on-screen keyboard, and on iOS Safari that
	 * immediately pans the visual viewport to put the input above the address bar - so the sheet's own header
	 * and first message are scrolled off the top before the visitor has read a word. On a phone the tap that
	 * opens the panel means "let me see this"; the visitor taps the input when they want it, as in every other
	 * chat on a phone.
	 */
	chatadvisor.focusInput = function() {

		const panel = document.querySelector('.chatadvisor-panel');
		const input = panel?.querySelector('.chatadvisor-input');

		if (!input || !panel.classList.contains('chatadvisor-open') || chatadvisor.isSheet()) {
			return;
		}

		const dialogs = document.querySelectorAll('.modal.show, dialog[open], [aria-modal="true"]');

		if (Array.from(dialogs).some((dialog) => dialog.getClientRects().length !== 0)) {
			return;
		}

		const active = document.activeElement;
		const notTyped = ['button', 'checkbox', 'color', 'file', 'image', 'radio', 'range', 'reset', 'submit'];
		const isTyping = active && !panel.contains(active)
			&& (active.matches('textarea, select') || active.isContentEditable || (active.matches('input') && !notTyped.includes(active.type)));

		if (!isTyping) {
			input.focus({preventScroll: true});
		}

	};

	/**
	 * Enables the buttons that open the panel and gives them its state. They ship disabled, so a click cannot
	 * land before its handler exists. The toggle is the control that owns the disclosure, so it carries the
	 * state for assistive technology, not the window it reveals.
	 *
	 * A page with a button of its own (a template that places one, class chatadvisor-toggle) has no use for the
	 * floating one, which then stands down.
	 */
	chatadvisor.syncToggles = function() {

		const panel = cbj('.chatadvisor-panel');
		const toggles = cbj('.chatadvisor-toggle');
		const ownOfPage = toggles.filter(':visible').not(panel.find('.chatadvisor-toggle'));

		toggles.prop('disabled', false).attr('aria-expanded', String(panel.hasClass('chatadvisor-open')));
		panel.toggleClass('chatadvisor-page-has-button', ownOfPage.length !== 0);

	};

	/**
	 * The corner the store chose (setting "Corner of the product advisor").
	 *
	 * @returns {{atTop: boolean, side: string}} `side` is 'left' or 'right'
	 */
	chatadvisor.getCorner = function() {
		const corner = cbj('.chatadvisor-panel').closest('[data-chatadvisor-corner]').attr('data-chatadvisor-corner') || '';
		return {atTop: corner.startsWith('top'), side: corner.endsWith('left') ? 'left' : 'right'};
	};

	/** Keeps the button in place while the page scrolls, grows and changes its bars. */
	chatadvisor.watchPage = function() {

		let frame = 0;

		const placeSoon = function() {
			if (frame === 0) {
				frame = window.requestAnimationFrame(function() {
					frame = 0;
					chatadvisor.placePanel();
				});
			}
		};

		window.addEventListener('scroll', placeSoon, {passive: true});

		// A bar that slides in (the cart's on a phone), once it has arrived: the room at the page's end grows
		// with it (fitButton), and the button moves above it
		document.addEventListener('transitionend', function(event) {
			if (event.target instanceof Element && event.target.closest('[data-cb-obstruction]')) {
				chatadvisor.fitButton();
			}
			else {
				placeSoon();
			}
		});

		// The height of the price bar and of the cart's bar is published on the root element
		new MutationObserver(chatadvisor.fitButton).observe(document.documentElement, {attributes: true, attributeFilter: ['style']});

		new ResizeObserver(function() {
			chatadvisor.fitButton();
		}).observe(document.body);

		document.fonts.ready.then(chatadvisor.fitButton);

	};

	/**
	 * Fits the button to the page: its label is shown where it has room beside the content, otherwise it is
	 * round. Where the round button still reaches over the content, "Configure" and "Buy" keep clear of it
	 * and the page gets as much room at its end as the button takes, so its last line scrolls free.
	 *
	 * Not while the page makes room for the open window: the button keeps its shape then.
	 */
	chatadvisor.fitButton = function() {

		const root = document.documentElement;
		const panel = document.querySelector('.chatadvisor-panel');

		if (!panel || root.classList.contains('chatadvisor-makes-room')) {
			chatadvisor.placePanel();
			return;
		}

		const toggle = panel.querySelector('.chatadvisor-toggle');
		const content = document.querySelector('.kenedo-view:is(.view-productlist, .view-product, .view-configuratorpage, .view-cart, .view-commerce2checkout, .view-commerce2exit)') || document.querySelector('main');

		if (toggle && content) {

			const clearance = getClearance(panel);
			const isLeft = panel.classList.contains('chatadvisor-side-left');
			const rect = content.getBoundingClientRect();
			const margin = isLeft ? rect.left : root.clientWidth - rect.right;
			// From the button's inner edge to the edge of the window
			const getReach = () => {
				const button = toggle.getBoundingClientRect();
				return isLeft ? button.right : root.clientWidth - button.left;
			};

			panel.classList.add('chatadvisor-labelled');
			panel.classList.toggle('chatadvisor-labelled', !chatadvisor.isSheet() && margin >= getReach() + clearance);

			const reach = getReach();
			const isOverContent = toggle.offsetWidth !== 0 && margin < reach;

			// "Configure" and "Buy" end the product cards' rows and the product page's column on the right. They keep
			// clear of the corner's column - also on a phone, where they are as wide as the screen - and of the host's
			// "back to top", which stands in the same corner above ours.
			const actionsEnd = Math.max(0, ...Array.from(content.querySelectorAll('.cb-product-card-actions, .cb-product-actions'), (actions) => actions.getBoundingClientRect().right));
			const hostTopLink = isLeft ? null : document.querySelector('.back-to-top-link');
			const cornerReach = (hostTopLink && hostTopLink.offsetHeight) ? Math.max(reach, root.clientWidth - hostTopLink.getBoundingClientRect().left) : reach;
			const overActions = actionsEnd - (root.clientWidth - cornerReach) + clearance;

			setRootProperty('--cbadv-actions-room', (isOverContent && !isLeft && actionsEnd && overActions > 0) ? `${Math.ceil(overActions)}px` : '');

			// Up to the button's top edge where it stands at the end of the page: over the bars that are still
			// there (a fixed one; the price bar stays behind with the configurator)
			const gap = parseFloat(window.getComputedStyle(panel)[isLeft ? 'left' : 'right']);
			const barsAtEnd = chatadvisor.getBottomBarHeight(panel, 'fixed');

			const {atTop} = chatadvisor.getCorner();

			// The host's "back to top" button stands above ours in the bottom right corner (chatadvisor.css): the
			// last line scrolls free of it too
			const backToTop = document.querySelector('.back-to-top-link');
			const above = (!isLeft && backToTop && backToTop.offsetHeight) ? backToTop.offsetHeight + parseFloat(window.getComputedStyle(root).fontSize) : 0;

			chatadvisor.setEndRoom(isOverContent && !atTop ? barsAtEnd + gap + toggle.offsetHeight + above + clearance : 0);

			// In a top corner the button stands under the breadcrumbs, in room they make below themselves
			chatadvisor.setStartRoom(isOverContent && atTop ? gap + toggle.offsetHeight + clearance : 0);

		}

		chatadvisor.placePanel();

	};

	/**
	 * Room under the page's last line, in the element that ends the page - normally the website's footer, so
	 * the room has the footer's colour.
	 *
	 * @param {number} height in pixels, the element's own padding included; 0 for none
	 */
	chatadvisor.setEndRoom = function(height) {

		const marked = document.querySelector('.chatadvisor-page-end');
		const inFlow = (element) => element.offsetHeight !== 0 && !['fixed', 'absolute'].includes(window.getComputedStyle(element).position);
		const footers = Array.from(document.querySelectorAll('footer')).filter((footer) => !footer.closest('main, article, .cb-content') && inFlow(footer));
		const end = footers.pop() || Array.from(document.body.children).filter(inFlow).pop();

		if (marked && marked !== end) {
			marked.classList.remove('chatadvisor-page-end');
		}

		if (!end) {
			return;
		}

		if (height === 0) {
			end.classList.remove('chatadvisor-page-end');
			return;
		}

		if (!end.classList.contains('chatadvisor-page-end')) {
			end.dataset.chatadvisorPadding = window.getComputedStyle(end).paddingBottom;
			end.classList.add('chatadvisor-page-end');
		}

		setRootProperty('--cbadv-end-room', `${Math.max(Math.ceil(height), parseFloat(end.dataset.chatadvisorPadding))}px`);

	};

	/**
	 * For a button in a top corner: the part under the site's header that ends the top of the page (the
	 * breadcrumbs, or what a template marks with data-chatadvisor-header, HEADER_PARTS), in the page's flow.
	 *
	 * @returns {HTMLElement|null}
	 */
	chatadvisor.getPageStart = function() {
		return Array.from(document.querySelectorAll(HEADER_PARTS)).find((part) => {
			return part.offsetHeight !== 0 && !part.closest('.chatadvisor-panel, .cb-content') && !['fixed', 'sticky', 'absolute'].includes(window.getComputedStyle(part).position);
		}) || null;
	};

	/**
	 * Room under the top of the page (chatadvisor.getPageStart), where a button in a top corner stands so it
	 * covers neither the breadcrumbs nor the page's first line. The counterpart of setEndRoom.
	 *
	 * @param {number} height in pixels; 0 for none
	 */
	chatadvisor.setStartRoom = function(height) {

		const marked = document.querySelector('.chatadvisor-page-start');
		const start = height === 0 ? null : chatadvisor.getPageStart();

		if (marked && marked !== start) {
			marked.classList.remove('chatadvisor-page-start');
		}

		if (!start) {
			return;
		}

		if (!start.classList.contains('chatadvisor-page-start')) {
			start.dataset.chatadvisorPadding = window.getComputedStyle(start).paddingBottom;
			start.classList.add('chatadvisor-page-start');
		}

		setRootProperty('--cbadv-start-room', `${Math.max(Math.ceil(height), parseFloat(start.dataset.chatadvisorPadding))}px`);

	};

	/**
	 * Keeps the button and its window clear of what the page pins to the same edge of the window: above the
	 * price bar, the bars of a phone and a host's own; under the site's header, pinned or not yet scrolled
	 * away. Runs while the page scrolls, so it measures and writes as little as it can.
	 */
	chatadvisor.placePanel = function() {

		const panel = document.querySelector('.chatadvisor-panel');

		if (!panel) {
			return;
		}

		const {atTop} = chatadvisor.getCorner();
		const bars = chatadvisor.getBottomBarHeight(panel);
		const edge = atTop ? chatadvisor.getHeaderBottom() : bars;

		setProperty(panel, '--cbadv-edge', edge ? `${edge}px` : '');
		setProperty(panel, '--cbadv-far-edge', atTop && bars ? `${bars}px` : '');

		// A bar that keeps room for the button at its end (on a phone the configurator's price bar, chatadvisor.css):
		// the button stands in it, at the height of its middle, instead of above it over the page
		const dock = (!atTop && bars) ? chatadvisor.getDockingBar(panel) : null;
		setProperty(panel, '--cbadv-dock', dock ? `${Math.round(window.innerHeight - (dock.top + dock.bottom) / 2)}px` : '');

		// The host's "back to top" button stands above ours (chatadvisor.css)
		const toggle = panel.querySelector('.chatadvisor-toggle');
		const sharesCorner = toggle && toggle.offsetHeight !== 0 && !atTop && !panel.classList.contains('chatadvisor-side-left');

		setRootProperty('--cbadv-button-top', sharesCorner ? `${Math.round(window.innerHeight - toggle.getBoundingClientRect().top)}px` : '');

	};

	/**
	 * The bar at the window's bottom that keeps room for the button at its end: one whose row (.cb-pricebar-inner)
	 * has at least the button's width as padding on the button's side, which the stylesheet gives it where the
	 * button is to stand in it. A store's own bar takes part by the same padding.
	 *
	 * @param {HTMLElement} panel
	 * @returns {DOMRect|null} the bar's box in the window, or null where there is none
	 */
	chatadvisor.getDockingBar = function(panel) {

		const toggle = panel.querySelector('.chatadvisor-toggle');

		if (!toggle || toggle.offsetWidth === 0) {
			return null;
		}

		const side = panel.classList.contains('chatadvisor-side-left') ? 'paddingLeft' : 'paddingRight';

		for (const row of document.querySelectorAll('[data-cb-obstruction="bottom"] .cb-pricebar-inner')) {
			const rect = row.getBoundingClientRect();
			if (rect.height !== 0 && rect.top < window.innerHeight && rect.bottom > 0 && parseFloat(window.getComputedStyle(row)[side]) >= toggle.offsetWidth) {
				return row.closest('[data-cb-obstruction]').getBoundingClientRect();
			}
		}

		return null;

	};

	/**
	 * How much of the window's bottom the bars in the button's way take. A bar that has scrolled up so far
	 * that the button fits under it is no longer in its way.
	 *
	 * @param {HTMLElement} panel
	 * @param {string=} position 'fixed' for the fixed bars only
	 * @returns {number} in pixels
	 */
	chatadvisor.getBottomBarHeight = function(panel, position) {

		const button = panel.getBoundingClientRect();
		const isLeft = panel.classList.contains('chatadvisor-side-left');
		const gap = isLeft ? button.left : document.documentElement.clientWidth - button.right;
		const buttonTop = window.innerHeight - button.height - 2 * gap;
		// The page beside the open window is narrower, its bars too: measured as without it, so the button
		// and the window stay where they are when the window opens.
		const room = parseFloat(document.documentElement.style.getPropertyValue('--cbadv-page-room')) || 0;

		const inTheWay = configurator.getPinnedBars().filter(function(bar) {
			const isAtBottom = bar.declared ? bar.edge === 'bottom' : (bar.bottom >= window.innerHeight - 1 && bar.top > window.innerHeight / 2);
			const reachesButton = isLeft ? bar.left - room < button.right : bar.right + room > button.left;
			return isAtBottom && reachesButton && bar.bottom > buttonTop && (!position || bar.position === position);
		});

		return Math.max(0, ...inTheWay.map((bar) => Math.round(window.innerHeight - bar.top)));

	};

	/**
	 * Where the site's header ends in the window: pinned ones (configurator.getPinnedBars), and one
	 * that scrolls with the page for as long as it is in sight. Then the page's start (getPageStart, the
	 * breadcrumbs) up to the room it makes for the button.
	 *
	 * @returns {number} in pixels
	 */
	chatadvisor.getHeaderBottom = function() {

		// The pinned bars at the top, as configurator.getTopObstructionHeight() stacks them - but not a pinned
		// column taller than half the window (a configurator's sticky picture or overview): that one takes the
		// band down to 60 % of the window, which is right for scrolling a question clear and wrong for a
		// button that belongs under the header.
		// A template's own declaration counts as it does there
		const declared = (typeof window.stickyHeaderHeight === 'number' && isFinite(window.stickyHeaderHeight)) ? window.stickyHeaderHeight : 0;
		let bottom = declared;
		const bars = configurator.getPinnedBars().sort((a, b) => a.top - b.top);

		for (const bar of bars) {
			if ((bar.declared && bar.edge !== 'top') || bar.bottom - Math.max(0, bar.top) > window.innerHeight / 2) {
				continue;
			}
			if (bar.declared || ((bar.position === 'fixed' || bar.top <= 1) && bar.top <= bottom + 4)) {
				bottom = Math.max(bottom, bar.bottom);
			}
		}

		for (const header of document.querySelectorAll('header')) {
			const rect = header.getBoundingClientRect();
			if (!header.closest('main, article, .cb-content') && rect.top <= bottom + 1 && rect.height <= window.innerHeight / 2) {
				bottom = Math.max(bottom, rect.bottom);
			}
		}

		const start = document.querySelector('.chatadvisor-page-start');

		if (start) {
			const rect = start.getBoundingClientRect();
			const above = rect.bottom - parseFloat(window.getComputedStyle(start).paddingBottom);
			if (above > bottom && rect.top < window.innerHeight / 2) {
				bottom = above;
			}
		}

		return Math.round(bottom);

	};

	/**
	 * 'configurator', 'cart', 'productlist', 'checkout' or 'quoterequest' - which page the panel is sitting on.
	 *
	 * Whitelisted here as well as on the server. The server's copy is the one that decides what the
	 * assistant may do; this one keeps the panel from posting a surface nobody serves, and falls back
	 * to the most restricted value for the same reason the server does.
	 */
	chatadvisor.getSurface = function() {

		const surface = cbj('.chatadvisor-panel').attr('data-chatadvisor-surface');

		return ['cart', 'productlist', 'checkout', 'quoterequest'].includes(surface) ? surface : 'configurator';

	};

	/**
	 * Whether the panel is on the checkout or the quote request. The assistant fills in a form there (chatadvisor.pageForm,
	 * configbox/chatcheckout), and what is said is personal: such messages are marked `private` and not sent along from
	 * any other page, where the conversation is written to the shop's journal.
	 *
	 * @returns {boolean}
	 */
	chatadvisor.isOnCheckout = function() {
		return ['checkout', 'quoterequest'].includes(chatadvisor.getSurface());
	};

	/**
	 * @param {string} role 'user' or 'assistant'
	 * @param {string} content
	 */
	chatadvisor.addMessage = function(role, content) {
		const message = {role: role, content: content};
		if (chatadvisor.isOnCheckout()) {
			message.private = true;
		}
		chatadvisor.messages.push(message);
		chatadvisor.storeConversation();
	};

	/**
	 * The conversation as the server gets it.
	 *
	 * @returns {Array<{role: string, content: string}>}
	 */
	chatadvisor.getMessagesToSend = function() {
		const includesPrivate = chatadvisor.isOnCheckout();
		return chatadvisor.messages
			.filter((message) => includesPrivate || !message.private)
			.map((message) => ({role: message.role, content: message.content}));
	};

	/**
	 * A sentence of the page's own in the conversation: what kept something from happening.
	 *
	 * @param {string} text
	 */
	chatadvisor.sayProblem = function(text) {
		if (text !== '') {
			chatadvisor.addMessage('assistant', text);
			chatadvisor.appendBubble('assistant', text);
		}
	};

	/**
	 * The current view's data attributes - cart position, product and page id.
	 *
	 * On the CART there is no configurator view to read them from, and the conversation still has to
	 * be grounded in the configuration it was about - so the ids come from the stored conversation.
	 * Without that the restore below would compare against zeroes and throw the transcript away at
	 * the very moment it matters most.
	 */
	chatadvisor.getContext = function() {

		if (chatadvisor.getSurface() === 'cart') {

			const page = chatadvisor.getCartBinding();
			const stored = chatadvisor.readStored();
			const storedId = stored ? (stored.cartPositionId || 0) : 0;

			// A STORED CONVERSATION WINS, BUT ONLY IF ITS LINE IS STILL IN THIS CART. That is what
			// carries a conversation from the configurator to the cart, and it must survive - but the
			// line it names can be gone (removed here or in another tab, or a stale transcript from a
			// cart that has since been checked out), and then every message would be refused for a
			// position that no longer exists. The cart tells us which lines it has, so this can tell
			// the difference instead of finding out from an error.
			if (storedId && page.lines[storedId]) {
				return {
					cartPositionId: storedId,
					productId: stored.productId || page.lines[storedId],
					pageId: 0,
				};
			}

			// Otherwise bind to what the page offers - its first line. This is the cold visit: no
			// conversation travelled here, so one starts here.
			return {cartPositionId: page.cartPositionId, productId: page.productId, pageId: 0};
		}

		// The product finder is bound to nothing: no position, no product, no page. Returned
		// explicitly rather than falling through to the configurator read below, which would look
		// for a view that a list page does not have and arrive at the same zeroes by accident.
		if (chatadvisor.getSurface() === 'productlist') {
			return {cartPositionId: 0, productId: 0, pageId: 0};
		}

		// The checkout is about the whole cart. What the conversation was about before is kept, so it still belongs to its
		// line when the visitor goes back.
		if (chatadvisor.isOnCheckout()) {
			const stored = chatadvisor.readStored();
			return {cartPositionId: stored?.cartPositionId || 0, productId: stored?.productId || 0, pageId: 0};
		}

		const view = cbj('.kenedo-view.view-configuratorpage');
		return {
			cartPositionId: parseInt(view.attr('data-cart-position-id'), 10) || 0,
			productId: parseInt(view.attr('data-product-id'), 10) || 0,
			pageId: parseInt(view.attr('data-page-id'), 10) || 0,
		};
	};

	/**
	 * The binding the CART PAGE advertises: the line a fresh conversation starts on, and the cart's
	 * position→product map. Rendered server-side by views/cart/tmpl/chatadvisor.php.
	 *
	 * @returns {{cartPositionId: number, productId: number, lines: Object}}
	 */
	chatadvisor.getCartBinding = function() {

		const panel = cbj('.chatadvisor-panel');
		const empty = {cartPositionId: 0, productId: 0, lines: {}};

		if (panel.length === 0) {
			return empty;
		}

		let lines = {};

		try {
			lines = JSON.parse(panel.attr('data-chatadvisor-lines') || '{}') || {};
		}
		catch (error) {
			// Unparseable is the same as unknown: fall through to the ids, which are their own
			// attributes and do not depend on this one.
			lines = {};
		}

		return {
			cartPositionId: parseInt(panel.attr('data-chatadvisor-cart-position-id'), 10) || 0,
			productId: parseInt(panel.attr('data-chatadvisor-product-id'), 10) || 0,
			lines: lines,
		};
	};

	/**
	 * The visitor's chosen geometry, defaulted. Never throws and never returns a partial object -
	 * every caller toggles one field and hands the whole thing straight back to storeLayout, so a
	 * missing field would quietly become a lost preference.
	 *
	 * @returns {{tall: boolean, side: string, width: number}} `side` is 'left' or 'right' where the visitor
	 *          moved the panel, '' where it follows the store's corner. `width` is 0 for "whatever the stylesheet says", which is not the
	 *          same as DEFAULT_WIDTH: a panel that has never been dragged must follow the shipped
	 *          value, including one a customization changed, rather than pin 360px over the top of it.
	 */
	chatadvisor.readLayout = function() {

		try {
			const stored = JSON.parse(window.localStorage.getItem(LAYOUT_KEY));
			const width = stored ? parseInt(stored.width, 10) : 0;
			return {
				tall: !!(stored && stored.tall),
				side: (stored && (stored.side === 'left' || stored.side === 'right')) ? stored.side : '',
				// NaN from a hand-edited or older record reads as "never dragged", not as a crash.
				width: (width > 0) ? width : 0,
			};
		}
		catch (error) {
			return {tall: false, side: '', width: 0};
		}

	};

	/**
	 * The width the panel may actually take right now: never narrower than readable, never wider
	 * than the viewport can show.
	 *
	 * The upper bound is deliberately the same `100vw - 48px` the stylesheet caps the window at.
	 * Letting a stored width exceed it would not make the panel wider - CSS would clamp it - it
	 * would just make the number this file reports to a screen reader a lie.
	 *
	 * @param {number} width
	 * @returns {number}
	 */
	chatadvisor.clampWidth = function(width) {
		const max = Math.max(MIN_WIDTH, window.innerWidth - 48);
		return Math.max(MIN_WIDTH, Math.min(max, Math.round(width)));
	};

	/** Whether the panel is currently the phone bottom sheet rather than a floating window. */
	chatadvisor.isSheet = function() {
		return !!(window.matchMedia && window.matchMedia(SHEET_QUERY).matches);
	};

	/**
	 * Keeps the bottom sheet inside the part of the screen the visitor can actually see.
	 *
	 * THE PROBLEM THIS SOLVES, because it is not the one the CSS already handles. `dvh` tracks the
	 * browser's own chrome - the address bar growing and shrinking - and NOT the on-screen keyboard.
	 * Reported from a real iPhone: with the keyboard up the box is too tall and shows only partly,
	 * the first message cut off and the header not visible at all.
	 *
	 * MEASURED on iOS 26.5 Safari, iPhone 17, 402x874pt, in the Simulator. The numbers matter
	 * because they are not what the older iOS behaviour would predict:
	 *
	 *                  no keyboard    keyboard up
	 *   vh / lvh         754 / 754     754 / 754   never right - ignores the browser chrome
	 *   dvh / svh        714 / 714     714 / 714   right until the keyboard, then STALE
	 *   innerHeight          714           409     iOS 26 DOES shrink the layout viewport
	 *   visualViewport.height 714           377   the only number that stays honest
	 *
	 * So there are two different mechanisms across iOS versions, and one pair of properties covers
	 * both. On the older behaviour the layout viewport does not move, the keyboard shrinks only the
	 * VISUAL viewport, and Safari pans it up to reveal the input - dragging a `bottom: 0` sheet's
	 * header off the top; there the bottom inset below is what puts it back. On iOS 26 the layout
	 * viewport shrinks instead, so `bottom: 0` is already at the keyboard's top edge and the inset
	 * computes negative (409 - (377 + 305)) and floors to 0 - and it is `max-height` that does the
	 * work, because `dvh` is stale at 714 while only 377 is visible. THAT staleness is the "too
	 * tall" half of the report, and no viewport unit expresses it.
	 *
	 * `window.visualViewport` is the only thing that knows any of this, so the two numbers it gives
	 * up are published as custom properties and consumed INSIDE the phone media query - the same
	 * indirection `--cbadv-width` uses, for the same reason: an inline style on the window would
	 * outrank the rules that shape the sheet.
	 *
	 * Absent the API the properties are never set and the stylesheet's own geometry stands, which is
	 * the correct fallback rather than a degraded one.
	 */
	chatadvisor.trackViewport = function() {

		const panel = cbj('.chatadvisor-panel');
		const viewport = window.visualViewport;

		if (panel.length === 0 || !viewport) {
			return;
		}

		// A floating window is positioned against the layout viewport and should stay that way -
		// clear the properties rather than leave yesterday's phone numbers on a desktop panel.
		if (!chatadvisor.isSheet()) {
			panel[0].style.removeProperty('--cbadv-vv-bottom');
			panel[0].style.removeProperty('--cbadv-vv-height');
			return;
		}

		// How far the bottom of the VISIBLE area sits above the bottom of the layout viewport - the
		// keyboard, plus whatever Safari has panned. Floored at 0 because rubber-band scrolling
		// drives it slightly negative, and a negative `bottom` would lift the sheet off the screen
		// entirely, which is a worse bug than the one being fixed.
		const bottom = Math.max(0, Math.round(window.innerHeight - (viewport.height + viewport.offsetTop)));

		panel[0].style.setProperty('--cbadv-vv-bottom', bottom + 'px');
		panel[0].style.setProperty('--cbadv-vv-height', Math.round(viewport.height) + 'px');

	};

	/**
	 * Remembers the geometry. Unconditional, unlike storeConversation - there is no state it has to
	 * agree with, and a visitor who expands the panel before saying anything has still expressed a
	 * preference.
	 *
	 * @param {{tall: boolean, side: string}} layout
	 */
	chatadvisor.storeLayout = function(layout) {

		try {
			window.localStorage.setItem(LAYOUT_KEY, JSON.stringify(layout));
		}
		catch (error) {
			// Storage full, unavailable, or refused in a private window - the panel still moves, the
			// choice just does not outlive the page.
		}

	};

	/**
	 * Puts the geometry on the panel: the two classes the stylesheet keys off, and the state of the
	 * two buttons that set them.
	 *
	 * The buttons are TOGGLES, so each has to say what the next click will do, not what the last one
	 * did - the expand button reads "Restore" once the panel is expanded. Both labels are rendered
	 * server-side onto the button as data attributes, because they are translated and this file has
	 * no way to translate anything.
	 *
	 * The panel's markup is overridable, so nothing here assumes the buttons exist; a jQuery set that
	 * found nothing takes every call below without complaint, and the classes - which are what
	 * actually move the panel - are set on the panel itself either way.
	 *
	 * @param {{tall: boolean, side: string, width: number}} layout
	 */
	chatadvisor.applyLayout = function(layout) {

		const panel = cbj('.chatadvisor-panel');

		if (panel.length === 0) {
			return;
		}

		const corner = chatadvisor.getCorner();
		const isLeft = (layout.side || corner.side) === 'left';

		panel.toggleClass('chatadvisor-top', corner.atTop);
		panel.toggleClass('chatadvisor-tall', layout.tall);
		panel.toggleClass('chatadvisor-side-left', isLeft);

		// THE WIDTH, as a custom property on the panel rather than a width on the window - see the
		// note on `--cbadv-width` in chatadvisor.css for why the indirection matters. Clamped on the
		// way out and NOT written back: a viewport that is narrow today should not overwrite the
		// width the visitor chose on a wide one, it should just be shown less of it.
		const width = layout.width ? chatadvisor.clampWidth(layout.width) : 0;

		if (width) {
			panel[0].style.setProperty('--cbadv-width', width + 'px');
		}
		else {
			panel[0].style.removeProperty('--cbadv-width');
		}

		// What the handle reports to assistive technology. The window is the authority on its own
		// width once rendered, so read it back rather than assume the property took - a stylesheet
		// cap, or a customization, may have had the last word.
		const handle = panel.find('.chatadvisor-resize');
		const rendered = Math.round(panel.find('.chatadvisor-window').outerWidth() || width || DEFAULT_WIDTH);

		handle.attr({
			'aria-valuenow': rendered,
			'aria-valuemin': MIN_WIDTH,
			'aria-valuemax': Math.max(MIN_WIDTH, window.innerWidth - 48),
		});

		const expand = panel.find('.chatadvisor-expand');
		const expandLabel = layout.tall ? expand.attr('data-label-restore') : expand.attr('data-label-expand');

		expand.attr({'aria-pressed': layout.tall ? 'true' : 'false', 'aria-label': expandLabel, 'title': expandLabel});

		const side = panel.find('.chatadvisor-side');
		const sideLabel = isLeft ? side.attr('data-label-right') : side.attr('data-label-left');

		side.attr({'aria-label': sideLabel, 'title': sideLabel});

		// The log is pinned to its last message, and every one of these changes its height. Without
		// this, expanding a full conversation leaves the newest reply somewhere in the middle.
		chatadvisor.scrollToBottom(false);

		chatadvisor.updatePageRoom();

	};

	/**
	 * Gives the open panel its own strip of the screen, so the page lays itself out BESIDE it
	 * instead of underneath it.
	 *
	 * The panel used to float over the page, and the advisor talks about the page: it selects
	 * answers and points at questions, and on a desktop the questions column is exactly where a
	 * right-hand panel sits. Measured on the demo store's control cabinet, a question the advisor
	 * had just scrolled to was a third covered by the shipped corner window at 1,440 px and half
	 * covered by the expanded rail - and no vertical scroll can fix a horizontal overlap.
	 *
	 * So while the panel is open, the page gets a padding on the panel's side as wide as the panel
	 * plus a gap, and reflows into what is left. Only where what is left is still a page
	 * (MIN_PAGE_WIDTH): on a narrower screen the panel floats as before, and on a phone it is the
	 * bottom sheet, which scrollToQuestion() moves out of the way instead.
	 *
	 * Measured from the rendered window rather than computed from the layout, because the shipped
	 * width, a dragged width, a stylesheet cap and a customization all end up there.
	 */
	chatadvisor.updatePageRoom = function() {

		const root = cbj(document.documentElement);
		const panel = cbj('.chatadvisor-panel');
		const panelWindow = panel.find('.chatadvisor-window');

		let room = 0;
		let isLeft = false;

		if (panel.length !== 0 && panel.hasClass('chatadvisor-open') && panelWindow.length !== 0 && !chatadvisor.isSheet()) {
			isLeft = panel.hasClass('chatadvisor-side-left');
			const rect = panelWindow[0].getBoundingClientRect();
			// From the window's inner edge to the viewport's edge (the corner window's inset
			// included), plus a gap so the page's content does not touch the panel.
			const occupied = Math.round(isLeft ? rect.right : (window.innerWidth - rect.left)) + PAGE_ROOM_GAP;
			if (rect.width > 0 && window.innerWidth - occupied >= MIN_PAGE_WIDTH) {
				room = occupied;
			}
		}

		root.toggleClass('chatadvisor-makes-room', room !== 0);
		root.toggleClass('chatadvisor-makes-room-left', room !== 0 && isLeft);

		if (room !== 0) {
			document.documentElement.style.setProperty('--cbadv-page-room', room + 'px');
		}
		else {
			document.documentElement.style.removeProperty('--cbadv-page-room');
		}

		chatadvisor.placePanel();

	};

	/** The stored conversation, or null. Never throws - unreadable storage is simply no history. */
	chatadvisor.readStored = function() {
		try {

			const stored = JSON.parse(window.sessionStorage.getItem(storageKey()));

			if (stored) {
				return stored;
			}

			// A finder transcript stored under the former key by a page served before this change -
			// a tab that was open across a deploy. Adopted once, then the old key is gone.
			const legacy = JSON.parse(window.sessionStorage.getItem(LEGACY_STORAGE_KEY_CATALOG));

			if (legacy) {
				legacy.surface = 'productlist';
				window.sessionStorage.setItem(storageKey(), JSON.stringify(legacy));
				window.sessionStorage.removeItem(LEGACY_STORAGE_KEY_CATALOG);
			}

			return legacy;

		}
		catch (error) {
			return null;
		}
	};

	/**
	 * Marks the stored conversation as HANDED OVER - the finder is about to send the visitor to a
	 * product's configurator - so the panel that picks the transcript up over there can tell the
	 * page (see HANDOVER_EVENT). Kept in the stored conversation because nothing else survives the
	 * navigation; carried through every re-store on the way (a sign-in page, a product page without
	 * a configurator) and consumed by the first configurator panel that adopts the transcript.
	 *
	 * @param {string} url Where the visitor is being sent.
	 */
	chatadvisor.stashHandover = function(url) {

		const stored = chatadvisor.readStored();

		if (!stored) {
			return;
		}

		stored.handover = {url: String(url), at: Date.now()};

		try {
			window.sessionStorage.setItem(storageKey(), JSON.stringify(stored));
		}
		catch (error) {
			// Storage unavailable - the visitor still arrives, the page just is not told why.
		}

	};

	/**
	 * Remembers (or with 0 clears) the question to point at after the next page load - the hand-off
	 * from edit_configuration on the cart to the configurator's panel init. Kept in the stored
	 * conversation because nothing else survives the navigation.
	 */
	chatadvisor.stashPendingScroll = function(questionId) {

		const stored = chatadvisor.readStored();

		if (!stored) {
			return;
		}

		if (questionId) {
			stored.pendingScrollQuestionId = questionId;
		}
		else {
			delete stored.pendingScrollQuestionId;
		}

		try {
			window.sessionStorage.setItem(storageKey(), JSON.stringify(stored));
		}
		catch (error) {
			// Storage unavailable - the visitor lands on the right page anyway, just without the pulse.
		}

	};

	/**
	 * Hands the conversation to the tab a link in a reply is about to open. The address stays as it is: the
	 * new tab finds this record by its own URL (takeLinkRecord).
	 *
	 * @param {string} url The link's absolute URL, on this site
	 */
	chatadvisor.writeLinkRecord = function(url) {

		const context = chatadvisor.getContext();

		chatadvisor.storeLinkRecords([...chatadvisor.readLinkRecords(), {
			url: url.split('#')[0],
			from: window.location.href.split('#')[0],
			at: Date.now(),
			conversation: {
				cartPositionId: context.cartPositionId,
				productId: context.productId,
				conversationRef: chatadvisor.conversationRef,
				messages: chatadvisor.messages,
				surface: chatadvisor.getSurface(),
			},
		}]);

		window.setTimeout(function() {
			chatadvisor.storeLinkRecords(chatadvisor.readLinkRecords());
		}, LINK_LIFETIME + 1000);

	};

	/** @returns {Array<{url: string, from: string, at: number, conversation: Object}>} The records still valid */
	chatadvisor.readLinkRecords = function() {
		try {
			const records = JSON.parse(window.localStorage.getItem(LINKS_KEY));
			return (Array.isArray(records) ? records : []).filter((record) => Date.now() - record.at < LINK_LIFETIME);
		}
		catch (error) {
			return [];
		}
	};

	/** @param {Array<Object>} records */
	chatadvisor.storeLinkRecords = function(records) {
		try {
			if (records.length !== 0) {
				window.localStorage.setItem(LINKS_KEY, JSON.stringify(records));
			}
			else {
				window.localStorage.removeItem(LINKS_KEY);
			}
		}
		catch (error) {
			// Storage full or unavailable - the link opens its page, without the conversation
		}
	};

	/**
	 * Takes over the conversation of the tab whose link opened this one: a page the browser has just navigated
	 * to, in a tab without a conversation, with the link's address - or, where the server sent the visitor on
	 * to another address, coming from the link's page. Used once; the panel then opens with it.
	 */
	chatadvisor.takeLinkRecord = function() {

		const records = chatadvisor.readLinkRecords();

		if (records.length === 0) {
			return;
		}

		const navigation = window.performance.getEntriesByType('navigation')[0];
		const here = window.location.href.split('#')[0];

		const record = records.find((candidate) => candidate.url === here || (navigation?.redirectCount > 0 && candidate.from === document.referrer));

		if (!record || navigation?.type !== 'navigate' || chatadvisor.readStored()) {
			return;
		}

		chatadvisor.storeLinkRecords(records.filter((candidate) => candidate !== record));

		try {
			window.sessionStorage.setItem(storageKey(), JSON.stringify({...record.conversation, wasOpen: true, cameByLink: true}));
		}
		catch (error) {
			// Storage unavailable - the page opens without the conversation
		}

	};

	/**
	 * Re-points the stored conversation at another cart position, before navigating to it.
	 *
	 * Only copy_cart_line needs this: it is the one tool whose result is a DIFFERENT position, and
	 * the transcript is keyed to the one it was about. Without the rewrite, restoreConversation()
	 * on the configurator finds the stored id disagreeing with the page and drops the whole
	 * conversation - which is the correct rule (see below) applied to the one case that is not a
	 * stale transcript but a deliberate move.
	 *
	 * @param {number} cartPositionId The position the conversation continues on.
	 */
	chatadvisor.rebindStoredPosition = function(cartPositionId) {

		const stored = chatadvisor.readStored();

		if (!stored || !cartPositionId) {
			return;
		}

		stored.cartPositionId = cartPositionId;

		try {
			window.sessionStorage.setItem(storageKey(), JSON.stringify(stored));
		}
		catch (error) {
			// Storage unavailable - the visitor lands on the copy anyway, just without the transcript.
		}

	};

	/**
	 * Restores a stored conversation - but only one that belongs on THIS page. A transcript about
	 * another configuration would mislead both the visitor and the assistant (the server grounds
	 * every turn in the current position, so stale context is worse than none).
	 */
	chatadvisor.restoreConversation = function() {

		const context = chatadvisor.getContext();
		const stored = chatadvisor.readStored();

		if (!stored) {
			return;
		}

		// WHERE THE TRANSCRIPT WAS LAST WRITTEN decides what "stale" can mean for it.
		//
		// A transcript the PRODUCT FINDER wrote is bound to nothing - its subject is the catalog, and
		// its whole point is to be continued on whichever product the visitor was sent to (or walked
		// to). It is therefore never stale, on any surface: the configurator ADOPTS it, below, and the
		// cart simply shows it. Only a transcript written on the configurator or the cart is about one
		// configuration, and only that kind is measured against the page.
		const fromFinder = (stored.surface === 'productlist');

		// One that came along with a link in a reply is never stale either: the visitor follows the
		// conversation to another page, whatever product it was about.
		const comesAlong = fromFinder || stored.cameByLink === true;

		// The mismatch check guards against showing a transcript about ANOTHER configuration.
		//
		// On the CONFIGURATOR that is a straight comparison against the page. On the CART it used to
		// be skipped entirely, because the ids came out of the stored conversation itself and
		// comparing them to themselves proved nothing — but the cart advertises its own lines now,
		// so the honest question is askable there too: is the line this transcript is about still in
		// this cart? If it is not, the conversation is about something the visitor can no longer see,
		// and getContext() has already bound the panel to a different line — showing the old
		// transcript above it would be the worst of both.
		const staleOnCart = chatadvisor.getSurface() === 'cart'
			&& !comesAlong
			&& stored.cartPositionId
			&& stored.cartPositionId !== context.cartPositionId;

		const staleOnConfigurator = chatadvisor.getSurface() === 'configurator'
			&& !comesAlong
			&& (stored.cartPositionId !== context.cartPositionId || stored.productId !== context.productId);

		// The PRODUCT FINDER drops nothing: a configurator transcript is a perfectly good conversation
		// to carry on with on a list page ("now I need one for the other wall"), and the server zeroes
		// the binding on that surface anyway. Asking the configurator's question there would compare
		// the page's zeroes against a real position and throw the conversation away on the way back
		// from every product - which is exactly what the former second storage key existed to avoid.
		if (staleOnCart || staleOnConfigurator) {
			window.sessionStorage.removeItem(storageKey());
			return;
		}

		if (!Array.isArray(stored.messages)) {
			return;
		}

		chatadvisor.messages = stored.messages;
		chatadvisor.conversationRef = (typeof stored.conversationRef === 'string') ? stored.conversationRef : '';

		for (const message of chatadvisor.messages) {
			chatadvisor.appendBubble(message.role, message.content, {scroll: false});
		}

		chatadvisor.scrollToBottom(false);

		// THE ADOPTION. A finder transcript arriving on a configurator is re-bound to this page's
		// position and product right away, so from here on it is a configurator conversation and the
		// stale rules above apply to it like to any other: open a DIFFERENT product next and it goes,
		// as it should. The re-store also writes the configurator surface, which is what stops the
		// adoption repeating on every re-init of this page. One that came by a link is bound to the page
		// it arrives on the same way, on every surface.
		if (stored.cameByLink || (chatadvisor.getSurface() === 'configurator' && fromFinder)) {

			const handover = stored.handover;

			// storeConversation() reads `wasOpen` off the panel, which initPanel has not opened yet at
			// this point - it opens it from the stored record right after this returns. Put the
			// finder's "it was open" on the panel first, so the re-store does not turn it into "closed"
			// and the transcript the visitor was just reading does not arrive behind a toggle.
			if (stored.wasOpen) {
				cbj('.chatadvisor-panel').addClass('chatadvisor-open');
			}

			chatadvisor.storeConversation();

			// The finder SENT the visitor here (open_configurator) - as opposed to the visitor walking
			// here on their own after a chat, which adopts the transcript just the same but is no
			// reason to unfold anything they did not ask for. Announced after the store, so a handler
			// that reads the conversation back finds it already bound to this page.
			if (chatadvisor.getSurface() === 'configurator' && handover && typeof handover === 'object') {
				document.dispatchEvent(new CustomEvent(HANDOVER_EVENT, {
					bubbles: true,
					detail: {
						productId: context.productId,
						cartPositionId: context.cartPositionId,
						url: (typeof handover.url === 'string') ? handover.url : '',
					},
				}));
			}

		}

	};

	/** Mirrors the conversation to sessionStorage, tied to the position it is about. */
	chatadvisor.storeConversation = function() {

		const context = chatadvisor.getContext();
		const surface = chatadvisor.getSurface();

		try {

			// The handover marker travels with the transcript until a configurator consumes it (see
			// restoreConversation): the finder's "opening it for you" may pass through a sign-in page
			// and a product page that has no configurator for a guest, each with a panel that stores
			// the conversation again on the way. A configurator store is the consumption.
			const previous = chatadvisor.readStored();
			const handover = (surface !== 'configurator' && previous && previous.handover) ? previous.handover : undefined;

			window.sessionStorage.setItem(storageKey(), JSON.stringify({
				cartPositionId: context.cartPositionId,
				productId: context.productId,
				conversationRef: chatadvisor.conversationRef,
				messages: chatadvisor.messages,
				// So the panel comes back OPEN on the cart. A conversation that vanishes behind a
				// closed toggle the moment the page changes has not really been carried over.
				wasOpen: cbj('.chatadvisor-panel').hasClass('chatadvisor-open'),
				// Which panel wrote this - what restoreConversation() measures staleness by.
				surface: surface,
				handover: handover,
				// A page that loads the panel on its own account finds it again after a reload
				// (ConfigboxChatAdvisorHelper::getPageScript()).
				path: cbj('.chatadvisor-panel').is('[data-chatadvisor-added]') ? window.location.pathname : undefined,
			}));
		}
		catch (error) {
			// Storage full or unavailable - the conversation just will not survive a reload.
		}

	};

	/**
	 * What the HOST PAGE says about itself, for the product finder: a line or two the page rendered
	 * into the panel's `data-chatadvisor-page-context` (the view's setPageContext()). The finder's
	 * own binding is the catalog and nothing else, so on a page that is NOT a plain product list - a
	 * shopping cart, say - this is how the assistant learns where the visitor is standing and what is
	 * in front of them. Sent with every message; the server puts it beside the visitor's words.
	 *
	 * @returns {string} '' when the page said nothing.
	 */
	chatadvisor.getPageContext = function() {
		const context = cbj('.chatadvisor-panel').attr('data-chatadvisor-page-context');
		return (typeof context === 'string') ? context : '';
	};

	/**
	 * Sends a message. With no argument it takes what is in the input; a quick reply passes its own
	 * label, which then travels exactly as a typed message does.
	 *
	 * @param {string=} presetText
	 */
	chatadvisor.send = function(presetText) {

		if (chatadvisor.busy) {
			return;
		}

		// The store asks for the visitor's agreement first: nothing is sent before "I agree".
		if (chatadvisor.needsConsent()) {
			document.querySelector('.chatadvisor-notice-agree')?.focus();
			return;
		}

		const input = cbj('.chatadvisor-input');
		const text = (typeof presetText === 'string' && presetText !== '')
			? presetText.trim()
			: String(input.val()).trim();

		if (text === '') {
			return;
		}

		const context = chatadvisor.getContext();

		chatadvisor.addMessage('user', text);
		chatadvisor.appendBubble('user', text);
		input.val('');
		chatadvisor.setBusy(true);
		// The typing indicator just appeared below the messages - keep the new message in view.
		chatadvisor.scrollToBottom(false);

		// THE STATE THE ADVISOR READS IS THE STORED ONE, so a click still on its way has to arrive
		// first. The server reads the configuration when the turn starts; a visitor who picks an
		// answer and sends straight away (or whose typed width still waits for its debounce) would
		// otherwise be answered about the configuration from BEFORE that click - told, say, that the
		// motor and its LED light are chosen while the page shows the crank. queueRequest() sends any
		// scheduled store at once and runs this when the selection queue is empty.
		const post = function() {

			// On the checkout and the quote request: which cart or quote, and the state of the form (never what is in it)
			const panel = document.querySelector('.chatadvisor-panel');
			const checkout = chatadvisor.isOnCheckout() ? {
				cartId: panel.dataset.chatadvisorCartId,
				quoteId: panel.dataset.chatadvisorQuoteId,
				way: panel.dataset.chatadvisorWay,
				pageState: JSON.stringify(chatadvisor.pageForm?.getState() ?? {}),
			} : {};

			server.makeRequest('chatadvisor', 'sendMessage', {
				...checkout,
				cartPositionId: context.cartPositionId,
				productId: context.productId,
				messages: JSON.stringify(chatadvisor.getMessagesToSend()),
				pageUrl: window.location.href,
				conversationRef: chatadvisor.conversationRef,
				// Which page the visitor is on. The server withholds the configuration tools on the cart,
				// so the advisor cannot offer to change something the visitor considers settled.
				surface: chatadvisor.getSurface(),
				// And what that page says about itself, where the host rendered any (product finder).
				pageContext: chatadvisor.getPageContext(),
				// The visitor clicked "I agree" (only asked for where the store wants it - see CONSENT_KEY).
				consent: chatadvisor.hasConsent() ? '1' : '',
			})
				.done(function(response) {

					// ConfigboxJsonResponse flattens custom data onto the response root.
					const data = response || {};

					if (!response || response.success !== true) {
						chatadvisor.appendBubble('assistant', (response && response.feedback) ? response.feedback : 'Something went wrong. Please try again.');
						return;
					}

					if (typeof data.conversationRef === 'string' && data.conversationRef !== '') {
						chatadvisor.conversationRef = data.conversationRef;
					}

					chatadvisor.addMessage('assistant', data.reply);
					chatadvisor.appendBubble('assistant', data.reply);

					// Adding to the cart FINISHES the configuration, so the visitor goes to the cart -
					// leaving them on the configurator invites them to keep changing a product that is
					// already in the basket. The 1.2s timer this replaces was a real problem (nobody
					// reads a sentence that fast), but a button was the wrong answer, for the same
					// reason. What fixes it is that the conversation travels: the panel reopens on the
					// cart with the transcript, so the reply is still there to be read.
					if (data.addedToCart && data.redirectUrl) {
						window.location.assign(data.redirectUrl);
						return;
					}

					// A HOST THAT OWNS THE CART (Magento): the server validated and asks the page to add
					// the configuration the way the visitor's own click would - the product page's
					// add-to-cart form, which the host turns into its cart line and answers with its
					// cart page. requestSubmit() runs the form's submit event, so the host's own
					// validation hooks (the M2 module's settle-and-hold check) run as they do for a
					// click. The transcript was stored above and travels to the cart page's panel.
					const hostCart = Array.isArray(data.uiCommands)
						? data.uiCommands.find(function(command) { return command.command === 'submitHostCart'; })
						: undefined;

					if (data.addedToCart && hostCart) {

						const form = document.querySelector('form[data-cb-host-cart-form]') || document.getElementById('product_addtocart_form');

						if (form) {

							// The platform's extra fields (Magento: in_cart=1, so the store shows its cart
							// afterwards instead of returning to the product page). Replaced, not doubled,
							// in case the form carries one of them already.
							const fields = (hostCart.fields && typeof hostCart.fields === 'object') ? hostCart.fields : {};

							for (const name of Object.keys(fields)) {
								let input = form.querySelector('input[type="hidden"][name="' + name + '"]');
								if (!input) {
									input = document.createElement('input');
									input.type = 'hidden';
									input.name = name;
									form.appendChild(input);
								}
								input.value = String(fields[name]);
							}

							if (typeof form.requestSubmit === 'function') {
								form.requestSubmit();
							}
							else {
								form.submit();
							}
							return;
						}

						// No host form on this page - say so rather than pretend. The server already
						// told the model the add was going to happen; this is the one case it was wrong.
						chatadvisor.appendBubble('assistant', 'The cart form could not be found on this page. Please use the add-to-cart button.');
						return;
					}

					// The advisor reopened the line item for editing (cart surface): the visitor goes
					// back into the configurator. The question they want changed is remembered in the
					// stored conversation, so the configurator's panel init can point at it - a plain
					// uiCommand could not survive the navigation.
					if (data.openedForEditing && data.redirectUrl) {
						if (data.scrollQuestionId) {
							chatadvisor.stashPendingScroll(data.scrollQuestionId);
						}
						// A copy continues on a NEW position; reopening continues on the same one.
						if (data.rebindCartPositionId) {
							chatadvisor.rebindStoredPosition(data.rebindCartPositionId);
						}
						window.location.assign(data.redirectUrl);
						return;
					}

					// The advisor changed the BASKET (a quantity, a line removed). The cart page is
					// server-rendered and the panel is not the row's own control - a removed line takes
					// its whole row and every total with it - so the honest refresh is the one the
					// cart's own Remove button does. The transcript survives it: it is restored from
					// session storage on load, and the panel reopens where it was.
					if (chatadvisor.getSurface() === 'cart' && data.cartChanged === true) {

						// The line the conversation was about is gone, and the stored transcript carries
						// its cart position id - which every later turn would be grounded in. Keeping it
						// would give the visitor a panel whose next message can only fail, so the
						// conversation ends with the line it was about.
						if (data.positionRemoved === true) {
							try {
								window.sessionStorage.removeItem(storageKey());
							}
							catch (error) {
								// Storage unavailable - then there was nothing stored to mislead anybody.
							}
						}

						window.location.reload();
						return;
					}

					chatadvisor.appendQuickReplies(Array.isArray(data.quickReplies) ? data.quickReplies : []);

					const uiCommands = Array.isArray(data.uiCommands) ? data.uiCommands : [];

					if (chatadvisor.isOnCheckout()) {
						chatadvisor.pageForm?.apply(uiCommands);
						// A store's own tool may lead to another page
						chatadvisor.applyPageEffects(false, uiCommands.filter((command) => command.command === 'openUrl'));
						return;
					}

					chatadvisor.applyPageEffects(data.stateChanged === true, uiCommands);

				})
				.fail(function() {
					chatadvisor.appendBubble('assistant', 'The advisor is unreachable right now. Please try again in a moment.');
				})
				.always(function() {
					// buyProduct() is still at it, and ends the busy state itself
					chatadvisor.setBusy(chatadvisor.buying);
				});

		};

		if (chatadvisor.getSurface() === 'configurator' && typeof configurator.queueRequest === 'function') {
			configurator.queueRequest(post);
		}
		else {
			post();
		}

	};

	/**
	 * Applies what the turn did to the visitor's page: the state refresh and the assistant's UI
	 * commands (show_page / scroll_to_question), unified so the page re-renders AT MOST ONCE.
	 *
	 * The refresh is the configurator's own switchPage() - it re-renders from the server and
	 * re-seeds the client store, so the assistant's work looks exactly like clicks. A page the
	 * assistant asked to SHOW wins over staying on the current page; a scroll to a question on
	 * another page implies that page.
	 *
	 * @param {boolean} stateChanged Whether the configuration changed server-side
	 * @param {Array<{command: string, pageId: number, questionId: number}>} uiCommands
	 */
	chatadvisor.applyPageEffects = function(stateChanged, uiCommands) {

		// NAVIGATION FIRST, AND NOTHING AFTER IT. The product finder's whole job ends in a handover -
		// open_configurator and add_product_to_cart both come back as this - and once the browser is
		// leaving there is nothing to re-render or scroll to. Checked before the configurator effects
		// below, which would otherwise try to switch a page on a list page that has no configurator.
		for (const uiCommand of uiCommands) {

			if (uiCommand.command === 'openUrl' && uiCommand.url) {
				// The conversation goes with them (shared storage key), and the marker lets the panel
				// on the other side tell its page that this arrival was asked for.
				chatadvisor.stashHandover(uiCommand.url);
				window.location.assign(uiCommand.url);
				return;
			}

			if (uiCommand.command === 'buyProduct' && uiCommand.productId) {
				chatadvisor.buyProduct(uiCommand.productId);
				return;
			}

		}

		const currentPageId = chatadvisor.getContext().pageId;

		let targetPageId = 0;
		let scrollQuestionId = 0;

		for (const uiCommand of uiCommands) {
			if (uiCommand.command === 'showPage' && uiCommand.pageId) {
				targetPageId = uiCommand.pageId;
			}
			if (uiCommand.command === 'scrollToQuestion' && uiCommand.questionId) {
				scrollQuestionId = uiCommand.questionId;
				if (uiCommand.pageId) {
					targetPageId = uiCommand.pageId;
				}
			}
		}

		const needsSwitch = (targetPageId !== 0 && targetPageId !== currentPageId);
		const needsRefresh = stateChanged || needsSwitch;

		if (needsRefresh) {
			configurator.noScroll = true;
			configurator.switchPage(needsSwitch ? targetPageId : currentPageId, function() {
				// The flag is global configurator state - left set, every LATER page switch the
				// visitor makes themselves would silently skip its scroll (the configurator's own
				// call sites delete it in the callback just like this).
				delete configurator.noScroll;
				chatadvisor.scrollToQuestion(scrollQuestionId);
			});
			return;
		}

		chatadvisor.scrollToQuestion(scrollQuestionId);

	};

	/**
	 * Puts a product into the cart for the visitor and takes them where the answer says (the cart, or the
	 * configurator when a choice is missing) - the conversation goes along. Busy until then; what the shop
	 * refuses is said in the chat.
	 *
	 * @param {number} productId
	 * @returns {Promise<void>}
	 */
	chatadvisor.buyProduct = async function(productId) {

		chatadvisor.buying = true;
		chatadvisor.setBusy(true);

		let problem = 'The advisor is unreachable right now. Please try again in a moment.';

		try {
			const response = await server.request('cart', 'addProductToCart', { prod_id: productId });

			if (response.ok) {
				chatadvisor.stashHandover(response.data.redirectUrl);
				window.location.assign(response.data.redirectUrl);
				problem = '';
			}
			else {
				problem = response.errors.join(' ');
			}
		}
		catch (error) {
			// The request never reached the shop: the sentence above.
		}

		chatadvisor.buying = false;
		chatadvisor.setBusy(false);

		if (problem) {
			chatadvisor.appendBubble('assistant', problem);
		}

	};

	/**
	 * Pulses one question, so the visitor sees what is meant, and scrolls the page to it unless it is
	 * in full view already.
	 *
	 * The callback that gets us here fires at `view-init-done`, but a freshly injected page keeps
	 * settling afterwards - images and panels load and push the layout around, and a one-shot
	 * smooth scroll ends up centered on where the question USED to be. So the position is
	 * re-checked twice during the highlight pulse, and a drift is animated like the first scroll -
	 * the visitor should be able to follow the page to the question rather than find it already
	 * somewhere else.
	 */
	chatadvisor.scrollToQuestion = function(questionId) {

		if (!questionId) {
			return;
		}

		// WHERE THE PAGE COULD NOT MAKE ROOM for the panel (updatePageRoom) - a phone's bottom
		// sheet, or a window too narrow for a page beside the panel - there is no free strip to
		// show the question in. Measured on the control cabinet: half the question under the sheet
		// at 390 px, more than half under the corner window at 1,024 px. Asked to show where
		// something is, the panel steps aside - closed to its button, the conversation kept - so
		// the visitor sees what was pointed at; one tap brings the reply back.
		if (cbj('.chatadvisor-panel').hasClass('chatadvisor-open') && !cbj(document.documentElement).hasClass('chatadvisor-makes-room')) {
			chatadvisor.setOpen(false);
		}

		// A custom page flow (accordion, tabs, …) may own this question's presentation: ask the
		// page first. A flow that claims the request expands/uncollapses the question and scrolls
		// it into view itself — scrolling to a display:none question div would point at nothing.
		// The flow announces 'cbQuestionRevealed' on the element it revealed; the highlight goes
		// there, so the visitor sees the pointer wherever the flow actually put the question.
		if (configurator.requestQuestionReveal(questionId, {source: 'chatadvisor'})) {

			const highlight = function(element) {
				const target = cbj(element);
				target.addClass('chatadvisor-question-highlight');
				window.setTimeout(function() {
					target.removeClass('chatadvisor-question-highlight');
				}, 2600);
			};

			let revealed = false;
			cbj(document).one('cbQuestionRevealed.chatadvisorPointer', function(event, revealedId) {
				if (String(revealedId) === String(questionId)) {
					revealed = true;
					highlight(event.target);
				}
			});

			// A flow that claimed but never announces (or reveals something else) must not leave
			// a dangling one-shot listener to mis-highlight a later reveal.
			window.setTimeout(function() {
				cbj(document).off('cbQuestionRevealed.chatadvisorPointer');
				if (!revealed && cbj('#question-' + questionId).is(':visible')) {
					highlight(cbj('#question-' + questionId));
				}
			}, 2000);

			return;
		}

		const question = cbj('#question-' + questionId);

		if (question.length === 0) {
			return;
		}

		// Same viewport convention as configurator.scrollToIfNeeded(): what counts as visible is the strip
		// between whatever pinned chrome covers the viewport's top and bottom, with a little padding.
		// 'center' put tall questions' tops out of view, and the offset MUST be the measured
		// obstruction - templates ship sticky headers (the demo store's is 220px tall) without
		// ever setting window.stickyHeaderHeight, and stack a floating visualization under the
		// header on top of that. An offset of 0, or one that stops at the header, scrolls the
		// question squarely behind the thing the visitor is looking at.
		// ANIMATED, CORRECTIONS INCLUDED. A selection the assistant just made can change which
		// questions exist and how tall they are, so the first scroll regularly aims at a layout that
		// is already out of date. Correcting that as a jump teleported the page with nothing to
		// connect where it was to where it went, and the visitor - who did not ask for this scroll in
		// the first place - lost track of which question was being pointed at. Animating every move
		// keeps the question the thing the eye is following.
		//
		// The target is an ABSOLUTE document offset (scrollY + rect.top), so while a smooth scroll is
		// travelling and nothing else changes, it stays the same number - rect.top shrinks exactly as
		// much as scrollY grows. That is what makes the dedupe below both correct and sufficient:
		//
		//   - it stops the stutter. window.scrollTo restarts an in-flight animation from the current
		//     position, so a correction firing mid-glide would visibly stall or snap it. Re-issuing an
		//     unchanged target is exactly the case that must do nothing.
		//   - it makes this converge. A correction only moves the page when the target has genuinely
		//     moved, so a layout that settles stops producing new targets and the scrolling stops -
		//     no counter, no cap, and nothing that keeps animating while the visitor tries to read.
		let lastTarget = null;

		// Only as far as needed: a question in full view stays, one below comes up until it stands just above
		// what covers the bottom, one above comes down until it stands just below what covers the top. A
		// question taller than the strip between shows its beginning.
		const getDistance = function() {
			const rect = question[0].getBoundingClientRect();
			const padding = 20;
			const visibleTop = configurator.getTopObstructionHeight();
			const visibleBottom = window.innerHeight - configurator.getBottomObstructionHeight();
			const toTop = rect.top - visibleTop - padding;

			if (rect.height > visibleBottom - visibleTop) {
				return Math.abs(toTop) < 40 ? 0 : toTop;
			}
			if (rect.top >= visibleTop && rect.bottom <= visibleBottom) {
				return 0;
			}
			// The padding gives way where the question fills the strip almost
			return (rect.top < visibleTop)
				? Math.max(toTop, rect.bottom - visibleBottom)
				: Math.min(rect.bottom - visibleBottom + padding, rect.top - visibleTop);
		};

		const scrollTo = function() {
			// Clamped at 0 - a smooth scroll to a negative target rubber-bands on macOS and
			// briefly shows blank space above the page, which reads as a glitch.
			const top = Math.max(0, window.scrollY + getDistance());

			// 8px, not 0: sub-pixel layout and a sticky panel settling produce targets a pixel or two
			// apart that are not worth re-animating for.
			if (lastTarget !== null && Math.abs(top - lastTarget) < 8) {
				return;
			}

			lastTarget = top;
			// Eased and paced by the distance, so the visitor sees the page travel to the question
			// (configurator.smoothScrollTo: reduced motion jumps, the visitor's own scrolling stops it).
			configurator.smoothScrollTo(top);
		};

		const isWhereIntended = function() {
			// 'Fully visible' means visible, not merely inside the viewport: a question sitting under the
			// pinned totals bar at the bottom edge is as hidden as one behind the header.
			return Math.abs(getDistance()) < 1;
		};

		// A question the visitor sees in full already stays where it is: the highlight points at it, and a
		// page that moves under somebody's eyes for nothing only costs them their place.
		if (!isWhereIntended()) {
			scrollTo();
		}

		// Two re-checks during the highlight pulse, for the page settling under the scroll: images
		// and panels finish loading and push the question off the band it was placed in. Both go
		// through scrollTo(), so a drift that is real is animated and a target that has not moved
		// costs nothing.
		for (const delay of [800, 1600]) {
			window.setTimeout(function() {
				if (!isWhereIntended()) {
					scrollTo();
				}
			}, delay);
		}

		// The timed re-checks above catch the PAGE settling. They cannot catch the CHROME
		// changing size, which is a different event on its own schedule: a pinned panel of
		// flexible height grows when a line of text wraps, when a summary gains a row, when an
		// image inside it finishes loading - and growing downwards is exactly how it eats the
		// band this scroll just placed the question below. Correcting on the resize itself beats
		// adding more guesses about when to look.
		//
		// Bounded deliberately: it stops with the highlight. After that the visitor is reading
		// the question, and a page that keeps yanking itself around is worse than one slightly
		// off.
		const stopObservingChrome = configurator.observeObstructions(function() {
			if (!isWhereIntended()) {
				scrollTo();
			}
		});
		window.setTimeout(stopObservingChrome, 2600);

		question.addClass('chatadvisor-question-highlight');
		window.setTimeout(function() {
			question.removeClass('chatadvisor-question-highlight');
		}, 2600);

	};

	/**
	 * Renders the one-tap answers offered under the latest reply, replacing any earlier set.
	 *
	 * Clicking one SENDS ITS LABEL as the visitor's message rather than some hidden token. That is
	 * the whole design constraint: the transcript, the model's context and the journal must read the
	 * same as if they had typed it, or a conversation reviewed later describes something that never
	 * happened.
	 *
	 * Replacing rather than appending is what stops a stale set being answered - the buttons belong
	 * to the question that was just asked, and that question is now over.
	 *
	 * @param {Array<string|{label: string, url: string}>} replies plain labels, or a link (the cart)
	 */
	chatadvisor.appendQuickReplies = function(replies) {

		cbj('.chatadvisor-quick-replies').remove();

		if (!Array.isArray(replies) || replies.length === 0) {
			return;
		}

		const row = cbj('<div>').addClass('chatadvisor-quick-replies');

		replies.forEach(function(reply) {

			const label = (typeof reply === 'string') ? reply : reply.label;
			const url = (typeof reply === 'string') ? '' : reply.url;

			if (typeof label !== 'string' || label === '') {
				return;
			}

			// A real <button>: reachable by Tab, activated by Enter and Space, and announced as a
			// control. A clickable <div> would be none of those things.
			const button = cbj('<button>')
				.attr('type', 'button')
				.addClass('chatadvisor-quick-reply')
				.text(label)
				.on('click', function() {

					if (url !== '') {
						window.location.assign(url);
						return;
					}

					cbj('.chatadvisor-quick-replies').remove();
					chatadvisor.send(label);
				});

			row.append(button);
		});

		cbj('.chatadvisor-messages').append(row);
		chatadvisor.scrollToBottom(true);
	};

	/**
	 * Whether the visitor agreed to the notice in this browser (localStorage, see CONSENT_KEY).
	 * @returns {boolean}
	 */
	chatadvisor.hasConsent = function() {
		try {
			return window.localStorage.getItem(CONSENT_KEY) === '1' || chatadvisor.consentGiven === true;
		}
		catch (e) {
			return chatadvisor.consentGiven === true;
		}
	};

	/**
	 * Whether the store asks for the agreement and the visitor has not given it yet.
	 * @returns {boolean}
	 */
	chatadvisor.needsConsent = function() {
		const panel = document.querySelector('.chatadvisor-panel');
		return Boolean(panel && panel.dataset.chatadvisorAskConsent === '1' && !chatadvisor.hasConsent());
	};

	/**
	 * Input and send button off while the agreement is missing; the panel gets `is-consent-given` once it is there.
	 */
	chatadvisor.applyConsentState = function() {
		const needed = chatadvisor.needsConsent();
		cbj('.chatadvisor-panel').toggleClass('is-consent-given', !needed);
		// The input says why it is off: data-placeholder-consent while the agreement is missing (tmpl/form.php)
		document.querySelectorAll('.chatadvisor-input[data-placeholder-consent]').forEach((input) => {
			if (input.dataset.placeholderIdle === undefined) {
				input.dataset.placeholderIdle = input.getAttribute('placeholder') ?? '';
			}
			input.setAttribute('placeholder', needed ? input.dataset.placeholderConsent : input.dataset.placeholderIdle);
		});
		cbj('.chatadvisor-input, .chatadvisor-send').prop('disabled', needed || chatadvisor.busy);
	};

	/**
	 * The visitor clicked "I agree": remembered in the browser, the input comes on and takes the focus.
	 */
	chatadvisor.giveConsent = function() {
		chatadvisor.consentGiven = true;
		try {
			window.localStorage.setItem(CONSENT_KEY, '1');
		}
		catch (e) {
			// Storage refused (private mode): the agreement holds for this page only.
		}
		chatadvisor.applyConsentState();
		const panel = document.querySelector('.chatadvisor-panel');
		panel?.dispatchEvent(new CustomEvent('cbChatAdvisorConsentGiven', { bubbles: true }));
		chatadvisor.focusInput();
	};

	chatadvisor.setBusy = function(busy) {

		chatadvisor.busy = busy;
		cbj('.chatadvisor-panel').toggleClass('chatadvisor-busy', busy);
		cbj('.chatadvisor-input, .chatadvisor-send').prop('disabled', busy || chatadvisor.needsConsent());

		// Disabling the input took the cursor out of it
		if (!busy) {
			chatadvisor.focusInput();
		}

	};

	/**
	 * Appends one bubble and scrolls it into view.
	 *
	 * Scrolling policy: the visitor's own message scrolls the log fully down (they just wrote it,
	 * the bottom is where the conversation continues). An assistant reply scrolls so the REPLY'S
	 * TOP sits at the top of the visible area - a long answer is then read from its beginning
	 * instead of the visitor having to scroll back up.
	 *
	 * @param {string} role 'user' | 'assistant'
	 * @param {string} text
	 * @param {{scroll: boolean}=} options scroll: false skips scrolling (bulk restore)
	 */
	/**
	 * Escapes a string for HTML. Same mechanism renderMarkdown() uses on the whole reply, reused for
	 * the few strings that are built AFTER that pass (a label derived from a URL's own path).
	 *
	 * @param {string} value
	 * @returns {string}
	 */
	const escapeHtml = function(value) {
		return cbj('<div>').text(String(value)).html();
	};

	/**
	 * Whether a URL belongs to this site. The reply is the model's text and may hold anything, so the browser's
	 * URL parser decides, not a pattern.
	 *
	 * @param {string} url
	 * @returns {boolean}
	 */
	const isOwnSiteUrl = function(url) {
		try {
			const parsed = new URL(url, window.location.href);
			return (parsed.protocol === 'https:' || parsed.protocol === 'http:') && parsed.origin === window.location.origin;
		}
		catch (error) {
			return false;
		}
	};

	/**
	 * Sets a custom property only where it changes: the panel is placed on every scroll frame, and the root
	 * element's style is observed (watchPage).
	 *
	 * @param {HTMLElement} element
	 * @param {string} name
	 * @param {string} value '' removes it
	 */
	const setProperty = function(element, name, value) {
		if (element.style.getPropertyValue(name) !== value) {
			element.style.setProperty(name, value);
		}
	};

	const setRootProperty = function(name, value) {
		setProperty(document.documentElement, name, value);
	};

	/**
	 * A link the visitor can see the point of, as a button.
	 *
	 * Returns NULL for anything that is not plainly an http(s) or site-relative URL, and the caller
	 * then leaves the text exactly as the model wrote it. That is the whole security story here: the
	 * model's output is attacker-influenceable in principle - a visitor can paste anything into the
	 * conversation and ask for it back - so `javascript:`, `data:` and friends must never become an
	 * href, and a reply that contains one should show it as text rather than silently lose it.
	 *
	 * The scheme is tested against a DE-ESCAPED copy, because renderMarkdown() has already run the
	 * whole reply through escapeHtml(); but the href keeps the escaped form, since `&amp;` is exactly
	 * what an attribute wants and un-escaping it would be the bug.
	 *
	 * @param {string} escapedUrl The URL as it appears in the escaped text
	 * @param {string|null} escapedLabel The model's own label, already escaped, or null to derive one
	 * @returns {string|null} Anchor HTML, or null when the URL is not one we will link
	 */
	const linkButton = function(escapedUrl, escapedLabel) {

		const probe = String(escapedUrl).replace(/&amp;/g, '&').trim();

		// A phone number or an e-mail address the server let through (ConfigboxChatAdvisorHelper::sanitizeLinks):
		// a tel: link holds digits and a leading + only, a mailto: link one address. They open in place.
		if (/^tel:\+?\d{5,}$/i.test(probe) || /^mailto:[^\s@()<>"']+@[^\s@()<>"']+\.[a-z]{2,}$/i.test(probe)) {
			const contactLabel = (escapedLabel === null || String(escapedLabel).trim() === '') ? escapeHtml(probe.replace(/^(?:tel|mailto):/i, '')) : String(escapedLabel).trim();
			return `<a class="chatadvisor-link" href="${String(escapedUrl).replace(/"/g, '&quot;').replace(/'/g, '&#39;')}">${contactLabel}</a>`;
		}

		// A SINGLE leading slash, or an explicit http(s) scheme. `//host` and `/\host` are
		// protocol-relative - they leave the site while looking local - so the second character has
		// to be neither a slash nor a backslash.
		if (!/^(?:https?:\/\/[^\s]*|\/(?![\/\\])[^\s]*)$/i.test(probe)) {
			return null;
		}

		// ESCAPING FOR AN ATTRIBUTE, NOT FOR TEXT. The reply was escaped with jQuery's text()/html()
		// pair, which handles &, < and > - and NOT the quote characters, because for text content
		// they need no handling. This value goes into an href, where an unescaped double quote closes
		// the attribute and everything after it becomes markup: `[x](https://h/a"onmouseover="...)`
		// was a working injection until this line existed. & is deliberately left alone, since it is
		// already `&amp;` from that first pass.
		const href = String(escapedUrl).replace(/"/g, '&quot;').replace(/'/g, '&#39;');

		let label = (escapedLabel === null) ? '' : String(escapedLabel).trim();

		// No label from the model: derive a short one from the URL's last path segment. The PROMPT
		// asks for `[label](url)` precisely so this is the uncommon path - a segment makes a
		// serviceable label ("full imperial") and never a good one, so it is a fallback, not a plan.
		if (label === '') {
			label = escapeHtml(deriveLinkLabel(probe));
		}

		// target=_blank because the visitor is mid-configuration: navigating away would lose the
		// panel and the conversation with it. rel is the matching half - without noopener the opened
		// page gets a handle on this one through window.opener. A page of this site may know where the
		// visitor comes from (takeLinkRecord needs it behind a redirect), another site may not.
		const rel = isOwnSiteUrl(probe) ? 'noopener' : 'noopener noreferrer';

		return `<a class="chatadvisor-link" href="${href}" target="_blank" rel="${rel}">${label}</a>`;

	};

	/**
	 * A brief label for a URL that arrived without one.
	 *
	 * @param {string} url Unescaped
	 * @returns {string} Unescaped; the caller escapes it
	 */
	const deriveLinkLabel = function(url) {

		let parsed;

		try {
			parsed = new URL(url, window.location.origin);
		}
		catch (e) {
			return 'Open link';
		}

		const segments = parsed.pathname.split('/').filter(function(segment) {
			return segment !== '';
		});

		let label = '';

		if (segments.length) {
			try {
				label = decodeURIComponent(segments[segments.length - 1]);
			}
			catch (e) {
				label = segments[segments.length - 1];
			}
			// A file extension is noise in a button; the separators are what the author used instead
			// of spaces, so they become spaces.
			label = label.replace(/\.[a-z0-9]{2,5}$/i, '').replace(/[-_+]+/g, ' ').trim();
		}

		// A bare domain, or a path of nothing but separators: the host is the only honest label left.
		if (label === '') {
			label = parsed.hostname.replace(/^www\./i, '');
		}

		if (label.length > 42) {
			label = label.slice(0, 41).trim() + '\u2026';
		}

		return label;

	};

	/**
	 * Renders the small markdown subset the model actually writes - bold, italic, inline code,
	 * links, bullet and numbered lists, paragraphs - into safe HTML. The input is MODEL OUTPUT and
	 * gets escaped before any transformation; the replacements below only ever introduce our own
	 * tags. Everything unrecognized stays visible as typed - a renderer that swallows characters is
	 * worse than one that shows a stray asterisk.
	 *
	 * @param {string} text
	 * @returns {string} HTML
	 */
	chatadvisor.renderMarkdown = function(text) {

		const escaped = cbj('<div>').text(String(text)).html();

		const inline = function(line) {

			// LINKS FIRST, AND STASHED. An anchor's href and label must not be reachable by the
			// emphasis and code passes below: a URL carrying an asterisk, or a label the model wrote
			// as [**Spec sheet**](...), would otherwise come out with tags spliced into the middle of
			// an attribute. Each anchor is parked behind a placeholder that cannot occur in escaped
			// text, and put back once the rest has run.
			const anchors = [];

			const stash = function(html) {
				anchors.push(html);
				return '\u0000L' + (anchors.length - 1) + '\u0000';
			};

			// The model now and then doubles the parentheses - `[label]((url))` - which read as a raw
			// bracket mess on screen; one extra pair around the URL is taken as the plain form.
			line = line.replace(/\[([^\]\n]+)\]\(\(?([^()\s]+)\)?\)/g, function(whole, label, url) {
				const anchor = linkButton(url, label);
				return (anchor === null) ? whole : stash(anchor);
			});

			// A bare URL the model wrote without a label. Trailing sentence punctuation is left
			// OUTSIDE the link - "see https://example.com/x." must not link the full stop.
			line = line.replace(/(^|[\s(])((?:https?:\/\/)[^\s<>"')\]]+)/g, function(whole, before, url) {
				const trailing = url.match(/[.,;:!?]+$/);
				const clean = trailing ? url.slice(0, -trailing[0].length) : url;
				const anchor = linkButton(clean, null);
				return (anchor === null) ? whole : before + stash(anchor) + (trailing ? trailing[0] : '');
			});

			line = line
				.replace(/\*\*([^*\n]+)\*\*/g, '<strong>$1</strong>')
				.replace(/(^|[^*\w])\*([^*\n]+)\*(?![\w*])/g, '$1<em>$2</em>')
				.replace(/`([^`\n]+)`/g, '<code>$1</code>');

			return line.replace(/\u0000L(\d+)\u0000/g, function(whole, index) {
				return anchors[Number(index)];
			});

		};

		const blocks = [];
		let list = null; // {tag: 'ul'|'ol', start: number, items: []}

		const flushList = function() {
			if (list) {
				const start = (list.tag === 'ol' && list.start !== 1) ? ' start="' + list.start + '"' : '';
				blocks.push('<' + list.tag + start + '><li>' + list.items.join('</li><li>') + '</li></' + list.tag + '>');
				list = null;
			}
		};

		for (const rawLine of escaped.split('\n')) {

			const line = rawLine.trim();
			const bullet = line.match(/^[-•] +(.*)$/);
			const numbered = line.match(/^(\d+)[.)] +(.*)$/);

			if (bullet || numbered) {
				const tag = bullet ? 'ul' : 'ol';
				if (!list || list.tag !== tag) {
					flushList();
					// A numbered list starts at its first item's own number: one the model interrupted
					// with a paragraph goes on with 3., not 1. again.
					list = {tag: tag, start: numbered ? Number(numbered[1]) : 1, items: []};
				}
				list.items.push(inline(bullet ? bullet[1] : numbered[2]));
				continue;
			}

			// A blank line between two items keeps the list open - the model often writes "1. ...",
			// a blank line, "2. ...", and that is one list, numbered on, not several lists of "1.".
			if (line === '' && list) {
				continue;
			}

			flushList();

			if (line === '') {
				blocks.push('');
			}
			else {
				blocks.push('<p>' + inline(line) + '</p>');
			}

		}

		flushList();

		return blocks.filter(function(block) { return block !== ''; }).join('');

	};

	chatadvisor.appendBubble = function(role, text, options) {

		const bubble = cbj('<div>')
			.addClass('chatadvisor-message')
			.addClass(role === 'user' ? 'chatadvisor-message-user' : 'chatadvisor-message-assistant');

		// The visitor's own words stay verbatim plain text; the assistant's markdown is rendered.
		if (role === 'assistant') {
			bubble.html(chatadvisor.renderMarkdown(text));
		}
		else {
			bubble.text(text);
		}

		const log = cbj('.chatadvisor-messages');
		log.append(bubble);

		if (options && options.scroll === false) {
			return;
		}

		if (role === 'assistant') {
			chatadvisor.scrollBubbleToTop(bubble);
		}
		else {
			chatadvisor.scrollToBottom(true);
		}

	};

	/**
	 * Scrolls the message log to its bottom - after a paint, so freshly appended (and wrapped)
	 * content is fully measured. Skipping that frame is why the log used to stop short.
	 *
	 * @param {boolean} smooth
	 */
	chatadvisor.scrollToBottom = function(smooth) {
		window.requestAnimationFrame(function() {
			const log = cbj('.chatadvisor-messages');
			if (log.length === 0) {
				return;
			}
			log[0].scrollTo({top: log[0].scrollHeight, behavior: smooth ? 'smooth' : 'auto'});
		});
	};

	/**
	 * Smoothly scrolls the log so the given bubble's top aligns with the top of the visible area.
	 *
	 * @param {Object} bubble jQuery-wrapped message element
	 */
	chatadvisor.scrollBubbleToTop = function(bubble) {
		window.requestAnimationFrame(function() {
			const log = cbj('.chatadvisor-messages');
			if (log.length === 0 || bubble.length === 0) {
				return;
			}
			const offset = bubble[0].getBoundingClientRect().top - log[0].getBoundingClientRect().top;
			log[0].scrollTo({top: log[0].scrollTop + offset, behavior: 'smooth'});
		});
	};

	return chatadvisor;

});
