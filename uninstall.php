<?php
if (!defined('WP_UNINSTALL_PLUGIN')) {
    exit;
}

global $wpdb;
$wpdb->query("DROP TABLE IF EXISTS {$wpdb->prefix}scf7_entries");
$wpdb->query("DROP TABLE IF EXISTS {$wpdb->prefix}scf7_feeds");
delete_option('scf7_google_auth');
delete_option('scf7_bridge');
delete_option('scf7_health');

$timestamp = wp_next_scheduled('scf7_process_queue');
if ($timestamp) {
    wp_unschedule_event($timestamp, 'scf7_process_queue');
}
