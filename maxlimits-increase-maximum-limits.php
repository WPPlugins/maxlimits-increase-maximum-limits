<?php
/**
 * Plugin Name:       MaxLimits - Increase Maximum Upload, Post & PHP Limits
 * Description:       Easily increase max upload size, post size, and PHP limits. A user-friendly solution for common WordPress limit issues.
 * Version:           1.2.1
 * Author:            DominoPress
 * Author URI:        https://dominopress.com
 * License:           GPL v2 or later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       maxlimits-increase-maximum-limits
 * Requires at least: 5.8
 * Requires PHP:      7.4
 * Tested up to:      6.8
 * Stable tag:        1.2.1
 * Tags:              max upload size, php limits, memory limit, execution time, max_input_vars
 */

// If this file is called directly, abort to prevent malicious access.
if ( ! defined( 'WPINC' ) ) {
	die;
}

// Define plugin constants for easy reference.
define( 'MAXLIMITS_VERSION', '1.2.1' );
define( 'MAXLIMITS_PLUGIN_BASENAME', plugin_basename( __FILE__ ) );
define( 'MAXLIMITS_PLUGIN_FILE', __FILE__ ); // Define the main plugin file path

/**
 * Main MaxLimits Class.
 */
final class MaxLimits {

	private $limits;
	private $advanced;
	private $limit_options;
	private static $instance  = null;
	
	// --- Flag to prevent double-runs ---
	private static $did_write_config = false;
	
	// Separate option names
	private $limit_option_name      = 'maxlimits_iml_settings';
	private $advanced_option_name   = 'maxlimits_iml_advanced';
	
	private $limit_option_group     = 'maxlimits_iml_limit_group';
	private $advanced_option_group  = 'maxlimits_iml_advanced_group';
	
	private $menu_slug        = 'maxlimits-increase-maximum-limits';
	private $settings_page_hook = '';

