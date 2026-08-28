<?php
/**
 * Plugin Name: Komentované Prechádzky
 * Description: Rezervačný systém pre komentované prechádzky s Google Kalendárom a darujme.sk
 * Version: 1.0.0
 * Text Domain: kp
 */

defined('ABSPATH') || exit;

define('KP_VERSION', '1.0.0');
define('KP_DIR', plugin_dir_path(__FILE__));
define('KP_URL', plugin_dir_url(__FILE__));
define('KP_PRICE_PER_PERSON', 9.00);

require_once KP_DIR . 'includes/class-kp-database.php';
require_once KP_DIR . 'includes/class-kp-emails.php';
require_once KP_DIR . 'includes/class-kp-google-calendar.php';
require_once KP_DIR . 'includes/class-kp-admin.php';
require_once KP_DIR . 'includes/class-kp-frontend.php';

register_activation_hook(__FILE__, ['KP_Database', 'create_tables']);
register_activation_hook(__FILE__, ['KP_Plugin', 'activation']);
register_deactivation_hook(__FILE__, ['KP_Plugin', 'deactivation']);

class KP_Plugin {
    public static function activation() {
        KP_Database::create_tables();
        if (!wp_next_scheduled('kp_daily_capacity_check')) {
            wp_schedule_event(strtotime('08:00:00'), 'daily', 'kp_daily_capacity_check');
        }
    }

    public static function deactivation() {
        wp_clear_scheduled_hook('kp_daily_capacity_check');
    }
}

add_action('plugins_loaded', function () {
    if (is_admin()) {
        new KP_Admin();
    }
    new KP_Frontend();
    new KP_Google_Calendar();
});

// Daily cron: check walks with low capacity
add_action('kp_daily_capacity_check', function () {
    global $wpdb;
    $days_ahead = (int) get_option('kp_days_ahead_check', 7);
    $walks = $wpdb->get_results($wpdb->prepare(
        "SELECT w.*,
            COALESCE(SUM(b.num_people), 0) as total_people,
            COUNT(b.id) as total_bookings
         FROM {$wpdb->prefix}kp_walks w
         LEFT JOIN {$wpdb->prefix}kp_bookings b ON b.walk_id = w.id AND b.status != 'cancelled'
         WHERE w.status = 'active'
           AND w.walk_date BETWEEN NOW() AND DATE_ADD(NOW(), INTERVAL %d DAY)
         GROUP BY w.id
         HAVING total_people < w.min_capacity",
        $days_ahead
    ));

    foreach ($walks as $walk) {
        KP_Emails::send_low_capacity_alert($walk);
    }
});
