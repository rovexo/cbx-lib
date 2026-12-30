/**
 * The rich-text editor - TinyMCE configuration, and the image upload behind it.
 *
 * Every HTML editor in ConfigBox comes from KenedoPlatform::renderHtmlEditor, which emits a textarea
 * carrying the hook class .kenedo-html-editor.not-initialized on all four platforms. This module
 * consumes that hook and strips .not-initialized once done, so re-injecting a view does not
 * double-init. It is called from configbox/properties/translatable's initEach, which is what the
 * Kenedo view dispatches - see KenedoProperty for the init-call contract.
 *
 * IMAGE UPLOAD
 * ------------
 * Dragging an image onto the editor, pasting one from the clipboard, and the Upload tab of the
 * Image dialog all funnel into the one handler below, because that is TinyMCE's own design - each
 * of those produces a blob and hands it to images_upload_handler. The handler posts it to the
 * admineditorimages endpoint, which stores a downscaled WebP and answers with its URL.
 *
 * WHAT IS DELIBERATELY OFF
 * ------------------------
 * - image_caption. It wraps the image in <figure><figcaption>, and editor content is filtered
 *   through HTMLPurifier on save, whose XHTML 1.0 Transitional definition has neither element - the
 *   caption is silently dropped and the image is unwrapped. Offering a feature the save destroys is
 *   worse than not offering it.
 * - images_reuse_filename. The server names the file from its content hash, which is what makes the
 *   URL cacheable and uploading the same picture twice cheap. Letting the client's name win would
 *   defeat both.
 *
 * LIGHT AND DARK
 * --------------
 * The editor's chrome (menu bar, toolbar, status bar, menus and dialogs) takes the admin's colour
 * scheme: TinyMCE's oxide-dark skin in dark, oxide in light. The editing area does NOT - it stays a
 * white sheet in both schemes, on purpose. What is typed there is shown on the storefront, in PDFs
 * and in e-mails, all of them light, so the area has to preview it on white: text an operator
 * colours to read well on a dark editing area is the text that vanishes on the white page.
 * TinyMCE reads `skin` once, at init; a switch made later without a reload is followed by
 * re-creating the editors - see reskinAll.
 *
 * @module configbox/htmleditor
 */
import cbj from 'cbj';
import server from 'configbox/server';

const CONTROLLER = 'admineditorimages';

/** Extensions the server accepts - see ConfigboxEditorImageHelper::ACCEPTED_FORMATS. */
const ACCEPTED_FILE_TYPES = 'jpeg,jpg,png,webp';

/** TinyMCE's UI skin per admin colour scheme - both ship in the vendored tinymce's skins/ui. */
const SKINS = {light: 'oxide', dark: 'oxide-dark'};

/**
 * @exports configbox/htmleditor
 */
