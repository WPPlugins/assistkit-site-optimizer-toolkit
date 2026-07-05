jQuery(document).ready(function ($) {

	"use strict";
	var isSending = false

	const { __, _x, _n, _nx } = wp.i18n;

	jQuery.fn.exists = function () { return this.length > 0; }

	$("textarea.tabSupport").keydown(function (e) {
		if (e.keyCode === 9) {
			var v = this.value, s = this.selectionStart, e = this.selectionEnd;
			this.value = v.substring(0, s) + '\t' + v.substring(e);
			this.selectionStart = this.selectionEnd = s + 1;
			return false;
		}
	});	


	// Sidebar section navigation for the main settings screen.
	function wpaOptimizerInitSettingsSections() {
		var links = $('[data-wpa-sot-section-target]');
		var panels = $('[data-wpa-sot-panel]');
		var layout = $('.wpa-sot-settings-layout');

		if (!links.length || !panels.length) {
			return;
		}

		function activateSection(section, updateHash) {
			if (!section || !$('[data-wpa-sot-panel="' + section + '"]').length) {
				section = 'home';
			}

			links.removeClass('is-active');
			$('[data-wpa-sot-section-target="' + section + '"]').addClass('is-active');
			panels.removeClass('is-active');
			$('[data-wpa-sot-panel="' + section + '"]').addClass('is-active');

			if (section === 'home') {
				layout.addClass('wpa-sot-is-home');
			} else {
				layout.removeClass('wpa-sot-is-home');
			}

			if (updateHash && history.pushState) {
				history.pushState(null, '', section === 'home' ? window.location.pathname + window.location.search : '#wpa-sot-section-' + section);
			}
		}

		links.on('click', function (event) {
			event.preventDefault();
			activateSection($(this).data('wpa-sot-section-target'), true);
		});

		var initialSection = window.location.hash.replace('#wpa-sot-section-', '');
		activateSection(initialSection || 'home', false);
	}

	wpaOptimizerInitSettingsSections();


	// toggle slide checkboxes on/off
	$('.mcss_toggle').on('click', function () {

		var id = this.id;

		var checked = $(this).is(":checked"); // Returns true/false.

		if (id === 'assistkit_sot_disable_rest_api' && checked) {
			var restWarning = __(
				'Restricting public REST API access can break contact forms, WooCommerce cart or checkout requests, block-based features, mobile apps, analytics, SEO integrations, and other tools that use /wp-json/. AssistKit allows known compatibility endpoints when those plugins are active, but you should still test your site, forms, and checkout after enabling this setting. Continue?',
				'assistkit-site-optimizer-toolkit'
			);

			if (!window.confirm(restWarning)) {
				$(this).prop('checked', false).attr('value', 0);
				return;
			}
		}

		$('#' + id).attr('value', Number(checked)); // Sets true/false.

		if (id === 'assistkit_sot_maintenance_mode') {
			var pill = $('.assistkit-sot-maintenance-card .wpa-sot-status-pill');
			if (checked) {
				pill.addClass('is-active').text(__('Active', 'assistkit-site-optimizer-toolkit'));
			} else {
				pill.removeClass('is-active').text(__('Disabled', 'assistkit-site-optimizer-toolkit'));
			}
		}

		var nonce = $('input[name=mcss_nonce]').val();
		var ajaxFormData = 'mcss_nonce=' + nonce + '&option=' + id + '&value=' + Number(checked) + '&ajaxrequest=true&action=assistkit_sot_checkbox_toggle';
		processToggleRequest(ajaxFormData);
	});

	// Textarea content update - save on focus out
	$(".save_focusout").focusout(function () {

		var id = this.id;

		var nonce = $('input[name=mcss_nonce]').val();
		var ajaxFormData = 'mcss_nonce=' + nonce + '&option=' + id + '&value=' + $(this).val() + '&ajaxrequest=true&action=assistkit_sot_checkbox_toggle';
		processToggleRequest(ajaxFormData);
	});


	// ajax call to process toggle checkboxes, delete requests
	function processToggleRequest(data) {
		$.ajax({
			url: mcss_params.ajaxurl,
			type: 'POST',
			dataType: 'JSON',
			data: data,
			error: function (error) {
				$('.assistkit_sot_optimizer-form-feedback').alertify({
					type: 'error',
					content: JSON.stringify(error)
				});
			},
			success: function (data) {
				if (data.status === 'success') {

					$('.assistkit_sot_optimizer-form-feedback').alertify({
						type: 'success',
						content: data.message
					});

					if (data.action === 'reload') {
						location.reload();
					}

				} else {
					$('.assistkit_sot_optimizer-form-feedback').alertify({
						type: 'error',
						content: data.message
					});
				}
			}
		});
	}

	function wpaOptimizerSaveSimpleOption(option, value) {
		var nonce = $('input[name=mcss_nonce]').val();
		var ajaxFormData = 'mcss_nonce=' + encodeURIComponent(nonce) + '&option=' + encodeURIComponent(option) + '&value=' + encodeURIComponent(value) + '&ajaxrequest=true&action=assistkit_sot_checkbox_toggle';
		processToggleRequest(ajaxFormData);
	}

	// Update the WordPress Administration Email Address without confirmation.
	$('.wpa-sot-update-admin-email').on('click', function (event) {
		event.preventDefault();

		var button = $(this);
		var nonce = $('input[name=mcss_nonce]').val();
		var newEmail = $('#assistkit_sot_admin_email_new').val();
		var confirmEmail = $('#assistkit_sot_admin_email_confirm').val();

		button.prop('disabled', true).addClass('is-busy');

		$.ajax({
			url: mcss_params.ajaxurl,
			type: 'POST',
			dataType: 'JSON',
			data: {
				action: 'assistkit_sot_update_admin_email',
				mcss_nonce: nonce,
				admin_email: newEmail,
				admin_email_confirm: confirmEmail
			},
			error: function (error) {
				$('.assistkit_sot_optimizer-form-feedback').alertify({
					type: 'error',
					content: JSON.stringify(error)
				});
			},
			success: function (data) {
				if (data.status === 'success') {
					$('.assistkit_sot_optimizer-form-feedback').alertify({
						type: 'success',
						content: data.message
					});

					if (data.current_email) {
						$('.wpa-sot-current-admin-email').text(data.current_email);
					}

					$('#assistkit_sot_admin_email_new, #assistkit_sot_admin_email_confirm').val('');
				} else {
					$('.assistkit_sot_optimizer-form-feedback').alertify({
						type: 'error',
						content: data.message
					});
				}
			},
			complete: function () {
				button.prop('disabled', false).removeClass('is-busy');
			}
		});
	});

	// Save the maintenance page copy and enabled state.
	$('.wpa-sot-save-maintenance').on('click', function (event) {
		event.preventDefault();

		var button = $(this);
		var nonce = $('input[name=mcss_nonce]').val();
		var enabled = $('#assistkit_sot_maintenance_mode').is(':checked') ? 1 : 0;

		button.prop('disabled', true).addClass('is-busy');

		$.ajax({
			url: mcss_params.ajaxurl,
			type: 'POST',
			dataType: 'JSON',
			data: {
				action: 'assistkit_sot_save_maintenance_mode',
				mcss_nonce: nonce,
				enabled: enabled,
				headline: $('#assistkit_sot_maintenance_headline').val(),
				message: $('#assistkit_sot_maintenance_message').val(),
				background_color: $('#assistkit_sot_maintenance_background_color').val(),
				text_color: $('#assistkit_sot_maintenance_text_color').val()
			},
			error: function (error) {
				$('.assistkit_sot_optimizer-form-feedback').alertify({
					type: 'error',
					content: JSON.stringify(error)
				});
			},
			success: function (data) {
				if (data.status === 'success') {
					$('.assistkit_sot_optimizer-form-feedback').alertify({
						type: 'success',
						content: data.message
					});

					var pill = $('.assistkit-sot-maintenance-card .wpa-sot-status-pill');
					if (enabled) {
						pill.addClass('is-active').text(__('Active', 'assistkit-site-optimizer-toolkit'));
					} else {
						pill.removeClass('is-active').text(__('Disabled', 'assistkit-site-optimizer-toolkit'));
					}
				} else {
					$('.assistkit_sot_optimizer-form-feedback').alertify({
						type: 'error',
						content: data.message
					});
				}
			},
			complete: function () {
				button.prop('disabled', false).removeClass('is-busy');
			}
		});
	});
		// Run database optimization immediately from the Database settings card.
	$('.wpa-sot-run-db-now').on('click', function (event) {
		event.preventDefault();

		var button = $(this);
		var nonce = $('input[name=mcss_nonce]').val();

		button.prop('disabled', true).addClass('is-busy');

		$.ajax({
			url: mcss_params.ajaxurl,
			type: 'POST',
			dataType: 'JSON',
			data: {
				action: 'assistkit_sot_run_database_optimization_now',
				mcss_nonce: nonce
			},
			error: function (error) {
				$('.assistkit_sot_optimizer-form-feedback').alertify({
					type: 'error',
					content: JSON.stringify(error)
				});
			},
			success: function (data) {
				if (data.status === 'success') {
					$('.assistkit_sot_optimizer-form-feedback').alertify({
						type: 'success',
						content: data.message
					});

					if (data.last_run) {
						$('.wpa-sot-db-last-run').text(data.last_run);
					}
				} else {
					$('.assistkit_sot_optimizer-form-feedback').alertify({
						type: 'error',
						content: data.message
					});
				}
			},
			complete: function () {
				button.prop('disabled', false).removeClass('is-busy');
			}
		});
	});

	// Media Library selector for the custom login logo setting.
	$('.wpa-sot-image-select').on('click', function (event) {
		event.preventDefault();

		if (typeof wp === 'undefined' || typeof wp.media === 'undefined') {
			$('.assistkit_sot_optimizer-form-feedback').alertify({
				type: 'error',
				content: __('The WordPress Media Library could not be loaded. Please refresh the page and try again.', 'assistkit-site-optimizer-toolkit')
			});
			return;
		}

		var target = $(this).data('target');
		var input = $('#' + target);
		var control = input.closest('[data-wpa-sot-image-control]');
		var preview = control.find('[data-wpa-sot-image-preview]');
		var removeButton = control.find('.wpa-sot-image-remove');
		var frame = wp.media({
			title: mcss_params.mediaTitle || __('Select Login Logo', 'assistkit-site-optimizer-toolkit'),
			button: {
				text: mcss_params.mediaButton || __('Use This Image', 'assistkit-site-optimizer-toolkit')
			},
			multiple: false,
			library: {
				type: 'image'
			}
		});

		frame.on('select', function () {
			var attachment = frame.state().get('selection').first().toJSON();
			var previewUrl = attachment.sizes && attachment.sizes.thumbnail ? attachment.sizes.thumbnail.url : attachment.url;

			input.val(attachment.id);
			preview.addClass('has-image').html('<img src="' + previewUrl + '" alt="" />');
			removeButton.removeClass('hidden');

			wpaOptimizerSaveSimpleOption(target, attachment.id);
		});

		frame.open();
	});

	$('.wpa-sot-image-remove').on('click', function (event) {
		event.preventDefault();

		var target = $(this).data('target');
		var input = $('#' + target);
		var control = input.closest('[data-wpa-sot-image-control]');
		var preview = control.find('[data-wpa-sot-image-preview]');

		input.val('0');
		preview.removeClass('has-image').html('<span>' + __('No logo selected', 'assistkit-site-optimizer-toolkit') + '</span>');
		$(this).addClass('hidden');

		wpaOptimizerSaveSimpleOption(target, 0);
	});

		// Role Access: show/hide submenu rows without inline scripts.
		var roleSubmenuToggle = document.getElementById('wpa-show-submenus');
		var roleMenuRows = document.querySelectorAll('.wpa-menu-row');

		function wpaUpdateRoleAccessRows() {
			var visibleIndex = 0;

			roleMenuRows.forEach(function (row) {
				var isSubmenu = row.classList.contains('wpa-submenu-row');

				if (isSubmenu && roleSubmenuToggle && !roleSubmenuToggle.checked) {
					row.classList.add('wpa-role-row-hidden');
					row.classList.remove('wpa-visible-odd', 'wpa-visible-even');
					return;
				}

				row.classList.remove('wpa-role-row-hidden', 'wpa-visible-odd', 'wpa-visible-even');
				visibleIndex++;
				row.classList.add(visibleIndex % 2 === 0 ? 'wpa-visible-even' : 'wpa-visible-odd');
			});
		}

		if (roleSubmenuToggle && roleMenuRows.length) {
			roleSubmenuToggle.addEventListener('change', wpaUpdateRoleAccessRows);
			wpaUpdateRoleAccessRows();
		}


		// function to display alert notifications
	(function ($) {
		$.fn.alertify = function (options) {
			// This is the easiest way to have default options.
			var target = this;
			var settings = $.extend({
				// These are the defaults.
				type: 'error',
				content: __('There was an error', 'assistkit-site-optimizer-toolkit'),
				speed: 500,
				delay: 5000,
				complete: function () { // callback function to be called after a the display time
					target.prev().fadeOut(settings.speed, function () {
						target.prev().remove();
					});
				}
			}, options);
			var alert = $('<div class="mcss-alert mcss-alert-' + settings.type + '">' + settings.content + '</div>');
			alert.hide().insertBefore(this).fadeIn(settings.speed, function () {

				setTimeout(function () {
					settings.complete();
				}, settings.delay);

			});
		};
	}(jQuery));
})

