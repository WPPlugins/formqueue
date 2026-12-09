<?php
if (!defined('ABSPATH')) {
    exit;
}

class SCF7_Sync {

    const BATCH = 20;

    public static function register() {
        add_filter('cron_schedules', array(__CLASS__, 'schedules'));
        add_action('scf7_process_queue', array(__CLASS__, 'process'));
    }

    public static function schedules($schedules) {
        $schedules['scf7_minute'] = array(
            'interval' => 60,
            'display' => 'Every minute (Sheets Connector)',
        );
        return $schedules;
    }

    public static function deactivate() {
        $timestamp = wp_next_scheduled('scf7_process_queue');
        if ($timestamp) {
            wp_unschedule_event($timestamp, 'scf7_process_queue');
        }
    }

    public static function process() {
        if (!SCF7_Transport::is_connected()) {
            SCF7_Google::set_health('disconnected', 'Google account is not connected. Entries are stored locally and will sync after reconnecting.');
            return;
        }
        $entries = SCF7_DB::get_due_entries(self::BATCH);
        if (!$entries) {
            return;
        }
        $connection_error = '';
        $any_success = false;
        foreach ($entries as $entry) {
            $payload = json_decode($entry->payload, true);
            if (!is_array($payload) || empty($payload['sheet_id']) || !isset($payload['values'])) {
                SCF7_DB::mark_failed((int) $entry->id, 'Entry payload is missing its sheet or values.');
                continue;
            }
            $tab = isset($payload['tab']) && $payload['tab'] !== '' ? $payload['tab'] : 'Sheet1';
            $res = SCF7_Transport::append_row($payload['sheet_id'], $tab, $payload['values']);
            if (is_wp_error($res)) {
                SCF7_DB::mark_failed((int) $entry->id, $res->get_error_message());
                $code = $res->get_error_code();
                if ($code !== 'scf7_api_http' || strpos($res->get_error_message(), '401') !== false) {
                    $connection_error = $res->get_error_message();
                }
            } else {
                SCF7_DB::mark_synced((int) $entry->id);
                $any_success = true;
            }
        }
        if ($connection_error !== '') {
            SCF7_Google::set_health('error', $connection_error);
        } elseif ($any_success) {
            SCF7_Google::set_health('ok', '');
        }
    }
}
