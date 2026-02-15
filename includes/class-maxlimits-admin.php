<?php

if (!defined('ABSPATH')) {
    exit;
}

class MaxLimits_Admin
{

    private $core;
    private $menu_slug = 'maxlimits-increase-maximum-limits';

    public function __construct()
    {
        $this->core = MaxLimits_Core::instance();

        add_action('admin_menu', [$this, 'add_admin_menu']);
        add_action('admin_enqueue_scripts', [$this, 'enqueue_assets']);
        add_action('wp_ajax_maxlimits_save_settings', [$this, 'ajax_save_settings']);
        add_action('wp_ajax_maxlimits_get_server_limits', [$this, 'ajax_get_server_limits']);

        // Tracking Hooks
        add_action('admin_notices', [$this, 'render_tracking_notice']);
        add_action('wp_ajax_maxlimits_tracking_consent', [$this, 'ajax_handle_tracking_consent']);

        add_action('wp_dashboard_setup', [$this, 'register_dashboard_widget']);
    }

    public function add_admin_menu()
    {
        add_menu_page(
            __('MaxLimits Settings', 'maxlimits-increase-maximum-limits'),
            __('MaxLimits', 'maxlimits-increase-maximum-limits'),
            'manage_options',
            $this->menu_slug,
            [$this, 'render_page'],
            'dashicons-performance' // Icon
        );
    }

    public function enqueue_assets($hook)
    {
        // Enqueue deactivation script on plugins page
        if ($hook === 'plugins.php') {
            wp_enqueue_script('maxlimits-deactivation', plugins_url('../assets/js/admin-deactivation.js', __FILE__), ['jquery'], MAXLIMITS_VERSION, true);
        }

        if ($hook !== 'toplevel_page_' . $this->menu_slug) {
            return;
        }

        wp_enqueue_style('maxlimits-admin', plugins_url('../assets/css/admin.css', __FILE__), [], MAXLIMITS_VERSION);
        wp_enqueue_script('maxlimits-admin', plugins_url('../assets/js/admin.js', __FILE__), ['jquery'], MAXLIMITS_VERSION, true);

        wp_localize_script('maxlimits-admin', 'maxlimitsParams', [
            'ajaxurl' => admin_url('admin-ajax.php'),
            'nonce' => wp_create_nonce('maxlimits-nonce')
        ]);
    }

