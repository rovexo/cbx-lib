/**
 * @module configbox/hostorderframe
 *
 * An order of the host in the customer area (views/commerce2customer/tmpl/host_order.php): the host's own page of the
 * order shows in the frame iframe.commerce2-host-order-frame. The page comes from the same website, so the frame is
 * made as tall as the page in it, and grows with it - nothing scrolls inside it. Where the page in the frame cannot be
 * read (another origin), the frame keeps the height its stylesheet gives it.
 *
 * Dispatches cb:hostorderframe:loaded on the frame (bubbling) once its page has loaded, with detail.height.
 */

const BOUND = 'cbHostOrderFrame';

/**
 * @param {HTMLIFrameElement} frame
 * @returns {Document|null}
 */
const documentOf = (frame) => {
	try {
		return frame.contentDocument ?? null;
	}
	catch (error) {
		return null;
	}
};

/**
 * @param {HTMLIFrameElement} frame
 * @returns {number}
 */
const fit = (frame) => {
	const doc = documentOf(frame);
	if (!doc?.documentElement) {
		return 0;
	}
	const height = Math.max(doc.documentElement.scrollHeight, doc.body?.scrollHeight ?? 0);
	if (height > 0) {
		frame.style.height = `${height}px`;
	}
	return height;
};

/**
 * @param {HTMLIFrameElement} frame
 */
const bind = (frame) => {

	frame.dataset[BOUND] = '1';
	let observer = null;

	const onLoad = () => {
		observer?.disconnect();
		const doc = documentOf(frame);
		const height = fit(frame);
		if (doc?.body && typeof ResizeObserver === 'function') {
			observer = new ResizeObserver(() => fit(frame));
			observer.observe(doc.body);
		}
		frame.dispatchEvent(new CustomEvent('cb:hostorderframe:loaded', { bubbles: true, detail: { height } }));
	};

	frame.addEventListener('load', onLoad);

	// Loaded before this script ran
	if (documentOf(frame)?.readyState === 'complete' && documentOf(frame).URL !== 'about:blank') {
		onLoad();
	}
};

export default {

	/**
	 * On the first page and after every XHR injection: each frame that is not bound yet.
	 */
	initEach() {
		document.querySelectorAll('iframe.commerce2-host-order-frame').forEach((frame) => {
			if (!frame.dataset[BOUND]) {
				bind(frame);
			}
		});
	},

};
