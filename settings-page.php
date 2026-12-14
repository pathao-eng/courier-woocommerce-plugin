<?php
defined('ABSPATH') || exit;
defined('PTC_PLUGIN_PAGE_TYPE') || define('PTC_PLUGIN_PAGE_TYPE', 'pt_hms_orders');
defined('PTC_PLUGIN_SETTINGS_PAGE_TYPE') || define('PTC_PLUGIN_SETTINGS_PAGE_TYPE', 'pt_hms_settings');

add_action('wp_ajax_pathao_verify_credentials', 'pathao_verify_credentials_callback');
add_action('wp_ajax_pathao_save_settings', 'pathao_save_settings_callback');
add_action('wp_ajax_reset_token', 'ajax_reset_token');
add_action('admin_menu', 'pt_hms_menu_page'); // Admin menu setup, Pathao Courier page
add_action('admin_menu', 'pt_hms_orders_page'); // submenu settings page
add_action('admin_init', 'pt_hms_settings_init');

function pathao_verify_credentials_callback()
{
    if (!current_user_can('manage_options')) {
        wp_send_json_error(array('message' => __('Unauthorized user privileges.', 'pathao-courier')), 403);
    }

    check_ajax_referer('pathao_api_validation_nonce', 'security');

    $client_id = isset($_POST['client_id'])
        ? sanitize_text_field(wp_unslash($_POST['client_id']))
        : '';
    $client_secret = isset($_POST['client_secret'])
        ? sanitize_text_field(wp_unslash($_POST['client_secret']))
        : '';
    $environment = isset($_POST['environment'])
        ? sanitize_key(wp_unslash($_POST['environment']))
        : 'live';

    if (empty($client_id) || empty($client_secret)) {
        wp_send_json_error(array('message' => __('Credentials cannot be empty.', 'pathao-courier')), 400);
    }

    if (!in_array($environment, array('live', 'staging'), true)) {
        wp_send_json_error(array('message' => __('Invalid API environment.', 'pathao-courier')), 400);
    }

    $data = issue_access_token(
        $client_id,
        $client_secret,
        $environment
    );

    if (is_wp_error($data)) {
        $error_data = $data->get_error_data();
        $status = is_array($error_data) && !empty($error_data['status'])
            ? (int)$error_data['status']
            : 502;

        if ('pathao_api_error' !== $data->get_error_code()) {
            error_log('Pathao API Transport Failure: ' . $data->get_error_message());
        }

        wp_send_json_error(array('message' => $data->get_error_message()), $status);
    }

    if (empty($data['access_token'])) {
        $message = !empty($data['message'])
            ? sanitize_text_field($data['message'])
            : __('The API credentials could not be verified.', 'pathao-courier');
        wp_send_json_error(array('message' => $message), 401);
    }

    wp_send_json_success(array(
        'message' => __('Connection established and verified successfully!', 'pathao-courier'),
    ));
}

function ptc_generate_webhook_secret()
{
    return wp_generate_password(40, false, false);
}

function pathao_save_settings_callback()
{
    if (!current_user_can('manage_options')) {
        wp_send_json_error(array('message' => __('Unauthorized user privileges.', 'pathao-courier')), 403);
    }

    check_ajax_referer('pathao_save_settings_nonce', 'security');

    $submitted = isset($_POST['pt_hms_settings']) && is_array($_POST['pt_hms_settings'])
        ? wp_unslash($_POST['pt_hms_settings'])
        : array();

    $environment = isset($submitted['environment'])
        ? sanitize_key($submitted['environment'])
        : 'live';

    if (!in_array($environment, array('live', 'staging'), true)) {
        wp_send_json_error(array('message' => __('Invalid API environment.', 'pathao-courier')), 400);
    }

    $current = get_option('pt_hms_settings', array());
    $current = is_array($current) ? $current : array();

    $client_secret = isset($submitted['client_secret'])
        ? sanitize_text_field($submitted['client_secret'])
        : '';
    $webhook_secret = isset($submitted['webhook_secret'])
        ? sanitize_text_field($submitted['webhook_secret'])
        : '';
    if ('' === $webhook_secret) {
        $webhook_secret = ptc_generate_webhook_secret();
    }

    $settings = array_merge($current, array(
        'client_id' => isset($submitted['client_id'])
            ? sanitize_text_field($submitted['client_id'])
            : '',
        'client_secret' => $client_secret,
        'environment' => $environment,
        'webhook_secret' => $webhook_secret,
    ));

    $credentials_changed = ($current['client_id'] ?? '') !== $settings['client_id']
        || ($current['client_secret'] ?? '') !== $settings['client_secret']
        || ($current['environment'] ?? 'live') !== $settings['environment'];

    update_option('pt_hms_settings', $settings);

    if ($credentials_changed) {
        delete_option('pt_hms_token_data');
    }

    wp_send_json_success(array(
        'message' => __('Settings saved successfully.', 'pathao-courier'),
        'webhook_secret' => $webhook_secret,
    ));
}