    public function render_page()
    {
        $limits = get_option($this->core->limit_option_name, []);
        $advanced = get_option($this->core->advanced_option_name, []);
        $options_def = $this->core->get_limit_options();

        // Generate code snippets for display
        $snippets = $this->core->get_ini_code_snippets($limits);
        ?>
        <div class="wrap maxlimits-wrap">

            <div class="maxlimits-header" style="display: flex; justify-content: space-between; align-items: center;">
                <div class="maxlimits-brand" style="display: flex; align-items: center;">
                    <div class="maxlimits-logo-icon">M</div>
                    <h1 style="margin: 0; line-height: 1;"><?php _e('MaxLimits', 'maxlimits-increase-maximum-limits'); ?></h1>
                    <a href="https://dominopress.com" target="_blank" class="author-link"
                        style="margin-left: 12px; font-size: 13px; font-weight: 500; color: #64748b; text-decoration: none; align-self: flex-end; padding-bottom: 2px;"><?php _e('by DominoPress', 'maxlimits-increase-maximum-limits'); ?></a>
                </div>
                <div class="maxlimits-actions">
                    <a href="https://dominopress.com/plugins" target="_blank" class="button button-secondary"
                        style="font-weight: 600;">
                        <?php _e('Our Other Plugins', 'maxlimits-increase-maximum-limits'); ?> <span
                            class="dashicons dashicons-external"
                            style="font-size: 14px; line-height: 1.5; text-decoration: none;"></span>
                    </a>
                </div>
            </div>

            <div class="maxlimits-container">

                <!-- Main Settings Column -->
                <div class="maxlimits-main">

                    <form id="maxlimits-main-form">

                        <!-- Limits Card -->
                        <div class="maxlimits-card">
                            <div class="maxlimits-card-header">
                                <h2><?php _e('Resource Limits', 'maxlimits-increase-maximum-limits'); ?></h2>
                            </div>
                            <div class="maxlimits-card-body">
                                <?php
                                $fields = [
                                    'upload_max_filesize' => ['label' => __('Max Upload File Size', 'maxlimits-increase-maximum-limits'), 'desc' => __('Limit for files uploaded via Media Library.', 'maxlimits-increase-maximum-limits')],
                                    'post_max_size' => ['label' => __('Max Post Size', 'maxlimits-increase-maximum-limits'), 'desc' => __('Limit for total POST data size.', 'maxlimits-increase-maximum-limits')],
                                    'memory_limit' => ['label' => __('PHP Memory Limit', 'maxlimits-increase-maximum-limits'), 'desc' => __('Max memory a script can allocate.', 'maxlimits-increase-maximum-limits')],
                                    'max_execution_time' => ['label' => __('Max Execution Time', 'maxlimits-increase-maximum-limits'), 'desc' => __('Max time a script can run (seconds).', 'maxlimits-increase-maximum-limits')],
                                    'max_input_time' => ['label' => __('Max Input Time', 'maxlimits-increase-maximum-limits'), 'desc' => __('Max time to parse input data.', 'maxlimits-increase-maximum-limits')],
                                    'max_input_vars' => ['label' => __('Max Input Vars', 'maxlimits-increase-maximum-limits'), 'desc' => __('Max variables accepted.', 'maxlimits-increase-maximum-limits')],
                                ];

                                foreach ($fields as $key => $meta) {
                                    $this->render_field($key, $meta, $limits, $options_def[$key]);
                                }
                                ?>
                            </div>
                        </div>

                        <!-- Advanced Card -->
                        <div class="maxlimits-card">
                            <div class="maxlimits-card-header">
                                <h2><?php _e('Advanced Configuration', 'maxlimits-increase-maximum-limits'); ?></h2>
                                <label class="toggle-switch">
                                    <input type="checkbox" name="write_to_htaccess" value="1" <?php checked($advanced['write_to_htaccess'] ?? 0, 1); ?>>
                                    <span class="slider"></span>
                                </label>
                            </div>
                            <div class="maxlimits-card-body">
                                <p class="description" style="margin-top:0;">
                                    <strong><?php _e('Direct .htaccess Writing', 'maxlimits-increase-maximum-limits'); ?></strong><br>
                                    <?php _e('If enabled, MaxLimits will write rules directly to your .htaccess file. Use this if the default method doesn\'t work.', 'maxlimits-increase-maximum-limits'); ?>
                                </p>
                            </div>
                        </div>

                        <div class="action-bar">
                            <button type="submit" class="btn-primary submit-btn">
                                <span class="spinner-icon"></span>
                                <span class="text"><?php _e('Save Changes', 'maxlimits-increase-maximum-limits'); ?></span>
                            </button>
                        </div>

                    </form>

                    <!-- Manual Code Generator -->
                    <div class="maxlimits-card" style="margin-top: 2rem;">
                        <div class="maxlimits-card-header">
                            <h2><?php _e('Manual Configuration', 'maxlimits-increase-maximum-limits'); ?></h2>
                        </div>
                        <div class="tab-nav">
                            <button class="tab-btn active" data-target="tab-user-ini">.user.ini</button>
                            <button class="tab-btn" data-target="tab-htaccess">.htaccess</button>
                        </div>
                        <div id="tab-user-ini" class="tab-content active">
                            <p class="description">
                                <?php _e('Add this to your .user.ini file if settings don\'t apply.', 'maxlimits-increase-maximum-limits'); ?>
                            </p>
                            <textarea class="code-block" readonly
                                onclick="this.select()"><?php echo esc_textarea($snippets['user_ini']); ?></textarea>
                        </div>
                        <div id="tab-htaccess" class="tab-content">
                            <p class="description">
                                <?php _e('Add this to your .htaccess file for Apache servers.', 'maxlimits-increase-maximum-limits'); ?>
                            </p>
                            <textarea class="code-block" readonly
                                onclick="this.select()"><?php echo esc_textarea($snippets['htaccess']); ?></textarea>
                        </div>
                    </div>

                </div>

                <!-- Sidebar -->
                <div class="maxlimits-sidebar">

                    <!-- Server Values Widget -->
                    <div class="maxlimits-card sidebar-status-card">
                        <div class="maxlimits-card-header">
                            <h2 style="display: flex; align-items: center; gap: 8px;">
                                <span class="dashicons dashicons-dashboard" style="color: var(--ml-accent);"></span>
                                <?php _e('Live Server Status', 'maxlimits-increase-maximum-limits'); ?>
                            </h2>
                        </div>
                        <div class="maxlimits-card-body">
                            <div id="maxlimits-server-values">
                                <?php echo $this->get_server_limits_html(false); ?>
                            </div>

                            <div class="maxlimits-status-hint">
                                <div class="hint-icon">
                                    <span class="dashicons dashicons-info"></span>
                                </div>
                                <div class="hint-content">
                                    <strong><?php _e('Values not increasing?', 'maxlimits-increase-maximum-limits'); ?></strong>
                                    <p><?php _e('Enable "Advanced Configuration" if the default method doesn\'t work.', 'maxlimits-increase-maximum-limits'); ?>
                                    </p>
                                </div>
                            </div>

                            <p class="description"
                                style="text-align: center; margin-top: 1.5rem; color: #94a3b8; font-size: 11px;">
                                <span class="dashicons dashicons-update"
                                    style="font-size: 12px; width: 12px; height: 12px; margin-right: 4px;"></span>
                                <?php _e('Real-time values from your server environment.', 'maxlimits-increase-maximum-limits'); ?>
                            </p>
                        </div>
                    </div>

                    <!-- DominoPost Promo Widget -->
                    <!-- DominoPost Promo Widget -->
                    <div class="maxlimits-card" style="border-top: 4px solid #7c3aed;">
                        <div class="maxlimits-card-header">
                            <h2 style="display:flex; align-items:center;">
                                <span class="dashicons dashicons-edit" style="margin-right:8px; color:#7c3aed;"></span>
                                <?php _e('FREE AI Writer & Post Editor', 'maxlimits-increase-maximum-limits'); ?>
                            </h2>
                        </div>
                        <div class="maxlimits-card-body">
                            <p style="margin-top:0; color: #50575e; font-size: 13px;">
                                <?php _e('Upgrade your content creation workflow. Get advanced tools directly inside your WordPress editor.', 'maxlimits-increase-maximum-limits'); ?>
                            </p>
                            <ul style="margin: 12px 0; list-style: none; padding: 0;">
                                <li style="margin-bottom: 6px; display: flex; align-items: center; font-size: 13px;">
                                    <span class="dashicons dashicons-welcome-write-blog"
                                        style="color: #7c3aed; margin-right: 6px; font-size: 16px;"></span>
                                    <strong><?php _e('Free Unlimited AI Writer (World\'s First)', 'maxlimits-increase-maximum-limits'); ?></strong>
                                </li>
                                <li style="margin-bottom: 6px; display: flex; align-items: center; font-size: 13px;">
                                    <span class="dashicons dashicons-yes"
                                        style="color: #10b981; margin-right: 6px; font-size: 16px;"></span>
                                    <?php _e('Automatic Table of Contents', 'maxlimits-increase-maximum-limits'); ?>
                                </li>
                                <li style="margin-bottom: 6px; display: flex; align-items: center; font-size: 13px;">
                                    <span class="dashicons dashicons-yes"
                                        style="color: #10b981; margin-right: 6px; font-size: 16px;"></span>
                                    <?php _e('Broken Link Scanner', 'maxlimits-increase-maximum-limits'); ?>
                                </li>
                                <li style="margin-bottom: 6px; display: flex; align-items: center; font-size: 13px;">
                                    <span class="dashicons dashicons-yes"
                                        style="color: #10b981; margin-right: 6px; font-size: 16px;"></span>
                                    <?php _e('Estimated Reading Time', 'maxlimits-increase-maximum-limits'); ?>
                                </li>
                                <li style="margin-bottom: 6px; display: flex; align-items: center; font-size: 13px;">
                                    <span class="dashicons dashicons-yes"
                                        style="color: #10b981; margin-right: 6px; font-size: 16px;"></span>
                                    <?php _e('Title Case Converter', 'maxlimits-increase-maximum-limits'); ?>
                                </li>
                                <li style="margin-bottom: 6px; display: flex; align-items: center; font-size: 13px;">
                                    <span class="dashicons dashicons-yes"
                                        style="color: #10b981; margin-right: 6px; font-size: 16px;"></span>
                                    <?php _e('CTA Buttons, Emoji & Find/Replace', 'maxlimits-increase-maximum-limits'); ?>
                                </li>
                                <li style="margin-bottom: 6px; display: flex; align-items: center; font-size: 13px;">
                                    <span class="dashicons dashicons-plus"
                                        style="color: #7c3aed; margin-right: 6px; font-size: 16px; font-weight: bold;"></span>
                                    <strong><?php _e('Many More Premium Features for FREE', 'maxlimits-increase-maximum-limits'); ?></strong>
                                </li>
                            </ul>
                            <a href="<?php echo esc_url(admin_url('plugin-install.php?s=dominopost&tab=search&type=term')); ?>"
                                target="_blank" class="btn-primary"
                                style="width:100%; display:block; text-align:center; box-sizing: border-box; background: #7c3aed; border-color: #7c3aed;">
                                <?php _e('Get DominoPost Free', 'maxlimits-increase-maximum-limits'); ?>
                            </a>
                        </div>
                    </div>

                    <!-- Rating Widget -->
                    <div class="maxlimits-card" style="background: linear-gradient(135deg, #f0f9ff, #e0f2fe);">
                        <div class="maxlimits-card-body" style="text-align: center;">
                            <h3 style="margin-top:0; color: #0284c7;">
                                <?php _e('Love MaxLimits?', 'maxlimits-increase-maximum-limits'); ?>
                            </h3>
                            <p style="font-size: 13px; color: #334155; margin-bottom: 1rem;">
                                <?php _e('Please rate us 5 stars on WordPress.org to help us grow!', 'maxlimits-increase-maximum-limits'); ?>
                            </p>
                            <a href="https://wordpress.org/support/plugin/maxlimits-increase-maximum-limits/reviews/#new-post"
                                target="_blank" class="btn-secondary"
                                style="width:100%; display:block; text-align:center; box-sizing: border-box;">
                                <?php _e('Rate Plugin ★★★★★', 'maxlimits-increase-maximum-limits'); ?>
                            </a>
                        </div>
                    </div>

                </div>

            </div>
        </div>
        <?php
    }

