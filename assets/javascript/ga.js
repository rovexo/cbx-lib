/* global define */

/**
 * @module configbox/ga
 * @deprecated 4.1 Use configbox/tracking. This one only hands the calls of older customizations on to it.
 */
define(['configbox/tracking'], function(tracking) {

	'use strict';

	const forward = function(name) {
		return function(data, callback) {
			const list = Array.isArray(data) ? data : [data];
			tracking.track(name, { items: list.filter(Boolean).map((item) => ({ item_id: String(item.id ?? item.prodId ?? ''), item_name: item.name ?? item.prodTitle ?? '' })) });
			if (typeof callback === 'function') {
				callback();
			}
		};
	};

	return {
		// The pages report themselves now
		initEcListPage: function() {},
		initEcProductPage: function() {},
		initEcConfiguratorPage: function() {},
		initEcCartPage: function() {},
		initEcCheckoutPage: function() {},
		trackProductImpressions: forward('view_item_list'),
		trackProductClick: forward('select_item'),
		trackProductDetailView: forward('view_item'),
		trackAddToCart: forward('add_to_cart'),
		trackRemoveFromCart: forward('remove_from_cart')
	};

});
