<?php
if (!defined('ABSPATH')) {
    exit;
}

// Client for the hosted connect bridge (Pro tier). When a license key is
// saved, sheet operations run through the bridge: our server holds the
// Google connection, so the site owner never creates a Google Cloud
// project and never pastes API keys. See BRIDGE.md in the sheets-bridge
// project for the server side.
class SCF7_Bridge {

    const OPT = 'scf7_bridge';
    const DEFAULT_BASE = 'https://sheets-bridge.pages.dev';

    public static function get_settings() {
        $s = get_option(self::OPT, array());
        return is_array($s) ? $s : array();
    }

    public static function save_settings($settings) {
        update_option(self::OPT, $settings);
    }

    public static function license_key() {
        $s = self::get_settings();
        return isset($s['license_key']) ? $s['license_key'] : '';
    }

    public static function base_url() {
        $s = self::get_settings();
        $base = isset($s['base_url']) && $s['base_url'] !== '' ? $s['base_url'] : self::DEFAULT_BASE;
        return untrailingslashit($base);
    }

    public static function is_enabled() {
        return self::license_key() !== '';
    }

    private static function request($method, $path, $payload) {
        $body = is_array($payload) ? $payload : array();
        $body['license_key'] = self::license_key();
        $body['site_url'] = home_url();
        $args = array(
            'method' => $method,
            'timeout' => 30,
            'headers' => array('Content-Type' => 'application/json'),
        );
        $url = self::base_url() . $path;
        if ($method === 'GET') {
            $url .= '?' . http_build_query($body);
        } else {
            $args['body'] = wp_json_encode($body);
        }
        $response = wp_remote_request($url, $args);
        if (is_wp_error($response)) {
            return $response;
        }
        $code = (int) wp_remote_retrieve_response_code($response);
        $data = json_decode(wp_remote_retrieve_body($response), true);
        if ($code < 200 || $code >= 300) {
            $msg = isset($data['error']) ? $data['error'] : 'Bridge HTTP ' . $code;
            return new WP_Error('scf7_bridge_http', $msg);
        }
        return is_array($data) ? $data : array();
    }

    public static function validate() {
        return self::request('POST', '/v1/license/validate', array());
    }

    public static function connect_start($return_url) {
        $res = self::request('POST', '/v1/connect/start', array('return_url' => $return_url));
        if (is_wp_error($res)) {
            return $res;
        }
        if (empty($res['url'])) {
            return new WP_Error('scf7_bridge', 'The bridge did not return a connect address.');
        }
        return $res['url'];
    }

    public static function append_row($sheet_id, $tab, $values) {
        return self::request('POST', '/v1/append', array(
            'sheet_id' => $sheet_id,
            'tab' => $tab,
            'values' => $values,
        ));
    }

    public static function create_spreadsheet($title) {
        $res = self::request('POST', '/v1/create-sheet', array('title' => $title));
        if (is_wp_error($res)) {
            return $res;
        }
        if (empty($res['id'])) {
            return new WP_Error('scf7_bridge', 'The bridge did not return a spreadsheet ID.');
        }
        return array(
            'id' => $res['id'],
            'title' => isset($res['title']) ? $res['title'] : $title,
        );
    }

    public static function write_headers($sheet_id, $tab, $headers) {
        return self::request('POST', '/v1/headers', array(
            'sheet_id' => $sheet_id,
            'tab' => $tab,
            'headers' => $headers,
        ));
    }

    public static function get_spreadsheet($sheet_id) {
        $res = self::request('GET', '/v1/sheet', array('sheet_id' => $sheet_id));
        if (is_wp_error($res)) {
            return $res;
        }
        return isset($res['spreadsheet']) && is_array($res['spreadsheet']) ? $res['spreadsheet'] : array();
    }
}