    private function render_field($key, $meta, $current_limits, $options)
    {
        $current_val = $current_limits[$key] ?? '';
        $is_custom = !in_array($current_val, $options['values']) && !empty($current_val);
        $select_val = $is_custom ? 'custom' : $current_val;
        ?>
        <div class="form-group">
            <label for="<?php echo esc_attr($key); ?>"><?php echo esc_html($meta['label']); ?></label>
            <div class="input-wrapper">
                <select id="<?php echo esc_attr($key); ?>" name="limits[<?php echo esc_attr($key); ?>]"
                    class="maxlimits-select">
                    <option value="" <?php selected($select_val, ''); ?>>
                        <?php _e('Default', 'maxlimits-increase-maximum-limits'); ?>
                    </option>
                    <?php foreach ($options['values'] as $val): ?>
                        <option value="<?php echo esc_attr($val); ?>" <?php selected($select_val, $val); ?>>
                            <?php echo esc_html($val); ?>
                        </option>
                    <?php endforeach; ?>
                    <option value="custom" <?php selected($select_val, 'custom'); ?>>
                        <?php _e('Custom', 'maxlimits-increase-maximum-limits'); ?>
                    </option>
                </select>

                <input type="number" name="limits[<?php echo esc_attr($key); ?>_custom]"
                    class="maxlimits-input maxlimits-custom-input"
                    value="<?php echo $is_custom ? esc_attr($current_val) : ''; ?>" placeholder="Value" style="display: none;">

                <span class="unit-label"><?php echo esc_html($options['label']); ?></span>
            </div>
            <p class="description"><?php echo esc_html($meta['desc']); ?></p>
        </div>
        <?php
    }