const htmleditor = {

	/**
	 * Boots TinyMCE on every not-yet-initialised HTML editor inside a view.
	 *
	 * @param {jQuery} view
	 */
	initEach: function(view) {

		const targets = view.find('.kenedo-html-editor.not-initialized');

		if (targets.length === 0) {
			return;
		}

		cbrequire(['tinyMCE'], function(tinyMCE) {

			try {

				targets.each(function() {

					cbj(this).removeClass('not-initialized');

					tinyMCE.init(htmleditor.getConfig(this));

				});

			}
			catch (error) {
				window.console.log('Init of TinyMCE failed. Error message was ' + error);
			}

		});

	},

	/**
	 * The TinyMCE configuration for one editor.
	 *
	 * @param {Element} element The textarea to turn into an editor.
	 * @returns {Object}
	 */
	getConfig: function(element) {

		const scheme = htmleditor.getColorScheme(element);

		// The editor's menus and dialogs in the person's language, where a language pack exists
		// (see ConfigboxViewHelper::getTinyMceLanguage) - else TinyMCE's English.
		const language = server.config.tinyMceLanguage?.code ? {
			language: server.config.tinyMceLanguage.code,
			...(server.config.tinyMceLanguage.url ? {language_url: server.config.tinyMceLanguage.url} : {}),
		} : {};

		return {
			...language,

			convert_urls: false,
			document_base_url: server.config.urlBase,
			base_url: server.config.urlTinyMceBase,
			suffix: (server.config.useMinifiedJs === true) ? '.min' : '',
			target: element,
			setup: function(editor) {
				htmleditor.keepUntouchedText(editor);
				htmleditor.tellChanges(editor);
			},

			// The chrome follows the scheme, the editing area stays white (see the top of this file).
			// A skin brings in-content CSS of its own as well - selection outlines, anchor markers -
			// and oxide-dark's is made for a dark area: it blends a selected table cell with
			// `lighten`, which on white washes the cell's text out. So in dark the light skin's
			// in-content CSS goes in after it; content_css loads after the skin's, and the same
			// selectors win.
			skin: SKINS[scheme],
			content_css: (scheme === 'dark') ? ['default', server.config.urlTinyMceBase + 'skins/ui/oxide/content.min.css'] : 'default',

			plugins: "advlist code autolink link image lists charmap preview anchor pagebreak searchreplace visualblocks visualchars code fullscreen nonbreaking table directionality emoticons",

			template_external_list_url: "js/template_list.js",
			external_link_list_url: "js/link_list.js",
			external_image_list_url: "js/image_list.js",
			media_external_list_url: "js/media_list.js",

			// Upload as soon as an image lands in the editor rather than at save time, so the
			// operator sees a failure while they still remember what they dropped.
			automatic_uploads: true,
			images_upload_handler: htmleditor.uploadImage,
			images_file_types: ACCEPTED_FILE_TYPES,
			images_reuse_filename: false,
			paste_data_images: true,
			image_caption: false,

			// A dropped PDF or zip would otherwise be inserted as a dead link to a blob URL.
			block_unsupported_drop: true,

			style_formats: [
				{title: 'Headers', items: [
						{title: 'Header 1', format: 'h1'},
						{title: 'Header 2', format: 'h2'},
						{title: 'Header 3', format: 'h3'},
						{title: 'Header 4', format: 'h4'},
						{title: 'Header 5', format: 'h5'},
						{title: 'Header 6', format: 'h6'}
					]},
				{title: 'Inline', items: [
						{title: 'Bold', icon: 'bold', format: 'bold'},
						{title: 'Italic', icon: 'italic', format: 'italic'},
						{title: 'Underline', icon: 'underline', format: 'underline'},
						{title: 'Strikethrough', icon: 'strikethrough', format: 'strikethrough'},
						{title: 'Superscript', icon: 'superscript', format: 'superscript'},
						{title: 'Subscript', icon: 'subscript', format: 'subscript'},
						{title: 'Code', icon: 'code', format: 'code'}
					]},
				{title: 'Blocks', items: [
						{title: 'Paragraph', format: 'p'},
						{title: 'Blockquote', format: 'blockquote'},
						{title: 'Div', format: 'div'},
						{title: 'Pre', format: 'pre'}
					]},
				{title: 'Alignment', items: [
						{title: 'Left', icon: 'alignleft', format: 'alignleft'},
						{title: 'Center', icon: 'aligncenter', format: 'aligncenter'},
						{title: 'Right', icon: 'alignright', format: 'alignright'},
						{title: 'Justify', icon: 'alignjustify', format: 'alignjustify'}
					]},
				{title: 'Others', items: [
						{title: 'Custom 1', selector: 'p', classes: 'custom-1'},
						{title: 'Custom 2', selector: 'p', classes: 'custom-2'},
						{title: 'Custom 3', selector: 'p', classes: 'custom-3'},
						{title: 'Custom 4', selector: 'p', classes: 'custom-4'}
					]}
			]

		};

	},

	/**
	 * A text area hears of typing by its 'input' event, an editor over it has events of its own. They are passed on as
	 * `cbx:editor-input`, bubbling, on the text area: read the text with getText().
	 *
	 * @param {Object} editor
	 */
	tellChanges: function(editor) {
		editor.on('input change undo redo', function() {
			editor.getElement().dispatchEvent(new CustomEvent('cbx:editor-input', {bubbles: true}));
		});
	},

	/**
	 * @param {HTMLInputElement|HTMLTextAreaElement} field
	 * @returns {?Object} The editor over a text area, once it can be used
	 */
	getEditor: function(field) {
		const editor = window.tinymce?.get(field.id);
		return (editor?.initialized === true && editor.getElement() === field) ? editor : null;
	},

	/**
	 * What stands in a field now, whether an editor is over it or not.
	 *
	 * @param {HTMLInputElement|HTMLTextAreaElement} field
	 * @returns {string}
	 */
	getText: function(field) {
		return htmleditor.getEditor(field)?.getContent() ?? field.value;
	},

	/**
	 * Writes into a field, and into the editor over it. Fires 'input' and 'change' like a person's typing.
	 *
	 * @param {HTMLInputElement|HTMLTextAreaElement} field
	 * @param {string} text
	 */
	setText: function(field, text) {
		field.value = text;
		const editor = htmleditor.getEditor(field);
		if (editor) {
			editor.undoManager.transact(function() {
				editor.setContent(text);
			});
			editor.save();
		}
		field.dispatchEvent(new Event('input', {bubbles: true}));
		field.dispatchEvent(new Event('change', {bubbles: true}));
	},

	/**
	 * A text nobody touched goes back into its field the way it came. TinyMCE rewrites what it is given - a plain
	 * description comes back as "<p>...</p>" - so saving a record used to change its texts in every language.
	 *
	 * @param {Object} editor
	 */
	keepUntouchedText: function(editor) {

		const given = editor.getElement().value;
		let untouched = null;

		editor.on('init', function() {
			untouched = editor.getContent({save: true});
		});

		// What SaveContent is given is a copy, so the text has to be put back where it is read for saving.
		editor.on('GetContent', function(event) {
			if (event.save && untouched !== null && event.content === untouched) {
				event.content = given;
			}
		});

	},

	/**
	 * The colour scheme an editor's textarea sits in, resolved the way the admin CSS resolves it:
	 * the nearest data-bs-theme stamp (KenedoView stamps the view wrapper, the host may stamp
	 * <html>). Unstamped means 'auto', where admin-theme.css follows prefers-color-scheme - but only
	 * where that stylesheet is on the page at all, which its --cb-* tokens tell. Without it (the
	 * storefront) the page is light whatever the OS prefers, and so is the editor.
	 *
	 * @param {Element} element
	 * @returns {string} 'light' | 'dark'
	 */
	getColorScheme: function(element) {

		const stamp = element.closest('[data-bs-theme]')?.getAttribute('data-bs-theme');

		if (stamp === 'light' || stamp === 'dark') {
			return stamp;
		}

		const adminThemed = window.getComputedStyle(element).getPropertyValue('--cb-text') !== '';

		return (adminThemed && window.matchMedia('(prefers-color-scheme: dark)').matches) ? 'dark' : 'light';

	},

	/**
	 * Brings every ConfigBox editor on the page into the colour scheme it now sits in, after a
	 * switch made without a reload (configbox/admin dispatches cbx:color-scheme-change for it).
	 *
	 * TinyMCE has no way to change the skin of a running editor, so an editor whose skin no longer
	 * matches is removed and initialised again on the same textarea. remove() writes the content
	 * back into the textarea first, so nothing typed is lost; the undo history is - a fair price for
	 * a switch someone makes once in a while, and cheaper than a white toolbar until the next load.
	 */
	reskinAll: function() {

		cbrequire(['tinyMCE'], function(tinyMCE) {

			tinyMCE.get()
				.filter(function(editor) {
					// Only the editors this module made - never one a host or another extension runs.
					return editor.getElement()?.classList.contains('kenedo-html-editor') === true;
				})
				.forEach(function(editor) {
					htmleditor.reskin(tinyMCE, editor);
				});

		});

	},

	/**
	 * @param {Object} tinyMCE
	 * @param {Object} editor
	 */
	reskin: async function(tinyMCE, editor) {

		// Still booting, with the skin its config named - look again once it is up.
		if (editor.initialized !== true) {
			editor.once('init', function() {
				htmleditor.reskin(tinyMCE, editor);
			});
			return;
		}

		const element = editor.getElement();

		const skinMatches = function() {
			return editor.options.get('skin') === SKINS[htmleditor.getColorScheme(element)];
		};

		if (skinMatches()) {
			return;
		}

		// An image dropped a moment ago is still on a blob: URL until its upload lands, and a blob
		// URL does not survive the round trip through the textarea. Let it finish first, as the
		// form save does (kenedo.js); a failed upload has already said so in the editor.
		try {
			await editor.uploadImages();
		}
		catch (error) {
			window.console.log('Image upload before the editor re-skin failed: ' + error);
		}

		// While the upload ran, a second switch may have re-created this editor already, or
		// switched the page back to the scheme it was made for.
		if (editor.removed || skinMatches()) {
			return;
		}

		editor.remove();
		tinyMCE.init(htmleditor.getConfig(element));

	},

	/**
	 * Posts one image to the endpoint and resolves with the URL to link.
	 *
	 * This is TinyMCE 6's images_upload_handler contract - resolve with the URL, or reject. A
	 * rejection carrying `remove: true` takes the placeholder back out of the content, which is
	 * what we want for every refusal here: the image is not going to become valid by leaving a
	 * broken blob in the text.
	 *
	 * Written with XMLHttpRequest rather than through configbox/server because this needs two
	 * things that helper does not do - a multipart body, and upload progress events to drive
	 * TinyMCE's progress bar.
	 *
	 * @param {Object} blobInfo TinyMCE's blob wrapper - blob() and filename().
	 * @param {Function} progress Called with 0-100.
	 * @returns {Promise<string>} The URL for the img src.
	 */
	uploadImage: function(blobInfo, progress) {

		return new Promise(function(resolve, reject) {

			const payload = new FormData();

			payload.append('file', blobInfo.blob(), blobInfo.filename());

			// Sent in the body as well as in the endpoint URL: with SEF off, server.endpointUrl
			// falls back to the plain XHR URL and the routing has to travel in the request data.
			payload.append('option', 'com_configbox');
			payload.append('controller', CONTROLLER);
			payload.append('task', 'upload');
			payload.append('output_mode', 'view_only');
			// Uploading changes something: the task asks for the session's form token (KenedoController request guards).
			payload.append('cb_form_token', server.config.formToken || '');

			const xhr = new XMLHttpRequest();

			xhr.open('POST', server.endpointUrl(CONTROLLER, 'upload'));
			xhr.withCredentials = true;

			xhr.upload.onprogress = function(e) {
				if (e.lengthComputable) {
					progress(Math.round((e.loaded / e.total) * 100));
				}
			};

			xhr.onerror = function() {
				// No response at all - the network, not the file. Worth retrying, so the
				// placeholder stays put.
				reject({message: 'The image could not be sent to the server.', remove: false});
			};

			xhr.onload = function() {

				const body = htmleditor.parseResponse(xhr.responseText);

				if (xhr.status < 200 || xhr.status >= 300) {
					reject({message: htmleditor.getErrorMessage(body, xhr.status), remove: true});
					return;
				}

				const location = body?.data?.location;

				if (!location) {
					reject({message: 'The server stored the image but did not say where.', remove: true});
					return;
				}

				resolve(location);

			};

			xhr.send(payload);

		});

	},

	/**
	 * @param {string} text
	 * @returns {?Object} Null when the response was not JSON at all - a host error page, say.
	 */
	parseResponse: function(text) {

		try {
			return JSON.parse(text);
		}
		catch (error) {
			return null;
		}

	},

	/**
	 * The reason to show in the editor's error bar.
	 *
	 * A refusal from the endpoint arrives as RFC 9457 problem details, whose `detail` is written
	 * for exactly this - it tells the operator what to do differently. Anything else gets a
	 * generic line plus the status, which is at least something to search the log for.
	 *
	 * @param {?Object} body
	 * @param {number} status
	 * @returns {string}
	 */
	getErrorMessage: function(body, status) {
		return body?.detail || ('The image could not be stored. The server answered with status ' + status + '.');
	}

};

// Bound once per page: an AMD module's factory runs once, however many views require it.
document.addEventListener('cbx:color-scheme-change', function() {
	htmleditor.reskinAll();
});

export default htmleditor;