function ajax_reset_token()
{
    if (!current_user_can('manage_options')) {
        wp_send_json_error(array('message' => __('Unauthorized user privileges.', 'pathao-courier')), 403);
    }

    check_ajax_referer('pathao_api_validation_nonce', 'security');

    $token = pt_hms_get_token(true);
    if ($token) {
        wp_send_json_success(array('access_token' => $token));
    } else {
        wp_send_json_error(array('message' => 'Failed to retrieve the token.'));
    }
}

function pt_hms_menu_page()
{
    add_menu_page(
        'Pathao Courier',
        'Pathao Courier',
        'manage_options',
        PTC_PLUGIN_SETTINGS_PAGE_TYPE,
        'pt_hms_settings_page_callback',
        'dashicons-car',
        6
    );
}

// Render the settings page
function pt_hms_settings_page_callback()
{
    $settings = get_option('pt_hms_settings', array());
    $settings = is_array($settings) ? $settings : array();
    $has_saved_credentials = !empty($settings['client_id'])
        && !empty($settings['client_secret'])
        && !empty($settings['environment']);
    ?>
    <div class="wrap">
        <div style="margin: 20px 0 20px;">
            <div>
            <div>
                <img src="<?php echo PTC_PLUGIN_URL . 'assets/images/courier-logo.svg'; ?>" 
                     alt="Pathao Courier Logo" 
                     style="height: 35px;">
                <h1 style="margin: 0; padding: 0; font-size: 23px; font-weight: 400;">Pathao Courier Settings</h1>
            </div>
            </div>
        </div>



        <!-- Add Toast Container -->
        <div id="ptc-toast-container" style="position: fixed; top: 50px; right: 20px; z-index: 9999;"></div>

        <!-- Add Toast Styles -->
        <style>
            .ptc-toast {
                min-width: 300px;
                margin-bottom: 10px;
                padding: 15px 20px;
                border-radius: 4px;
                box-shadow: 0 4px 12px rgba(0, 0, 0, 0.15);
                font-size: 14px;
                opacity: 0;
                transform: translateX(100%);
                transition: all 0.3s ease-in-out;
            }

            .ptc-toast.show {
                opacity: 1;
                transform: translateX(0);
            }

            .ptc-toast-error {
                background: #fff;
                border-left: 4px solid #dc3232;
            }

            .ptc-toast-success {
                background: #fff;
                border-left: 4px solid #46b450;
            }

            .ptc-toast-title {
                font-weight: 600;
                margin-bottom: 5px;
            }

            .ptc-toast-message {
                color: #555;
            }

            .ptc-settings-actions {
                display: flex;
                flex-wrap: wrap;
                align-items: center;
                gap: 10px;
                margin-top: 20px;
            }

            .ptc-settings-actions .button {
                margin: 0;
            }

            .ptc-settings-feedback {
                margin-top: 10px;
            }

            .ptc-settings-feedback span {
                display: block;
            }

            .ptc-secret-input-wrap {
                position: relative;
                display: inline-flex;
                align-items: center;
                max-width: 100%;
            }

            .ptc-secret-input-wrap input {
                padding-right: 36px;
            }

            .ptc-toggle-visibility {
                position: absolute;
                right: 6px;
                top: 50%;
                transform: translateY(-50%);
                background: transparent;
                border: 0;
                padding: 2px;
                margin: 0;
                cursor: pointer;
                color: #646970;
                display: inline-flex;
                align-items: center;
                justify-content: center;
                line-height: 1;
            }

            .ptc-toggle-visibility:hover,
            .ptc-toggle-visibility:focus {
                color: #1d2327;
            }
        </style>

        <div class="card" style="max-width: 800px; padding: 20px; margin-top: 20px;">
            <form method="post" action="options.php">
                <?php
                settings_fields('pt_hms_settings_group');
                do_settings_sections('pt_hms_settings');
                ?>
                <div class="ptc-settings-actions">
                    <button type="button" id="fetch-token-btn" class="button button-primary"<?php echo $has_saved_credentials ? ' style="display: none;"' : ''; ?>>
                        <span class="dashicons dashicons-test" style="margin: 4px 5px 0 0;"></span>
                        Test API Connection
                    </button>

                    <span id="pathao-save-settings-control" style="display: none;">
                        <?php submit_button('Save Settings', 'primary', 'submit', false); ?>
                    </span>

                    <button type="button" id="reset-token-btn" class="button button-secondary"<?php echo $has_saved_credentials ? '' : ' style="display: none;"'; ?>>
                        <span class="dashicons dashicons-update" style="margin: 4px 5px 0 0;"></span>
                        Reset Token
                    </button>
                </div>

                <div class="ptc-settings-feedback">
                    <span id="pathao-settings-save-feedback" aria-live="polite"></span>
                    <span id="pathao-connection-status-feedback" aria-live="polite"></span>
                </div>
            </form>
        </div>

        
        <!-- Merchant Info (fetched from API, stored in localStorage) -->
        <div class="card" id="ptc-merchant-info-card" style="max-width: 800px; padding: 20px; margin-top: 20px;">
            <h2 style="margin-top: 0;">Merchant Info</h2>
            <div id="ptc-merchant-info-content">
                <p class="description">Loading…</p>
            </div>
            <p style="margin-top: 12px;">
                <button type="button" id="ptc-refresh-merchant-btn" class="button button-secondary">
                    <span class="dashicons dashicons-update" style="margin: 4px 5px 0 0; vertical-align: middle;"></span>
                    Refresh merchant info
                </button>
            </p>
        </div>

        
        <!-- Data Synchronization Section (hidden when country_id = 1) -->
        <div id="ptc-data-sync-card" class="card" style="max-width: 800px; padding: 20px; margin-top: 20px;">
            <h2 style="margin-top: 0;">Data Synchronization</h2>
            <p class="description">Preload city, zone, and area data to speed up order creation.</p>

            <div style="margin-top: 15px;">
                <button type="button" id="preload-city-zones-btn" class="button button-secondary">
                    <span class="dashicons dashicons-database-import" style="margin: 4px 5px 0 0;"></span>
                    Preload City, Zone, Area & Store
                </button>
            </div>

            <div id="preload-progress-container" style="display: none; margin-top: 20px;">
                <div style="display: flex; justify-content: space-between; margin-bottom: 5px;">
                    <span id="preload-status-text" style="font-weight: 600;">Starting...</span>
                    <span id="preload-percentage">0%</span>
                </div>
                <div style="background: #f0f0f1; border-radius: 4px; height: 20px; overflow: hidden;">
                    <div id="preload-progress-bar" style="background: #2271b1; height: 100%; width: 0%; transition: width 0.3s;"></div>
                </div>
            </div>
        </div>

        <script type="text/javascript">
            jQuery(document).ready(function ($) {
                let hasSavedCredentials = <?php echo $has_saved_credentials ? 'true' : 'false'; ?>;
                let savedCredentials = {
                    clientId: $('#client_id').val(),
                    clientSecret: $('#client_secret').val(),
                    environment: $('#client_environment').val()
                };
                let savedWebhookSecret = $('#webhook_secret').val();

                function currentCredentials() {
                    return {
                        clientId: $('#client_id').val(),
                        clientSecret: $('#client_secret').val(),
                        environment: $('#client_environment').val()
                    };
                }

                function credentialsMatchSaved() {
                    const current = currentCredentials();

                    return hasSavedCredentials
                        && current.clientId === savedCredentials.clientId
                        && current.clientSecret === savedCredentials.clientSecret
                        && current.environment === savedCredentials.environment;
                }

                function webhookSecretMatchesSaved() {
                    return $('#webhook_secret').val() === savedWebhookSecret;
                }

                function updateSettingsActionButtons() {
                    if (credentialsMatchSaved()) {
                        $('#fetch-token-btn').hide();
                        $('#reset-token-btn').show();

                        if (webhookSecretMatchesSaved()) {
                            $('#pathao-save-settings-control').hide();
                        } else {
                            $('#pathao-save-settings-control').show();
                        }
                        return;
                    }

                    $('#fetch-token-btn').show();
                    $('#pathao-save-settings-control, #reset-token-btn').hide();
                    $('#pathao-settings-save-feedback, #pathao-connection-status-feedback').text('');
                }

                $('#client_id, #client_secret, #client_environment, #webhook_secret').on('input change', function () {
                    updateSettingsActionButtons();
                });

                $('.ptc-toggle-visibility').on('click', function () {
                    const $button = $(this);
                    const $input = $('#' + $button.data('target'));
                    const $icon = $button.find('.dashicons');

                    if (!$input.length) {
                        return;
                    }

                    const isHidden = $input.attr('type') === 'password';
                    $input.attr('type', isHidden ? 'text' : 'password');
                    $button.attr('aria-pressed', isHidden ? 'true' : 'false');
                    $button.attr('aria-label', isHidden ? 'Hide value' : 'Show value');
                    $icon.toggleClass('dashicons-visibility', !isHidden);
                    $icon.toggleClass('dashicons-hidden', isHidden);
                });

                function showToast(title, message, type = 'error') {
                    const toast = $('<div>', {
                        class: 'ptc-toast ptc-toast-' + (type === 'success' ? 'success' : 'error')
                    });
                    toast.append($('<div>', { class: 'ptc-toast-title', text: title }));
                    toast.append($('<div>', { class: 'ptc-toast-message', text: message }));

                    $('#ptc-toast-container').append(toast);

                    // Trigger reflow to enable animation
                    toast[0].offsetHeight;

                    // Show toast
                    toast.addClass('show');

                    // Remove toast after 4 seconds
                    setTimeout(() => {
                        toast.removeClass('show');
                        setTimeout(() => toast.remove(), 300);
                    }, 4000);
                }

                $('form[action="options.php"]').on('submit', function (event) {
                    event.preventDefault();

                    const $form = $(this);
                    const $button = $form.find(':submit').first();
                    const $feedback = $('#pathao-settings-save-feedback');
                    const originalLabel = $button.val();
                    const data = $form.serializeArray();

                    data.push({ name: 'action', value: 'pathao_save_settings' });
                    data.push({
                        name: 'security',
                        value: '<?php echo esc_js(wp_create_nonce('pathao_save_settings_nonce')); ?>'
                    });

                    $button.prop('disabled', true).val('Saving...');
                    $feedback.css('color', '').text('');

                    $.ajax({
                        url: ajaxurl,
                        method: 'POST',
                        data: data,
                        success: function (response) {
                            if (response.success) {
                                showToast('Success', response.data.message, 'success');
                                $feedback.css('color', '#008a20').text('\u2714 ' + response.data.message);
                                hasSavedCredentials = true;
                                savedCredentials = currentCredentials();
                                if (response.data && response.data.webhook_secret) {
                                    $('#webhook_secret').val(response.data.webhook_secret);
                                }
                                savedWebhookSecret = $('#webhook_secret').val();
                                $('#pathao-save-settings-control').hide();
                                $('#reset-token-btn').show();
                                return;
                            }

                            const message = response.data && response.data.message
                                ? response.data.message
                                : 'Settings could not be saved.';
                            showToast('Save Failed', message);
                            $feedback.css('color', '#d63638').text('\u2716 ' + message);
                        },
                        error: function (xhr) {
                            const message = xhr.responseJSON && xhr.responseJSON.data && xhr.responseJSON.data.message
                                ? xhr.responseJSON.data.message
                                : 'The server could not save the settings. Please try again.';
                            showToast('Save Failed', message);
                            $feedback.css('color', '#d63638').text('\u2716 ' + message);
                        },
                        complete: function () {
                            $button.prop('disabled', false).val(originalLabel);
                        }
                    });
                });

                $('#fetch-token-btn').on('click', function () {
                    const $btn = $(this);
                    const $feedback = $('#pathao-connection-status-feedback');
                    $btn.prop('disabled', true).text('Testing...');
                    $feedback.css('color', '').text('');

                    let clientId = $('#client_id').val();
                    let clientSecret = $('#client_secret').val();
                    let environment = $('#client_environment').val();

                    if (!clientId || !clientSecret || !environment) {
                        showToast('Validation Error', 'Please fill in all required fields.');
                        $feedback.css('color', '#d63638').text('Credentials cannot be empty.');
                        $btn.prop('disabled', false).html('<span class="dashicons dashicons-test" style="margin: 4px 5px 0 0;"></span>Test API Connection');
                        return;
                    }

                    $.ajax({
                        url: ajaxurl,
                        method: 'POST',
                        data: {
                            action: 'pathao_verify_credentials',
                            client_id: clientId,
                            client_secret: clientSecret,
                            environment: environment,
                            security: '<?php echo esc_js(wp_create_nonce('pathao_api_validation_nonce')); ?>'
                        },
                        success: function (response) {
                            if (response.success) {
                                showToast('Success', response.data.message, 'success');
                                $feedback.css('color', '#008a20').text('\u2714 ' + response.data.message);
                                $('#fetch-token-btn').hide();
                                $('#pathao-save-settings-control').show();
                            } else {
                                const message = response.data && response.data.message ? response.data.message : 'Unable to verify the API credentials.';
                                showToast('Connection Failed', message);
                                $feedback.css('color', '#d63638').text('\u2716 ' + message);
                            }
                        },
                        error: function (xhr) {
                            const message = xhr.responseJSON && xhr.responseJSON.data && xhr.responseJSON.data.message
                                ? xhr.responseJSON.data.message
                                : 'The connection test could not be completed. Please try again.';
                            showToast('Connection Failed', message);
                            $feedback.css('color', '#d63638').text('\u2716 ' + message);
                        },
                        complete: function () {
                            $btn.prop('disabled', false).html('<span class="dashicons dashicons-test" style="margin: 4px 5px 0 0;"></span>Test API Connection');
                        }
                    });
                });

                $('#reset-token-btn').on('click', function () {
                    const $btn = $(this);
                    $btn.prop('disabled', true).text('Resetting...');

                    $.ajax({
                        url: ajaxurl,
                        method: 'POST',
                        data: {
                            action: 'reset_token',
                            security: '<?php echo esc_js(wp_create_nonce('pathao_api_validation_nonce')); ?>'
                        },
                        success: function (response) {
                            if (response.success) {
                                showToast('Success', 'Token has been successfully reset.', 'success');
                            } else {
                                showToast('Reset Failed', response.data.message);
                            }
                        },
                        error: function () {
                            showToast('Error', 'An error occurred while resetting the token.');
                        },
                        complete: function () {
                            $btn.prop('disabled', false).html('<span class="dashicons dashicons-update" style="margin: 4px 5px 0 0;"></span>Reset Token');
                        }
                    });
                });

                // Merchant info: fetch from /aladdin/api/v1/user, store in localStorage, show short summary
                var PTC_USER_STORAGE_KEY = 'ptc_user';

                function escapeHtml(str) {
                    if (str == null || str === '') return '—';
                    var div = document.createElement('div');
                    div.textContent = str;
                    return div.innerHTML;
                }

                function renderMerchantInfo(apiResponse) {
                    var $content = $('#ptc-merchant-info-content');
                    if (!apiResponse || !apiResponse.data) {
                        $content.html('<p class="description">Connect your API and save settings to see merchant info.</p>');
                        return;
                    }
                    var d = apiResponse.data;
                    if (d.country_id === 1) {
                        $('#ptc-data-sync-card').hide();
                    }
                    var html = '<table class="widefat striped" style="max-width: 480px;">' +
                        '<tr><th style="width: 140px;">Merchant</th><td>' + escapeHtml(d.merchant_name) + '</td></tr>' +
                        '<tr><th>Email</th><td>' + escapeHtml(d.user_email) + '</td></tr>' +
                        '<tr><th>Phone</th><td>' + escapeHtml(d.user_phone) + '</td></tr>' +
                        '<tr><th>Merchant Country</th><td>' + escapeHtml(d.country_id = 1 ? 'Bangladesh' : 'Nepal') + '</td></tr>' +
                        '</table>';
                    $content.html(html);
                }

                function fetchMerchantInfo() {
                    var $content = $('#ptc-merchant-info-content');
                    var $btn = $('#ptc-refresh-merchant-btn');
                    $content.html('<p class="description">Loading…</p>');
                    $btn.prop('disabled', true);

                    $.post(ajaxurl, { action: 'get_ptc_user' })
                        .done(function (response) {
                            if (response.success && response.data) {
                                try {
                                    localStorage.setItem(PTC_USER_STORAGE_KEY, JSON.stringify(response.data));
                                } catch (e) {}
                                renderMerchantInfo(response.data);
                            } else {
                                var cached = null;
                                try {
                                    var raw = localStorage.getItem(PTC_USER_STORAGE_KEY);
                                    if (raw) cached = JSON.parse(raw);
                                } catch (e) {}
                                if (cached && cached.data) {
                                    renderMerchantInfo(cached);
                                } else {
                                    $content.html('<p class="description">Could not load merchant info. Save your API settings and try again.</p>');
                                }
                            }
                        })
                        .fail(function () {
                            var cached = null;
                            try {
                                var raw = localStorage.getItem(PTC_USER_STORAGE_KEY);
                                if (raw) cached = JSON.parse(raw);
                            } catch (e) {}
                            if (cached && cached.data) {
                                renderMerchantInfo(cached);
                            } else {
                                $content.html('<p class="description">Could not load merchant info. Save your API settings and try again.</p>');
                            }
                        })
                        .always(function () {
                            $btn.prop('disabled', false);
                        });
                }


                try {
                    var raw = localStorage.getItem(PTC_USER_STORAGE_KEY);
                    if (raw) {
                        var cached = JSON.parse(raw);
                        if (cached && cached.data) {
                            renderMerchantInfo(cached);
                            if (cached.data.country_id === 1) {
                                $('#ptc-data-sync-card').hide()
                            };
                        }
                    } else {
                        renderMerchantInfo(null);
                    }
                } catch (e) {}

                $('#ptc-refresh-merchant-btn').on('click', function () {
                    fetchMerchantInfo();
                    if (typeof LocationDataManager !== 'undefined') {
                        LocationDataManager.getStores(true).catch(function(err) {
                            console.error('Failed to refresh stores:', err);
                        });
                    }
                });
            });
        </script>
    </div>
    <?php
}