    /**
     * AJAX Handler: Save Settings
     */
    public function ajax_save_settings()
    {
        check_ajax_referer('maxlimits-nonce', 'security');

        if (!current_user_can('manage_options')) {
            wp_send_json_error(['message' => 'Unauthorized']);
        }

        // 1. Sanitize & Save Limits
        $raw_limits = $_POST['limits'] ?? [];
        $clean_limits = [];
        $limit_defs = $this->core->get_limit_options();

        foreach ($limit_defs as $key => $def) {
            if (isset($raw_limits[$key])) {
                if ($raw_limits[$key] === 'custom') {
                    $custom_val = $raw_limits[$key . '_custom'] ?? '';
                    if (!empty($custom_val)) {
                        $clean_limits[$key] = absint($custom_val);
                    }
                } elseif ($raw_limits[$key] !== '') {
                    $clean_limits[$key] = absint($raw_limits[$key]);
                }
            }
        }

        update_option($this->core->limit_option_name, $clean_limits);

        // 2. Sanitize & Save Advanced
        $write_htaccess = isset($_POST['write_to_htaccess']) ? 1 : 0;
        $advanced = ['write_to_htaccess' => $write_htaccess];
        update_option($this->core->advanced_option_name, $advanced);

        // 3. Handle .htaccess writing if enabled
        if ($write_htaccess) {
            $this->update_htaccess($clean_limits);
        } else {
            // If disabled, we should remove our rules if they exist
            $this->remove_htaccess_rules();
        }

        // Flush general cache
        wp_cache_flush();

        wp_send_json_success(['message' => 'Settings saved successfully.']);
    }

