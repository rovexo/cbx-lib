/**
 * @module configbox/postinstall
 */
define(['cbj', 'configbox/server','configbox/tomselect'], function(cbj, server, tomselect) {
	"use strict";

	/**
	 * @exports configbox/postinstall
	 */
	var module = {

		goToStep: function(step) {

			var url = window.location.href;
			var mark = (url.indexOf('?') === -1) ? '?' : '&';

			if (url.indexOf('step=') === -1) {
				url = window.location.href + mark + 'step=' + step;
			}
			else {
				url = url.replace(/step=([^&]*)/, 'step=' + step);
			}

			window.history.pushState({step:step}, window.document.title, url);

			cbj('.cube').attr('id', 'step-' + step);

		},

		initPostInstall: function() {

			// Set state data for current step
			window.history.replaceState({step: cbj('.cube').attr('id').replace('step-', '')}, window.document.title, window.location.href);

			cbj('.chosen-select').each(function(){ tomselect.enhance(this); });

			window.addEventListener('popstate', function(event) {
				if (typeof(event.state) !== 'undefined' && event.state.step) {
					cbj('.cube').attr('id', 'step-' + event.state.step);
				}
			});


			cbj(document).on('click', '.trigger-store-license-key', function() {

				var step = cbj(this).closest('.cube-step');
				var currentStep = step.data('step');

				var data = {
					licenseKey: step.find('#licenseKey').val()
				};

				var dataOk = true;
				// A stored key is never put into the page: an empty field keeps it.
				const keyStored = step.find('#licenseKey').data('key-stored') === 1;
				cbj.each(data, function(id, item) {
					if (item.trim() === '' && !(id === 'licenseKey' && keyStored)) {
						dataOk = false;
						step.find('#' + id).closest('.form-group').addClass('has-error');
					}
				});

				if (dataOk === false) {
					return;
				}

				step.find('.has-error').removeClass('has-error');

				module.goToStep(cbj(this).data('next-step'));

				server.request('adminpostinstall', 'storeLicenseKey', data)

					// server.request() is a native Promise, not a jQuery Deferred: it RESOLVES for every
					// HTTP status (a 422 is an answer) and rejects only when the request never completed.
					.then(function(response) {

						step.find('.has-error').removeClass('has-error');
						step.find('.validation-placeholder').each(function() {
							cbj(this).text('');
						});

						// The status is the outcome now, and validation issues arrive as
						// {field, code, message} objects rather than an id => text map.
						if (!response.ok) {

							module.goToStep(currentStep);

							cbj.each(response.validationIssues, function(i, issue) {
								const group = step.find('#' + issue.field).closest('.form-group');
								group.addClass('has-error');
								group.find('.validation-placeholder').text(issue.message);
							});

							if (response.validationIssues.length === 0 && response.errors.length !== 0) {
								window.alert(response.errors.join("\n"));
							}

						}

					})

					.catch(function() {
						window.alert(cbj('.view-adminpostinstall').data('text-error') || 'Something went wrong. Please try again, or contact CBCRV LLC if it keeps happening.');
					});

			});


			cbj(document).on('click', '.trigger-store-shop-data', function() {

				var step = cbj(this).closest('.cube-step');
				var currentStep = step.data('step');

				var data = {
					shopName: step.find('#shopName').val(),
					shopWebsite: step.find('#shopWebsite').val(),
					email: step.find('#email').val()
				};

				var dataOk = true;
				cbj.each(data, function(id, item) {
					if (item.trim() === '') {
						dataOk = false;
						step.find('#' + id).closest('.form-group').addClass('has-error');
					}
				});

				if (dataOk === false) {
					return;
				}

				step.find('.has-error').removeClass('has-error');

				module.goToStep(cbj(this).data('next-step'));

				server.request('adminpostinstall', 'storeShopData', data)

					// server.request() is a native Promise, not a jQuery Deferred: it RESOLVES for every
					// HTTP status (a 422 is an answer) and rejects only when the request never completed.
					.then(function(response) {

						step.find('.has-error').removeClass('has-error');
						step.find('.validation-placeholder').each(function() {
							cbj(this).text('');
						});

						// The status is the outcome now, and validation issues arrive as
						// {field, code, message} objects rather than an id => text map.
						if (!response.ok) {

							module.goToStep(currentStep);

							cbj.each(response.validationIssues, function(i, issue) {
								const group = step.find('#' + issue.field).closest('.form-group');
								group.addClass('has-error');
								group.find('.validation-placeholder').text(issue.message);
							});

							if (response.validationIssues.length === 0 && response.errors.length !== 0) {
								window.alert(response.errors.join("\n"));
							}

						}

					})

					.catch(function() {
						window.alert(cbj('.view-adminpostinstall').data('text-error') || 'Something went wrong. Please try again, or contact CBCRV LLC if it keeps happening.');
					});

			});

			cbj(document).on('click', '.trigger-store-vat-data', function() {

				var step = cbj(this).closest('.cube-step');
				var currentStep = step.data('step');

				var data = {
					taxRate: step.find('#taxRate').val(),
					countryId: step.find('#countryId').val(),
					taxMode: step.find('#taxMode').val()
				};

				step.find('.has-error').removeClass('has-error');

				module.goToStep(cbj(this).data('next-step'));

				server.request('adminpostinstall', 'storeTaxData', data)

					// server.request() is a native Promise, not a jQuery Deferred: it RESOLVES for every
					// HTTP status (a 422 is an answer) and rejects only when the request never completed.
					.then(function(response) {

						step.find('.has-error').removeClass('has-error');
						step.find('.validation-placeholder').each(function() {
							cbj(this).text('');
						});

						// The status is the outcome now, and validation issues arrive as
						// {field, code, message} objects rather than an id => text map.
						if (!response.ok) {

							module.goToStep(currentStep);

							cbj.each(response.validationIssues, function(i, issue) {
								const group = step.find('#' + issue.field).closest('.form-group');
								group.addClass('has-error');
								group.find('.validation-placeholder').text(issue.message);
							});

							if (response.validationIssues.length === 0 && response.errors.length !== 0) {
								window.alert(response.errors.join("\n"));
							}

						}

					})

					.catch(function() {
						window.alert(cbj('.view-adminpostinstall').data('text-error') || 'Something went wrong. Please try again, or contact CBCRV LLC if it keeps happening.');
					});

			});


			cbj(document).on('click', '.trigger-store-languages', function() {

				var step = cbj(this).closest('.cube-step');
				var currentStep = step.data('step');

				var data = {
					languageTags: step.find('#languageTags').val()
				};

				step.find('.has-error').removeClass('has-error');

				module.goToStep(cbj(this).data('next-step'));

				server.request('adminpostinstall', 'storeLanguageTags', data)

					// server.request() is a native Promise, not a jQuery Deferred: it RESOLVES for every
					// HTTP status (a 422 is an answer) and rejects only when the request never completed.
					.then(function(response) {

						step.find('.has-error').removeClass('has-error');
						step.find('.validation-placeholder').each(function() {
							cbj(this).text('');
						});

						// The status is the outcome now, and validation issues arrive as
						// {field, code, message} objects rather than an id => text map.
						if (!response.ok) {

							module.goToStep(currentStep);

							cbj.each(response.validationIssues, function(i, issue) {
								const group = step.find('#' + issue.field).closest('.form-group');
								group.addClass('has-error');
								group.find('.validation-placeholder').text(issue.message);
							});

							if (response.validationIssues.length === 0 && response.errors.length !== 0) {
								window.alert(response.errors.join("\n"));
							}

						}

					})

					.catch(function() {
						window.alert(cbj('.view-adminpostinstall').data('text-error') || 'Something went wrong. Please try again, or contact CBCRV LLC if it keeps happening.');
					});

			});

			cbj(document).on('click', '.trigger-store-currencies', function() {


				var step = cbj(this).closest('.cube-step');
				var currentStep = step.data('step');

				var data = {
					baseCurrencyTitle: step.find('#baseCurrencyTitle').val(),
					baseCurrencySymbol: step.find('#baseCurrencySymbol').val(),
					baseCurrencyCode: step.find('#baseCurrencyCode').val(),
					currencies: []
				};

				step.find('.currencies .row').each(function() {
					var currency = {
						id: cbj(this).data('currency-id'),
						title: cbj(this).find('.currency-title').val(),
						symbol: cbj(this).find('.currency-symbol').val(),
						code: cbj(this).find('.currency-code').val(),
						multiplier: cbj(this).find('.currency-multiplier').val()
					};
					data.currencies.push(currency);
				});

				step.find('.has-error').removeClass('has-error');

				module.goToStep(cbj(this).data('next-step'));

				server.request('adminpostinstall', 'storeCurrencies', data)

					// server.request() is a native Promise, not a jQuery Deferred: it RESOLVES for every
					// HTTP status (a 422 is an answer) and rejects only when the request never completed.
					.then(function(response) {

						step.find('.has-error').removeClass('has-error');
						step.find('.validation-placeholder').each(function() {
							cbj(this).text('');
						});

						// The status is the outcome now; issues are {field, code, message} objects.
						if (!response.ok) {

							module.goToStep(currentStep);

							cbj.each(response.validationIssues, function(i, issue) {
								step.find('.validation-placeholder').append('<div>' + issue.message + '</div>');
							});

							cbj.each(response.errors, function(i, message) {
								step.find('.validation-placeholder').append('<div>' + message + '</div>');
							});

						}

					})

					.catch(function() {
						window.alert(cbj('.view-adminpostinstall').data('text-error') || 'Something went wrong. Please try again, or contact CBCRV LLC if it keeps happening.');
					});


			});

			cbj(document).on('click', '.trigger-finish-postinstall', function() {

				// "Continue with the setup assistant" names its own target; "Finish" goes to the dashboard.
				const urlDashboard = cbj(this).data('url') || cbj(this).closest('.view-adminpostinstall').data('url-dashboard');

				cbj('.cube').addClass('fallen');

				window.setTimeout(function() {
					cbj('.view-adminpostinstall').remove();
					window.location.href = urlDashboard;
				}, 1000);


			});

			cbj(document).on('click', '.trigger-add-currency', function() {

				var html = cbj('.blueprint-currency').html();

				cbj('.currencies').append(html);
				cbj('.currencies .row').last().find('.currency-name').focus();

			});


			cbj(document).on('click', '.trigger-remove-currency', function() {
				cbj(this).closest('.row').remove();
			});
			
		}

	};

	return module;

});
