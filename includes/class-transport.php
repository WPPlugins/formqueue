<?php
if (!defined('ABSPATH')) {
    exit;
}

// One doorway for every sheet operation. With a Pro license key saved,
// operations run through the hosted bridge. Without one, they run through
// the site owner's own Google connection from the free core.
class SCF7_Transport {

    public static function mode() {
        return SCF7_Bridge::is_enabled() ? 'bridge' : 'own';
    }

    public static function is_connected() {
        if (self::mode() === 'bridge') {
            // The bridge holds the Google connection. A saved license counts
            // as connected here; real failures surface per entry in the
            // queue and on the Test connection check.
            return true;
        }
        return SCF7_Google::is_connected();
    }

    public static function append_row($sheet_id, $tab, $values) {
        if (self::mode() === 'bridge') {
            return SCF7_Bridge::append_row($sheet_id, $tab, $values);
        }
        return SCF7_Google::append_row($sheet_id, $tab, $values);
    }

    public static function create_spreadsheet($title) {
        if (self::mode() === 'bridge') {
            return SCF7_Bridge::create_spreadsheet($title);
        }
        return SCF7_Google::create_spreadsheet($title);
    }

    public static function write_headers($sheet_id, $tab, $headers) {
        if (self::mode() === 'bridge') {
            return SCF7_Bridge::write_headers($sheet_id, $tab, $headers);
        }
        return SCF7_Google::write_headers($sheet_id, $tab, $headers);
    }

    public static function get_spreadsheet($sheet_id) {
        if (self::mode() === 'bridge') {
            return SCF7_Bridge::get_spreadsheet($sheet_id);
        }
        return SCF7_Google::get_spreadsheet($sheet_id);
    }
}
