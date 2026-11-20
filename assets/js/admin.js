/**
 * Admin JavaScript Controller for Stylchat WooCommerce Plugin.
 */
(function($) {
	'use strict';

	$(document).ready(function() {
		// 1. OAuth Connect Popup
		var authWindow = null;
		window.addEventListener('message', function(event) {
			if (event.origin === window.location.origin && event.data && event.data.type === 'stylchat_auth_success') {
				if (authWindow) authWindow.close();
				window.location.reload();
			}
		}, false);

		$('#stylchat-connect-btn').on('click', function(e) {
			var url = $(this).attr('href');
			var width = 650;
			var height = 750;
			var left = (screen.width - width) / 2;
			var top = (screen.height - height) / 2;

			authWindow = window.open(
				url,
				'StylchatAuth',
				'width=' + width + ',height=' + height + ',top=' + top + ',left=' + left + ',scrollbars=yes,status=no'
			);

			// Popup blocked: let the link open in this tab; the return page redirects back here.
			if (authWindow) {
				e.preventDefault();
			}
		});

		// 2. Disconnect Confirmation
		$('#stylchat-disconnect-btn').on('click', function(e) {
			if (!confirm(StylchatAdmin.strings.confirmDisconnect)) {
				e.preventDefault();
			}
		});

		// 3. Re-Sync Catalog Trigger
		$('#stylchat-resync-btn').on('click', function(e) {
			e.preventDefault();
			var $btn = $(this);
			$btn.prop('disabled', true).addClass('updating-message');

			$.post(StylchatAdmin.ajaxUrl, {
				action: 'stylchat_trigger_resync',
				security: StylchatAdmin.nonce
			}, function(response) {
				if (response.success) {
					$('#stylchat-sync-status-text').text(StylchatAdmin.strings.syncing);
					startSyncPolling();
				} else {
					alert((response && response.data && response.data.message) || StylchatAdmin.strings.scheduleError);
					$btn.prop('disabled', false).removeClass('updating-message');
				}
			}).fail(function() {
				$btn.prop('disabled', false).removeClass('updating-message');
			});
		});

		// 4. Progress Polling Function
		var pollInterval = null;
		function startSyncPolling() {
			if (pollInterval) clearInterval(pollInterval);

			pollInterval = setInterval(function() {
				$.post(StylchatAdmin.ajaxUrl, {
					action: 'stylchat_get_sync_status',
					security: StylchatAdmin.nonce
				}, function(res) {
					if (res.success && res.data) {
						var data = res.data;
						$('#stylchat-stat-synced').text(data.synced_products);
						$('#stylchat-stat-total').text(data.total_products);

						var total = parseInt(data.total_products, 10) || 0;
						var synced = parseInt(data.synced_products, 10) || 0;
						var pct = total > 0 ? Math.min(100, Math.round((synced / total) * 100)) : 0;
						$('#stylchat-progress-bar').css('width', pct + '%');

						if (data.status === 'synced' || data.status === 'idle') {
							clearInterval(pollInterval);
							$('#stylchat-resync-btn').prop('disabled', false).removeClass('updating-message');
							$('#stylchat-sync-status-text').text(StylchatAdmin.strings.synced);
						} else if (data.status === 'error') {
							clearInterval(pollInterval);
							$('#stylchat-resync-btn').prop('disabled', false).removeClass('updating-message');
							$('#stylchat-sync-status-text').text(data.last_error || StylchatAdmin.strings.error);
						}
					}
				});
			}, 3000);
		}

		// Auto-poll if already in syncing state on page load
		if ($('#stylchat-sync-card').length && StylchatAdmin.isSyncing) {
			startSyncPolling();
		}
	});

})(jQuery);