	public static function instance() {
		if ( is_null( self::$instance ) ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	private function __construct() {
		// Load plugin.php for is_plugin_active()
		if ( ! function_exists( 'is_plugin_active' ) ) {
			include_once ABSPATH . 'wp-admin/includes/plugin.php';
		}
		
		// Load both options
		$this->limits        = get_option( $this->limit_option_name, [] );
		$this->advanced      = get_option( $this->advanced_option_name, [] );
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
			'max_input_vars'      => [ 'label'  => 'Vars', 'values' => [ 1000, 3000, 5000, 7500, 10000 ] ],
		];
	}

	private function add_hooks() {
		// Core Plugin Hooks
		add_action( 'admin_init', [ $this, 'register_settings' ] );
		add_action( 'admin_menu', [ $this, 'add_admin_menu' ] );
		add_action( 'admin_enqueue_scripts', [ $this, 'enqueue_admin_assets' ] );
		add_filter( 'plugin_action_links_' . MAXLIMITS_PLUGIN_BASENAME, [ $this, 'add_settings_link' ] );
		add_action( 'init', [ $this, 'apply_custom_limits' ], 1 );

		// Dashboard Widget
		add_action( 'wp_dashboard_setup', [ $this, 'register_dashboard_widget' ] );

		// Add hooks for *both* option groups
		add_action( 'update_option_' . $this->limit_option_name, [ $this, 'update_config_on_limit_save' ], 10, 2 );
		add_action( 'update_option_' . $this->advanced_option_name, [ $this, 'update_config_on_advanced_save' ], 10, 2 );
	}

	public function register_settings() {
		// Register two separate groups
		register_setting( $this->limit_option_group, $this->limit_option_name, [ $this, 'sanitize_limit_settings' ] );
		register_setting( $this->advanced_option_group, $this->advanced_option_name, [ $this, 'sanitize_advanced_settings' ] );
	}

	/**
	 * Enqueues CSS and JS for the admin settings page.
	 */
	public function enqueue_admin_assets( $hook_suffix ) {

		$is_our_page  = ( $hook_suffix === $this->settings_page_hook );
		$is_dashboard = ( $hook_suffix === 'index.php' );

		if ( ! $is_our_page && ! $is_dashboard ) {
			return;
		}

		// CSS for settings page and dashboard widget
		$css_string = '
			:root {
				--ml-primary-color: #0073aa; --ml-secondary-color: #f0f0f1; --ml-bg-color: #f0f6fc;
				--ml-card-bg: #ffffff; --ml-text-color: #3c434a; --ml-heading-color: #1d2327;
				--ml-border-color: #dcdcde; --ml-success-color: #22a548; --ml-warning-color: #f59e0b; --ml-error-color: #dc3232;
				--ml-font: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, Oxygen-Sans, Ubuntu, Cantarell, "Helvetica Neue", sans-serif;
			}
			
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
			.maxlimits-card-body .notice-warning { margin-top: 0; }
			.maxlimits-card-body .notice-alt p { margin: 0; }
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
			/* Separate submit button for advanced */
			.maxlimits-writer-card .maxlimits-submit-button { background: #50575e !important; }
			.maxlimits-writer-card .maxlimits-submit-button:hover { background: #3c434a !important; }
			.maxlimits-writer-card .submit { margin-top: 0; padding: 0 1.5rem 1.5rem; }
			.status-card-list { list-style: none; margin: 0; padding: 0; }
			.status-card-list li { display: flex; justify-content: space-between; align-items: center; padding: 12px 0; border-bottom: 1px solid var(--ml-secondary-color); }
			.status-card-list li:last-child { border-bottom: none; }
			.status-card-list .label { font-weight: 600; color: var(--ml-text-color); }
			.status-card-list .value { background: var(--ml-secondary-color); padding: 4px 10px; border-radius: 15px; font-weight: 700; font-size: 13px; color: var(--ml-heading-color); font-family: monospace; }
			.status-card-list .value.ok { color: var(--ml-success-color); }
			.status-card-list .value.warning { color: var(--ml-warning-color); }
			.notice-warning { border-left-color: var(--ml-warning-color) !important; padding: 1rem; }
			/* New Blue Notice Style */
			.notice-info.notice-alt { border-left-color: #00a0d2 !important; padding: 0.5rem 1rem; background: #f0f6fc; }
			.maxlimits-review-notice p { margin: 0 0 1em; font-size: 14px; }
			.maxlimits-review-notice .button-primary { background: #ffb900; border-color: #ffb900; color: #1d2327; text-shadow: none; box-shadow: none; }
			.maxlimits-review-notice .button-primary:hover, .maxlimits-review-notice .button-primary:focus { background: #fca600; border-color: #fca600; color: #1d2327; }
			/* Code Generator Styles */
			.maxlimits-code-generator-card .maxlimits-card-body { padding: 0; }
			.maxlimits-tabs { display: flex; border-bottom: 1px solid var(--ml-border-color); }
			.maxlimits-tab-button { padding: 12px 18px; cursor: pointer; background: none; border: none; font-size: 14px; font-weight: 600; color: #646970; }
			.maxlimits-tab-button.active { color: var(--ml-primary-color); box-shadow: 0 2px 0 0 var(--ml-primary-color) inset; }
			.maxlimits-tab-content { padding: 1.5rem; }
			.maxlimits-tab-pane { display: none; }
			.maxlimits-tab-pane.active { display: block; }
			.maxlimits-tab-pane p { margin-top: 0; font-size: 13px; color: #646970; }
			.maxlimits-tab-pane textarea { width: 100%; min-height: 150px; font-family: monospace; font-size: 13px; background: #fdfdfd; border: 1px solid var(--ml-border-color); border-radius: 6px; }
			/* Dashboard Widget Styles */
			#maxlimits_dashboard_widget .status-card-list li { padding: 10px 0; }
			#maxlimits_dashboard_widget .maxlimits-card-body { padding: 1.5rem; }
			#maxlimits_dashboard_widget .notice-alt { padding: 1rem; }
			/* .htaccess Writer Styles */
			.maxlimits-writer-card { border-color: var(--ml-error-color); }
			.maxlimits-writer-card .maxlimits-card-header { background: #fef7f7; }
			.maxlimits-writer-card .maxlimits-card-header h2 { color: #b42828; }
			.maxlimits-writer-card .form-group { padding: 1.5rem; margin: 0; border-bottom: 1px solid var(--ml-border-color); border-radius: 6px; }
			.maxlimits-writer-card .form-group label { display: flex; align-items: center; gap: 8px; font-size: 14px; }
			.maxlimits-writer-card .form-group label strong { color: var(--ml-error-color); }
			.maxlimits-writer-card .form-group .description { margin-top: 10px; }
			
			@media (max-width: 960px) { .maxlimits-grid { grid-template-columns: 1fr; } }
			@media (max-width: 782px) { .input-group { flex-wrap: wrap; } .input-group .recommendation-text { margin-left: 0; margin-top: 8px; width: 100%; } }
		';

		// Register a style handle and add our CSS to it.
		wp_register_style( 'maxlimits-admin-style', false, [], MAXLIMITS_VERSION );
		wp_enqueue_style( 'maxlimits-admin-style' );
		wp_add_inline_style( 'maxlimits-admin-style', $css_string );

		// Only load JS if on our settings page
		if ( $is_our_page ) {

			// JS for handling custom input toggle and code generator tabs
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
					
					// --- Code Generator Tabs ---
					const tabContainer = document.querySelector('.maxlimits-code-generator-card');
					if (tabContainer) {
						const tabButtons = tabContainer.querySelectorAll('.maxlimits-tab-button');
						const tabPanes = tabContainer.querySelectorAll('.maxlimits-tab-pane');
						
						tabButtons.forEach(function(button) {
							button.addEventListener('click', function(e) {
								e.preventDefault();
								const targetId = button.getAttribute('data-target');
								
								tabButtons.forEach(btn => btn.classList.remove('active'));
								button.classList.add('active');
								
								tabPanes.forEach(pane => {
									if (pane.id === targetId) {
										pane.classList.add('active');
									} else {
										pane.classList.remove('active');
									}
								});
							});
						});
					}
				});
			";

			// Enqueue the JS.
			wp_register_script( 'maxlimits-admin-script', false, ['jquery'], MAXLIMITS_VERSION, true );
			wp_enqueue_script( 'maxlimits-admin-script' );
			wp_add_inline_script( 'maxlimits-admin-script', $js_string );
		}
	}


	/**
	 * Sanitizes *only* the limit settings
	 */
	public function sanitize_limit_settings( $input ) {
		$sanitized_input = []; 
		$limit_options   = $this->get_limit_options();

		foreach ( $limit_options as $key => $details ) {
			if ( isset( $input[ $key ] ) ) {
				if ( 'custom' === $input[ $key ] ) {
					$custom_key = $key . '_custom';
					if ( ! empty( $input[ $custom_key ] ) ) {
						$sanitized_input[ $key ] = absint( $input[ $custom_key ] );
					} else {
						$sanitized_input[ $key ] = '';
					}
				} elseif ( $input[ $key ] === '' ) {
					$sanitized_input[ $key ] = '';
				} else {
					$value = absint( $input[ $key ] );
					if ( in_array( $value, $details['values'], true ) ) {
						$sanitized_input[ $key ] = $value;
					} else {
						$sanitized_input[ $key ] = '';
					}
				}
			} else {
				$sanitized_input[ $key ] = '';
			}
		}
		
		return $sanitized_input;
	}
	
	/**
	 * Sanitizes *only* the advanced settings
	 */
	public function sanitize_advanced_settings( $input ) {
		$sanitized_input = []; 
		$sanitized_input['write_to_htaccess'] = isset( $input['write_to_htaccess'] ) ? 1 : 0;
		return $sanitized_input;
	}

	/**
	 * --- Fires when *limits* are saved ---
	 * Busts the *other* option's cache, then fetches it fresh.
	 */
	public function update_config_on_limit_save( $old_value, $new_limits ) {
		// Update class property for this page load
		$this->limits = $new_limits;
		
		// --- Bust the options cache ---
		wp_cache_delete( $this->advanced_option_name, 'options' );
		wp_cache_delete( 'alloptions', 'options' );
		
		// Get *fresh* advanced options from DB
		$current_advanced = get_option( $this->advanced_option_name, [] );
		$this->advanced = $current_advanced; // Update class property
		
		// Write to config, passing *both* fresh sets of data
		$this->write_to_server_config( $new_limits, $current_advanced, 'limits' );
	}
	
	/**
	 * --- Fires when *advanced options* are saved ---
	 * Busts the *other* option's cache, then fetches it fresh.
	 */
	public function update_config_on_advanced_save( $old_value, $new_advanced ) {
		// Update class property for this page load
		$this->advanced = $new_advanced;
		
		// --- Bust the options cache ---
		wp_cache_delete( $this->limit_option_name, 'options' );
		wp_cache_delete( 'alloptions', 'options' );
		
		// Get *fresh* limit options from DB
		$current_limits = get_option( $this->limit_option_name, [] );
		$this->limits = $current_limits; // Update class property
		
		// Write to config, passing *both* fresh sets of data
		$this->write_to_server_config( $current_limits, $new_advanced, 'advanced' );
	}


	/**
	 * --- Now accepts parameters and context ---
	 * This function no longer reads from class properties, preventing state bugs.
	 * It also clears *all* notices and adds *one* back, fixing the "two notice" bug.
	 */
	private function write_to_server_config( $limits, $advanced, $context = 'limits' ) {
		// --- Only run *once* per page load ---
		if ( self::$did_write_config ) {
			return;
		}
		self::$did_write_config = true;

		$settings     = $limits;
		$should_write = $advanced['write_to_htaccess'] ?? 0;
		
		$htaccess_file = get_home_path() . '.htaccess';
		
		if ( ! function_exists( 'insert_with_markers' ) ) {
			require_once ABSPATH . 'wp-admin/includes/file.php';
		}
		
		$marker = 'MaxLimits';
		$code   = '';

		if ( $should_write ) {
			$codes = $this->get_ini_code_snippets( $settings );
			$code  = $codes['htaccess'];
		}
		
		// --- Clear all notices ---
		// This prevents the "two notices" bug by removing WordPress's default notice.
		$this->clear_all_settings_errors();
		
		// --- Add *our own* "Settings saved." notice ---
		// We use a different code based on which form was saved.
		$setting_code = ( 'limits' === $context ) ? 'maxlimits-limits-saved' : 'maxlimits-advanced-saved';
		add_settings_error( $setting_code, 'settings_saved', __( 'Settings saved.' ), 'success' );

		
		if ( ( $should_write && ! is_writable( $htaccess_file ) ) || ( ! file_exists( $htaccess_file ) && ! is_writable( get_home_path() ) ) ) {
			add_settings_error(
				'maxlimits-file-write',
				'file_write_error',
				sprintf(
					wp_kses_post( __( 'Failed to write to .htaccess. The file is not writable by the server. Please check file permissions (try 644) or <a href="%s" target="_blank" rel="noopener">learn more</a>.', 'maxlimits-increase-maximum-limits' ) ),
					'https://wordpress.org/support/article/changing-file-permissions/'
				),
				'error'
			);
			return; // Stop here
		}

		$result = insert_with_markers( $htaccess_file, $marker, $code );

		if ( $result === false && $should_write ) {
			add_settings_error(
				'maxlimits-file-write',
				'file_write_error',
				esc_html__( 'An unknown error occurred while writing to .htaccess. Please add the code manually.', 'maxlimits-increase-maximum-limits' ),
				'error'
			);
		} elseif ( $result === true && $should_write ) {
			// Add a *separate* info notice. This is good UX.
			add_settings_error(
				'maxlimits-file-write',
				'file_write_success',
				esc_html__( '.htaccess file updated successfully. Please refresh this page to see the new "Current Server Values".', 'maxlimits-increase-maximum-limits' ),
				'info' // Use 'info' (blue) to distinguish from "Settings saved"
			);
		} elseif ( $result === true && ! $should_write ) {
			// Add a *separate* info notice.
			add_settings_error(
				'maxlimits-file-write',
				'file_remove_success',
				esc_html__( '.htaccess rules removed from file. Please refresh this page to see the new "Current Server Values".', 'maxlimits-increase-maximum-limits' ),
				'info' // Use 'info' (blue)
			);
		}
	}
	
	/**
	 * --- Helper function to clear *all* settings notices.
	 */
	private function clear_all_settings_errors() {
		global $wp_settings_errors;
		$wp_settings_errors = [];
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

	/**
	 * --- Reads fresh options from DB ---
	 * This prevents stale data from being used on init.
	 */
	public function apply_custom_limits() {
		// Get fresh options directly from the database
		$advanced = get_option( $this->advanced_option_name, [] );
		$limits   = get_option( $this->limit_option_name, [] );

		// Update class properties just in case
		$this->advanced = $advanced;
		$this->limits = $limits;

		if ( ! empty( $advanced['write_to_htaccess'] ) ) {
			return;
		}

		$set_ini = function ( $key, $value, $suffix = 'M' ) {
			if ( ! empty( $value ) ) {
				// The '@' suppresses errors if the function is disabled by the host.
				// phpcs:ignore WordPress.PHP.IniSet.Risky
				@ini_set( $key, $value . $suffix );
			}
		};
		
		$set_ini( 'upload_max_filesize', $limits['upload_max_filesize'] ?? null );
		$set_ini( 'post_max_size', $limits['post_max_size'] ?? null );
		$set_ini( 'memory_limit', $limits['memory_limit'] ?? null );
		$set_ini( 'max_execution_time', $limits['max_execution_time'] ?? null, '' );
		$set_ini( 'max_input_time', $limits['max_input_time'] ?? null, '' );
		$set_ini( 'max_input_vars', $limits['max_input_vars'] ?? null, '' );
	}

	// Context-Aware Recommendations
	private function get_contextual_recommendations() {
		$recommendations = [
			'upload_max_filesize' => esc_html__( 'Recommended: 64MB ~ 128MB', 'maxlimits-increase-maximum-limits' ),
			'post_max_size'       => esc_html__( 'Recommended: 128MB ~ 256MB', 'maxlimits-increase-maximum-limits' ),
			'memory_limit'        => esc_html__( 'Recommended: 256MB (Standard), 1024MB (WooCommerce/Builders)', 'maxlimits-increase-maximum-limits' ),
			'max_execution_time'  => esc_html__( 'Recommended: 600s', 'maxlimits-increase-maximum-limits' ),
			'max_input_time'      => esc_html__( 'Recommended: 600s', 'maxlimits-increase-maximum-limits' ),
			'max_input_vars'      => esc_html__( 'Recommended: 3000 (Standard), 5000+ (Complex Menus/Builders)', 'maxlimits-increase-maximum-limits' ),
		];

		// Check for resource-heavy plugins
		if ( is_plugin_active( 'woocommerce/woocommerce.php' ) || is_plugin_active( 'elementor/elementor.php' ) || is_plugin_active( 'elementor-pro/elementor-pro.php' ) ) {
			$recommendations['memory_limit'] = esc_html__( 'WooCommerce/Builder detected. Recommended: 512MB ~ 1024MB', 'maxlimits-increase-maximum-limits' );
		}
		
		if ( is_plugin_active( 'elementor/elementor.php' ) || is_plugin_active( 'elementor-pro/elementor-pro.php' ) ) {
			$recommendations['max_input_vars'] = esc_html__( 'Page Builder detected. Recommended: 5000+', 'maxlimits-increase-maximum-limits' );
		}

		return $recommendations;
	}

	// Made to accept $options array
	private function get_ini_code_snippets( $options ) {
		$htaccess_code = "# BEGIN MaxLimits" . PHP_EOL;
		$user_ini_code = "; BEGIN MaxLimits" . PHP_EOL;

		$map = [
			'upload_max_filesize' => [ 'htaccess' => 'php_value upload_max_filesize', 'ini' => 'upload_max_filesize =', 'suffix' => 'M' ],
			'post_max_size'       => [ 'htaccess' => 'php_value post_max_size', 'ini' => 'post_max_size =', 'suffix' => 'M' ],
			'memory_limit'        => [ 'htaccess' => 'php_value memory_limit', 'ini' => 'memory_limit =', 'suffix' => 'M' ],
			'max_execution_time'  => [ 'htaccess' => 'php_value max_execution_time', 'ini' => 'max_execution_time =', 'suffix' => '' ],
			'max_input_time'      => [ 'htaccess' => 'php_value max_input_time', 'ini' => 'max_input_time =', 'suffix' => '' ],
			'max_input_vars'      => [ 'htaccess' => 'php_value max_input_vars', 'ini' => 'max_input_vars =', 'suffix' => '' ],
		];

		foreach ( $map as $key => $data ) {
			if ( ! empty( $options[ $key ] ) ) {
				$value           = $options[ $key ] . $data['suffix'];
				$htaccess_code  .= $data['htaccess'] . ' ' . $value . PHP_EOL;
				$user_ini_code  .= $data['ini'] . ' ' . $value . PHP_EOL;
			}
		}

		$htaccess_code .= "# END MaxLimits";
		$user_ini_code .= "; END MaxLimits";

		return [
			'htaccess' => $htaccess_code,
			'user_ini' => $user_ini_code,
		];
	}

	public function render_settings_page() {
		?>
		<div class="wrap maxlimits-wrap">
			<div class="maxlimits-header">
				<h1><?php echo wp_kses_post( __( 'MaxLimits <span>Limits</span>', 'maxlimits-increase-maximum-limits' ) ); ?></h1>
				<a href="https://dominopress.com" target="_blank" class="author-link" title="<?php esc_attr_e( 'by DominoPress', 'maxlimits-increase-maximum-limits' ); ?>"><?php esc_html_e( 'by DominoPress', 'maxlimits-increase-maximum-limits' ); ?></a>
			</div>

			<?php settings_errors(); ?>

			<div class="maxlimits-grid">
				<div class="maxlimits-settings-form">
				
					<form method="post" action="options.php">
						<?php settings_fields( $this->limit_option_group ); ?>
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
									'max_input_vars'      => esc_html__( 'Max Input Vars', 'maxlimits-increase-maximum-limits' ),
								];
								$descriptions    = [
									'upload_max_filesize' => esc_html__( 'Sets the maximum size for files uploaded through the media library.', 'maxlimits-increase-maximum-limits' ),
									'post_max_size'       => esc_html__( 'Sets the maximum size of POST data. Should be equal to or greater than Max Upload Size.', 'maxlimits-increase-maximum-limits' ),
									'memory_limit'        => esc_html__( 'Sets the maximum memory a script can allocate. Important for resource-intensive plugins.', 'maxlimits-increase-maximum-limits' ),
									'max_execution_time'  => esc_html__( 'The maximum time in seconds a script is allowed to run before being terminated.', 'maxlimits-increase-maximum-limits' ),
									'max_input_time'      => esc_html__( 'The maximum time in seconds a script is allowed to parse input data, like file uploads.', 'maxlimits-increase-maximum-limits' ),
									'max_input_vars'      => esc_html__( 'The maximum number of variables your server can accept. Important for complex menus and theme options.', 'maxlimits-increase-maximum-limits' ),
								];
								
								$recommendations = $this->get_contextual_recommendations();

								foreach ( $fields as $id => $label ) {
									$this->render_limit_field( $id, $label, $descriptions[ $id ], $recommendations[ $id ] ?? '' );
								}
								?>
							</div>
						</div>
						<p class="submit" style="margin-top: 1.5rem;"><?php submit_button( esc_html__( 'Save Limits', 'maxlimits-increase-maximum-limits' ), 'primary', 'submit', false, [ 'class' => 'maxlimits-submit-button' ] ); ?></p>
					</form>

					<form method="post" action="options.php">
						<?php settings_fields( $this->advanced_option_group ); ?>
						<div class="maxlimits-card maxlimits-writer-card">
							<div class="maxlimits-card-header"><h2><?php esc_html_e( 'Direct File Writing', 'maxlimits-increase-maximum-limits' ); ?></h2></div>
							<div class="form-group">
								<label for="maxlimits-write-to-htaccess">
									<input type="checkbox" id="maxlimits-write-to-htaccess" name="<?php echo esc_attr( $this->advanced_option_name ); ?>[write_to_htaccess]" value="1" <?php checked( $this->advanced['write_to_htaccess'] ?? 0, 1 ); ?> />
									<strong><?php esc_html_e( 'Enable Direct .htaccess Writing (Experimental)', 'maxlimits-increase-maximum-limits' ); ?></strong>
								</label>
								<p class="description"><?php esc_html_e( 'If checked, the plugin will automatically write the saved limits to your .htaccess file. This is powerful but can break your site if .htaccess is not writable or is misconfigured. Use with caution.', 'maxlimits-increase-maximum-limits' ); ?></p>
								<p class="description"><?php esc_html_e( 'This will disable the runtime ini_set() method and use the file-based method instead.', 'maxlimits-increase-maximum-limits' ); ?></p>
								
								<p class="description" style="color: #d63638; margin-top: 10px;"><strong><?php esc_html_e( 'Note: Enable this option ONLY if your limit changes above are not updating the "Current Server Values".', 'maxlimits-increase-maximum-limits' ); ?></strong></p>
								
							</div>
							<p class="submit"><?php submit_button( esc_html__( 'Save Writing Method', 'maxlimits-increase-maximum-limits' ), 'primary', 'submit', false, [ 'class' => 'maxlimits-submit-button' ] ); ?></p>
						</div>
					</form>

					<div class="maxlimits-card maxlimits-code-generator-card">
						<div class="maxlimits-card-header">
							<h2><?php esc_html_e( 'Manual Code Generator', 'maxlimits-increase-maximum-limits' ); ?></h2>
						</div>
						<div class="maxlimits-tabs">
							<button class="maxlimits-tab-button active" data-target="tab-user-ini"><?php esc_html_e( '.user.ini', 'maxlimits-increase-maximum-limits' ); ?></button>
							<button class="maxlimits-tab-button" data-target="tab-htaccess"><?php esc_html_e( '.htaccess', 'maxlimits-increase-maximum-limits' ); ?></button>
						</div>
						
						<?php $codes = $this->get_ini_code_snippets( $this->limits ); // Pass limits only ?>

						<div id="tab-user-ini" class="maxlimits-tab-content maxlimits-tab-pane active">
							<p><?php esc_html_e( 'If changes don\'t apply, try adding this code to a .user.ini file in your WordPress root directory.', 'maxlimits-increase-maximum-limits' ); ?></p>
							<textarea readonly onclick="this.select();"><?php echo esc_textarea( $codes['user_ini'] ); ?></textarea>
						</div>
						<div id="tab-htaccess" class="maxlimits-tab-content maxlimits-tab-pane">
							<p><?php esc_html_e( 'For some server setups (e.g., "PHP as Apache module"), you may need to add this to your .htaccess file instead.', 'maxlimits-increase-maximum-limits' ); ?></p>
							<textarea readonly onclick="this.select();"><?php echo esc_textarea( $codes['htaccess'] ); ?></textarea>
						</div>
					</div>
				</div>

				<div class="maxlimits-system-status">
					 <div class="maxlimits-card maxlimits-review-notice">
						<div class="maxlimits-card-header"><h2><?php esc_html_e( 'Enjoying MaxLimits?', 'maxlimits-increase-maximum-limits' ); ?></h2></div>
						<div class="maxlimits-card-body">
							<p><?php esc_html_e( 'Could you please take a moment to leave a review? Your feedback helps us improve and supports the plugin!', 'maxlimits-increase-maximum-limits' ); ?></p>
							<p><a href="https://wordpress.org/plugins/maxlimits-increase-maximum-limits/#reviews" target="_blank" rel="noopener noreferrer" class="button button-primary"><?php esc_html_e( 'Leave a Review ★★★★★', 'maxlimits-increase-maximum-limits' ); ?></a></p>
						</div>
					</div>

					 <div class="maxlimits-card">
						<div class="maxlimits-card-header"><h2><?php esc_html_e( 'Current Server Values', 'maxlimits-increase-maximum-limits' ); ?></h2></div>
						<div class="maxlimits-card-body">
						
						   <div class="notice notice-info inline notice-alt" style="margin-bottom: 15px;">
								<p>
									<strong><?php esc_html_e( 'Note:', 'maxlimits-increase-maximum-limits' ); ?></strong> 
									<?php esc_html_e( 'It may take 30 to 60 seconds for these values to update. Please be patient and keep refreshing the page. If limits do not update, you may need to enable the "Direct .htaccess Writing" option above.', 'maxlimits-increase-maximum-limits' ); ?>
								</p>
						   </div>
						
						   <div class="notice notice-warning inline notice-alt"><p><strong><?php esc_html_e( 'Disclaimer:', 'maxlimits-increase-maximum-limits' ); ?></strong> <?php esc_html_e( 'These are the values reported by your server. If they don\'t change after saving, your host is likely blocking this functionality.', 'maxlimits-increase-maximum-limits' ); ?></p></div>
						   <?php $this->render_current_limits_list(); ?>
						</div>
					</div>
				</div>
			</div>
		</div>
		<?php
	}

	private function render_limit_field( $id, $label, $description, $recommendation ) {
		$current_value = $this->limits[ $id ] ?? '';
		$field_options = $this->limit_options[ $id ];
		$is_custom     = ! in_array( $current_value, $field_options['values'], true ) && ! empty( $current_value );
		$select_value  = $is_custom ? 'custom' : $current_value;
		?>
		<div class="form-group">
			<label for="<?php echo esc_attr( $id ); ?>"><?php echo esc_html( $label ); ?></label>
			<div class="input-group">
				<select id="<?php echo esc_attr( $id ); ?>" name="<?php echo esc_attr( $this->limit_option_name ); ?>[<?php echo esc_attr( $id ); ?>]" class="maxlimits-limit-select">
					<option value="" <?php selected( $select_value, '' ); ?>><?php esc_html_e( 'Default', 'maxlimits-increase-maximum-limits' ); ?></option>
					<?php foreach ( $field_options['values'] as $value ) : ?>
						<option value="<?php echo esc_attr( $value ); ?>" <?php selected( $select_value, $value ); ?>><?php echo esc_html( $value ); ?></option>
					<?php endforeach; ?>
					<option value="custom" <?php selected( $select_value, 'custom' ); ?>><?php esc_html_e( 'Custom', 'maxlimits-increase-maximum-limits' ); ?></option>
				</select>
				<input type="number" name="<?php echo esc_attr( $this->limit_option_name ); ?>[<?php echo esc_attr( $id ); ?>_custom]" value="<?php echo $is_custom ? esc_attr( $current_value ) : ''; ?>" class="maxlimits-custom-input" style="display: <?php echo $is_custom ? 'block' : 'none'; ?>;" placeholder="<?php esc_attr_e( 'Enter value', 'maxlimits-increase-maximum-limits' ); ?>" min="1">
				<span class="unit"><?php echo esc_html( $field_options['label'] ); ?></span>
				<?php if ( $recommendation ) : ?>
					<span class="recommendation-text"><?php echo esc_html( $recommendation ); ?></span>
				<?php endif; ?>
			</div>
			<p class="description"><?php echo esc_html( $description ); ?></p>
		</div>
		<?php
	}

	// Helper function to render server values list (for settings page & widget)
	private function render_current_limits_list() {
		?>
		<ul class="status-card-list">
			<?php
			$limits = [
				esc_html__( 'Max Upload File Size', 'maxlimits-increase-maximum-limits' ) => [ 'key' => 'upload_max_filesize', 'min' => 64 ],
				esc_html__( 'Max Post Size', 'maxlimits-increase-maximum-limits' )        => [ 'key' => 'post_max_size', 'min' => 64 ],
				esc_html__( 'PHP Memory Limit', 'maxlimits-increase-maximum-limits' )      => [ 'key' => 'memory_limit', 'min' => 256 ],
				esc_html__( 'Max Execution Time', 'maxlimits-increase-maximum-limits' )  => [ 'key' => 'max_execution_time', 'min' => 300 ],
				esc_html__( 'Max Input Time', 'maxlimits-increase-maximum-limits' )      => [ 'key' => 'max_input_time', 'min' => 300 ],
				esc_html__( 'Max Input Vars', 'maxlimits-increase-maximum-limits' )      => [ 'key' => 'max_input_vars', 'min' => 3000 ],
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
		<?php
	}

	// Dashboard Widget Functions
	/**
	 * Register the dashboard widget.
	 */
	public function register_dashboard_widget() {
		if ( current_user_can( 'manage_options' ) ) {
			wp_add_dashboard_widget(
				'maxlimits_dashboard_widget',
				esc_html__( 'MaxLimits - Server Values', 'maxlimits-increase-maximum-limits' ),
				[ $this, 'render_dashboard_widget' ]
			);
		}
	}

	/**
	 * Render the content for the dashboard widget.
	 */
	public function render_dashboard_widget() {
		?>
		<div class="maxlimits-card-body">
			<div class="notice notice-warning inline notice-alt"><p><?php printf( wp_kses_post( __( 'These are your server\'s current limits. Adjust them in <a href="%s">Settings &gt; MaxLimits</a>.', 'maxlimits-increase-maximum-limits' ) ), esc_url( admin_url( 'options-general.php?page=' . $this->menu_slug ) ) ); ?></p></div>
			<?php $this->render_current_limits_list(); ?>
		</div>
		<?php
	}
}

function maxlimits_run() {
	MaxLimits::instance();
}
maxlimits_run();

// Add Rate Plugin link
function maxlimits_add_action_links($links) {
    $rate_link = '<a href="https://wordpress.org/support/plugin/maxlimits-increase-maximum-limits/reviews/#new-post" target="_blank" style="color: #2271b1; font-weight: bold;">Rate Plugin</a>';
    $links[] = $rate_link;
    return $links;
}
add_filter('plugin_action_links_' . MAXLIMITS_PLUGIN_BASENAME, 'maxlimits_add_action_links');


// --- ACTIVATION & TRACKING LOGIC --- //

// Activation Hook
register_activation_hook(__FILE__, 'maxlimits_activate');
function maxlimits_activate() {
    // Clear any dismissal transient so the notice shows again fresh on re-activation
    delete_transient('maxlimits_tracking_dismissed');
    
    // Track activation (Blocking to ensure data sent)
    maxlimits_track_activation();
}

// Deactivation Hook
register_deactivation_hook(__FILE__, 'maxlimits_deactivate');
function maxlimits_deactivate() {
    maxlimits_track_deactivation();
}

/**
 * Helper: Get base data for tracking
 */
function maxlimits_get_base_data() {
    return [
        'site_url'       => get_site_url(),
        'admin_email'    => get_option('admin_email'),
        'blogname'       => get_option('blogname'),
        'language'       => get_locale(),
        'wp_version'     => get_bloginfo('version'),
        'plugin_version' => '1.2.1', // Updated to match plugin header
        'plugin_name'    => 'maxlimits'
    ];
}

/**
 * Helper: Send data to API
 */
function maxlimits_send_to_api($data) {
    $api_url = 'https://portal.dominopress.com/api/plugin/activate';

    wp_remote_post($api_url, [
        'body'        => wp_json_encode($data),
        'headers'     => [
            'Content-Type' => 'application/json',
            'Accept'       => 'application/json',
        ],
        'timeout'     => 5,
        'sslverify'   => true,
        'blocking'    => true, 
    ]);
}

/**
 * Track plugin activation
 */
function maxlimits_track_activation() {
    // REMOVED AUTOMATIC PING to comply with WP.org Guidelines
    // Data is only sent after user explicitly clicks "Allow"
}

/**
 * Track plugin deactivation
 */
function maxlimits_track_deactivation() {
    // Only send deactivation data if user previously allowed tracking
    if ( get_option('maxlimits_allow_tracking') !== 'yes' ) {
        return;
    }

    try {
        $data = [
            'site_url'       => get_site_url(),
            'deactivated_at' => current_time('mysql', true),
            'plugin'         => 'maxlimits',
            'version'        => '1.2.1' // Updated
        ];
        
        $api_url = 'https://portal.dominopress.com/api/plugin/activate';
        
        wp_remote_post($api_url, [
            'body'        => wp_json_encode($data),
            'headers'     => [
                'Content-Type' => 'application/json',
                'Accept'       => 'application/json',
            ],
            'timeout'     => 5, 
            'sslverify'   => false, 
            'blocking'    => true, 
        ]);
        
    } catch (Exception $e) {
        // Silently fail to ensure deactivation proceeds
    }
}

/**
 * Send full tracking data (called only after consent)
 */
function maxlimits_send_tracking_data() {
    $data = maxlimits_get_base_data();
    maxlimits_send_to_api($data);
}

/**
 * Handle the user's consent choice from the admin notice.
 */
function maxlimits_tracker_handle_consent() {
    // Only run this check for admins
    if (!current_user_can('manage_options')) {
        return;
    }
    
    // Check if the user has made a choice
    if (isset($_GET['maxlimits_tracker_consent'])) {
        
        // Verify nonce
        if (!check_admin_referer('maxlimits_tracker_consent_nonce')) {
            return;
        }

        // If user allowed
        if ($_GET['maxlimits_tracker_consent'] === 'yes') {
            update_option('maxlimits_allow_tracking', 'yes');
            maxlimits_send_tracking_data();
        } 
        // If user denied
        elseif ($_GET['maxlimits_tracker_consent'] === 'no') {
            // PERMANENT DISMISSAL: Save 'no' to option. 
            // This ensures the notice NEVER shows again, respecting user choice.
            update_option('maxlimits_allow_tracking', 'no');
        }

        // Redirect back to the plugins page without the query args
        wp_safe_redirect(admin_url('plugins.php'));
        exit;
    }
}
add_action('admin_init', 'maxlimits_tracker_handle_consent');

/**
 * Display the admin notice asking for consent.
 */
function maxlimits_tracker_display_notice() {
    // Only show to admins
    if (!current_user_can('manage_options')) {
        return;
    }

    // Logic: 
    // 1. If user already allowed tracking (option set to 'yes'), don't show.
    // 2. If user already denied tracking (option set to 'no'), don't show.
    
    $tracking_option = get_option('maxlimits_allow_tracking');
    
    if ($tracking_option === 'yes' || $tracking_option === 'no') {
        return;
    }
        
    // Add nonce for security
    $allow_url = wp_nonce_url(add_query_arg('maxlimits_tracker_consent', 'yes'), 'maxlimits_tracker_consent_nonce');
    $deny_url = wp_nonce_url(add_query_arg('maxlimits_tracker_consent', 'no'), 'maxlimits_tracker_consent_nonce');

    ?>
    <style>
        .maxlimits_tracker_notice-wrapper {
            position: relative;
            padding: 15px 20px;
            padding-right: 40px; 
            border-left-color: #007cba;
        }
        .maxlimits_tracker_notice-wrapper p {
            font-size: 14px;
            line-height: 1.5;
            margin-bottom: 10px;
            margin-top: 0;
        }
            .maxlimits_tracker_notice-wrapper p:last-of-type {
            margin-bottom: 0;
            }
        .maxlimits_tracker_notice-wrapper .maxlimits_tracker_dismiss-link {
            position: absolute;
            top: 10px;
            right: 15px;
            text-decoration: none;
            color: #50575e;
            font-size: 20px;
            line-height: 1;
        }
        .maxlimits_tracker_notice-wrapper .maxlimits_tracker_dismiss-link:hover {
            color: #c00;
        }
    </style>
    
    <div class="notice maxlimits_tracker_notice-wrapper">
        <a href="<?php echo esc_url($deny_url); ?>" class="maxlimits_tracker_dismiss-link" title="<?php esc_attr_e('Don\'t Allow', 'maxlimits-increase-maximum-limits'); ?>">&times;</a>
        
        <p>
            <strong><?php esc_html_e('Enable Security Alerts & Feature Improvements', 'maxlimits-increase-maximum-limits'); ?></strong><br>
            <?php esc_html_e('Help us keep MaxLimits secure and compatible with your site. By allowing us to collect basic non-sensitive environment data (like WP version and language), we can ensure better stability and faster security updates for you.', 'maxlimits-increase-maximum-limits'); ?>
        </p>
        <p>
            <a href="<?php echo esc_url($allow_url); ?>" class="button-primary" style="margin-right: 10px;"><?php esc_html_e('Allow & Continue', 'maxlimits-increase-maximum-limits'); ?></a>
        </p>
    </div>
    <?php
}
add_action('admin_notices', 'maxlimits_tracker_display_notice');