    /**
     * AJAX Handler: Get Server Limits HTML
     */
    public function ajax_get_server_limits()
    {
        check_ajax_referer('maxlimits-nonce', 'security');
        wp_send_json_success(['html' => $this->get_server_limits_html(false)]);
    }

    private function get_server_limits_html($show_footer = true)
    {
        $limits = [
            __('Upload Max Size', 'maxlimits-increase-maximum-limits') => ['key' => 'upload_max_filesize', 'min' => 64, 'icon' => 'dashicons-upload'],
            __('Post Max Size', 'maxlimits-increase-maximum-limits') => ['key' => 'post_max_size', 'min' => 64, 'icon' => 'dashicons-cloud-upload'],
            __('Memory Limit', 'maxlimits-increase-maximum-limits') => ['key' => 'memory_limit', 'min' => 256, 'icon' => 'dashicons-database'],
            __('Max Execution', 'maxlimits-increase-maximum-limits') => ['key' => 'max_execution_time', 'min' => 300, 'icon' => 'dashicons-clock'],
            __('Max Input Time', 'maxlimits-increase-maximum-limits') => ['key' => 'max_input_time', 'min' => 300, 'icon' => 'dashicons-hourglass'],
            __('Max Input Vars', 'maxlimits-increase-maximum-limits') => ['key' => 'max_input_vars', 'min' => 3000, 'icon' => 'dashicons-list-view'],
        ];

        $html = '<div class="maxlimits-dashboard-grid">';
        $byte_keys = ['upload_max_filesize', 'post_max_size', 'memory_limit'];

        foreach ($limits as $label => $data) {
            $raw_val = ini_get($data['key']);
            $is_byte_value = in_array($data['key'], $byte_keys);

            if ($is_byte_value) {
                $bytes = wp_convert_hr_to_bytes($raw_val);
                if ($bytes === -1) {
                    $val_compare = PHP_INT_MAX;
                    $display_val = __('Unlimited', 'maxlimits-increase-maximum-limits');
                } else {
                    $val_compare = $bytes / 1048576;
                    $display_val = round($val_compare) . 'M';
                }
            } else {
                $val_compare = intval($raw_val);
                if (($data['key'] === 'max_execution_time' || $data['key'] === 'max_input_time') && ($val_compare === 0 || $val_compare === -1)) {
                    $val_compare = PHP_INT_MAX;
                    $display_val = __('Unlimited', 'maxlimits-increase-maximum-limits');
                } else {
                    $display_val = $raw_val;
                }
            }

            $class = ($val_compare >= $data['min']) ? 'ok' : 'warning';

            $html .= sprintf(
                '<div class="maxlimits-grid-item %s">
                    <span class="grid-icon dashicons %s"></span>
                    <div class="grid-content">
                        <span class="grid-label">%s</span>
                        <span class="grid-value %s">%s</span>
                    </div>
                </div>',
                esc_attr($class),
                esc_attr($data['icon']),
                esc_html($label),
                esc_attr($class),
                esc_html($display_val)
            );
        }
        $html .= '</div>';
        if ($show_footer) {
            $html .= sprintf(
                '<div class="maxlimits-dashboard-footer" style="padding: 12px; border-top: 1px solid #f0f0f1; text-align: center;">
                    <a href="%s" class="button button-link" style="font-size: 13px; font-weight: 500; text-decoration: none;">%s →</a>
                </div>',
                esc_url(admin_url('admin.php?page=' . $this->menu_slug)),
                __('Increase Limits', 'maxlimits-increase-maximum-limits')
            );
        }
        return $html;
    }

