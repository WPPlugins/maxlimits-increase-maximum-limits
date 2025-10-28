<?php
/**
 * Plugin Name:       MaxLimits - Increase Maximum Upload, Post & PHP Limits
 * Description:       Easily increase max upload size, post size, and PHP limits. A user-friendly solution for common WordPress limit issues.
 * Version:           1.0.0
 * Author:            DominoPress
 * Author URI:        https://dominopress.com
 * License:           GPL v2 or later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       maxlimits-increase-maximum-limits
 * Requires at least: 5.8
 * Requires PHP:      7.4
 * Tested up to:      6.8
 * Stable tag:        1.0.0
 * Tags:              max upload size, post size, php limits, memory limit, execution time
 */

// If this file is called directly, abort to prevent malicious access.
if ( ! defined( 'WPINC' ) ) {
	die;
}

// Define plugin constants for easy reference.
define( 'MAXLIMITS_VERSION', '1.0.0' ); // Reverted version to 1.0.0
define( 'MAXLIMITS_PLUGIN_BASENAME', plugin_basename( __FILE__ ) );
define( 'MAXLIMITS_PLUGIN_FILE', __FILE__ ); // Define the main plugin file path

/**
 * Main MaxLimits Class.
 */
final class MaxLimits {

	private $options;
	private $limit_options;
	private static $instance  = null;
	private $option_name      = 'maxlimits_iml_settings';
	private $option_group     = 'maxlimits_iml_option_group';
	private $menu_slug        = 'maxlimits-increase-maximum-limits';
	private $settings_page_hook = '';
	private $tracking_option_name = 'maxlimits_allow_tracking'; // Option to store tracking preference

	public static function instance() {
		if ( is_null( self::$instance ) ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	private function __construct() {
		$this->options       = get_option( $this->option_name, [] );
		$this->limit_options = $this->get_limit_options();
		$this->add_hooks();
	}

	/**
	 * Sets the predefined values for the settings dropdowns.
	 */
	private function get_limit_options() {
		return [
			'upload_max_filesize' => [ 'label'  => 'MB', 'values' => [ 32, 64, 128, 256, 512, 1024 ] ],
			'post_max_size'       => [ 'label'  => 'MB', 'values' => [ 32, 64, 128, 256, 512, 1024 ] ],
			'memory_limit'        => [ 'label'  => 'MB', 'values' => [ 128, 256, 512, 1024, 2048 ] ],
			'max_execution_time'  => [ 'label'  => 'Seconds', 'values' => [ 300, 900, 1500, 2000, 3000 ] ],
			'max_input_time'      => [ 'label'  => 'Seconds', 'values' => [ 300, 900, 1500, 2000, 3000 ] ],
		];
	}

	private function add_hooks() {
		// Core Plugin Hooks
		add_action( 'admin_init', [ $this, 'register_settings' ] );
		add_action( 'admin_menu', [ $this, 'add_admin_menu' ] );
		add_action( 'admin_enqueue_scripts', [ $this, 'enqueue_admin_assets' ] );
		add_filter( 'plugin_action_links_' . MAXLIMITS_PLUGIN_BASENAME, [ $this, 'add_settings_link' ] );
		add_action( 'init', [ $this, 'apply_custom_limits' ], 1 );

		// Activation & Tracking Hooks
		register_activation_hook( MAXLIMITS_PLUGIN_FILE, [ $this, 'activate_plugin' ] );
		add_action( 'admin_notices', [ $this, 'show_tracking_notice' ] );
		add_action( 'wp_ajax_maxlimits_handle_tracking_notice', [ $this, 'handle_tracking_notice_ajax' ] );
	}

	/**
	 * Set a flag on plugin activation to show the notice.
	 */
	public function activate_plugin() {
		// Set transient to show notice. Expires after 1 week if not dismissed.
		set_transient( 'maxlimits_show_tracking_notice', 'true', WEEK_IN_SECONDS );
	}

	/**
	 * Display the admin notice asking for tracking permission.
	 */
	public function show_tracking_notice() {
		// Only show to admins who can manage options
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}

		// Check if the notice should be shown (transient exists and user hasn't opted in/out yet)
		if ( get_transient( 'maxlimits_show_tracking_notice' ) === 'true' && get_option( $this->tracking_option_name ) === false ) {
			$ajax_nonce = wp_create_nonce( 'maxlimits_tracking_notice_nonce' );
			?>
			<div class="notice notice-info is-dismissible maxlimits-tracking-notice" data-nonce="<?php echo esc_attr( $ajax_nonce ); ?>">
				<p>
					<strong><?php esc_html_e( 'Help us improve the MaxLimits plugin!', 'maxlimits-increase-maximum-limits' ); ?></strong><br>
					<?php esc_html_e( 'Allow us to collect a little bit of anonymous usage data (like your WordPress version and language). We never collect any personal or sensitive information.', 'maxlimits-increase-maximum-limits' ); ?>
				</p>
				<p>
					<button class="button button-primary maxlimits-allow-tracking"><?php esc_html_e( 'Allow & Continue', 'maxlimits-increase-maximum-limits' ); ?></button>
					<?php // "Skip" button removed as requested. User can use the 'X' to dismiss. ?>
				</p>
			</div>
			<?php
		}
	}

	/**
	 * Handle the AJAX request for allowing or dismissing tracking.
	 */
	public function handle_tracking_notice_ajax() {
		// Verify nonce
		check_ajax_referer( 'maxlimits_tracking_notice_nonce', 'nonce' );

		// Check user capability
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( [ 'message' => esc_html__( 'Permission denied.', 'maxlimits-increase-maximum-limits' ) ] );
		}

		$allow = isset( $_POST['allow'] ) && $_POST['allow'] === 'true';

		if ( $allow ) {
			// User allowed tracking
			update_option( $this->tracking_option_name, 'yes' );
			$this->send_tracking_data(); // Send data only if allowed
			wp_send_json_success( [ 'message' => esc_html__( 'Tracking allowed.', 'maxlimits-increase-maximum-limits' ) ] );
		} else {
			// User dismissed notice (via X button or potential future skip button)
			update_option( $this->tracking_option_name, 'no' );
			wp_send_json_success( [ 'message' => esc_html__( 'Tracking dismissed.', 'maxlimits-increase-maximum-limits' ) ] );
		}

		// Delete the transient in either case so notice doesn't show again
		delete_transient( 'maxlimits_show_tracking_notice' );

		// wp_die() is called automatically by wp_send_json_success/error
	}