// Add submenu page to the 'Settings' menu
function pt_hms_orders_page()
{
    add_submenu_page(
        PTC_PLUGIN_SETTINGS_PAGE_TYPE,
        'Orders',
        'Orders',
        'manage_options',
        PTC_PLUGIN_PAGE_TYPE,
        'pt_hms_pathao_courier_page_callback'
    );

}

// Callback function to display the content of the submenu page
function pt_hms_pathao_courier_page_callback()
{
    echo '<div class="wrap">';
    echo '<h2>Pathao Courier Order Page</h2>';
    echo '<p>Manage your deliveries without any distraction</p>';

    ob_start();
    include_once PTC_PLUGIN_TEMPLATE_DIR . 'ptc-hms-list-template.php';
    echo ob_get_clean();

    echo '</div>';
}

// Admin init callback
function pt_hms_settings_init()
{
    register_setting('pt_hms_settings_group', 'pt_hms_settings');

    // API Credentials
    add_settings_section('section_one', 'API Credentials', 'section_one_callback', 'pt_hms_settings');
    add_settings_field('client_id', 'Client ID', 'field_client_id_callback', 'pt_hms_settings', 'section_one');
    add_settings_field('client_secret', 'Client Secret', 'field_client_secret_callback', 'pt_hms_settings', 'section_one');

    add_settings_field('environment', 'Environment', 'field_environment_callback', 'pt_hms_settings', 'section_one');
    add_settings_field('client_webhook', 'Client Default Webhook', 'field_webhook_callback', 'pt_hms_settings', 'section_one');
    add_settings_field('client_webhook_secret', 'Client Webhook Secret', 'field_webhook_secret_callback', 'pt_hms_settings', 'section_one');
}

