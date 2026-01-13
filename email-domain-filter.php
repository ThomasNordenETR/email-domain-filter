<?php
/**
 * Plugin Name: Email Domain Filter
 * Plugin URI: https://earlytorise.se
 * Description: Blocks form submissions from free email providers (Gmail, Hotmail, Yahoo, etc.) in the Elementor Pro Form widget. Forces users to use company email addresses.
 * Version: 1.3.0
 * Author: Early to Rise AB
 * Author URI: https://www.earlytorise.se/
 * License: GPL v2 or later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain: email-domain-filter
 * Requires at least: 5.0
 * Requires PHP: 7.4
 */

// Exit if accessed directly
if (!defined('ABSPATH')) {
    exit;
}

define('EDF_VERSION', '1.3.0');

class Email_Domain_Filter {

    private $default_domains = array(
        'aol.com',
        'gmail.com',
        'hotmail.com',
        'icloud.com',
        'mail.com',
        'me.com',
        'outlook.com',
        'protonmail.com',
        'yahoo.com',
        'yandex.com',
        'zoho.com'
    );

    private $default_message = 'Please note, we don\'t accept submissions from personal e-mail addresses. Please use your business e-mail.';

    public function __construct() {
        // Admin settings
        add_action('admin_menu', array($this, 'add_settings_page'));
        add_action('admin_init', array($this, 'register_settings'));
        add_action('admin_init', array($this, 'handle_reset_defaults'));

        // Add settings link on plugins page
        add_filter('plugin_action_links_' . plugin_basename(__FILE__), array($this, 'add_settings_link'));

        // Add client-side validation script and styles
        add_action('wp_footer', array($this, 'add_validation_script'));

        // Add server-side validation for Elementor Pro forms
        add_action('elementor_pro/forms/validation', array($this, 'validate_email_domain'), 10, 2);
        add_action('elementor_pro/forms/process', array($this, 'validate_email_domain_process'), 10, 2);
    }

    public function handle_reset_defaults() {
        if (!isset($_POST['edf_reset_defaults']) || !current_user_can('manage_options')) {
            return;
        }

        if (!wp_verify_nonce($_POST['edf_reset_nonce'], 'edf_reset_defaults')) {
            return;
        }

        delete_option('edf_error_message');
        delete_option('edf_blocked_domains');
        delete_option('edf_display_style');
        delete_option('edf_excluded_forms');

        add_settings_error(
            'email_domain_filter_settings',
            'settings_reset',
            __('Settings have been reset to defaults.', 'email-domain-filter'),
            'success'
        );
    }

    public function add_settings_link($links) {
        $settings_link = '<a href="options-general.php?page=email-domain-filter">' . __('Settings', 'email-domain-filter') . '</a>';
        array_unshift($links, $settings_link);
        return $links;
    }

    public function add_settings_page() {
        add_options_page(
            __('Email Domain Filter', 'email-domain-filter'),
            __('Email Domain Filter', 'email-domain-filter'),
            'manage_options',
            'email-domain-filter',
            array($this, 'render_settings_page')
        );
    }

    public function register_settings() {
        register_setting('email_domain_filter_settings', 'edf_error_message', array(
            'type' => 'string',
            'sanitize_callback' => 'sanitize_text_field',
            'default' => $this->default_message
        ));

        register_setting('email_domain_filter_settings', 'edf_blocked_domains', array(
            'type' => 'string',
            'sanitize_callback' => array($this, 'sanitize_domains'),
            'default' => implode("\n", $this->default_domains)
        ));

        register_setting('email_domain_filter_settings', 'edf_display_style', array(
            'type' => 'string',
            'sanitize_callback' => 'sanitize_text_field',
            'default' => 'elementor'
        ));

        register_setting('email_domain_filter_settings', 'edf_excluded_forms', array(
            'type' => 'string',
            'sanitize_callback' => 'sanitize_textarea_field',
            'default' => ''
        ));

        add_settings_section(
            'edf_main_section',
            __('Settings', 'email-domain-filter'),
            null,
            'email-domain-filter'
        );

        add_settings_field(
            'edf_error_message',
            __('Error Message', 'email-domain-filter'),
            array($this, 'render_error_message_field'),
            'email-domain-filter',
            'edf_main_section'
        );

        add_settings_field(
            'edf_display_style',
            __('Display Style', 'email-domain-filter'),
            array($this, 'render_display_style_field'),
            'email-domain-filter',
            'edf_main_section'
        );

        add_settings_field(
            'edf_blocked_domains',
            __('Blocked Domains', 'email-domain-filter'),
            array($this, 'render_blocked_domains_field'),
            'email-domain-filter',
            'edf_main_section'
        );

        add_settings_field(
            'edf_excluded_forms',
            __('Excluded Forms', 'email-domain-filter'),
            array($this, 'render_excluded_forms_field'),
            'email-domain-filter',
            'edf_main_section'
        );
    }

