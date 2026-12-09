<?php
if (!defined('ABSPATH')) {
    exit;
}

class SCF7_Capture {

    public static function register() {
        add_action('wpcf7_mail_sent', array(__CLASS__, 'on_mail_sent'));
        add_action('wpcf7_submit', array(__CLASS__, 'on_submit'), 10, 2);
    }

    public static function on_mail_sent($form) {
        self::capture($form);
    }

    public static function on_submit($form, $result) {
        // When mail fails, CF7 fires wpcf7_submit without wpcf7_mail_sent.
        // Capture here as well so a mail failure never loses the entry.
        if (!is_array($result) || !isset($result['status'])) {
            return;
        }
        if ($result['status'] === 'mail_failed') {
            self::capture($form);
        }
    }

    private static function capture($form) {
        if (!class_exists('WPCF7_Submission')) {
            return;
        }
        $submission = WPCF7_Submission::get_instance();
        if (!$submission) {
            return;
        }
        $data = $submission->get_posted_data();
        if (!is_array($data)) {
            $data = array();
        }
        $form_id = 0;
        if (is_object($form) && method_exists($form, 'id')) {
            $form_id = (int) $form->id();
        }
        if ($form_id <= 0) {
            return;
        }
        $feeds = SCF7_DB::get_feeds_for_form($form_id, true);
        if (!$feeds) {
            return;
        }
        foreach ($feeds as $feed) {
            $mapping = json_decode($feed->mapping, true);
            if (!is_array($mapping)) {
                continue;
            }
            $headers = array();
            $values = array();
            foreach ($mapping as $col) {
                if (empty($col['include'])) {
                    continue;
                }
                $headers[] = $col['header'];
                $field = $col['field'];
                if ($field === '_scf7_date') {
                    $values[] = current_time('mysql');
                } elseif ($field === '_scf7_form') {
                    $values[] = $feed->form_title;
                } elseif ($field === '_scf7_ip') {
                    $ip = $submission->get_meta('remote_ip');
                    $values[] = $ip ? (string) $ip : '';
                } elseif ($field === '_scf7_page') {
                    $url = $submission->get_meta('url');
                    $values[] = $url ? (string) $url : '';
                } elseif ($field === '_scf7_post') {
                    $pid = $submission->get_meta('container_post_id');
                    $values[] = $pid ? (string) get_the_title((int) $pid) : '';
                } else {
                    $v = isset($data[$field]) ? $data[$field] : '';
                    if (is_array($v)) {
                        $v = implode(', ', $v);
                    }
                    $values[] = self::guard_value((string) $v);
                }
            }
            if (!$headers) {
                continue;
            }
            SCF7_DB::insert_entry($form_id, (int) $feed->id, array(
                'sheet_id' => $feed->sheet_id,
                'tab' => $feed->tab_name,
                'headers' => $headers,
                'values' => $values,
            ));
        }
        wp_schedule_single_event(time() + 5, 'scf7_process_queue');
    }

    // A submitted value that starts with a formula character would be read
    // by Google Sheets as a formula. Prefixing it with a quote stores it as
    // plain text instead, so a visitor cannot inject formulas into a sheet.
    private static function guard_value($v) {
        if ($v === '') {
            return $v;
        }
        $first = $v[0];
        if ($first === '=' || $first === '+' || $first === '-' || $first === '@' || $first === "\t" || $first === "\r") {
            return "'" . $v;
        }
        return $v;
    }
}
