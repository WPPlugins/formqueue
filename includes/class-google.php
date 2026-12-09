<?php
if (!defined('ABSPATH')) {
    exit;
}

class SCF7_Google {

    const OPT = 'scf7_google_auth';

    public static function get_auth() {
        $a = get_option(self::OPT, array());
        return is_array($a) ? $a : array();
    }

    public static function save_auth($auth) {
        update_option(self::OPT, $auth);
    }

    public static function clear_auth() {
        delete_option(self::OPT);
    }

    public static function is_connected() {
        $a = self::get_auth();
        return !empty($a['refresh_token']);
    }

    public static function health() {
        $h = get_option('scf7_health', array());
        return is_array($h) ? $h : array();
    }

    public static function set_health($status, $message) {
        update_option('scf7_health', array(
            'status' => $status,
            'message' => $message,
            'checked' => time(),
        ));
    }

    public static function get_spreadsheet($sheet_id) {
        return self::api('GET', 'https://sheets.googleapis.com/v4/spreadsheets/' . $sheet_id, null);
    }

    public static function redirect_uri() {
        return admin_url('admin.php?page=scf7-connect&scf7_oauth=callback');
    }

    public static function new_oauth_state() {
        $state = wp_generate_password(32, false);
        set_transient('scf7_oauth_state_' . get_current_user_id(), $state, 600);
        return $state;
    }

    public static function verify_oauth_state($state) {
        if (!is_string($state) || $state === '') {
            return false;
        }
        $key = 'scf7_oauth_state_' . get_current_user_id();
        $expected = get_transient($key);
        delete_transient($key);
        if (!is_string($expected) || $expected === '') {
            return false;
        }
        return hash_equals($expected, $state);
    }

    public static function auth_url() {
        $a = self::get_auth();
        $params = array(
            'client_id' => isset($a['client_id']) ? $a['client_id'] : '',
            'redirect_uri' => self::redirect_uri(),
            'response_type' => 'code',
            'scope' => 'https://www.googleapis.com/auth/spreadsheets https://www.googleapis.com/auth/drive.file',
            'access_type' => 'offline',
            'prompt' => 'consent',
            'state' => self::new_oauth_state(),
        );
        return 'https://accounts.google.com/o/oauth2/v2/auth?' . http_build_query($params);
    }

    public static function exchange_code($code) {
        $a = self::get_auth();
        $res = self::token_request(array(
            'code' => $code,
            'client_id' => isset($a['client_id']) ? $a['client_id'] : '',
            'client_secret' => isset($a['client_secret']) ? $a['client_secret'] : '',
            'redirect_uri' => self::redirect_uri(),
            'grant_type' => 'authorization_code',
        ));
        if (is_wp_error($res)) {
            return $res;
        }
        if (!empty($res['refresh_token'])) {
            $a['refresh_token'] = $res['refresh_token'];
        }
        if (!empty($res['access_token'])) {
            $a['access_token'] = $res['access_token'];
            $a['expires_at'] = time() + (isset($res['expires_in']) ? (int) $res['expires_in'] : 3600) - 60;
        }
        self::save_auth($a);
        return true;
    }

    public static function access_token() {
        $a = self::get_auth();
        if (empty($a['refresh_token'])) {
            return new WP_Error('scf7_not_connected', 'Google account is not connected.');
        }
        if (!empty($a['access_token']) && !empty($a['expires_at']) && $a['expires_at'] > time()) {
            return $a['access_token'];
        }
        $res = self::token_request(array(
            'refresh_token' => $a['refresh_token'],
            'client_id' => isset($a['client_id']) ? $a['client_id'] : '',
            'client_secret' => isset($a['client_secret']) ? $a['client_secret'] : '',
            'grant_type' => 'refresh_token',
        ));
        if (is_wp_error($res)) {
            return $res;
        }
        if (empty($res['access_token'])) {
            return new WP_Error('scf7_token', 'Google did not return an access token.');
        }
        $a['access_token'] = $res['access_token'];
        $a['expires_at'] = time() + (isset($res['expires_in']) ? (int) $res['expires_in'] : 3600) - 60;
        self::save_auth($a);
        return $a['access_token'];
    }

    private static function token_request($params) {
        $response = wp_remote_post('https://oauth2.googleapis.com/token', array(
            'timeout' => 30,
            'body' => $params,
        ));
        if (is_wp_error($response)) {
            return $response;
        }
        $code = (int) wp_remote_retrieve_response_code($response);
        $data = json_decode(wp_remote_retrieve_body($response), true);
        if ($code < 200 || $code >= 300 || !is_array($data)) {
            $msg = isset($data['error_description']) ? $data['error_description'] : 'Token request failed with HTTP ' . $code;
            return new WP_Error('scf7_token_http', $msg);
        }
        return $data;
    }

    private static function api($method, $url, $body) {
        $token = self::access_token();
        if (is_wp_error($token)) {
            return $token;
        }
        $args = array(
            'method' => $method,
            'timeout' => 30,
            'headers' => array(
                'Authorization' => 'Bearer ' . $token,
                'Content-Type' => 'application/json',
            ),
        );
        if ($body !== null) {
            $args['body'] = wp_json_encode($body);
        }
        $response = wp_remote_request($url, $args);
        if (is_wp_error($response)) {
            return $response;
        }
        $code = (int) wp_remote_retrieve_response_code($response);
        $data = json_decode(wp_remote_retrieve_body($response), true);
        if ($code < 200 || $code >= 300) {
            $msg = 'Google API HTTP ' . $code;
            if (isset($data['error']['message'])) {
                $msg .= ': ' . $data['error']['message'];
            }
            return new WP_Error('scf7_api_http', $msg);
        }
        return is_array($data) ? $data : array();
    }

    private static function tab_range($tab) {
        $clean = str_replace("'", "''", $tab);
        return "'" . $clean . "'";
    }

    public static function create_spreadsheet($title) {
        $res = self::api('POST', 'https://sheets.googleapis.com/v4/spreadsheets', array(
            'properties' => array('title' => $title),
        ));
        if (is_wp_error($res)) {
            return $res;
        }
        if (empty($res['spreadsheetId'])) {
            return new WP_Error('scf7_create', 'Google did not return a spreadsheet ID.');
        }
        return array(
            'id' => $res['spreadsheetId'],
            'title' => isset($res['properties']['title']) ? $res['properties']['title'] : $title,
        );
    }

    public static function write_headers($sheet_id, $tab, $headers) {
        $range = self::tab_range($tab);
        $url = 'https://sheets.googleapis.com/v4/spreadsheets/' . $sheet_id . '/values/' . rawurlencode($range) . '?valueInputOption=USER_ENTERED';
        return self::api('PUT', $url, array(
            'range' => $range,
            'majorDimension' => 'ROWS',
            'values' => array($headers),
        ));
    }

    public static function append_row($sheet_id, $tab, $values) {
        $range = self::tab_range($tab);
        $url = 'https://sheets.googleapis.com/v4/spreadsheets/' . $sheet_id . '/values/' . rawurlencode($range) . ':append?valueInputOption=USER_ENTERED&insertDataOption=INSERT_ROWS';
        return self::api('POST', $url, array(
            'range' => $range,
            'majorDimension' => 'ROWS',
            'values' => array($values),
        ));
    }
}
