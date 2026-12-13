<?php
/**
 * Plugin Name: Form Harbor
 * Description: Self-hosted form builder with shortcode rendering, AJAX submissions, admin inbox, and notifications.
 * Version: 1.0.1
 * Requires at least: 6.2
 * Requires PHP: 7.4
 * License: GPL-2.0-or-later
 * License URI: https://www.gnu.org/licenses/old-licenses/gpl-2.0.html
 * Author: Robbie Calvin
 * Author URI: https://robbiecalvin.com
 * Text Domain: form-harbor
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

define( 'RCLFH_VERSION', '1.0.1' );
define( 'RCLFH_PATH', plugin_dir_path( __FILE__ ) );
define( 'RCLFH_URL', plugin_dir_url( __FILE__ ) );

require_once RCLFH_PATH . 'includes/helpers.php';
require_once RCLFH_PATH . 'includes/class-rclfh-activator.php';
require_once RCLFH_PATH . 'includes/class-rclfh-builder.php';
require_once RCLFH_PATH . 'includes/class-rclfh-settings.php';
require_once RCLFH_PATH . 'includes/class-rclfh-submissions.php';
require_once RCLFH_PATH . 'includes/class-rclfh-notifications.php';
require_once RCLFH_PATH . 'includes/class-rclfh-shortcode.php';
require_once RCLFH_PATH . 'includes/class-rclfh-ajax.php';
require_once RCLFH_PATH . 'includes/class-rclfh-cron.php';
require_once RCLFH_PATH . 'includes/class-rclfh-admin.php';

register_activation_hook( __FILE__, array( 'RCLFH_Activator', 'activate' ) );
register_deactivation_hook( __FILE__, array( 'RCLFH_Activator', 'deactivate' ) );

function rclfh_bootstrap() {
    // Form Harbor and Form Harbor share form records and legacy shortcodes.
    if ( class_exists( 'QFRM_Builder' ) || class_exists( 'RCLFIB_Builder' ) ) {
        add_action( 'admin_notices', 'rclfh_legacy_notice' );
        return;
    }

    if ( is_admin() ) {
        $admin = new RCLFH_Admin();
        $admin->hooks();

        $notifications = new RCLFH_Notifications();
        $notifications->hooks();
    }

    $shortcode = new RCLFH_Shortcode();
    $shortcode->hooks();

    $ajax = new RCLFH_Ajax();
    $ajax->hooks();

    $cron = new RCLFH_Cron();
    $cron->hooks();
}
add_action( 'plugins_loaded', 'rclfh_bootstrap' );
function rclfh_legacy_notice() {
    if ( current_user_can( 'manage_options' ) ) {
        echo '<div class="notice notice-warning"><p>';
        esc_html_e( 'Deactivate the original forms plugin to use Form Harbor with your existing forms.', 'form-harbor' );
        echo '</p></div>';
    }
}