    public function sanitize_domains($input) {
        $lines = explode("\n", $input);
        $domains = array();
        foreach ($lines as $line) {
            $domain = trim(strtolower($line));
            if (!empty($domain)) {
                $domains[] = $domain;
            }
        }
        return implode("\n", $domains);
    }

    public function render_settings_page() {
        if (!current_user_can('manage_options')) {
            return;
        }
        ?>
        <div class="wrap">
            <h1><?php echo esc_html(get_admin_page_title()); ?></h1>
            <?php settings_errors('email_domain_filter_settings'); ?>
            <form action="options.php" method="post">
                <?php
                settings_fields('email_domain_filter_settings');
                do_settings_sections('email-domain-filter');
                submit_button(__('Save Settings', 'email-domain-filter'));
                ?>
            </form>
            <hr>
            <form method="post" style="margin-top: 20px;">
                <?php wp_nonce_field('edf_reset_defaults', 'edf_reset_nonce'); ?>
                <p class="description"><?php esc_html_e('Reset all settings to their default values.', 'email-domain-filter'); ?></p>
                <input type="submit" name="edf_reset_defaults" class="button button-secondary" value="<?php esc_attr_e('Reset to Defaults', 'email-domain-filter'); ?>" onclick="return confirm('<?php esc_attr_e('Are you sure you want to reset all settings to defaults?', 'email-domain-filter'); ?>');">
            </form>
        </div>
        <?php
    }

    public function render_error_message_field() {
        $value = get_option('edf_error_message', $this->default_message);
        ?>
        <input type="text"
               name="edf_error_message"
               value="<?php echo esc_attr($value); ?>"
               class="large-text"
        />
        <p class="description">
            <?php esc_html_e('The message shown when a blocked email domain is used.', 'email-domain-filter'); ?>
        </p>
        <?php
    }

    public function render_display_style_field() {
        $value = get_option('edf_display_style', 'elementor');
        ?>
        <fieldset>
            <label>
                <input type="radio" name="edf_display_style" value="elementor" <?php checked($value, 'elementor'); ?>>
                <?php esc_html_e('Elementor style (below field)', 'email-domain-filter'); ?>
            </label>
            <br>
            <label>
                <input type="radio" name="edf_display_style" value="tooltip" <?php checked($value, 'tooltip'); ?>>
                <?php esc_html_e('Tooltip (floating box)', 'email-domain-filter'); ?>
            </label>
        </fieldset>
        <p class="description">
            <?php esc_html_e('Choose how the error message is displayed. Tooltip works better with side-by-side field layouts.', 'email-domain-filter'); ?>
        </p>
        <?php
    }

    public function render_blocked_domains_field() {
        $value = get_option('edf_blocked_domains', implode("\n", $this->default_domains));
        ?>
        <textarea name="edf_blocked_domains"
                  rows="10"
                  class="large-text code"
        ><?php echo esc_textarea($value); ?></textarea>
        <p class="description">
            <?php esc_html_e('Enter one domain per line (e.g., gmail.com). Do not include @ symbol.', 'email-domain-filter'); ?>
        </p>
        <?php
    }

    public function render_excluded_forms_field() {
        $value = get_option('edf_excluded_forms', '');
        ?>
        <textarea name="edf_excluded_forms"
                  rows="4"
                  class="large-text code"
        ><?php echo esc_textarea($value); ?></textarea>
        <p class="description">
            <?php esc_html_e('Enter the CSS ID of forms to exclude, one per line. Set the CSS ID in Elementor\'s Advanced tab (e.g., "spamForm").', 'email-domain-filter'); ?>
        </p>
        <?php
    }

    private function get_blocked_domains() {
        $domains_string = get_option('edf_blocked_domains', implode("\n", $this->default_domains));
        $domains = array_filter(array_map('trim', explode("\n", $domains_string)));
        return array_map('strtolower', $domains);
    }

    private function get_error_message() {
        return get_option('edf_error_message', $this->default_message);
    }

