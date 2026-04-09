<?php
/**
 * Plugin Name: Voice Form Filler
 * Plugin URI:  https://github.com/haziqfaruqi/voice-form-filler
 * Description: Add a voice input button to Contact Form 7 forms. User speaks, Claude AI maps the transcript to form fields automatically.
 * Version:     1.0.0
 * Author:      Haziq
 * Text Domain: vff
 */

defined('ABSPATH') || exit;

define('VFF_VERSION', '1.0.0');
define('VFF_PATH', plugin_dir_path(__FILE__));
define('VFF_URL', plugin_dir_url(__FILE__));

require_once VFF_PATH . 'includes/class-Settings.php';
require_once VFF_PATH . 'includes/class-CF7.php';
require_once VFF_PATH . 'includes/class-Parser.php';

// Admin settings page
add_action('admin_menu', ['VFF_Settings', 'register_menu']);
add_action('admin_init', ['VFF_Settings', 'register_settings']);

// Inject voice button into CF7 forms
add_action('wp_enqueue_scripts', ['VFF_CF7', 'enqueue_assets']);
add_filter('wpcf7_form_elements', ['VFF_CF7', 'inject_voice_button']);

// AJAX: receive transcript, parse with Claude, return field map
add_action('wp_ajax_vff_parse', ['VFF_Parser', 'handle_ajax']);
add_action('wp_ajax_nopriv_vff_parse', ['VFF_Parser', 'handle_ajax']);
