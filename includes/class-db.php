<?php
if (!defined('ABSPATH')) {
    exit;
}

class SCF7_DB {

    public static function entries_table() {
        global $wpdb;
        return $wpdb->prefix . 'scf7_entries';
    }

    public static function feeds_table() {
        global $wpdb;
        return $wpdb->prefix . 'scf7_feeds';
    }

    public static function activate() {
        global $wpdb;
        require_once ABSPATH . 'wp-admin/includes/upgrade.php';
        $charset = $wpdb->get_charset_collate();
        $entries = self::entries_table();
        $feeds = self::feeds_table();

        $sql_entries = "CREATE TABLE $entries (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            form_id BIGINT UNSIGNED NOT NULL,
            feed_id BIGINT UNSIGNED NOT NULL,
            payload LONGTEXT NOT NULL,
            status VARCHAR(20) NOT NULL DEFAULT 'pending',
            attempts INT UNSIGNED NOT NULL DEFAULT 0,
            next_try_at BIGINT UNSIGNED NOT NULL DEFAULT 0,
            last_error TEXT NULL,
            created_at DATETIME NOT NULL,
            updated_at DATETIME NOT NULL,
            synced_at DATETIME NULL,
            PRIMARY KEY (id),
            KEY status_idx (status),
            KEY form_idx (form_id)
        ) $charset;";

        $sql_feeds = "CREATE TABLE $feeds (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            form_id BIGINT UNSIGNED NOT NULL,
            form_title VARCHAR(255) NOT NULL DEFAULT '',
            sheet_id VARCHAR(255) NOT NULL DEFAULT '',
            sheet_title VARCHAR(255) NOT NULL DEFAULT '',
            tab_name VARCHAR(255) NOT NULL DEFAULT 'Sheet1',
            mapping LONGTEXT NOT NULL,
            active TINYINT(1) NOT NULL DEFAULT 1,
            created_at DATETIME NOT NULL,
            updated_at DATETIME NOT NULL,
            PRIMARY KEY (id),
            KEY form_idx (form_id)
        ) $charset;";

        dbDelta($sql_entries);
        dbDelta($sql_feeds);

        // The custom interval is normally registered on plugins_loaded,
        // which has not run for this plugin during the activation request.
        // Register it here before scheduling, or wp_schedule_event()
        // rejects the unknown recurrence and no retry event is created.
        add_filter('cron_schedules', array('SCF7_Sync', 'schedules'));
        if (!wp_next_scheduled('scf7_process_queue')) {
            wp_schedule_event(time() + 60, 'scf7_minute', 'scf7_process_queue');
        }
    }

    public static function insert_entry($form_id, $feed_id, $payload) {
        global $wpdb;
        $now = current_time('mysql');
        $wpdb->insert(self::entries_table(), array(
            'form_id' => (int) $form_id,
            'feed_id' => (int) $feed_id,
            'payload' => wp_json_encode($payload),
            'status' => 'pending',
            'attempts' => 0,
            'next_try_at' => 0,
            'created_at' => $now,
            'updated_at' => $now,
        ));
        return (int) $wpdb->insert_id;
    }

    public static function get_due_entries($limit) {
        global $wpdb;
        $table = self::entries_table();
        return $wpdb->get_results($wpdb->prepare(
            "SELECT * FROM $table WHERE status IN ('pending','failed') AND attempts < 5 AND next_try_at <= %d ORDER BY id ASC LIMIT %d",
            time(),
            (int) $limit
        ));
    }

    public static function mark_synced($id) {
        global $wpdb;
        $now = current_time('mysql');
        $wpdb->update(self::entries_table(), array(
            'status' => 'synced',
            'last_error' => null,
            'synced_at' => $now,
            'updated_at' => $now,
        ), array('id' => (int) $id));
    }

    public static function mark_failed($id, $error) {
        global $wpdb;
        $table = self::entries_table();
        $now = current_time('mysql');
        $row = $wpdb->get_row($wpdb->prepare("SELECT attempts FROM $table WHERE id = %d", (int) $id));
        $attempts = $row ? (int) $row->attempts + 1 : 1;
        // Growing wait between tries: 1, 4, 9, 16, 25 minutes, capped at 60.
        // This spacing is what keeps Google rate limits from dropping entries.
        $wait = min(3600, $attempts * $attempts * 60);
        $wpdb->query($wpdb->prepare(
            "UPDATE $table SET attempts = %d, status = 'failed', last_error = %s, next_try_at = %d, updated_at = %s WHERE id = %d",
            $attempts,
            $error,
            time() + $wait,
            $now,
            (int) $id
        ));
    }

    public static function resend_entry($id) {
        global $wpdb;
        $wpdb->update(self::entries_table(), array(
            'status' => 'pending',
            'attempts' => 0,
            'next_try_at' => 0,
            'last_error' => null,
            'updated_at' => current_time('mysql'),
        ), array('id' => (int) $id));
    }

    public static function list_entries($limit) {
        global $wpdb;
        $table = self::entries_table();
        return $wpdb->get_results($wpdb->prepare(
            "SELECT * FROM $table ORDER BY id DESC LIMIT %d",
            (int) $limit
        ));
    }

    public static function save_feed($data, $id = 0) {
        global $wpdb;
        $now = current_time('mysql');
        $row = array(
            'form_id' => (int) $data['form_id'],
            'form_title' => sanitize_text_field($data['form_title']),
            'sheet_id' => sanitize_text_field($data['sheet_id']),
            'sheet_title' => sanitize_text_field($data['sheet_title']),
            'tab_name' => sanitize_text_field($data['tab_name']),
            'mapping' => wp_json_encode($data['mapping']),
            'active' => !empty($data['active']) ? 1 : 0,
            'updated_at' => $now,
        );
        if ($id > 0) {
            $wpdb->update(self::feeds_table(), $row, array('id' => (int) $id));
            return (int) $id;
        }
        $row['created_at'] = $now;
        $wpdb->insert(self::feeds_table(), $row);
        return (int) $wpdb->insert_id;
    }

    public static function get_feed($id) {
        global $wpdb;
        $table = self::feeds_table();
        return $wpdb->get_row($wpdb->prepare("SELECT * FROM $table WHERE id = %d", (int) $id));
    }

    public static function all_feeds() {
        global $wpdb;
        $table = self::feeds_table();
        return $wpdb->get_results("SELECT * FROM $table ORDER BY id ASC");
    }

    public static function get_feeds_for_form($form_id, $active_only) {
        global $wpdb;
        $table = self::feeds_table();
        if ($active_only) {
            return $wpdb->get_results($wpdb->prepare(
                "SELECT * FROM $table WHERE form_id = %d AND active = 1 ORDER BY id ASC",
                (int) $form_id
            ));
        }
        return $wpdb->get_results($wpdb->prepare(
            "SELECT * FROM $table WHERE form_id = %d ORDER BY id ASC",
            (int) $form_id
        ));
    }

    public static function delete_feed($id) {
        global $wpdb;
        $wpdb->delete(self::feeds_table(), array('id' => (int) $id));
    }
}