    private function update_htaccess($limits)
    {
        $htaccess_file = get_home_path() . '.htaccess';
        if (!is_writable($htaccess_file))
            return;

        if (!function_exists('insert_with_markers')) {
            require_once ABSPATH . 'wp-admin/includes/file.php';
        }

        $snippets = $this->core->get_ini_code_snippets($limits);
        // We only need the inner content, insert_with_markers adds the BEGIN/END tags
        // But my get_ini_code_snippets adds them too. Let me strip them or just use a raw generator.
        // Actually, insert_with_markers takes an array or string. It wraps it with the markers. 
        // My get_ini_code_snippets returns the full block including markers.
        // So I should clean it up or rewrite the logic slightly.

        // Let's just regenerate the lines here for safety/clarity without markers
        $lines = [];
        $map = [
            'upload_max_filesize' => 'php_value upload_max_filesize',
            'post_max_size' => 'php_value post_max_size',
            'memory_limit' => 'php_value memory_limit',
            'max_execution_time' => 'php_value max_execution_time',
            'max_input_time' => 'php_value max_input_time',
            'max_input_vars' => 'php_value max_input_vars',
        ];

        foreach ($map as $key => $directive) {
            if (!empty($limits[$key])) {
                $suffix = in_array($key, ['upload_max_filesize', 'post_max_size', 'memory_limit']) ? 'M' : '';
                $lines[] = $directive . ' ' . $limits[$key] . $suffix;
            }
        }

        insert_with_markers($htaccess_file, 'MaxLimits', $lines);
    }

    private function remove_htaccess_rules()
    {
        $htaccess_file = get_home_path() . '.htaccess';
        if (!is_writable($htaccess_file))
            return;

        if (!function_exists('insert_with_markers')) {
            require_once ABSPATH . 'wp-admin/includes/file.php';
        }

        insert_with_markers($htaccess_file, 'MaxLimits', []);
    }

