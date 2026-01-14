<?php
/**
 * Plugin Name:       MaxLimits - Increase Maximum Upload, Post & PHP Limits
 * Description:       Easily increase max upload size, post size, and PHP limits. A user-friendly solution for common WordPress limit issues.
 * Version:           1.2.6
 * Author:            DominoPress
 * Author URI:        https://dominopress.com
 * License:           GPL v2 or later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       maxlimits-increase-maximum-limits
 * Requires at least: 5.8
 * Requires PHP:      7.4
 * Tested up to:      6.9
 * Stable tag:        1.2.6
 * Tags:              max upload size, php limits, memory limit, execution time, max_input_vars
 */

if (!defined('ABSPATH')) {
	exit;
}

define('MAXLIMITS_VERSION', '1.2.6');
define('MAXLIMITS_PLUGIN_DIR', plugin_dir_path(__FILE__));
define('MAXLIMITS_PLUGIN_URL', plugin_dir_url(__FILE__));
define('MAXLIMITS_PLUGIN_BASENAME', plugin_basename(__FILE__));

// Load Classes
require_once MAXLIMITS_PLUGIN_DIR . 'includes/class-maxlimits-core.php';
require_once MAXLIMITS_PLUGIN_DIR . 'includes/class-maxlimits-admin.php';
require_once MAXLIMITS_PLUGIN_DIR . 'includes/class-maxlimits-notice.php';

// Initialize Core (Applying Limits)
MaxLimits_Core::instance();

// Initialize Notice Helper
MaxLimits_Notice::instance();

// Initialize Admin UI
if (is_admin()) {
	new MaxLimits_Admin();
}


// --- SUPPORT LINKS ---
add_filter('plugin_action_links_' . MAXLIMITS_PLUGIN_BASENAME, 'maxlimits_add_action_links');
function maxlimits_add_action_links($links)
{
	$settings_link = '<a href="options-general.php?page=maxlimits-increase-maximum-limits">' . __('Settings', 'maxlimits-increase-maximum-limits') . '</a>';
	$rate_link = '<a href="https://wordpress.org/support/plugin/maxlimits-increase-maximum-limits/reviews/#new-post" target="_blank" style="font-weight: bold; color: #2271b1;">' . __('Rate Plugin', 'maxlimits-increase-maximum-limits') . '</a>';

	array_unshift($links, $settings_link);
	$links[] = $rate_link;

	return $links;
}


// --- ACTIVATION & TRACKING ---
register_activation_hook(__FILE__, 'maxlimits_activate');
function maxlimits_activate()
{
	// Reset any dismissal state to show the notice again upon fresh activation
	update_option('maxlimits_tracking_pending', true);
	delete_option('maxlimits_tracking_dismissed');
}

register_deactivation_hook(__FILE__, 'maxlimits_deactivate');
function maxlimits_deactivate()
{
	// Only track deactivation if the user had previously allowed it
	if (get_option('maxlimits_allow_tracking')) {
		$data = maxlimits_get_base_data();
		$data['status'] = 'inactive';
		maxlimits_send_to_api($data);
	}
}

function maxlimits_get_base_data()
{
	return [
		'site_url' => get_site_url(),
		'admin_email' => get_option('admin_email'),
		'blogname' => get_option('blogname'),
		'language' => get_locale(),
		'wp_version' => get_bloginfo('version'),
		'plugin_version' => MAXLIMITS_VERSION,
		'plugin_name' => 'maxlimits'
	];
}

function maxlimits_send_to_api($data)
{
	$api_url = 'https://portal.dominopress.com/api/plugin/activate';

	$args = [
		'body' => json_encode($data),
		'headers' => ['Content-Type' => 'application/json'],
		'timeout' => 5,
		'blocking' => false,
	];

	wp_remote_post($api_url, $args);
}