    private function get_display_style() {
        return get_option('edf_display_style', 'elementor');
    }

    private function get_excluded_forms() {
        $forms_string = get_option('edf_excluded_forms', '');
        return array_filter(array_map('trim', explode("\n", $forms_string)));
    }

    private function is_form_excluded_by_id($css_id) {
        if (empty($css_id)) {
            return false;
        }
        $excluded_forms = $this->get_excluded_forms();
        if (empty($excluded_forms)) {
            return false;
        }
        return in_array($css_id, $excluded_forms, true);
    }

    public function add_validation_script() {
        $blocked_domains = $this->get_blocked_domains();
        $error_message = $this->get_error_message();
        $display_style = $this->get_display_style();
        $excluded_forms = $this->get_excluded_forms();
        ?>
        <style>
        .edf-tooltip {
            position: absolute;
            background: #e65100;
            color: #fff;
            padding: 12px 16px;
            border-radius: 6px;
            font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, Oxygen, Ubuntu, sans-serif;
            font-size: 15px;
            line-height: 1.5;
            max-width: 300px;
            z-index: 10000;
            box-shadow: 0 4px 12px rgba(0,0,0,0.15);
            animation: edf-fade-in 0.2s ease;
        }
        .edf-tooltip::before {
            content: '';
            position: absolute;
            top: -8px;
            left: 20px;
            border-left: 8px solid transparent;
            border-right: 8px solid transparent;
            border-bottom: 8px solid #e65100;
        }
        @keyframes edf-fade-in {
            from { opacity: 0; transform: translateY(-5px); }
            to { opacity: 1; transform: translateY(0); }
        }
        <?php if ($display_style === 'tooltip'): ?>
        /* Hide Elementor's inline error when tooltip mode is active */
        .elementor-field-type-email .elementor-message-danger:not(.edf-tooltip) {
            display: none !important;
        }
        <?php endif; ?>
        </style>
        <script>
        jQuery(document).ready(function($) {
            const displayStyle = <?php echo wp_json_encode($display_style); ?>;
            const excludedForms = <?php echo wp_json_encode($excluded_forms); ?>;

            function isBlockedDomain(email) {
                const blockedDomains = <?php echo wp_json_encode($blocked_domains); ?>;
                const parts = email.split('@');
                if (parts.length !== 2) return false;
                const domain = parts[1].toLowerCase();
                return blockedDomains.includes(domain);
            }

            function isFormExcluded(form) {
                // Check the parent Elementor widget's CSS ID (set in Advanced tab)
                const widgetDiv = form.closest('.elementor-widget-form');
                if (widgetDiv.length) {
                    const widgetId = widgetDiv.attr('id');
                    if (widgetId && excludedForms.includes(widgetId)) {
                        return true;
                    }
                }
                return false;
            }

            function showElementorError(emailField, fieldGroup, fieldWrapper) {
                if (!fieldGroup.find('.edf-error-message').length) {
                    fieldGroup.append('<span class="elementor-message elementor-message-danger edf-error-message" role="alert"><?php echo esc_js($error_message); ?></span>');
                }
                fieldWrapper.addClass('elementor-error');
            }

            function showTooltipError(emailField) {
                if (!$('.edf-tooltip').length) {
                    const offset = emailField.offset();
                    const height = emailField.outerHeight();
                    $('body').append('<div class="edf-tooltip edf-error-message" role="alert"><?php echo esc_js($error_message); ?></div>');
                    $('.edf-tooltip').css({
                        top: offset.top + height + 10,
                        left: offset.left
                    });
                }
            }

            function removeError() {
                $('.edf-error-message').remove();
                $('.elementor-field').removeClass('elementor-error');
            }

            $(document).on('input', '.elementor-field-type-email input', function() {
                const emailField = $(this);
                const email = emailField.val();
                const form = emailField.closest('form');
                const fieldGroup = emailField.closest('.elementor-field-group');
                const fieldWrapper = emailField.closest('.elementor-field');

                // Skip if form is excluded
                if (isFormExcluded(form)) {
                    return;
                }

                removeError();

                if (email && isBlockedDomain(email)) {
                    if (displayStyle === 'tooltip') {
                        showTooltipError(emailField);
                    } else {
                        showElementorError(emailField, fieldGroup, fieldWrapper);
                    }
                    // Mark field as having error for form submission check
                    emailField.data('edf-blocked', true);
                } else {
                    emailField.data('edf-blocked', false);
                }
            });

            $(document).on('focus', '.elementor-field-type-email input', function() {
                removeError();
            });

            // Prevent form submission if email is blocked (for both regular submit and Elementor AJAX)
            $(document).on('submit', 'form.elementor-form', function(e) {
                const form = $(this);

                // Skip if form is excluded
                if (isFormExcluded(form)) {
                    return true;
                }

                const emailField = form.find('.elementor-field-type-email input');
                if (emailField.length) {
                    const email = emailField.val();
                    if (email && isBlockedDomain(email)) {
                        e.preventDefault();
                        e.stopImmediatePropagation();
                        const fieldGroup = emailField.closest('.elementor-field-group');
                        const fieldWrapper = emailField.closest('.elementor-field');
                        removeError();
                        if (displayStyle === 'tooltip') {
                            showTooltipError(emailField);
                        } else {
                            showElementorError(emailField, fieldGroup, fieldWrapper);
                        }
                        return false;
                    }
                }
                return true;
            });

            // Also intercept click on submit button to prevent Elementor's handler
            $(document).on('click', '.elementor-form button[type="submit"]', function(e) {
                const form = $(this).closest('form.elementor-form');

                // Skip if form is excluded
                if (isFormExcluded(form)) {
                    return true;
                }

                const emailField = form.find('.elementor-field-type-email input');
                if (emailField.length) {
                    const email = emailField.val();
                    if (email && isBlockedDomain(email)) {
                        e.preventDefault();
                        e.stopImmediatePropagation();
                        const fieldGroup = emailField.closest('.elementor-field-group');
                        const fieldWrapper = emailField.closest('.elementor-field');
                        removeError();
                        if (displayStyle === 'tooltip') {
                            showTooltipError(emailField);
                        } else {
                            showElementorError(emailField, fieldGroup, fieldWrapper);
                        }
                        return false;
                    }
                }
                return true;
            });

            $(document).on('scroll resize', function() {
                const tooltip = $('.edf-tooltip');
                if (tooltip.length) {
                    const emailField = $('.elementor-field-type-email input:focus');
                    if (emailField.length) {
                        const offset = emailField.offset();
                        const height = emailField.outerHeight();
                        tooltip.css({
                            top: offset.top + height + 10,
                            left: offset.left
                        });
                    }
                }
            });
        });
        </script>
        <?php
    }