function section_one_callback()
{
    echo '<p class="description" style="margin-bottom: 20px;">Enter your Pathao API credentials below. You can find these in your Pathao merchant dashboard.</p>';
}

function ptc_render_toggleable_input($id, $name, $value)
{
    $id_attr = esc_attr($id);
    $name_attr = esc_attr($name);
    $val_attr = esc_attr($value);

    echo "<div class='ptc-secret-input-wrap'>";
    echo "<input type='password' id='{$id_attr}' name='{$name_attr}' value='{$val_attr}' class='regular-text' autocomplete='off' />";
    echo "<button type='button' class='ptc-toggle-visibility' data-target='{$id_attr}' aria-label='" . esc_attr__('Show value', 'pathao-courier') . "' aria-pressed='false'>";
    echo "<span class='dashicons dashicons-visibility' aria-hidden='true'></span>";
    echo "</button>";
    echo "</div>";
}

function field_client_id_callback()
{
    $options = get_option('pt_hms_settings');
    $value = is_array($options) && isset($options['client_id']) ? $options['client_id'] : '';
    ptc_render_toggleable_input('client_id', 'pt_hms_settings[client_id]', $value);
    echo "<p class='description'>Your Pathao API Client ID</p>";
}

function field_client_secret_callback()
{
    $options = get_option('pt_hms_settings');
    $value = is_array($options) && isset($options['client_secret']) ? $options['client_secret'] : '';
    ptc_render_toggleable_input('client_secret', 'pt_hms_settings[client_secret]', $value);
    echo "<p class='description'>Your Pathao API Client Secret</p>";
}

