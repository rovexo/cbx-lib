/**
 * "How to use the API" on the API keys screens (views/adminapitokens/tmpl/usage.php): the Copy buttons
 * next to the API's addresses and the example. Each copies its data-copy text and says "Copied" for a
 * moment.
 */
define(['cbj'], (cbj) => {

	const module = {

		initApiUsageOnce() {
			cbj(document).on('click', '.cb-api-usage-copy', module.onCopy);
		},

		async onCopy(event) {
			const button = event.currentTarget;
			const text = button.dataset.copy ?? '';
			try {
				await navigator.clipboard.writeText(text);
			}
			catch (e) {
				// No clipboard API (a page not served over HTTPS): copy through a selected field.
				const field = document.createElement('textarea');
				field.value = text;
				document.body.appendChild(field);
				field.select();
				document.execCommand('copy');
				field.remove();
			}
			const label = button.textContent;
			button.textContent = button.dataset.copied ?? label;
			button.classList.add('cb-api-usage-copied');
			setTimeout(() => {
				button.textContent = label;
				button.classList.remove('cb-api-usage-copied');
			}, 1500);
		},

	};

	return module;
});
