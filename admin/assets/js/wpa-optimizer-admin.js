jQuery(function ($) {

	"use strict";
	var isSending = false;
	var assistkitDbSettingsSaving = 0;
	var assistkitDbBackupCallback = null;

	const { __, _x, _n, _nx, sprintf } = wp.i18n;

	jQuery.fn.exists = function () { return this.length > 0; }

	$("textarea.tabSupport").on('keydown', function (e) {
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

			$(document).trigger('assistkit:sot:section', [section]);
		}

		links.on('click', function (event) {
			event.preventDefault();
			activateSection($(this).data('wpa-sot-section-target'), true);
		});

		var initialSection = window.location.hash.replace('#wpa-sot-section-', '');
		activateSection(initialSection || 'home', false);
	}

	wpaOptimizerInitSettingsSections();

	// Accessible internal navigation for the Database tools.
	function wpaOptimizerInitDatabaseTabs() {
		var wrapper = $('[data-wpa-sot-database-tabs]');

		if (!wrapper.length) {
			return;
		}

		var tabs = wrapper.find('[data-wpa-sot-database-tab]');
		var panels = wrapper.find('[data-wpa-sot-database-panel]');

		function activateDatabaseTab(tabName, updateUrl, moveFocus) {
			var tab = tabs.filter(function () {
				return $(this).attr('data-wpa-sot-database-tab') === tabName;
			}).first();

			if (!tab.length) {
				tabName = 'cleanup';
				tab = tabs.filter('[data-wpa-sot-database-tab="cleanup"]');
			}

			tabs.removeClass('is-active').attr({'aria-selected': 'false', 'tabindex': '-1'});
			tab.addClass('is-active').attr({'aria-selected': 'true', 'tabindex': '0'});
			panels.prop('hidden', true);
			panels.filter(function () {
				return $(this).attr('data-wpa-sot-database-panel') === tabName;
			}).prop('hidden', false);

			if (moveFocus) {
				tab.trigger('focus');
			}

			if (updateUrl && window.history && history.replaceState) {
				try {
					var url = new URL(window.location.href);
					if (tabName === 'cleanup') {
						url.searchParams.delete('database_tab');
					} else {
						url.searchParams.set('database_tab', tabName);
					}
					history.replaceState(null, '', url.pathname + url.search + url.hash);
				} catch (error) {
					// URL state is helpful but is not required for tab operation.
				}
			}

			if (tabName === 'tables') {
				wpaOptimizerLoadDatabaseTableManager();
			} else if (tabName === 'options') {
				wpaOptimizerLoadAutoloadManager();
			} else if (tabName === 'growth') {
				assistkitLoadGrowth(false);
			}
		}

		tabs.on('click', function () {
			activateDatabaseTab($(this).attr('data-wpa-sot-database-tab'), true, false);
		});

		tabs.on('keydown', function (event) {
			var current = tabs.index(this);
			var next = current;

			if (event.key === 'ArrowRight') {
				next = (current + 1) % tabs.length;
			} else if (event.key === 'ArrowLeft') {
				next = (current - 1 + tabs.length) % tabs.length;
			} else if (event.key === 'Home') {
				next = 0;
			} else if (event.key === 'End') {
				next = tabs.length - 1;
			} else {
				return;
			}

			event.preventDefault();
			activateDatabaseTab(tabs.eq(next).attr('data-wpa-sot-database-tab'), true, true);
		});

		var initialTab = 'cleanup';
		try {
			initialTab = (new URL(window.location.href)).searchParams.get('database_tab') || 'cleanup';
		} catch (error) {
			initialTab = 'cleanup';
		}

		activateDatabaseTab(initialTab, false, false);

		$(document).on('assistkit:sot:section', function (event, section) {
			if (section !== 'database') {
				return;
			}

			var activeTab = tabs.filter('.is-active').attr('data-wpa-sot-database-tab');
			if (activeTab === 'tables') {
				wpaOptimizerLoadDatabaseTableManager();
			} else if (activeTab === 'options') {
				wpaOptimizerLoadAutoloadManager();
			} else if (activeTab === 'growth') {
				assistkitLoadGrowth(false);
			}
		});
	}

	function assistkitLoadGrowth(refresh) {
		var panel = $('[data-wpa-sot-database-panel="growth"]');
		var status = panel.find('[data-assistkit-growth-status]');
		var content = panel.find('[data-assistkit-growth-content]');
		if (!panel.length || panel.prop('hidden') || !panel.closest('[data-wpa-sot-panel="database"]').hasClass('is-active') ||
			panel.data('busy') || (panel.data('loaded') && !refresh)) {
			return;
		}
		panel.data('busy', true);
		content.attr('aria-busy', 'true').find('[data-assistkit-growth-refresh]').prop('disabled', true);
		status.text(__('Reading database sizes…', 'assistkit-site-optimizer-toolkit'));

		function failed() {
			status.text(__('Unable to load database growth. Refresh the page if your session has expired.', 'assistkit-site-optimizer-toolkit'));
			if (!content.children().length) {
				$('<button type="button" class="button" data-assistkit-growth-refresh>').text(__('Try again', 'assistkit-site-optimizer-toolkit')).appendTo(content);
			}
		}

		$.ajax({
			url: mcss_params.ajaxurl,
			type: 'POST',
			dataType: 'json',
			data: {
				action: 'assistkit_sot_load_database_growth',
				mcss_nonce: $('input[name=mcss_nonce]').val(),
				refresh: refresh ? 1 : 0
			}
		}).done(function (response) {
			if (!response || !response.success || !response.data || !response.data.html) {
				failed();
				return;
			}
			content.html(response.data.html);
			panel.data('loaded', true);
			status.empty();
			if (refresh) {
				content.find('[data-assistkit-growth-refresh]').trigger('focus');
			}
		}).fail(failed).always(function () {
			panel.data('busy', false);
			content.attr('aria-busy', 'false').find('[data-assistkit-growth-refresh]').prop('disabled', false);
		});
	}

	$(document).on('click', '[data-assistkit-growth-refresh]', function () {
		assistkitLoadGrowth(true);
	});

	$(document).on('keydown', '[data-assistkit-growth-search]', function (event) {
		if (event.key === 'Enter') {
			event.preventDefault();
		}
	});

	$(document).on('input change', '[data-assistkit-growth-search], [data-assistkit-growth-filter], [data-assistkit-growth-sort]', function () {
		var panel = $(this).closest('[data-assistkit-growth-content]');
		var body = panel.find('[data-assistkit-growth-rows]');
		var sort = panel.find('[data-assistkit-growth-sort]').val();
		var filter = panel.find('[data-assistkit-growth-filter]').val();
		var query = panel.find('[data-assistkit-growth-search]').val().toLowerCase().trim();
		var rows = body.children().get();
		var shown = 0;
		var sorting = this.hasAttribute('data-assistkit-growth-sort');
		if (sorting) {
			function value(row) {
				var raw = row.getAttribute('data-' + sort);
				return raw === '' || raw === null ? -Infinity : Number(raw);
			}
			rows.sort(function (left, right) {
				return (value(right) - value(left)) || (Number(right.dataset.size) - Number(left.dataset.size));
			});
		}
		rows.forEach(function (row) {
			row.hidden = (filter !== 'all' && !row.hasAttribute('data-' + filter)) ||
				row.cells[0].textContent.toLowerCase().indexOf(query) === -1;
			if (!row.hidden) {
				shown++;
			}
			if (sorting) {
				body[0].appendChild(row);
			}
		});
		panel.find('[data-assistkit-growth-empty]').prop('hidden', shown !== 0);
	});

	wpaOptimizerInitDatabaseTabs();

	// Keep WordPress and third-party admin notices above the AssistKit dashboard.
	function wpaOptimizerRelocateAdminNotices() {
		var container = $('[data-wpa-sot-admin-notices]');

		if (!container.length) {
			return;
		}

		var pageWrap = container.closest('.wrap');
		var noticeSelector = '.notice, .updated, .update-nag, div.error';
		var nestedNoticeSelector = '.minimalcss-wrap .notice, .minimalcss-wrap .updated, .minimalcss-wrap .update-nag, .minimalcss-wrap div.error';
		var notices = pageWrap.children(noticeSelector)
			.add(pageWrap.find(nestedNoticeSelector));

		notices.each(function () {
			var notice = $(this);

			if (!notice.closest(container).length) {
				container.append(notice);
			}
		});
	}

	wpaOptimizerRelocateAdminNotices();

	if (window.MutationObserver) {
		var assistkitNoticeRoot = document.querySelector('.wrap');
		if (assistkitNoticeRoot) {
			var assistkitNoticeObserver = new MutationObserver(function () {
				wpaOptimizerRelocateAdminNotices();
			});
			assistkitNoticeObserver.observe(assistkitNoticeRoot, { childList: true, subtree: true });
		}
	}


	function wpaOptimizerCloseBackupDialog() {
		var dialog = document.querySelector('[data-wpa-sot-backup-dialog]');

		assistkitDbBackupCallback = null;

		if (dialog && dialog.open) {
			dialog.close();
		}

		if ($('.assistkit-sot-modal--backup-confirmation').hasClass('is-open')) {
			wpaOptimizerCloseModal();
		}
	}

	function wpaOptimizerShowBackupDialog(mode, callback) {
		var dialog = document.querySelector('[data-wpa-sot-backup-dialog]');
		var message = __('Database cleanup permanently removes the selected WordPress, WooCommerce, and Scheduled Actions records. We recommend creating a current database backup before continuing.', 'assistkit-site-optimizer-toolkit');
		var confirmLabel = __('Run Cleanup Now', 'assistkit-site-optimizer-toolkit');

		if (mode === 'schedule') {
			message = __('Enabling the daily schedule allows AssistKit to permanently remove the selected WordPress, WooCommerce, and Scheduled Actions records each day. We recommend creating a current database backup before enabling it.', 'assistkit-site-optimizer-toolkit');
			confirmLabel = __('Enable Daily Cleanup', 'assistkit-site-optimizer-toolkit');
		} else if (mode === 'engine_conversion') {
			message = __('Changing a storage engine rebuilds each selected table and can temporarily lock it. Confirm that you have a current database backup and enough free disk space before continuing.', 'assistkit-site-optimizer-toolkit');
			confirmLabel = __('Convert Selected Tables', 'assistkit-site-optimizer-toolkit');
		} else if (mode === 'table_optimize') {
			message = __('Optimizing tables can rebuild them and may temporarily use additional disk space or locks. Confirm that you have a current database backup before continuing.', 'assistkit-site-optimizer-toolkit');
			confirmLabel = __('Optimize Tables', 'assistkit-site-optimizer-toolkit');
		}

		assistkitDbBackupCallback = callback;

		if (dialog && typeof dialog.showModal === 'function') {
			$(dialog).find('[data-wpa-sot-backup-dialog-message]').text(message);
			$(dialog).find('[data-wpa-sot-backup-confirm]').text(confirmLabel);
			dialog.showModal();
			$(dialog).find('[data-wpa-sot-backup-cancel]').first().trigger('focus');
			return;
		}

		wpaOptimizerOpenModal(
			'<h2 id="assistkit-sot-modal-title">' + __('Back up your database first', 'assistkit-site-optimizer-toolkit') + '</h2>' +
			'<p>' + wpaOptimizerEscapeHtml(message) + '</p>' +
			'<div class="wpa-sot-backup-dialog__note">' +
				'<strong>' + __('Before you continue', 'assistkit-site-optimizer-toolkit') + '</strong>' +
				'<span>' + __('Confirm that you have a recent database backup you can restore if database maintenance causes an unexpected issue.', 'assistkit-site-optimizer-toolkit') + '</span>' +
			'</div>' +
			'<div class="wpa-sot-backup-dialog__actions">' +
				'<button type="button" class="button" data-wpa-sot-backup-cancel>' + __('Cancel', 'assistkit-site-optimizer-toolkit') + '</button>' +
				'<button type="button" class="button button-primary" data-wpa-sot-backup-confirm>' + wpaOptimizerEscapeHtml(confirmLabel) + '</button>' +
			'</div>',
			'assistkit-sot-modal--backup-confirmation',
			true
		);
	}

	$(document).on('click', '[data-wpa-sot-backup-cancel]', function (event) {
		event.preventDefault();
		wpaOptimizerCloseBackupDialog();
	});

	$(document).on('click', '[data-wpa-sot-backup-confirm]', function (event) {
		event.preventDefault();

		var callback = assistkitDbBackupCallback;
		var dialog = document.querySelector('[data-wpa-sot-backup-dialog]');

		assistkitDbBackupCallback = null;

		if (dialog && dialog.open) {
			dialog.close();
		}

		if ($('.assistkit-sot-modal--backup-confirmation').hasClass('is-open')) {
			wpaOptimizerCloseModal();
		}

		if (typeof callback === 'function') {
			callback();
		}
	});

	$('[data-wpa-sot-backup-dialog]').on('cancel', function (event) {
		event.preventDefault();
		wpaOptimizerCloseBackupDialog();
	});

	function wpaOptimizerSaveToggle(control, checked) {
		var id = control.attr('id');
		var previousChecked = !checked;

		control.attr('value', Number(checked));

		if (id === 'assistkit_sot_maintenance_mode') {
			var pill = $('.assistkit-sot-maintenance-card .wpa-sot-status-pill');
			if (checked) {
				pill.addClass('is-active').text(__('Active', 'assistkit-site-optimizer-toolkit'));
			} else {
				pill.removeClass('is-active').text(__('Disabled', 'assistkit-site-optimizer-toolkit'));
			}
		}

		var nonce = $('input[name=mcss_nonce]').val();
		var ajaxFormData = 'mcss_nonce=' + encodeURIComponent(nonce) + '&option=' + encodeURIComponent(id) + '&value=' + Number(checked) + '&ajaxrequest=true&action=assistkit_sot_checkbox_toggle';
		processToggleRequest(ajaxFormData, control, previousChecked);
	}

	// toggle slide checkboxes on/off
	$('.mcss_toggle').on('click', function () {
		var control = $(this);
		var id = this.id;
		var checked = control.is(':checked');

		if (id === 'assistkit_sot_disable_rest_api' && checked) {
			var restWarning = __(
				'Restricting public REST API access can break contact forms, WooCommerce cart or checkout requests, block-based features, mobile apps, analytics, SEO integrations, and other tools that use /wp-json/. AssistKit allows known compatibility endpoints when those plugins are active, but you should still test your site, forms, and checkout after enabling this setting. Continue?',
				'assistkit-site-optimizer-toolkit'
			);

			if (!window.confirm(restWarning)) {
				control.prop('checked', false).attr('value', 0);
				return;
			}
		}

		if (id === 'assistkit_sot_schedule_db' && checked) {
			control.prop('checked', false).attr('value', 0);
			wpaOptimizerShowBackupDialog('schedule', function () {
				control.prop('checked', true).attr('value', 1);
				wpaOptimizerSaveToggle(control, true);
			});
			return;
		}

		wpaOptimizerSaveToggle(control, checked);
	});

	// Textarea content update - save on focus out
	$(".save_focusout").on('focusout', function () {

		var id = this.id;

		var nonce = $('input[name=mcss_nonce]').val();
		var ajaxFormData = 'mcss_nonce=' + nonce + '&option=' + id + '&value=' + $(this).val() + '&ajaxrequest=true&action=assistkit_sot_checkbox_toggle';
		processToggleRequest(ajaxFormData, $(this));
	});


	// ajax call to process toggle checkboxes, delete requests
	function wpaOptimizerSetInlineSaveStatus(control, message, state) {
		if (!control || !control.length) {
			return;
		}

		var option = control.attr('id');
		var status = $('[data-wpa-sot-save-status="' + option + '"]');

		if (!status.length) {
			return;
		}

		status.removeClass('is-saving is-saved is-error').addClass(state || '').text(message || '');
	}

	function processToggleRequest(data, control, previousChecked) {
		var isDbSetting = control && control.length && control.closest('[data-wpa-sot-database-optimization]').length;

		wpaOptimizerSetInlineSaveStatus(control, __('Saving…', 'assistkit-site-optimizer-toolkit'), 'is-saving');

		if (isDbSetting) {
			assistkitDbSettingsSaving++;
			wpaOptimizerUpdateDbRunButton();
			control.prop('disabled', true);
		}

		$.ajax({
			url: mcss_params.ajaxurl,
			type: 'POST',
			dataType: 'JSON',
			data: data,
			error: function (error) {
				if (control && control.length && typeof previousChecked === 'boolean' && control.is(':checkbox')) {
					control.prop('checked', previousChecked).attr('value', Number(previousChecked));
				}
				wpaOptimizerSetInlineSaveStatus(control, __('Could not save', 'assistkit-site-optimizer-toolkit'), 'is-error');
				$('.assistkit_sot_optimizer-form-feedback').alertify({
					type: 'error',
					content: JSON.stringify(error)
				});
			},
			success: function (data) {
				if (data.status === 'success') {
					wpaOptimizerSetInlineSaveStatus(control, __('Saved', 'assistkit-site-optimizer-toolkit'), 'is-saved');

					if (data.next_run) {
						$('.wpa-sot-db-next-run').text(data.next_run);
					}

					$('.assistkit_sot_optimizer-form-feedback').alertify({
						type: 'success',
						content: data.message
					});
				} else {
					if (control && control.length && typeof previousChecked === 'boolean' && control.is(':checkbox')) {
						control.prop('checked', previousChecked).attr('value', Number(previousChecked));
					}
					wpaOptimizerSetInlineSaveStatus(control, __('Could not save', 'assistkit-site-optimizer-toolkit'), 'is-error');
					$('.assistkit_sot_optimizer-form-feedback').alertify({
						type: 'error',
						content: data.message
					});
				}
			},
			complete: function () {
				if (isDbSetting) {
					control.prop('disabled', false);
					assistkitDbSettingsSaving = Math.max(0, assistkitDbSettingsSaving - 1);
					wpaOptimizerUpdateDbRunButton();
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
		function wpaOptimizerEnsureModal() {
			var modal = $('.assistkit-sot-modal');

			if (modal.length) {
				return modal;
			}

			$('body').append(
				'<div class="assistkit-sot-modal" aria-hidden="true">' +
					'<div class="assistkit-sot-modal-backdrop" data-assistkit-sot-modal-close></div>' +
					'<div class="assistkit-sot-modal-dialog" role="dialog" aria-modal="true" aria-labelledby="assistkit-sot-modal-title">' +
						'<button type="button" class="assistkit-sot-modal-close" data-assistkit-sot-modal-close aria-label="' + __('Close', 'assistkit-site-optimizer-toolkit') + '">×</button>' +
						'<div class="assistkit-sot-modal-content"></div>' +
					'</div>' +
				'</div>'
			);

			return $('.assistkit-sot-modal');
		}

		function wpaOptimizerOpenModal(content, extraClass, allowClose) {
			var modal = wpaOptimizerEnsureModal();
			modal.removeClass('assistkit-sot-modal--db-progress assistkit-sot-modal--auto-updates assistkit-sot-modal--backup-confirmation').addClass(extraClass || '');
			modal.toggleClass('assistkit-sot-modal--locked', allowClose === false);
			modal.find('.assistkit-sot-modal-content').html(content);
			modal.attr('aria-hidden', 'false').addClass('is-open');
		}

		function wpaOptimizerCloseModal() {
			var modal = $('.assistkit-sot-modal');
			if (!modal.length || modal.hasClass('assistkit-sot-modal--locked')) {
				return;
			}

			if (modal.hasClass('assistkit-sot-modal--backup-confirmation')) {
				assistkitDbBackupCallback = null;
			}

			modal.attr('aria-hidden', 'true').removeClass('is-open assistkit-sot-modal--db-progress assistkit-sot-modal--auto-updates assistkit-sot-modal--backup-confirmation');
			modal.find('.assistkit-sot-modal-content').empty();
		}

		$(document).on('click', '[data-assistkit-sot-modal-close]', function (event) {
			event.preventDefault();
			wpaOptimizerCloseModal();
		});

		function wpaOptimizerEscapeHtml(value) {
			return $('<div>').text(value || '').html();
		}

		function wpaOptimizerDbProgressSteps() {
			var steps = [
				__('Checking saved cleanup settings', 'assistkit-site-optimizer-toolkit'),
				__('Cleaning selected WordPress records', 'assistkit-site-optimizer-toolkit')
			];

			if ($('[data-wpa-sot-cleanup-group="woocommerce"]').length) {
				steps.push(__('Cleaning selected WooCommerce records', 'assistkit-site-optimizer-toolkit'));
			}

			if ($('[data-wpa-sot-cleanup-group="scheduled_actions"]').length) {
				steps.push(__('Cleaning selected scheduled actions', 'assistkit-site-optimizer-toolkit'));
			}

			steps.push(__('Saving cleanup report', 'assistkit-site-optimizer-toolkit'));

			return steps;
		}

		var assistkitSotDbProgressTimer = null;

		function wpaOptimizerShowDbProgress() {
			var steps = wpaOptimizerDbProgressSteps();
			var stepMarkup = steps.map(function (step, index) {
				return '<li class="assistkit-sot-progress-step' + (index === 0 ? ' is-active' : '') + '"><span></span>' + wpaOptimizerEscapeHtml(step) + '</li>';
			}).join('');

			wpaOptimizerOpenModal(
				'<h2 id="assistkit-sot-modal-title">' + __('Database cleanup in progress', 'assistkit-site-optimizer-toolkit') + '</h2>' +
				'<p>' + __('Please keep this screen open while AssistKit runs the cleanup. Larger databases can take longer to finish.', 'assistkit-site-optimizer-toolkit') + '</p>' +
				'<ol class="assistkit-sot-progress-list">' + stepMarkup + '</ol>',
				'assistkit-sot-modal--db-progress',
				false
			);

			var current = 0;
			clearInterval(assistkitSotDbProgressTimer);
			assistkitSotDbProgressTimer = setInterval(function () {
				var modal = $('.assistkit-sot-modal--db-progress');
				var progressSteps = modal.find('.assistkit-sot-progress-step');

				if (!progressSteps.length || current >= progressSteps.length - 1) {
					return;
				}

				progressSteps.eq(current).removeClass('is-active').addClass('is-complete');
				current++;
				progressSteps.eq(current).addClass('is-active');
			}, 2500);
		}

		function wpaOptimizerFinishDbProgress(success, message) {
			clearInterval(assistkitSotDbProgressTimer);
			var modal = $('.assistkit-sot-modal--db-progress');
			var statusClass = success ? 'is-success' : 'is-error';
			var title = success ? __('Database cleanup complete', 'assistkit-site-optimizer-toolkit') : __('Database cleanup could not complete', 'assistkit-site-optimizer-toolkit');

			modal.removeClass('assistkit-sot-modal--locked');
			modal.find('.assistkit-sot-progress-step').removeClass('is-active').addClass(success ? 'is-complete' : '');
			modal.find('.assistkit-sot-modal-content').append(
				'<div class="assistkit-sot-modal-result ' + statusClass + '">' +
					'<strong>' + title + '</strong>' +
					'<span>' + wpaOptimizerEscapeHtml(message) + '</span>' +
				'</div>' +
				'<button type="button" class="button button-primary assistkit-sot-modal-done" data-assistkit-sot-modal-close>' + __('Close', 'assistkit-site-optimizer-toolkit') + '</button>'
			);
		}

		function wpaOptimizerUpdateDbRunButton() {
			$('.wpa-sot-run-db-now').prop('disabled', assistkitDbSettingsSaving > 0);
		}

		$(document).on('change', '.wpa-sot-db-cleanup-checkbox', function () {
			var checkbox = $(this);
			var item = checkbox.data('cleanup-item');
			var enabled = checkbox.is(':checked');
			var previous = !enabled;
			var status = $('[data-wpa-sot-cleanup-status="' + item + '"]');

			assistkitDbSettingsSaving++;
			wpaOptimizerUpdateDbRunButton();
			checkbox.prop('disabled', true);
			status.removeClass('is-saved is-error').addClass('is-saving').text(__('Saving…', 'assistkit-site-optimizer-toolkit'));

			$.ajax({
				url: mcss_params.ajaxurl,
				type: 'POST',
				dataType: 'JSON',
				data: {
					action: 'assistkit_sot_save_database_cleanup_item',
					mcss_nonce: $('input[name=mcss_nonce]').val(),
					item: item,
					enabled: enabled ? 1 : 0
				},
				error: function () {
					checkbox.prop('checked', previous);
					status.removeClass('is-saving is-saved').addClass('is-error').text(__('Could not save', 'assistkit-site-optimizer-toolkit'));
				},
				success: function (data) {
					if (data.status === 'success') {
						status.removeClass('is-saving is-error').addClass('is-saved').text(__('Saved', 'assistkit-site-optimizer-toolkit'));
					} else {
						checkbox.prop('checked', previous);
						status.removeClass('is-saving is-saved').addClass('is-error').text(data.message || __('Could not save', 'assistkit-site-optimizer-toolkit'));
					}
				},
				complete: function () {
					checkbox.prop('disabled', false);
					assistkitDbSettingsSaving = Math.max(0, assistkitDbSettingsSaving - 1);
					wpaOptimizerUpdateDbRunButton();
				}
			});
		});

		function wpaOptimizerRunDatabaseOptimization(button) {
			if (assistkitDbSettingsSaving > 0) {
				return;
			}

			var nonce = $('input[name=mcss_nonce]').val();

			button.prop('disabled', true).addClass('is-busy');
			wpaOptimizerShowDbProgress();

			$.ajax({
				url: mcss_params.ajaxurl,
				type: 'POST',
				dataType: 'JSON',
				data: {
					action: 'assistkit_sot_run_database_optimization_now',
					mcss_nonce: nonce
				},
				error: function (error) {
					var message = JSON.stringify(error);
					wpaOptimizerFinishDbProgress(false, message);
					$('.assistkit_sot_optimizer-form-feedback').alertify({
						type: 'error',
						content: message
					});
				},
				success: function (data) {
					if (data.status === 'success') {
						wpaOptimizerFinishDbProgress(true, data.message);
						$('.assistkit_sot_optimizer-form-feedback').alertify({
							type: 'success',
							content: data.message
						});
	
						if (data.last_run) {
							$('.wpa-sot-db-last-run').text(data.last_run);
						}
					} else {
						wpaOptimizerFinishDbProgress(false, data.message);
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
		}

		// Run database cleanup immediately from the Database settings card.
		$('.wpa-sot-run-db-now').on('click', function (event) {
			event.preventDefault();

			var button = $(this);

			if (assistkitDbSettingsSaving > 0) {
				return;
			}

			wpaOptimizerShowBackupDialog('run', function () {
				wpaOptimizerRunDatabaseOptimization(button);
			});
		});

		function wpaOptimizerLoadDatabaseTableManager() {
			var panel = $('[data-wpa-sot-database-panel="tables"]');
			var loader = panel.find('[data-assistkit-sot-table-loader]');

			if (!loader.length || loader.data('loading')) {
				return;
			}

			if (panel.prop('hidden') || !panel.closest('[data-wpa-sot-panel="database"]').hasClass('is-active')) {
				return;
			}

			loader.data('loading', true).attr('aria-busy', 'true');

			$.ajax({
				url: mcss_params.ajaxurl,
				type: 'POST',
				dataType: 'JSON',
				data: {
					action: 'assistkit_sot_load_database_table_manager',
					mcss_nonce: $('input[name=mcss_nonce]').val()
				},
				error: function () {
					loader.removeData('loading').attr('aria-busy', 'false');
					loader.find('.assistkit-sot-table-loading').addClass('is-error').html(
						'<div>' +
							'<strong>' + __('The database table scan could not be completed.', 'assistkit-site-optimizer-toolkit') + '</strong>' +
							'<span>' + __('Refresh the page or try the scan again.', 'assistkit-site-optimizer-toolkit') + '</span>' +
							'<button type="button" class="button button-secondary" data-wpa-sot-table-refresh>' + __('Try Again', 'assistkit-site-optimizer-toolkit') + '</button>' +
						'</div>'
					);
				},
				success: function (data) {
					if (data && data.status === 'success' && data.html) {
						loader.replaceWith(data.html);
						wpaOptimizerUpdateTableConversionButton();
						return;
					}

					loader.removeData('loading').attr('aria-busy', 'false');
					loader.find('.assistkit-sot-table-loading').addClass('is-error').html(
						'<div>' +
							'<strong>' + __('The database table scan could not be completed.', 'assistkit-site-optimizer-toolkit') + '</strong>' +
							'<span>' + wpaOptimizerEscapeHtml((data && data.message) || __('Refresh the page or try the scan again.', 'assistkit-site-optimizer-toolkit')) + '</span>' +
							'<button type="button" class="button button-secondary" data-wpa-sot-table-refresh>' + __('Try Again', 'assistkit-site-optimizer-toolkit') + '</button>' +
						'</div>'
					);
				}
			});
		}

		function wpaOptimizerResetDatabaseTableManager() {
			var panel = $('[data-wpa-sot-database-panel="tables"]');
			panel.html(
				'<section class="assistkit-sot-table-manager assistkit-sot-table-manager--loading" data-assistkit-sot-table-loader aria-busy="true">' +
					'<div class="assistkit-sot-table-heading"><div>' +
						'<h2>' + __('Table Optimization', 'assistkit-site-optimizer-toolkit') + '</h2>' +
						'<p>' + __('Review table engines, optimize WordPress tables manually, and convert eligible MyISAM tables to InnoDB.', 'assistkit-site-optimizer-toolkit') + '</p>' +
					'</div></div>' +
					'<div class="assistkit-sot-table-loading" role="status" aria-live="polite">' +
						'<span class="spinner is-active" aria-hidden="true"></span><div>' +
							'<strong>' + __('Checking database tables…', 'assistkit-site-optimizer-toolkit') + '</strong>' +
							'<span>' + __('AssistKit is reading table engines, sizes, and index compatibility.', 'assistkit-site-optimizer-toolkit') + '</span>' +
						'</div>' +
					'</div>' +
				'</section>'
			);
			wpaOptimizerLoadDatabaseTableManager();
		}

		function wpaOptimizerUpdateTableConversionButton() {
			var manager = $('[data-assistkit-sot-table-manager]');
			var button = manager.find('.wpa-sot-convert-tables');
			var checkboxes = manager.find('.wpa-sot-table-engine-checkbox:not(:disabled)');
			var selected = checkboxes.filter(':checked').length;
			var selectAll = manager.find('.wpa-sot-table-select-all');

			if (!button.length) {
				return;
			}

			button.prop('disabled', selected === 0);
			selectAll.prop('disabled', checkboxes.length === 0);
			selectAll.prop('checked', checkboxes.length > 0 && selected === checkboxes.length);
			selectAll.prop('indeterminate', selected > 0 && selected < checkboxes.length);

			if (selected === 0) {
				button.text(__('Select Tables to Convert', 'assistkit-site-optimizer-toolkit'));
			} else if (selected === checkboxes.length) {
				button.text(sprintf(_n('Convert %d Table to InnoDB', 'Convert All %d Tables to InnoDB', selected, 'assistkit-site-optimizer-toolkit'), selected));
			} else {
				button.text(sprintf(
					/* translators: %d: Number of selected tables. */
					_n('Convert %d Selected Table to InnoDB', 'Convert %d Selected Tables to InnoDB', selected, 'assistkit-site-optimizer-toolkit'), selected));
			}
		}

		function wpaOptimizerTableRowStatus(manager, tableName, status, message) {
			var statusElement = manager.find('[data-wpa-sot-table-status]').filter(function () {
				return $(this).attr('data-wpa-sot-table-status') === tableName;
			}).first();

			if (!statusElement.length) {
				return;
			}

			statusElement.removeClass('is-working is-converted is-optimized is-skipped is-failed')
				.addClass('is-' + status)
				.text(message || status);
		}

		function wpaOptimizerRunTableQueue(operation, tableNames, button) {
			var manager = button.closest('[data-assistkit-sot-table-manager]');
			var progress = manager.find('[data-wpa-sot-table-progress]');
			var progressBar = progress.find('progress');
			var progressTitle = progress.find('[data-wpa-sot-table-progress-title]');
			var progressMessage = progress.find('[data-wpa-sot-table-progress-message]');
			var refreshButton = progress.find('[data-wpa-sot-table-refresh]');
			var controls = manager.find('.wpa-sot-table-engine-checkbox, .wpa-sot-table-select-all, .wpa-sot-convert-tables, .wpa-sot-optimize-tables');
			var counts = {converted: 0, optimized: 0, skipped: 0, failed: 0};
			var requestAction = operation === 'convert' ? 'assistkit_sot_convert_database_table' : 'assistkit_sot_optimize_database_table';
			var index = 0;

			if (!tableNames.length) {
				return;
			}

			controls.each(function () {
				$(this).data('wpa-sot-was-disabled', $(this).prop('disabled'));
			}).prop('disabled', true);
			manager.attr('aria-busy', 'true').addClass('is-working');
			progress.prop('hidden', false).removeClass('is-success is-warning is-error');
			refreshButton.prop('hidden', true);
			progressBar.attr('max', tableNames.length).val(0);
			progressTitle.text(operation === 'convert' ? __('Converting tables to InnoDB…', 'assistkit-site-optimizer-toolkit') : __('Optimizing database tables…', 'assistkit-site-optimizer-toolkit'));
			progressMessage.text(sprintf(
				/* translators: %1$d: Number of tables in the queue. */
				__('Starting %1$d table(s). Keep this page open until the process finishes.', 'assistkit-site-optimizer-toolkit'), tableNames.length));

			function finishQueue() {
				var message;

				manager.attr('aria-busy', 'false').removeClass('is-working');
				controls.each(function () {
					var control = $(this);
					control.prop('disabled', !!control.data('wpa-sot-was-disabled'));
					control.removeData('wpa-sot-was-disabled');
				});

				if (operation === 'convert') {
					manager.find('[data-wpa-sot-table-row].is-complete .wpa-sot-table-engine-checkbox').prop({checked: false, disabled: true});
					message = sprintf(
						/* translators: 1: Converted count, 2: skipped count, 3: failed count. */
						__('Finished: %1$d converted, %2$d skipped, and %3$d failed.', 'assistkit-site-optimizer-toolkit'), counts.converted, counts.skipped, counts.failed);
				} else {
					message = sprintf(
						/* translators: 1: Optimized count, 2: failed count. */
						__('Finished: %1$d optimized and %2$d failed.', 'assistkit-site-optimizer-toolkit'), counts.optimized, counts.failed);
				}

				progressBar.val(tableNames.length);
				progressTitle.text(counts.failed ? __('Table maintenance finished with errors', 'assistkit-site-optimizer-toolkit') : __('Table maintenance complete', 'assistkit-site-optimizer-toolkit'));
				progressMessage.text(message);
				progress.addClass(counts.failed ? (counts.failed === tableNames.length ? 'is-error' : 'is-warning') : 'is-success');
				refreshButton.prop('hidden', false);
				wpaOptimizerUpdateTableConversionButton();

				$('.assistkit_sot_optimizer-form-feedback').alertify({
					type: counts.failed ? 'error' : 'success',
					content: message
				});
			}

			function runNextTable() {
				if (index >= tableNames.length) {
					finishQueue();
					return;
				}

				var tableName = tableNames[index];
				var result = null;
				progressMessage.text(sprintf(
					/* translators: 1: Current table number, 2: total tables, 3: table name. */
					__('Processing %1$d of %2$d: %3$s', 'assistkit-site-optimizer-toolkit'), index + 1, tableNames.length, tableName));
				wpaOptimizerTableRowStatus(manager, tableName, 'working', __('Working…', 'assistkit-site-optimizer-toolkit'));

				$.ajax({
					url: mcss_params.ajaxurl,
					type: 'POST',
					dataType: 'JSON',
					data: {
						action: requestAction,
						mcss_nonce: $('input[name=mcss_nonce]').val(),
						table_name: tableName
					}
				}).done(function (data) {
					result = data && data.result ? data.result : {
						status: 'failed',
						message: (data && data.message) || __('The database server did not return a valid result.', 'assistkit-site-optimizer-toolkit')
					};
				}).fail(function () {
					result = {
						status: 'failed',
						message: __('The request could not be completed. Check the connection and try this table again.', 'assistkit-site-optimizer-toolkit')
					};
				}).always(function () {
					result = result || {status: 'failed', message: __('The table request did not complete.', 'assistkit-site-optimizer-toolkit')};
					var status = Object.prototype.hasOwnProperty.call(counts, result.status) ? result.status : 'failed';
					counts[status]++;
					wpaOptimizerTableRowStatus(manager, tableName, status, result.message || status);

					if (operation === 'convert' && (status === 'converted' || status === 'skipped')) {
						manager.find('[data-wpa-sot-table-row]').filter(function () {
							return $(this).attr('data-wpa-sot-table-row') === tableName;
						}).addClass('is-complete');
					}

					index++;
					progressBar.val(index);
					runNextTable();
				});
			}

			runNextTable();
		}

		$(document).on('click', '[data-wpa-sot-table-refresh]', function (event) {
			event.preventDefault();
			wpaOptimizerResetDatabaseTableManager();
		});

		$(document).on('change', '.wpa-sot-table-engine-checkbox', function () {
			wpaOptimizerUpdateTableConversionButton();
		});

		$(document).on('change', '.wpa-sot-table-select-all', function () {
			var manager = $(this).closest('[data-assistkit-sot-table-manager]');
			manager.find('.wpa-sot-table-engine-checkbox:not(:disabled)').prop('checked', $(this).is(':checked'));
			wpaOptimizerUpdateTableConversionButton();
		});

		$(document).on('click', '.wpa-sot-convert-tables', function (event) {
			event.preventDefault();
			var button = $(this);
			var tableNames = button.closest('[data-assistkit-sot-table-manager]').find('.wpa-sot-table-engine-checkbox:checked:not(:disabled)').map(function () {
				return $(this).val();
			}).get();

			if (!tableNames.length) {
				return;
			}

			wpaOptimizerShowBackupDialog('engine_conversion', function () {
				wpaOptimizerRunTableQueue('convert', tableNames, button);
			});
		});

		$(document).on('click', '.wpa-sot-optimize-tables', function (event) {
			event.preventDefault();
			var button = $(this);
			var tableNames = button.closest('[data-assistkit-sot-table-manager]').find('[data-wpa-sot-all-tables] [data-wpa-sot-table-name]').map(function () {
				return $(this).attr('data-wpa-sot-table-name');
			}).get();

			if (!tableNames.length) {
				return;
			}

			wpaOptimizerShowBackupDialog('table_optimize', function () {
				wpaOptimizerRunTableQueue('optimize', tableNames, button);
			});
		});

			function wpaOptimizerLoadAutoloadManager() {
				var loader = $('[data-assistkit-sot-autoload-loader]');

				if (!loader.length || loader.data('loading')) {
					return;
				}

				if (loader.closest('[data-wpa-sot-database-panel="options"]').prop('hidden') || !loader.closest('[data-wpa-sot-panel="database"]').hasClass('is-active')) {
					return;
				}

				loader.data('loading', true).attr('aria-busy', 'true');

				$.ajax({
					url: mcss_params.ajaxurl,
					type: 'POST',
					dataType: 'JSON',
					data: {
						action: 'assistkit_sot_load_autoload_manager',
						mcss_nonce: $('input[name=mcss_nonce]').val()
					},
					error: function () {
						loader.removeData('loading').attr('aria-busy', 'false');
						loader.find('.assistkit-sot-autoload-loading').addClass('is-error').html(
							'<div>' +
								'<strong>' + __('The autoloaded options scan could not be completed.', 'assistkit-site-optimizer-toolkit') + '</strong>' +
								'<span>' + __('Refresh the page or try the scan again.', 'assistkit-site-optimizer-toolkit') + '</span>' +
								'<button type="button" class="button button-secondary assistkit-sot-autoload-retry">' + __('Try again', 'assistkit-site-optimizer-toolkit') + '</button>' +
							'</div>'
						);
					},
					success: function (data) {
						if (data && data.status === 'success' && data.html) {
							loader.replaceWith(data.html);
							return;
						}

						loader.removeData('loading').attr('aria-busy', 'false');
						loader.find('.assistkit-sot-autoload-loading').addClass('is-error').html(
							'<div>' +
								'<strong>' + __('The autoloaded options scan could not be completed.', 'assistkit-site-optimizer-toolkit') + '</strong>' +
								'<span>' + wpaOptimizerEscapeHtml((data && data.message) || __('Refresh the page or try the scan again.', 'assistkit-site-optimizer-toolkit')) + '</span>' +
								'<button type="button" class="button button-secondary assistkit-sot-autoload-retry">' + __('Try again', 'assistkit-site-optimizer-toolkit') + '</button>' +
							'</div>'
						);
					}
				});
			}

			function wpaOptimizerSetAutoloadBusy(manager, message) {
				manager.attr('aria-busy', 'true').addClass('is-scanning');
				manager.find('.assistkit-sot-autoload-scan-overlay').remove();
				manager.append(
					'<div class="assistkit-sot-autoload-scan-overlay" role="status" aria-live="polite">' +
						'<span class="spinner is-active" aria-hidden="true"></span>' +
						'<strong>' + message + '</strong>' +
					'</div>'
				);
			}

			function wpaOptimizerClearAutoloadBusy(manager) {
				manager.attr('aria-busy', 'false').removeClass('is-scanning');
				manager.find('.assistkit-sot-autoload-scan-overlay').remove();
			}

			$(document).on('click', '.assistkit-sot-autoload-retry', function () {
				var loader = $(this).closest('[data-assistkit-sot-autoload-loader]');
				loader.find('.assistkit-sot-autoload-loading').removeClass('is-error').html(
					'<span class="spinner is-active" aria-hidden="true"></span>' +
					'<div>' +
						'<strong>' + __('Scanning autoloaded options…', 'assistkit-site-optimizer-toolkit') + '</strong>' +
						'<span>' + __('AssistKit is checking the largest options against installed plugin and theme code.', 'assistkit-site-optimizer-toolkit') + '</span>' +
					'</div>'
				);
				wpaOptimizerLoadAutoloadManager();
			});

			$(document).on('assistkit:sot:section', function (event, section) {
				if (section === 'database') {
					wpaOptimizerLoadAutoloadManager();
				}
			});

			wpaOptimizerLoadAutoloadManager();

			// Change an option's autoload state without changing or exposing its value.
		$(document).on('click', '.assistkit-sot-autoload-action', function (event) {
			event.preventDefault();

			var button = $(this);
			var manager = button.closest('[data-assistkit-sot-autoload-manager]');
			var operation = button.data('operation');
			var optionName = button.attr('data-option') || '';
			var nonce = $('input[name=mcss_nonce]').val();

			if (!optionName || (operation !== 'disable' && operation !== 'restore')) {
				return;
			}

			if (operation === 'disable') {
				var confirmation = __('Disable autoload for this option?', 'assistkit-site-optimizer-toolkit') + '\n\n' + optionName + '\n\n' + __('The option will remain in the database. Test the related plugin or feature after making this change.', 'assistkit-site-optimizer-toolkit');

				if (!window.confirm(confirmation)) {
					return;
				}
			}

			button.prop('disabled', true).addClass('is-busy');
			wpaOptimizerSetAutoloadBusy(manager, __('Refreshing option ownership…', 'assistkit-site-optimizer-toolkit'));

			$.ajax({
				url: mcss_params.ajaxurl,
				type: 'POST',
				dataType: 'JSON',
				data: {
					action: 'assistkit_sot_set_option_autoload',
					mcss_nonce: nonce,
					operation: operation,
					option_name: optionName
				},
				error: function () {
					wpaOptimizerClearAutoloadBusy(manager);
					$('.assistkit_sot_optimizer-form-feedback').alertify({
						type: 'error',
						content: __('The autoload request could not be completed. Please refresh the page and try again.', 'assistkit-site-optimizer-toolkit')
					});
				},
				success: function (data) {
					if (data.status === 'success') {
						if (data.html && manager.length) {
							manager.replaceWith(data.html);
						}

						$('.assistkit_sot_optimizer-form-feedback').alertify({
							type: 'success',
							content: data.message
						});
					} else {
						wpaOptimizerClearAutoloadBusy(manager);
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

		function wpaOptimizerAutoUpdateTypeLabel(type) {
			return type === 'theme' ? __('Theme auto-updates', 'assistkit-site-optimizer-toolkit') : __('Plugin auto-updates', 'assistkit-site-optimizer-toolkit');
		}

		function wpaOptimizerUpdateAutoStatusRow(type, status) {
			var row = $('[data-wpa-sot-update-row="' + type + '"]');
			var value = row.find('.assistkit-sot-update-status-value');
			if (!status.manageable && value.is('button')) {
				var badge = $('<span class="assistkit-sot-update-status-value">');
				value.replaceWith(badge);
				value = badge;
			}
			value.text(status.value);
			row.find('.assistkit-sot-update-status-main span').text(status.note);
		}

		function wpaOptimizerRenderAutoUpdateItems(data) {
			var items = data.items || [];
			var type = data.type || 'plugin';
			var listMarkup = '';

			if (items.length) {
				listMarkup = '<div class="assistkit-sot-auto-update-select-row"><label><input type="checkbox" class="assistkit-sot-auto-update-select-all" checked> ' + __('Select all', 'assistkit-site-optimizer-toolkit') + '</label></div>';
				listMarkup += '<div class="assistkit-sot-auto-update-list">';
				items.forEach(function (item) {
					listMarkup += '<label class="assistkit-sot-auto-update-item"><input type="checkbox" class="assistkit-sot-auto-update-checkbox" value="' + wpaOptimizerEscapeHtml(item.key) + '" checked><span><strong>' + wpaOptimizerEscapeHtml(item.name) + '</strong><small>' + wpaOptimizerEscapeHtml(item.detail) + '</small></span></label>';
				});
				listMarkup += '</div><div class="assistkit-sot-modal-actions"><button type="button" class="button button-primary assistkit-sot-disable-auto-selected" data-type="' + wpaOptimizerEscapeHtml(type) + '">' + __('Disable selected', 'assistkit-site-optimizer-toolkit') + '</button><button type="button" class="button button-secondary assistkit-sot-disable-auto-all" data-type="' + wpaOptimizerEscapeHtml(type) + '">' + __('Disable all', 'assistkit-site-optimizer-toolkit') + '</button></div>';
			} else {
				listMarkup = '<p class="assistkit-sot-empty-state">' + __('Nothing is currently stored in WordPress auto-updates for this group.', 'assistkit-site-optimizer-toolkit') + '</p>';
			}

			wpaOptimizerOpenModal(
				'<h2 id="assistkit-sot-modal-title">' + wpaOptimizerAutoUpdateTypeLabel(type) + '</h2>' +
				'<p>' + __('These entries come from the WordPress auto-update option. Disabling them removes the stored selection, but a host, MU-plugin, or filter can still force update behavior outside this setting.', 'assistkit-site-optimizer-toolkit') + '</p>' +
				listMarkup,
				'assistkit-sot-modal--auto-updates',
				true
			);
		}

		function wpaOptimizerLoadAutoUpdateItems(type) {
			var nonce = $('input[name=mcss_nonce]').val();
			wpaOptimizerOpenModal('<h2 id="assistkit-sot-modal-title">' + wpaOptimizerAutoUpdateTypeLabel(type) + '</h2><p>' + __('Loading auto-update entries…', 'assistkit-site-optimizer-toolkit') + '</p>', 'assistkit-sot-modal--auto-updates', true);

			$.ajax({
				url: mcss_params.ajaxurl,
				type: 'POST',
				dataType: 'JSON',
				data: {
					action: 'assistkit_sot_get_auto_update_items',
					mcss_nonce: nonce,
					type: type
				},
				error: function (error) {
					$('.assistkit-sot-modal-content').html('<h2 id="assistkit-sot-modal-title">' + wpaOptimizerAutoUpdateTypeLabel(type) + '</h2><p class="assistkit-sot-modal-error">' + wpaOptimizerEscapeHtml(JSON.stringify(error)) + '</p>');
				},
				success: function (data) {
					if (data.status === 'success') {
						wpaOptimizerRenderAutoUpdateItems(data);
					} else {
						$('.assistkit-sot-modal-content').html('<h2 id="assistkit-sot-modal-title">' + wpaOptimizerAutoUpdateTypeLabel(type) + '</h2><p class="assistkit-sot-modal-error">' + wpaOptimizerEscapeHtml(data.message) + '</p>');
					}
				}
			});
		}

		$(document).on('click', '[data-wpa-sot-auto-update-trigger]', function (event) {
			event.preventDefault();
			wpaOptimizerLoadAutoUpdateItems($(this).data('type') || 'plugin');
		});

		$(document).on('change', '.assistkit-sot-auto-update-select-all', function () {
			$('.assistkit-sot-auto-update-checkbox').prop('checked', $(this).is(':checked'));
		});

		$(document).on('click', '.assistkit-sot-disable-auto-selected, .assistkit-sot-disable-auto-all', function (event) {
			event.preventDefault();

			var button = $(this);
			var type = button.data('type') || 'plugin';
			var disableAll = button.hasClass('assistkit-sot-disable-auto-all') ? 1 : 0;
			var items = [];

			if (!disableAll) {
				$('.assistkit-sot-auto-update-checkbox:checked').each(function () {
					items.push($(this).val());
				});
			}

			button.prop('disabled', true).addClass('is-busy');

			$.ajax({
				url: mcss_params.ajaxurl,
				type: 'POST',
				dataType: 'JSON',
				data: {
					action: 'assistkit_sot_disable_auto_updates',
					mcss_nonce: $('input[name=mcss_nonce]').val(),
					type: type,
					disable_all: disableAll,
					items: items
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
						wpaOptimizerUpdateAutoStatusRow(type, data.row);
						wpaOptimizerRenderAutoUpdateItems(data);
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


		var assistkitSotDiagnosticsLoaded = false;
		var assistkitSotDiagnosticsLoading = false;

		function wpaOptimizerDiagnosticStatusLabel(status) {
			var labels = {
				good: __('Good', 'assistkit-site-optimizer-toolkit'),
				informational: __('Informational', 'assistkit-site-optimizer-toolkit'),
				recommended: __('Recommended', 'assistkit-site-optimizer-toolkit'),
				critical: __('Critical', 'assistkit-site-optimizer-toolkit'),
				unavailable: __('Unavailable', 'assistkit-site-optimizer-toolkit')
			};

			return labels[status] || labels.unavailable;
		}

		function wpaOptimizerRenderDiagnosticCard(result) {
			var status = result.status || 'unavailable';
			var details = result.details ?
				'<details class="assistkit-sot-diagnostic-details"><summary>' + __('Technical details', 'assistkit-site-optimizer-toolkit') + '</summary><p>' + wpaOptimizerEscapeHtml(result.details) + '</p></details>' : '';
			var action = result.action_url && result.action_label ?
				'<a class="assistkit-sot-diagnostic-action" href="' + wpaOptimizerEscapeHtml(result.action_url) + '">' + wpaOptimizerEscapeHtml(result.action_label) + '</a>' : '';

			return '<article class="assistkit-sot-diagnostic-card is-' + wpaOptimizerEscapeHtml(status) + '">' +
				'<div class="assistkit-sot-diagnostic-card-header">' +
					'<h4>' + wpaOptimizerEscapeHtml(result.label) + '</h4>' +
					'<span class="assistkit-sot-diagnostic-status is-' + wpaOptimizerEscapeHtml(status) + '">' + wpaOptimizerDiagnosticStatusLabel(status) + '</span>' +
				'</div>' +
				'<p>' + wpaOptimizerEscapeHtml(result.summary) + '</p>' +
				details + action +
			'</article>';
		}

		function wpaOptimizerRenderDiagnostics(payload, cached) {
			var diagnostics = $('[data-assistkit-sot-diagnostics]');
			var results = payload.results || [];
			var counts = payload.counts || {};
			var groups = diagnostics.find('[data-assistkit-sot-diagnostics-groups]');

			diagnostics.find('[data-diagnostic-results]').empty();

			results.forEach(function (result) {
				var target = diagnostics.find('[data-diagnostic-results="' + result.group + '"]');
				if (target.length) {
					target.append(wpaOptimizerRenderDiagnosticCard(result));
				}
			});

			diagnostics.find('[data-diagnostic-count]').each(function () {
				var status = $(this).data('diagnostic-count');
				$(this).text(counts[status] || 0);
			});

			var checkedText = __('Last checked:', 'assistkit-site-optimizer-toolkit') + ' ' + (payload.checked_label || __('just now', 'assistkit-site-optimizer-toolkit'));
			if (payload.duration !== undefined) {
				checkedText += ' · ' + __('Completed in', 'assistkit-site-optimizer-toolkit') + ' ' + payload.duration + ' ' + __('seconds', 'assistkit-site-optimizer-toolkit');
			}
			if (cached) {
				checkedText += ' · ' + __('Recent cached results', 'assistkit-site-optimizer-toolkit');
			}

			diagnostics.find('[data-assistkit-sot-diagnostics-checked]').text(checkedText);
			diagnostics.find('[data-assistkit-sot-diagnostics-summary]').prop('hidden', false);
			diagnostics.find('[data-assistkit-sot-diagnostics-loading]').prop('hidden', true);
			groups.prop('hidden', false);
			assistkitSotDiagnosticsLoaded = true;
		}

		function wpaOptimizerRunDiagnostics(force) {
			var diagnostics = $('[data-assistkit-sot-diagnostics]');
			if (!diagnostics.length || assistkitSotDiagnosticsLoading || (!force && assistkitSotDiagnosticsLoaded)) {
				return;
			}

			var button = diagnostics.find('.assistkit-sot-run-diagnostics');
			var originalText = button.text();
			assistkitSotDiagnosticsLoading = true;
			button.prop('disabled', true).addClass('is-busy').text(__('Running…', 'assistkit-site-optimizer-toolkit'));
			diagnostics.find('[data-assistkit-sot-diagnostics-error]').prop('hidden', true).empty();
			diagnostics.find('[data-assistkit-sot-diagnostics-loading]').prop('hidden', false);

			$.ajax({
				url: mcss_params.ajaxurl,
				type: 'POST',
				dataType: 'JSON',
				data: {
					action: 'assistkit_sot_run_diagnostics',
					mcss_nonce: $('input[name=mcss_nonce]').val(),
					force: force ? 1 : 0
				},
				error: function (error) {
					var message = error && error.responseJSON && error.responseJSON.message ? error.responseJSON.message : __('Diagnostics could not complete. Review the browser or PHP error log and try again.', 'assistkit-site-optimizer-toolkit');
					diagnostics.find('[data-assistkit-sot-diagnostics-error]').prop('hidden', false).text(message);
				},
				success: function (data) {
					if (data.status === 'success' && data.data) {
						wpaOptimizerRenderDiagnostics(data.data, !!data.cached);
					} else {
						diagnostics.find('[data-assistkit-sot-diagnostics-error]').prop('hidden', false).text(data.message || __('Diagnostics could not complete.', 'assistkit-site-optimizer-toolkit'));
					}
				},
				complete: function () {
					assistkitSotDiagnosticsLoading = false;
					button.prop('disabled', false).removeClass('is-busy').text(originalText);
					diagnostics.find('[data-assistkit-sot-diagnostics-loading]').prop('hidden', true);
				}
			});
		}

		$(document).on('click', '.assistkit-sot-run-diagnostics', function (event) {
			event.preventDefault();
			wpaOptimizerRunDiagnostics(true);
		});

		$(document).on('assistkit:sot:section', function (event, section) {
			if (section === 'diagnostics') {
				wpaOptimizerRunDiagnostics(false);
			}
		});

		if ($('[data-wpa-sot-panel="diagnostics"]').hasClass('is-active')) {
			wpaOptimizerRunDiagnostics(false);
		}

	// Load only interpreted Scheduled Task Health problems, never a raw task list.
	var assistkitTaskHealthLoaded = false;
	var assistkitTaskHealthLoading = false;

	function wpaOptimizerLoadTaskHealth(force) {
		var health = $('[data-assistkit-sot-task-health]');

		if (!health.length || assistkitTaskHealthLoading || (!force && assistkitTaskHealthLoaded)) {
			return;
		}

		var button = health.find('.assistkit-sot-task-health-refresh');
		var originalText = button.text();
		assistkitTaskHealthLoading = true;
		button.prop('disabled', true).addClass('is-busy').text(__('Checking…', 'assistkit-site-optimizer-toolkit'));
		health.find('[data-assistkit-sot-task-health-error]').prop('hidden', true).empty();
		health.find('[data-assistkit-sot-task-health-loading]').prop('hidden', false);

		$.ajax({
			url: mcss_params.ajaxurl,
			type: 'POST',
			dataType: 'JSON',
			data: {
				action: 'assistkit_sot_load_scheduled_task_health',
				mcss_nonce: $('input[name=mcss_nonce]').val()
			},
			error: function (error) {
				var message = error && error.responseJSON && error.responseJSON.message ? error.responseJSON.message : __('Scheduled task health could not be checked. Review the PHP error log and try again.', 'assistkit-site-optimizer-toolkit');
				health.find('[data-assistkit-sot-task-health-error]').prop('hidden', false).text(message);
			},
			success: function (data) {
				if (data.status === 'success' && data.html) {
					health.find('[data-assistkit-sot-task-health-results]').html(data.html);
					assistkitTaskHealthLoaded = true;
				} else {
					health.find('[data-assistkit-sot-task-health-error]').prop('hidden', false).text(data.message || __('Scheduled task health could not be checked.', 'assistkit-site-optimizer-toolkit'));
				}
			},
			complete: function () {
				assistkitTaskHealthLoading = false;
				button.prop('disabled', false).removeClass('is-busy').text(originalText);
				health.find('[data-assistkit-sot-task-health-loading]').prop('hidden', true);
			}
		});
	}

	$(document).on('click', '.assistkit-sot-task-health-refresh', function (event) {
		event.preventDefault();
		wpaOptimizerLoadTaskHealth(true);
	});

	$(document).on('click', '.assistkit-sot-task-health-action', function (event) {
		event.preventDefault();

		var button = $(this);
		var health = button.closest('[data-assistkit-sot-task-health]');
		var confirmation = button.data('confirm');

		if (confirmation && !window.confirm(confirmation)) {
			return;
		}

		health.find('.assistkit-sot-task-health-action, .assistkit-sot-task-health-refresh').prop('disabled', true);
		button.addClass('is-busy');
		health.find('[data-assistkit-sot-task-health-error]').prop('hidden', true).empty();

		$.ajax({
			url: mcss_params.ajaxurl,
			type: 'POST',
			dataType: 'JSON',
			data: {
				action: 'assistkit_sot_scheduled_task_action',
				mcss_nonce: $('input[name=mcss_nonce]').val(),
				issue_id: button.data('task-issue'),
				task_action: button.data('task-action')
			},
			error: function (error) {
				var message = error && error.responseJSON && error.responseJSON.message ? error.responseJSON.message : __('The scheduled task action could not be completed.', 'assistkit-site-optimizer-toolkit');
				health.find('[data-assistkit-sot-task-health-error]').prop('hidden', false).text(message);
			},
			success: function (data) {
				if (data.status === 'success' && data.html) {
					health.find('[data-assistkit-sot-task-health-results]').html(data.html);
					$('.assistkit_sot_optimizer-form-feedback').alertify({
						type: 'success',
						content: data.message
					});
				} else {
					health.find('[data-assistkit-sot-task-health-error]').prop('hidden', false).text(data.message || __('The scheduled task action could not be completed.', 'assistkit-site-optimizer-toolkit'));
				}
			},
			complete: function () {
				button.removeClass('is-busy');
				health.find('.assistkit-sot-task-health-action, .assistkit-sot-task-health-refresh').prop('disabled', false);
			}
		});
	});

	$(document).on('assistkit:sot:section', function (event, section) {
		if (section === 'cron') {
			wpaOptimizerLoadTaskHealth(false);
		}
	});

	if ($('[data-wpa-sot-panel="cron"]').hasClass('is-active')) {
		wpaOptimizerLoadTaskHealth(false);
	}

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