function field_webhook_callback()
{
    $baseUrl = get_site_url();
    echo "{$baseUrl}/wp-json/ptc/v1/webhook";
    echo "<p class='description'>
            This is the default <a href=\"https://merchant.pathao.com/courier/developer-api\">webhook</a> URL that will be used for all orders.
          </p>";
}

function field_webhook_secret_callback()
{
    $options = get_option('pt_hms_settings', array());
    $options = is_array($options) ? $options : array();
    $webhookSecret = isset($options['webhook_secret']) ? trim((string) $options['webhook_secret']) : '';

    if ('' === $webhookSecret) {
        $webhookSecret = ptc_generate_webhook_secret();
        $options['webhook_secret'] = $webhookSecret;
        update_option('pt_hms_settings', $options);
    }

    ptc_render_toggleable_input('webhook_secret', 'pt_hms_settings[webhook_secret]', $webhookSecret);
    echo "<p class='description'>
            A random <a href=\"https://merchant.pathao.com/courier/developer-api\">webhook</a> secret is auto-generated on first setup. You can also replace it with your own secret and save.
            </p>";
}

function field_username_callback()
{
    $options = get_option('pt_hms_settings');
    $value = is_array($options) && isset($options['username']) ? $options['username'] : '';
    echo "<input type='text' name='pt_hms_settings[username]' value='{$value}' style='width: 300px;' />";
}

