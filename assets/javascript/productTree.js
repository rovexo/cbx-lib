/**
 * @module configbox/productTree
 */
define(['configbox/server','kenedo', 'cbj', 'cbj.ui', 'configbox/tomselect'], function(server, kenedo, cbj, cbjUi, tomselect) {
	"use strict";

	/**
	 * @exports configbox/productTree
	 */
	var module = {

		initProductTreeOnce: function () {

			// Product list filter: Changes reload the
			cbj(document).on('change', '.view-adminproducttree #product_tree_list_id', function() {

				var listId = cbj(this).val();
				var url = cbj(this).closest('.view-adminproducttree').find('.cb-tree-product-list').data('update-url');

				cbj(this).closest('.cb-tree-wrapper').load(url, {list_id: listId}, function(msg, textStatus) {

					if (textStatus === 'error') {
						window.alert('System Error!');
						return;
					}

					cbj(document).trigger('cbViewInjected');

				});

			});

			cbj(document).on('keyup', '.view-adminproducttree #product-tree-title', function() {

				var searchText = cbj(this).val().toLowerCase();

				cbj('.cb-tree-product-edit').each(function() {

					var title = cbj(this).text().toLowerCase();

					if (title.indexOf(searchText) === -1) {
						cbj(this).closest('.cb-tree-product').hide();
					}
					else {
						cbj(this).closest('.cb-tree-product').show();
					}

				});

			});

			// Tree toggles for the product tree
			cbj(document).on('click', '.view-adminproducttree .cb-tree-trigger', function() {

				if (cbj(this).is('.trigger-opened')) {
					cbj(this).removeClass('trigger-opened');
					cbj(this).siblings('.cb-tree-sublist').removeClass('cb-tree-open');
				}
				else {
					cbj(this).addClass('trigger-opened');
					cbj(this).siblings('.cb-tree-sublist').addClass('cb-tree-open');
				}

			});

			// Mark the last product tree item that has been clicked
			cbj(document).on('click', '.view-adminproducttree .cb-tree-edit-link, .view-adminproducttree .cb-tree-add-link', function() {
				cbj(this).closest('.view-adminproducttree').find('.active').removeClass('active');
				cbj(this).closest('li').addClass('active');
			});

			// Opening a product, page or question also opens its node, so its next level shows beside
			// the edit screen. A node already open stays open.
			cbj(document).on('click', '.view-adminproducttree .cb-tree-edit-link', function() {
				const trigger = cbj(this).siblings('.cb-tree-trigger');
				// Clicking the toggle (not just adding its classes) also runs its one-time sortable set-up.
				if (trigger.is('.cb-tree-has-children') && !trigger.is('.trigger-opened')) {
					trigger.trigger('click');
				}
			});

			cbj(document).on('click', '.view-adminproducttree .trigger-copy', function() {

				var controller = cbj(this).data('controller');
				var id = cbj(this).data('id');
				var shortName = cbj(this).data('short-name');

				cbrequire(['configbox/server'], function(server) {

					server.makeRequest(controller, 'copy', {id: id})

						.fail(function(jqXhr) {
							let messages = [];
							try {
								const problem = JSON.parse(jqXhr.responseText);
								cbj.each(problem.errors || [], function(i, entry) {
									messages.push((entry && entry.message) ? entry.message : String(entry));
								});
							}
							catch (e) { /* fall through to the generic message */ }
							window.alert(messages.length ? messages.join("\n") : 'Copying failed.');
						})

						.done(function(response) {

							// copy is migrated: a 2xx means it happened, and the payload is under `data`.
							// A failure now arrives in .fail() below, not here.
							if (response.data && response.data.redirectUrl) {
								kenedo.loadSubview(response.data.redirectUrl);
							}

							// Get the URL for product tree updates
							var url = cbj('.view-adminproducttree .cb-tree-product-list').data('update-url');

							// Get the currently opened nodes in the tree and make it query string ready json
							var treeIds = encodeURIComponent(JSON.stringify( module.getOpenProductTreeBranchIds() ));

							// Add the info to the url (only_product_id is there to get only the tree data of a single product)
							url += '&open_branch_ids=' + treeIds;

							cbj('.cb-tree-wrapper').load(url, function() {

								cbj(document).trigger('cbViewInjected');

								// Mark the new recorded as active one
								cbj(this).closest('.view-adminproducttree').find('.active').removeClass('active');
								// Under `data`, like redirectUrl above: copy answers with the {data, meta} envelope.
								const selector = '#' + shortName + '-' + response.data.newId;
								cbj(this).closest('.view-adminproducttree').find(selector).addClass('active');

							});


						});

				});

			});

			cbj(document).on('click', '.view-adminproducttree .trigger-remove', function() {

				var btn = cbj(this);

				if (btn.hasClass('processing')) {
					return;
				}

				btn.addClass('processing');

				var removalListItem = cbj(this).closest('li');

				// Do the XHR request
				cbj.ajax({

					url: btn.data('url'),
					// Deleting answers a POST with the form token only (KenedoController request guards);
					// configbox/server's prefilter adds the token to every POST.
					type: 'post',
					dataType: 'json',

					// delete is a migrated endpoint: a 2xx means it happened, a 4xx means it did not.
					// Reading `data.success === false` here used to be the check - it must not come back,
					// because the field is gone and `undefined === false` is falsy, which would remove the
					// row from the tree for a delete the server had refused.
					success: function(data) {
						btn.removeClass('processing');
						removalListItem.remove();
					},

					error: function(xhr, textStatus, errorThrown) {
						btn.removeClass('processing');

						let messages = [];

						try {
							const problem = JSON.parse(xhr.responseText);
							cbj.each(problem.errors || [], function(i, entry) {
								messages.push((entry && entry.message) ? entry.message : String(entry));
							});
							if (messages.length === 0 && problem.detail) {
								messages.push(problem.detail);
							}
						}
						catch (e) {
							console.warn('Could not parse the problem response', xhr.responseText, e);
						}

						// The row stays: the record was not deleted.
						window.alert(messages.length ? messages.join("\n") : (textStatus + ' ' + errorThrown));
					},

					always: function() {
						btn.removeClass('processing');
					}

				});

			});

			// Refresh the tree after any successful save, so a record edited in a form shows up here.
			// This used to listen for cbFormTaskResponseReceivedGlobal and parse the raw response.
			kenedo.registerAfterFormSave(function(form, task, response) {

				const viewName = form.data('view');
				const record = response.data.record || {};
				const recordType = String(viewName).replace('admin', '');

				let recordId = response.data.id;
				let productId;
				let isProductInsert = false;

				if (viewName === 'adminproduct') {
					productId = response.data.id;
					recordId = productId;
					isProductInsert = response.data.wasInsert;
				}

				// The record's own columns live under data.record now; data itself carries id/wasInsert.
				if (viewName === 'adminpage') {
					productId = record.product_id;
				}

				// The question form's view is 'adminquestion' (the pre-CB4 'adminelement' is gone —
				// matching the old name here is what silently stopped the tree from refreshing on
				// question saves). The question's page tells us which product node to reload.
				if (viewName === 'adminquestion') {
					productId = cbj('.view-adminproducttree')
						.find('#page-' + record.page_id)
						.closest('.cb-tree-product')
						.attr('id').replace('product-', '');
				}

				// Answers appear in the tree too; resolve their product through their question's node.
				if (viewName === 'adminanswer') {
					productId = cbj('.view-adminproducttree')
						.find('#question-' + record.question_id)
						.closest('.cb-tree-product')
						.attr('id').replace('product-', '');
				}

				// A form outside the tree's world (settings, customers, …) resolves no product; a
				// refresh with productId undefined would load '#product-undefined' into nothing.
				if (viewName !== 'adminproduct' && !productId) {
					return;
				}

				module.refreshProductTree(recordId, recordType, productId, isProductInsert);

			});

		},

		initProductTreeEach: function () {

			{ const el = document.getElementById('product_tree_list_id'); if (el) { tomselect.enhance(el); } }

			module.makeTreeSortable();
		},


		makeTreeSortable : function () {
			// For performance reasons we initialise the sortables only after the user opens a branch
			var settings = {

				placeholder: "ui-state-highlight",
				items: ">li:not(.cb-tree-add)",
				update: function () {

					var list = cbj(this);
					var items = list.sortable('toArray');

					list.sortable('disable');

					var controller = '';
					var key = '';

					if (list.is('.cb-tree-page-list')) {
						controller = 'adminpages';
						key = 'page-';
					}
					if (list.is('.cb-tree-question-list')) {
						controller = 'adminquestions';
						key = 'question-';
					}
					if (list.is('.cb-tree-answer-list')) {
						controller = 'adminanswers';
						key = 'answer-';
					}

					var position = 10;

					var updates = {};
					for (var i in items) {
						if (items.hasOwnProperty(i)) {
							if (items[i].indexOf(key) !== -1) {
								var recordId = items[i].replace(key, '');
								updates[recordId] = position;
								position += 10;
							}
						}
					}

					var data = {
						updates: JSON.stringify(updates)
					};

					server.makeRequest(controller, 'storeOrdering', data)
						.done(function() {
							list.sortable('enable');
						});

				}
			};

			cbj('.cb-tree-trigger.cb-tree-product-title').one('click', function() {
				var list = cbj(this).closest('li').find('.cb-tree-page-list');
				window.setTimeout(function() {
					list.sortable(settings).disableSelection();
				}, 100);
			});

			cbj('.cb-tree-trigger.cb-tree-page-title').one('click', function() {
				var list = cbj(this).closest('li').find('.cb-tree-question-list');
				window.setTimeout(function() {
					list.sortable(settings).disableSelection();
				}, 100);
			});

			// When the user saves a product/page/question, part of the tree gets refreshed. Here we init the
			// lists in the opened branches
			cbj('.view-adminproducttree .cb-tree-open').sortable(settings).disableSelection();

		},


		/**
		 * Make the product tree (product tree structure in the backend) refresh. Careful - refreshes a part of the tree,
		 * namely the product node that had a change.
		 * The method expects a kenedo-form with the usual data on the page.
		 */
		refreshProductTree: function(recordId, recordType, productId, isProductInsert) {

			// No product tree, no refresh
			if (cbj('.view-adminproducttree').length === 0) {
				return;
			}

			// Get the URL for product tree updates
			var url = cbj('.view-adminproducttree .cb-tree-product-list').data('update-url');

			// Get the currently opened nodes in the tree and make it query string ready json
			var treeIds = encodeURIComponent(JSON.stringify( this.getOpenProductTreeBranchIds() ));

			// Append & or ? and the params later because we take it easy
			url += (url.indexOf('?') === -1) ? '?' : '&';

			// Add the info to the url (only_product_id is there to get only the tree data of a single product)
			url += 'open_branch_ids='+treeIds+'&only_product_id='+productId;

			// On new products, add a list item so that reloading later is less complicated
			if (isProductInsert) {
				cbj('.view-adminproducttree .cb-tree-product-list .cb-tree-product.cb-tree-add').before('<li class="cb-tree-product" id="product-'+productId+'"></li>');
			}

			// Now load the view (insert only part of it)
			cbj('#product-' + productId).load(url + ' #product-' + productId + '>div', function() {

				// Run ready functions on the whole view (works out great luckily)

				// Remove any 'active' CSS classes (they mark the currently selected item in the tree)
				cbj('.view-adminproducttree .active').removeClass('active');

				// Mark the right item
				cbj('#'+recordType+'-' + recordId).addClass('active');

				module.makeTreeSortable();

			});

		},

		/**
		 * Re-reads the whole sidebar tree from the server and opens exactly the branches asked for.
		 *
		 * WHY A RELOAD AND NOT A CLASS TOGGLE. The tree in the left-hand menu is rendered once, when
		 * the page loads. A product the authoring assistant has just built is not in it, and neither
		 * is a page it added to a product that was - so toggling classes would open a branch that
		 * does not contain what it is meant to show. The reload is the refresh.
		 *
		 * `open` is the WHOLE answer, not an addition: the view renders the branches it is given and
		 * nothing else, so naming one closes the others. Pass null to keep whatever is open now,
		 * which is the plain "read it again" case.
		 *
		 * The wrapper is reloaded entire, WITHOUT only_product_id - that parameter narrows the tree
		 * to one product, which is right for the single-node refresh refreshProductTree() does and
		 * quite wrong here: it would leave the admin's menu holding one product.
		 *
		 * @param {{products: Array, pages: Array, questions: Array}|null} open Branches to open, or
		 *        null to keep the current ones
		 * @param {String} [activeType] product|page|question|answer - the node to mark as selected
		 * @param {Number} [activeId]
		 * @returns {boolean} Whether there was a tree to reload at all
		 */
		reloadTree: function(open, activeType, activeId) {

			const list = cbj('.view-adminproducttree .cb-tree-product-list');

			if (list.length === 0) {
				return false;
			}

			const branches = open || module.getOpenProductTreeBranchIds();

			let url = list.data('update-url');
			url += (url.indexOf('?') === -1) ? '?' : '&';
			url += 'open_branch_ids=' + encodeURIComponent(JSON.stringify(branches));

			cbj('.cb-tree-wrapper').load(url, function() {

				// The view's own init runs on the injected markup - without this the new nodes have
				// no handlers and the tree is a picture of a tree.
				cbj(document).trigger('cbViewInjected');

				if (activeType && activeId) {
					const view = cbj(this).closest('.view-adminproducttree');
					view.find('.active').removeClass('active');
					view.find('#' + activeType + '-' + activeId).addClass('active');
				}

				module.makeTreeSortable();

			});

			return true;

		},

		/**
		 * Returns an object with the ids of currently open nodes in the product tree (admin area left side at 'Products')
		 *
		 * @returns {{products: Array, pages: Array, questions: Array}}
		 */
		getOpenProductTreeBranchIds: function() {

			var treeData = {
				products 	: [],
				pages		: [],
				questions	: []
			};

			cbj('.cb-tree-trigger').each(function(i,item){
				if (cbj(item).is('.trigger-opened')) {

					var id = cbj(this).attr('id');

					if (id) {
						if (id.indexOf('product-trigger') !== -1) {
							treeData.products.push(id.replace('product-trigger-',''));
						}
						if (id.indexOf('page-trigger') !== -1) {
							treeData.pages.push(id.replace('page-trigger-',''));
						}
						if (id.indexOf('question-trigger') !== -1) {
							treeData.questions.push(id.replace('question-trigger-',''));
						}
					}
				}
			});

			return treeData;

		}

	};

	return module;

});
