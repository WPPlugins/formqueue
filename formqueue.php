<?php
/**
 * Plugin Name: FormQueue for Contact Form 7
 * Description: Sends Contact Form 7 submissions to Google Sheets. Entries are stored locally first and synced from a queue with retries, so no submission is ever lost silently.
 * Version: 1.0.2
 * Author: Sparks Agency Group
 * License: GPLv2 or later
 * Text Domain: formqueue
 * Requires PHP: 7.4
 */

if (!defined('ABSPATH')) {
    exit;
}

define('SCF7_VERSION', '1.0.2');
define('SCF7_FILE', __FILE__);
define('SCF7_DIR', plugin_dir_path(__FILE__));

require_once SCF7_DIR . 'includes/class-db.php';
require_once SCF7_DIR . 'includes/class-google.php';
require_once SCF7_DIR . 'includes/class-bridge.php';
require_once SCF7_DIR . 'includes/class-transport.php';
require_once SCF7_DIR . 'includes/class-capture.php';
require_once SCF7_DIR . 'includes/class-sync.php';
require_once SCF7_DIR . 'includes/class-admin.php';

register_activation_hook(__FILE__, array('SCF7_DB', 'activate'));
register_deactivation_hook(__FILE__, array('SCF7_Sync', 'deactivate'));

add_action('plugins_loaded', 'scf7_init');
function scf7_init() {
    SCF7_Capture::register();
    SCF7_Sync::register();
    if (is_admin()) {
        SCF7_Admin::register();
    }
}