function field_password_callback()
{
    $options = get_option('pt_hms_settings');
    $value = is_array($options) && isset($options['password']) ? $options['password'] : '';
    echo "<input type='password' name='pt_hms_settings[password]' value='{$value}' style='width: 300px;' />";
}

function field_environment_callback()
{
    $options = get_option('pt_hms_settings');
    $selected = is_array($options) && isset($options['environment']) ? $options['environment'] : '';
    echo "<select name='pt_hms_settings[environment]' id='client_environment'  style='width: 300px;'>
      <option value='live' " . selected($selected, 'live', false) . ">Live</option>
      <option value='staging' " . selected($selected, 'staging', false) . ">Staging</option>
  </select>";
}

function field_default_store_callback()
{
    $stores = pt_hms_get_stores(); // Assuming this function returns an array of stores
    if (!$stores || !is_array($stores) || empty($stores)) {
        echo "No stores found.";
        return;
    }

    $options = get_option('pt_hms_settings');
    $selected_store = is_array($options) && isset($options['default_store']) ? $options['default_store'] : '';

    echo "<select name='pt_hms_settings[default_store]' style='width: 300px;'>";
    foreach ($stores as $store) {
        $selected = ($selected_store == $store['store_id']) ? 'selected' : '';
        echo "<option value='{$store['store_id']}' $selected>{$store['store_name']}</option>";
    }
    echo "</select>";
}