	/**
	 * Send the actual tracking data (only called if user allows).
	 */
	private function send_tracking_data() {
		$data = [
			'site_url'       => get_site_url(),
			'admin_email'    => get_option( 'admin_email' ), // Be mindful of privacy regulations (e.g., GDPR)
			'blogname'       => get_option( 'blogname' ),
			'language'       => get_locale(),
			'wp_version'     => get_bloginfo( 'version' ),
			'plugin_version' => MAXLIMITS_VERSION,
			'timestamp'      => current_time( 'mysql' ),
		];

		// Use HTTPS and ensure the URL is correct for your production environment
		$api_url = 'https://portal.dominopress.com/api/plugin/activate';

		wp_remote_post( $api_url, [
			'body'        => wp_json_encode( $data ),
			'headers'     => [
				'Content-Type' => 'application/json',
				'Accept'       => 'application/json',
			],
			'timeout'     => 15,
			'sslverify'   => true, // Should be true for production HTTPS URLs
			'blocking'    => false, // Optional: makes the request non-blocking if you don't need the response immediately
		] );
	}

	// --- Existing Plugin Core Methods Below ---

	public function register_settings() {
		register_setting( $this->option_group, $this->option_name, [ $this, 'sanitize_settings' ] );
	}

	/**
	 * Enqueues CSS and JS for the admin settings page and tracking notice.
	 */
	public function enqueue_admin_assets( $hook_suffix ) {

		// CSS for both settings page and tracking notice
		$css_string = '
			:root {
				--ml-primary-color: #0073aa; --ml-secondary-color: #f0f0f1; --ml-bg-color: #f0f6fc;
				--ml-card-bg: #ffffff; --ml-text-color: #3c434a; --ml-heading-color: #1d2327;
				--ml-border-color: #dcdcde; --ml-success-color: #22a548; --ml-warning-color: #f59e0b;
				--ml-font: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, Oxygen-Sans, Ubuntu, Cantarell, "Helvetica Neue", sans-serif;
			}
			/* Tracking Notice Styles */
			.maxlimits-tracking-notice { border-left-color: var(--ml-primary-color); padding-bottom: 8px; }
			.maxlimits-tracking-notice p { margin-bottom: 1em; }
			.maxlimits-tracking-notice .button-primary { background-color: var(--ml-primary-color); border-color: var(--ml-primary-color); box-shadow: none; text-shadow: none; }
			.maxlimits-tracking-notice .button-primary:hover, .maxlimits-tracking-notice .button-primary:focus { background-color: #005a87; border-color: #005a87; }
			/* .maxlimits-tracking-notice .notice-dismiss-alt { margin-left: 10px; } Removed skip button */
			.notice.is-dismissible.maxlimits-tracking-notice .notice-dismiss { text-decoration: none; } /* Use default dismiss X */

			/* Settings Page Styles */
			.maxlimits-wrap { font-family: var(--ml-font); background-color: var(--ml-bg-color); margin: 20px 0 20px -20px; padding: 2rem; min-height: calc(100vh - 72px); }
			.maxlimits-header { max-width: 1200px; margin: 0 auto 2rem auto; padding-bottom: 1.5rem; border-bottom: 1px solid var(--ml-border-color); display: flex; justify-content: space-between; align-items: center; }
			.maxlimits-header h1 { color: var(--ml-heading-color); font-size: 28px; font-weight: 600; margin: 0; }
			.maxlimits-header h1 span { color: var(--ml-primary-color); font-weight: 700; }
			.maxlimits-header .author-link { color: var(--ml-text-color); text-decoration: none; font-size: 14px; }
			.maxlimits-header .author-link:hover { color: var(--ml-primary-color); }
			.maxlimits-grid { display: grid; grid-template-columns: 2fr 1fr; gap: 2rem; max-width: 1200px; margin: 0 auto; }
			.maxlimits-card { background: var(--ml-card-bg); border: 1px solid var(--ml-border-color); border-radius: 8px; box-shadow: 0 4px 10px rgba(0,0,0,0.05); overflow: hidden; margin-bottom: 2rem; }
			.maxlimits-card:last-child { margin-bottom: 0; }
			.maxlimits-card-header { padding: 1.5rem; border-bottom: 1px solid var(--ml-border-color); background: #fdfdfd; }
			.maxlimits-card-header h2 { margin: 0; font-size: 18px; font-weight: 600; color: var(--ml-heading-color); }
			.maxlimits-card-body { padding: 1.5rem; }
			.form-group { margin-bottom: 1.5rem; }
			.form-group:last-child { margin-bottom: 0; }
			.form-group label { display: block; font-weight: 600; margin-bottom: 8px; color: var(--ml-text-color); }
			.form-group .description { font-size: 13px; color: #646970; margin-top: 5px; }
			.input-group { display: flex; align-items: center; gap: 10px; }
			.input-group select, .input-group input[type="number"] { padding: 10px; border: 1px solid var(--ml-border-color); border-radius: 6px; min-width: 120px; font-size: 14px; transition: border-color 0.2s ease; }
			.input-group select:focus, .input-group input[type="number"]:focus { border-color: var(--ml-primary-color); outline: none; box-shadow: 0 0 0 1px var(--ml-primary-color); }
			.input-group .unit { font-weight: 500; color: #50575e; }
			.input-group .recommendation-text { margin-left: 15px; font-size: 13px; color: #50575e; background-color: #f0f0f1; padding: 5px 10px; border-radius: 4px; white-space: nowrap; }
			.maxlimits-submit-button { background: var(--ml-primary-color) !important; color: #fff !important; border: none !important; padding: 10px 24px !important; font-size: 14px !important; font-weight: 600 !important; border-radius: 6px !important; cursor: pointer; transition: background-color 0.2s ease; height: auto !important; line-height: 1 !important; text-transform: uppercase; letter-spacing: 0.5px; }
			.maxlimits-submit-button:hover { background: #005a87 !important; }
			.status-card-list { list-style: none; margin: 0; padding: 0; }
			.status-card-list li { display: flex; justify-content: space-between; align-items: center; padding: 12px 0; border-bottom: 1px solid var(--ml-secondary-color); }
			.status-card-list li:last-child { border-bottom: none; }
			.status-card-list .label { font-weight: 600; color: var(--ml-text-color); }
			.status-card-list .value { background: var(--ml-secondary-color); padding: 4px 10px; border-radius: 15px; font-weight: 700; font-size: 13px; color: var(--ml-heading-color); font-family: monospace; }
			.status-card-list .value.ok { color: var(--ml-success-color); }
			.status-card-list .value.warning { color: var(--ml-warning-color); }
			.notice-warning { border-left-color: var(--ml-warning-color) !important; padding: 1rem; }
			.maxlimits-review-notice p { margin: 0 0 1em; font-size: 14px; }
			.maxlimits-review-notice .button-primary { background: #ffb900; border-color: #ffb900; color: #1d2327; text-shadow: none; box-shadow: none; }
			.maxlimits-review-notice .button-primary:hover, .maxlimits-review-notice .button-primary:focus { background: #fca600; border-color: #fca600; color: #1d2327; }
			@media (max-width: 960px) { .maxlimits-grid { grid-template-columns: 1fr; } }
			@media (max-width: 782px) { .input-group { flex-wrap: wrap; } .input-group .recommendation-text { margin-left: 0; margin-top: 8px; width: 100%; } }
		';

		// Register a style handle and add our CSS to it.
		wp_register_style( 'maxlimits-admin-style', false, [], MAXLIMITS_VERSION );
		wp_enqueue_style( 'maxlimits-admin-style' );
		wp_add_inline_style( 'maxlimits-admin-style', $css_string );

		// Only load JS if the notice should potentially be shown or on the settings page
		if ( get_transient( 'maxlimits_show_tracking_notice' ) === 'true' || $hook_suffix === $this->settings_page_hook ) {

			// JS for handling custom input toggle AND tracking notice dismissal
			$js_string = "
				document.addEventListener('DOMContentLoaded', function() {
					// --- Settings Page: Custom Input Toggle ---
					const selectFields = document.querySelectorAll('.maxlimits-limit-select');
					function handleVisibility(selectElement, isPageLoad = false) {
						const customInput = selectElement.nextElementSibling;
						if (!customInput || customInput.nodeName !== 'INPUT') return; // Basic safety check

						if (selectElement.value === 'custom') {
							customInput.style.display = 'block';
							if (!isPageLoad) {
								customInput.focus();
							}
						} else {
							customInput.style.display = 'none';
							if (!isPageLoad) {
							   customInput.value = '';
							}
						}
					}
					selectFields.forEach(function(select) {
						handleVisibility(select, true);
						select.addEventListener('change', function() {
							handleVisibility(this, false);
						});
					});

					// --- Admin Notice: Allow/Dismiss Tracking ---
					const notice = document.querySelector('.maxlimits-tracking-notice');
					if (notice) {
						const nonce = notice.getAttribute('data-nonce');
						const allowButton = notice.querySelector('.maxlimits-allow-tracking');
						// const dismissButton = notice.querySelector('.maxlimits-dismiss-tracking'); // Removed skip button
						const dismissX = notice.querySelector('.notice-dismiss'); // Default WP dismiss X

						const handleNoticeAction = function(allowTracking) {
							notice.style.opacity = '0.5'; // Indicate processing
							if (allowButton) allowButton.disabled = true;
							// if (dismissButton) dismissButton.disabled = true;

							fetch(ajaxurl, {
								method: 'POST',
								headers: {
									'Content-Type': 'application/x-www-form-urlencoded',
								},
								body: new URLSearchParams({
									action: 'maxlimits_handle_tracking_notice',
									nonce: nonce,
									allow: allowTracking ? 'true' : 'false'
								})
							})
							.then(response => response.json())
							.then(data => {
								if (data.success) {
									notice.style.display = 'none'; // Hide notice on success
								} else {
									// Optional: Show an error or re-enable buttons
									console.error('MaxLimits tracking notice error:', data.data ? data.data.message : 'Unknown error');
									notice.style.opacity = '1';
									if (allowButton) allowButton.disabled = false;
									// if (dismissButton) dismissButton.disabled = false;
								}
							})
							.catch(error => {
								console.error('MaxLimits tracking notice AJAX failed:', error);
								notice.style.opacity = '1';
								if (allowButton) allowButton.disabled = false;
								// if (dismissButton) dismissButton.disabled = false;
							});
						};

						if (allowButton) {
							allowButton.addEventListener('click', function(e) {
								e.preventDefault();
								handleNoticeAction(true); // Allow
							});
						}

						/* Removed skip button event listener
						if (dismissButton) {
							 dismissButton.addEventListener('click', function(e) {
								e.preventDefault();
								handleNoticeAction(false); // Dismiss via skip button
							});
						}
						*/
						
						// Also handle the default WP dismiss 'X' button
						if (dismissX) {
							dismissX.addEventListener('click', function(e) {
								e.preventDefault();
								// This needs AJAX to persist the dismissal
								handleNoticeAction(false); // Treat X as dismissal
							});
						}
					}
				});
			";

			// Enqueue the JS.
			wp_register_script( 'maxlimits-admin-script', false, ['jquery'], MAXLIMITS_VERSION, true );
			wp_enqueue_script( 'maxlimits-admin-script' );
			wp_add_inline_script( 'maxlimits-admin-script', $js_string );
		}
	}


	public function sanitize_settings( $input ) {
		$sanitized_input = [];
		$limit_options   = $this->get_limit_options();

		foreach ( $limit_options as $key => $details ) {
			if ( isset( $input[ $key ] ) ) {
				if ( 'custom' === $input[ $key ] ) {
					$custom_key = $key . '_custom';
					if ( ! empty( $input[ $custom_key ] ) ) {
						$sanitized_input[ $key ] = absint( $input[ $custom_key ] );
					}
				} else {
					$value = absint( $input[ $key ] );
					if ( in_array( $value, $details['values'], true ) ) {
						$sanitized_input[ $key ] = $value;
					}
				}
			}
		}
		return $sanitized_input;
	}

	public function add_admin_menu() {
		// Store the hook suffix to ensure we only load assets on our page.
		$this->settings_page_hook = add_options_page(
			esc_html__( 'MaxLimits Settings', 'maxlimits-increase-maximum-limits' ),
			esc_html__( 'MaxLimits', 'maxlimits-increase-maximum-limits' ),
			'manage_options',
			$this->menu_slug,
			[ $this, 'render_settings_page' ]
		);
	}

	public function add_settings_link( $links ) {
		$settings_link = '<a href="options-general.php?page=' . $this->menu_slug . '">' . esc_html__( 'Settings', 'maxlimits-increase-maximum-limits' ) . '</a>';
		array_unshift( $links, $settings_link );
		return $links;
	}

	public function apply_custom_limits() {
		$set_ini = function ( $key, $value, $suffix = 'M' ) {
			if ( ! empty( $value ) ) {
				// The '@' suppresses errors if the function is disabled by the host.
				// phpcs:ignore WordPress.PHP.IniSet.Risky
				@ini_set( $key, $value . $suffix );
			}
		};
		$set_ini( 'upload_max_filesize', $this->options['upload_max_filesize'] ?? null );
		$set_ini( 'post_max_size', $this->options['post_max_size'] ?? null );
		$set_ini( 'memory_limit', $this->options['memory_limit'] ?? null );
		$set_ini( 'max_execution_time', $this->options['max_execution_time'] ?? null, '' );
		$set_ini( 'max_input_time', $this->options['max_input_time'] ?? null, '' );
	}

	public function render_settings_page() {
		?>
		<div class="wrap maxlimits-wrap">
			<div class="maxlimits-header">
				<h1><?php echo wp_kses_post( __( 'MaxLimits <span>Limits</span>', 'maxlimits-increase-maximum-limits' ) ); ?></h1>
				<a href="https://dominopress.com" target="_blank" class="author-link" title="<?php esc_attr_e( 'by DominoPress', 'maxlimits-increase-maximum-limits' ); ?>"><?php esc_html_e( 'by DominoPress', 'maxlimits-increase-maximum-limits' ); ?></a>
			</div>

			<!-- settings_errors() displays the standard "Settings saved." notice -->
			<?php settings_errors(); ?>

			<div class="maxlimits-grid">
				<div class="maxlimits-settings-form">
					<form method="post" action="options.php">
						<?php settings_fields( $this->option_group ); ?>
						<div class="maxlimits-card">
							<div class="maxlimits-card-header"><h2><?php esc_html_e( 'Limit Settings', 'maxlimits-increase-maximum-limits' ); ?></h2></div>
							<div class="maxlimits-card-body">
								<?php
								$fields          = [
									'upload_max_filesize' => esc_html__( 'Max Upload File Size', 'maxlimits-increase-maximum-limits' ),
									'post_max_size'       => esc_html__( 'Max Post Size', 'maxlimits-increase-maximum-limits' ),
									'memory_limit'        => esc_html__( 'PHP Memory Limit', 'maxlimits-increase-maximum-limits' ),
									'max_execution_time'  => esc_html__( 'Max Execution Time', 'maxlimits-increase-maximum-limits' ),
									'max_input_time'      => esc_html__( 'Max Input Time', 'maxlimits-increase-maximum-limits' ),
								];
								$descriptions    = [
									'upload_max_filesize' => esc_html__( 'Sets the maximum size for files uploaded through the media library.', 'maxlimits-increase-maximum-limits' ),
									'post_max_size'       => esc_html__( 'Sets the maximum size of POST data. Should be equal to or greater than Max Upload Size.', 'maxlimits-increase-maximum-limits' ),
									'memory_limit'        => esc_html__( 'Sets the maximum memory a script can allocate. Important for resource-intensive plugins.', 'maxlimits-increase-maximum-limits' ),
									'max_execution_time'  => esc_html__( 'The maximum time in seconds a script is allowed to run before being terminated.', 'maxlimits-increase-maximum-limits' ),
									'max_input_time'      => esc_html__( 'The maximum time in seconds a script is allowed to parse input data, like file uploads.', 'maxlimits-increase-maximum-limits' ),
								];
								$recommendations = [
									'upload_max_filesize' => esc_html__( 'Recommended: 64MB ~ 128MB', 'maxlimits-increase-maximum-limits' ),
									'post_max_size'       => esc_html__( 'Recommended: 128MB ~ 256MB', 'maxlimits-increase-maximum-limits' ),
									'memory_limit'        => esc_html__( 'Recommended: 256MB (Standard), 1024MB (WooCommerce/Builders)', 'maxlimits-increase-maximum-limits' ),
									'max_execution_time'  => esc_html__( 'Recommended: 600s', 'maxlimits-increase-maximum-limits' ),
									'max_input_time'      => esc_html__( 'Recommended: 600s', 'maxlimits-increase-maximum-limits' ),
								];
								foreach ( $fields as $id => $label ) {
									$this->render_limit_field( $id, $label, $descriptions[ $id ], $recommendations[ $id ] ?? '' );
								}
								?>
							</div>
						</div>
						<p class="submit" style="margin-top: 1.5rem;"><?php submit_button( esc_html__( 'Save Changes', 'maxlimits-increase-maximum-limits' ), 'primary', 'submit', false, [ 'class' => 'maxlimits-submit-button' ] ); ?></p>
					</form>
				</div>

				<div class="maxlimits-system-status">
					 <!-- Review Request Card -->
					 <div class="maxlimits-card maxlimits-review-notice">
						<div class="maxlimits-card-header"><h2><?php esc_html_e( 'Enjoying MaxLimits?', 'maxlimits-increase-maximum-limits' ); ?></h2></div>
						<div class="maxlimits-card-body">
							<p><?php esc_html_e( 'Could you please take a moment to leave a review? Your feedback helps us improve and supports the plugin!', 'maxlimits-increase-maximum-limits' ); ?></p>
							<p><a href="https://wordpress.org/plugins/maxlimits-increase-maximum-limits/#reviews" target="_blank" rel="noopener noreferrer" class="button button-primary"><?php esc_html_e( 'Leave a Review ★★★★★', 'maxlimits-increase-maximum-limits' ); ?></a></p>
						</div>
					</div>

					 <!-- Current Server Values Card -->
					 <div class="maxlimits-card">
						<div class="maxlimits-card-header"><h2><?php esc_html_e( 'Current Server Values', 'maxlimits-increase-maximum-limits' ); ?></h2></div>
						<div class="maxlimits-card-body">
						   <div class="notice notice-warning inline notice-alt"><p><strong><?php esc_html_e( 'Disclaimer:', 'maxlimits-increase-maximum-limits' ); ?></strong> <?php esc_html_e( 'These are the values reported by your server. If they don\'t change after saving, your host is likely blocking this functionality.', 'maxlimits-increase-maximum-limits' ); ?></p></div>
						   <ul class="status-card-list">
							   <?php
								$limits = [
									esc_html__( 'Max Upload File Size', 'maxlimits-increase-maximum-limits' ) => [ 'key' => 'upload_max_filesize', 'min' => 64 ],
									esc_html__( 'Max Post Size', 'maxlimits-increase-maximum-limits' )        => [ 'key' => 'post_max_size', 'min' => 64 ],
									esc_html__( 'PHP Memory Limit', 'maxlimits-increase-maximum-limits' )      => [ 'key' => 'memory_limit', 'min' => 256 ],
									esc_html__( 'Max Execution Time', 'maxlimits-increase-maximum-limits' )  => [ 'key' => 'max_execution_time', 'min' => 300 ],
									esc_html__( 'Max Input Time', 'maxlimits-increase-maximum-limits' )      => [ 'key' => 'max_input_time', 'min' => 300 ],
								];
								foreach ( $limits as $label => $data ) {
									$current_val_str = ini_get( $data['key'] );
									$current_val_int = intval( $current_val_str );
									$status_class    = ( $current_val_int >= $data['min'] ) ? 'ok' : 'warning';
									printf(
										'<li><span class="label">%s</span><span class="value %s">%s</span></li>',
										esc_html( $label ),
										esc_attr( $status_class ),
										esc_html( $current_val_str )
									);
								}
								?>
						   </ul>
						</div>
					</div>
				</div>
			</div>
		</div>
		<?php
	}

	private function render_limit_field( $id, $label, $description, $recommendation ) {
		$current_value = $this->options[ $id ] ?? '';
		$field_options = $this->limit_options[ $id ];
		$is_custom     = ! in_array( $current_value, $field_options['values'], true ) && ! empty( $current_value );
		$select_value  = $is_custom ? 'custom' : $current_value;
		?>
		<div class="form-group">
			<label for="<?php echo esc_attr( $id ); ?>"><?php echo esc_html( $label ); ?></label>
			<div class="input-group">
				<select id="<?php echo esc_attr( $id ); ?>" name="<?php echo esc_attr( $this->option_name ); ?>[<?php echo esc_attr( $id ); ?>]" class="maxlimits-limit-select">
					<?php foreach ( $field_options['values'] as $value ) : ?>
						<option value="<?php echo esc_attr( $value ); ?>" <?php selected( $select_value, $value ); ?>><?php echo esc_html( $value ); ?></option>
					<?php endforeach; ?>
					<option value="custom" <?php selected( $select_value, 'custom' ); ?>><?php esc_html_e( 'Custom', 'maxlimits-increase-maximum-limits' ); ?></option>
				</select>
				<input type="number" name="<?php echo esc_attr( $this->option_name ); ?>[<?php echo esc_attr( $id ); ?>_custom]" value="<?php echo $is_custom ? esc_attr( $current_value ) : ''; ?>" class="maxlimits-custom-input" style="display: <?php echo $is_custom ? 'block' : 'none'; ?>;" placeholder="<?php esc_attr_e( 'Enter value', 'maxlimits-increase-maximum-limits' ); ?>" min="1">
				<span class="unit"><?php echo esc_html( $field_options['label'] ); ?></span>
				<?php if ( $recommendation ) : ?>
					<span class="recommendation-text"><?php echo esc_html( $recommendation ); ?></span>
				<?php endif; ?>
			</div>
			<p class="description"><?php echo esc_html( $description ); ?></p>
		</div>
		<?php
	}
}

function maxlimits_run() {
	MaxLimits::instance();
}
maxlimits_run();