    public function validate_email_domain($record, $ajax_handler) {
        // Check if form is excluded by CSS ID
        $css_id = $record->get_form_settings('_element_id');
        if ($this->is_form_excluded_by_id($css_id)) {
            return;
        }

        $fields = $record->get_field(['type' => 'email']);

        if (empty($fields)) {
            return;
        }

        $blocked_domains = $this->get_blocked_domains();
        $display_style = $this->get_display_style();

        // Use generic message for tooltip mode (client shows the detailed tooltip)
        // Use custom message for elementor mode
        $error_message = ($display_style === 'tooltip')
            ? __('Please use your business e-mail.', 'email-domain-filter')
            : $this->get_error_message();

        foreach ($fields as $field) {
            $email = sanitize_email($field['value']);
            if (!is_email($email)) {
                continue;
            }

            $domain = strtolower(substr(strrchr($email, "@"), 1));

            if (in_array($domain, $blocked_domains, true)) {
                $ajax_handler->add_error($field['id'], $error_message);
            }
        }
    }

    public function validate_email_domain_process($record, $ajax_handler) {
        // Check if form is excluded by CSS ID
        $css_id = $record->get_form_settings('_element_id');
        if ($this->is_form_excluded_by_id($css_id)) {
            return;
        }

        $fields = $record->get_field(['type' => 'email']);

        if (empty($fields)) {
            return;
        }

        $blocked_domains = $this->get_blocked_domains();
        $display_style = $this->get_display_style();

        // Use generic message for tooltip mode (client shows the detailed tooltip)
        // Use custom message for elementor mode
        $error_message = ($display_style === 'tooltip')
            ? __('Please use your business e-mail.', 'email-domain-filter')
            : $this->get_error_message();

        foreach ($fields as $field) {
            $email = sanitize_email($field['value']);
            if (!is_email($email)) {
                continue;
            }

            $domain = strtolower(substr(strrchr($email, "@"), 1));

            if (in_array($domain, $blocked_domains, true)) {
                $ajax_handler->add_error($field['id'], $error_message);
            }
        }
    }
}

// Initialize the plugin
new Email_Domain_Filter();
