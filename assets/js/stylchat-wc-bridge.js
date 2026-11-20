/**
 * Client-Side Bridge for Stylchat AI <-> WooCommerce Frontend.
 */
(function($) {
	'use strict';

	if (typeof window.StylchatWC === 'undefined') {
		return;
	}

	var config = window.StylchatWC;
	var strings = config.strings || {};

	// Respond to widget requests for store context
	function sendContext() {
		window.dispatchEvent(new CustomEvent('stylchat:context_response', {
			detail: config
		}));
	}

	window.addEventListener('stylchat:get_context', sendContext);

	// Dispatch once immediately on bridge load in case widget is already waiting
	sendContext();

	// WooCommerce Store API (cart contents, variations). The cart response
	// carries a fresh Nonce header, so a cached page never sends a stale one.
	var storeApi = config.storeApiUrl || '/wp-json/wc/store/v1';
	function getCart() {
		return fetch(storeApi + '/cart', { credentials: 'same-origin' }).then(function(r) {
			return r.json().then(function(body) { return { nonce: r.headers.get('Nonce'), cart: body }; });
		});
	}

	// Store API names keep HTML entities (&#8217;); the chat wants plain text.
	function plain(text) {
		var t = document.createElement('textarea');
		t.innerHTML = String(text || '');
		return t.value;
	}

	function money(minor, totals) {
		var unit = totals && totals.currency_minor_unit != null ? Math.pow(10, totals.currency_minor_unit) : 100;
		return Number(minor || 0) / unit;
	}

	// Cart summary for the chat (names, quantities, prices; nothing personal).
	window.addEventListener('stylchat:get_cart', function() {
		getCart().then(function(res) {
			var c = res.cart || {};
			window.dispatchEvent(new CustomEvent('stylchat:cart_response', { detail: {
				itemCount: c.items_count || 0,
				total: money(c.totals && c.totals.total_price, c.totals),
				currency: c.totals ? c.totals.currency_code : config.currency,
				items: (c.items || []).slice(0, 20).map(function(i) {
					return { name: plain(i.name), quantity: i.quantity, price: money(i.prices && i.prices.price, i.prices) };
				})
			} }));
		}).catch(function() {
			window.dispatchEvent(new CustomEvent('stylchat:cart_response', { detail: null }));
		});
	});

	// Chat discount: swap a signed grant for a one-time code, or apply a code
	// to the cart. Results come back as stylchat:coupon_response.
	function couponResponse(detail) {
		window.dispatchEvent(new CustomEvent('stylchat:coupon_response', { detail: detail }));
	}
	window.addEventListener('stylchat:get_coupon', function(event) {
		var grant = event.detail && event.detail.grant;
		if (!grant || !config.couponUrl) return couponResponse({ error: true });
		fetch(config.couponUrl, {
			method: 'POST',
			credentials: 'omit',
			headers: { 'Content-Type': 'application/json' },
			body: JSON.stringify({ grant: grant })
		}).then(function(r) {
			return r.json().then(function(body) {
				couponResponse(r.ok && body.code ? { code: body.code } : { error: true, message: plain(body.message) });
			});
		}).catch(function() { couponResponse({ error: true }); });
	});
	window.addEventListener('stylchat:apply_coupon', function(event) {
		var code = event.detail && event.detail.code;
		if (!code) return;
		getCart().then(function(res) {
			return fetch(storeApi + '/cart/apply-coupon', {
				method: 'POST',
				credentials: 'same-origin',
				headers: { 'Content-Type': 'application/json', 'Nonce': res.nonce || '' },
				body: JSON.stringify({ code: code })
			});
		}).then(function(r) {
			return r.json().then(function(body) {
				couponResponse({ applied: r.ok, code: code, message: r.ok ? '' : plain(body.message) });
				if (r.ok && window.jQuery) window.jQuery(document.body).trigger('wc_fragment_refresh');
			});
		}).catch(function() { couponResponse({ applied: false, code: code }); });
	});

	// After an in-chat add, remember the chat for 7 days so the order can be
	// credited to it (Stylchat_Orders). The tag holds no shopper data.
	function cartUpdated(detail, chatTag) {
		if (detail && detail.success && /^[0-9a-f-]{36}:\d{10,14}$/i.test(chatTag || '')) {
			document.cookie = 'stylchat_chat=' + chatTag + '; path=/; max-age=604800; SameSite=Lax' + (location.protocol === 'https:' ? '; Secure' : '');
		}
		window.dispatchEvent(new CustomEvent('stylchat:cart_updated', { detail: detail }));
	}

	// A chosen variation goes through the Store API, which accepts the picked
	// values for attributes set to "any".
	function addVariation(productId, variantId, attributes, quantity, chatTag) {
		getCart().then(function(res) {
			var variation = Object.keys(attributes || {}).map(function(key) {
				return { attribute: key.replace(/^attribute_/, ''), value: attributes[key] };
			});
			return fetch(storeApi + '/cart/add-item', {
				method: 'POST',
				credentials: 'same-origin',
				headers: { 'Content-Type': 'application/json', 'Nonce': res.nonce || '' },
				body: JSON.stringify({ id: Number(variantId), quantity: quantity, variation: variation })
			});
		}).then(function(r) {
			return r.json().then(function(body) { return { ok: r.ok, body: body }; });
		}).then(function(r) {
			if (r.ok) {
				$(document.body).trigger('wc_fragment_refresh');
				cartUpdated({ success: true, productId: productId, variantId: variantId, message: strings.added || 'Added to cart!' }, chatTag);
			} else {
				cartUpdated({ success: false, productId: productId, variantId: variantId, message: (r.body && r.body.message && plain(r.body.message)) || strings.failed || 'Could not add item to cart.' });
			}
		}).catch(function() {
			cartUpdated({ success: false, productId: productId, variantId: variantId, message: strings.network || 'Network error communicating with store.' });
		});
	}

	// Listen for Add-to-Cart event dispatched by the Stylchat widget
	window.addEventListener('stylchat:add_to_cart', function(event) {
		if (!config.enableAddToCart) {
			console.warn('[Stylchat] In-chat add-to-cart is disabled in store settings.');
			return;
		}

		var detail = event.detail || {};
		var productId = detail.productId || detail.id;
		var quantity = detail.quantity || 1;
		var chatTag = String(detail.chatTag || '');

		if (!productId) {
			console.error('[Stylchat] Missing productId for add-to-cart event.');
			return;
		}

		// Dispatch loading status to chat widget
		window.dispatchEvent(new CustomEvent('stylchat:cart_updating', {
			detail: { productId: productId }
		}));

		if (detail.variantId) {
			addVariation(productId, detail.variantId, detail.attributes, quantity, chatTag);
			return;
		}

		var addEndpoint = config.wcAjaxUrl
			? config.wcAjaxUrl.replace('%%endpoint%%', 'add_to_cart')
			: '/?wc-ajax=add_to_cart';

		$.ajax({
			url: addEndpoint,
			type: 'POST',
			dataType: 'json',
			data: {
				product_id: productId,
				quantity: quantity
			},
			success: function(response) {
				if (response && !response.error && response.fragments) {
					// Standard WooCommerce fragment update
					$(document.body).trigger('added_to_cart', [response.fragments, response.cart_hash]);

					cartUpdated({
							success: true,
							productId: productId,
							message: strings.added || 'Added to cart!'
					}, chatTag);
				} else {
					var errorUrl = (response && response.product_url) ? response.product_url : null;
					window.dispatchEvent(new CustomEvent('stylchat:cart_updated', {
						detail: {
							success: false,
							productId: productId,
							productUrl: errorUrl,
							message: errorUrl ? (strings.options || 'Options required. Please select them on the product page.') : (strings.failed || 'Could not add item to cart.')
						}
					}));
				}
			},
			error: function() {
				window.dispatchEvent(new CustomEvent('stylchat:cart_updated', {
					detail: {
						success: false,
						productId: productId,
						message: strings.network || 'Network error communicating with store.'
					}
				}));
			}
		});
	});

})(jQuery);