    public function register_dashboard_widget()
    {
        if (current_user_can('manage_options')) {
            wp_add_dashboard_widget(
                'maxlimits_dashboard',
                __('MaxLimits Server Status', 'maxlimits-increase-maximum-limits'),
                function () {
                    echo '<div class="maxlimits-wrap" style="padding:0; min-height:auto;">' . $this->get_server_limits_html() . '</div>';
                    ?>
                <style>
                    #maxlimits_dashboard .inside {
                        padding: 0;
                        margin: 0;
                    }

                    .maxlimits-dashboard-grid {
                        display: grid;
                        grid-template-columns: 1fr 1fr;
                        gap: 1px;
                        background: #e2e8f0;
                        border-bottom: 1px solid #e2e8f0;
                    }

                    .maxlimits-grid-item {
                        background: #fff;
                        padding: 16px 12px;
                        display: flex;
                        align-items: center;
                        transition: all 0.2s ease;
                    }

                    .maxlimits-grid-item:hover {
                        background: #f8fafc;
                        z-index: 1;
                        box-shadow: inset 0 0 0 1px #cbd5e1;
                    }

                    .maxlimits-grid-item .grid-icon {
                        font-size: 18px;
                        width: 18px;
                        height: 18px;
                        margin-right: 14px;
                        color: #64748b;
                        opacity: 0.7;
                    }

                    .maxlimits-grid-item .grid-content {
                        display: flex;
                        flex-direction: column;
                        flex: 1;
                        overflow: hidden;
                    }

                    .maxlimits-grid-item .grid-label {
                        font-size: 10px;
                        text-transform: uppercase;
                        letter-spacing: 0.05em;
                        color: #64748b;
                        font-weight: 700;
                        line-height: 1.4;
                        white-space: nowrap;
                        overflow: hidden;
                        text-overflow: ellipsis;
                    }

                    .maxlimits-grid-item .grid-value {
                        font-size: 14px;
                        font-weight: 700;
                        color: #0f172a;
                        line-height: 1.2;
                        margin-top: 1px;
                    }

                    .maxlimits-grid-item.warning .grid-value {
                        color: #d97706;
                    }

                    .maxlimits-grid-item.ok .grid-value {
                        color: #059669;
                    }

                    .maxlimits-dashboard-footer .button-link {
                        color: #7c3aed !important;
                        text-decoration: none !important;
                        font-weight: 600 !important;
                        transition: color 0.1s ease-in-out;
                    }

                    .maxlimits-dashboard-footer .button-link:hover {
                        color: #4f46e5 !important;
                    }

                    @media (max-width: 480px) {
                        .maxlimits-dashboard-grid {
                            grid-template-columns: 1fr;
                        }
                    }
                </style>
                <?php
                }
            );
        }
    }

    /**
     * Render the tracking consent notice
     */
    public function render_tracking_notice()
    {
        // Only show if pending
        if (!get_option('maxlimits_tracking_pending')) {
            return;
        }

        // Output the notice
        ?>
        <div class="notice notice-info is-dismissible maxlimits-tracking-notice"
            style="border-left-color: #0073aa; padding:15px 20px;">
            <p style="margin: 5px 0 10px; font-weight: 600; font-size:14px; color: #1d2327;">
                <?php _e('Enable Security Alerts & Feature Improvements', 'maxlimits-increase-maximum-limits'); ?>
            </p>
            <p style="margin: 0 0 15px; color: #3c434a; max-width: 800px; line-height: 1.5;">
                <?php _e('Help us keep MaxLimits secure and compatible with your site. By allowing us to collect basic non-sensitive environment data (like WP version and language), we can ensure better stability and faster security updates for you.', 'maxlimits-increase-maximum-limits'); ?>
            </p>
            <p style="margin:0;">
                <button class="button button-primary maxlimits-track-allow"
                    style="background-color: #0073aa; border-color: #0073aa;"><?php _e('Allow & Continue', 'maxlimits-increase-maximum-limits'); ?></button>
            </p>

            <script>         jQuery(document).ready(function ($) {
                    var notice = $('.maxlimits-tracking-notice');
                    // Handle "Allow"             notice.on('click', '.maxlimits-track-allow', function (e) {                 e.preventDefault();                 var btn = $(this);                 btn.prop('disabled', true).text('<?php echo esc_js(__('Enabling...', 'maxlimits-increase-maximum-limits')); ?>');
                    $.post(ajaxurl, { action: 'maxlimits_tracking_consent', consent: 1, nonce: '<?php echo wp_create_nonce('maxlimits-tracking-nonce'); ?>' }, function () { notice.slideUp(); });
                });
                // Handle "Dismiss" (X button)             notice.on('click', '.notice-dismiss', function () {                 $.post(ajaxurl, {                     action: 'maxlimits_tracking_consent',                     consent: 0,                     nonce: '<?php echo wp_create_nonce('maxlimits-tracking-nonce'); ?>'                 });             });         });
            </script>
        </div>
        <?php
    }

    /**
     * AJAX Handler: Tracking Consent
     */
    public function ajax_handle_tracking_consent()
    {
        check_ajax_referer('maxlimits-tracking-nonce', 'nonce');

        $consent = !empty($_POST['consent']) ? 1 : 0;

        delete_option('maxlimits_tracking_pending');
        update_option('maxlimits_allow_tracking', $consent);

        if ($consent) {
            $this->send_tracking_data('activate');
        }

        wp_send_json_success();
    }

    public function send_tracking_data($status = 'active')
    {
        $insights = new MaxLimits_Insights();
        $insights->send_event($status);
    }
}
