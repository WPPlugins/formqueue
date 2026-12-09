<?php
if (!defined('ABSPATH')) {
    exit;
}

class SCF7_Admin {

    public static function register() {
        add_action('admin_menu', array(__CLASS__, 'menu'));
        add_action('admin_init', array(__CLASS__, 'maybe_oauth_callback'));
        add_action('admin_post_scf7_save_auth', array(__CLASS__, 'save_auth'));
        add_action('admin_post_scf7_disconnect', array(__CLASS__, 'disconnect'));
        add_action('admin_post_scf7_save_feed', array(__CLASS__, 'save_feed'));
        add_action('admin_post_scf7_delete_feed', array(__CLASS__, 'delete_feed'));
        add_action('admin_post_scf7_create_sheet', array(__CLASS__, 'create_sheet'));
        add_action('admin_post_scf7_write_headers', array(__CLASS__, 'write_headers'));
        add_action('admin_post_scf7_test_entry', array(__CLASS__, 'test_entry'));
        add_action('admin_post_scf7_resend', array(__CLASS__, 'resend'));
        add_action('admin_post_scf7_test_connection', array(__CLASS__, 'test_connection'));
        add_action('admin_post_scf7_save_license', array(__CLASS__, 'save_license'));
    }

    public static function menu() {
        add_menu_page('FormQueue', 'FormQueue', 'manage_options', 'scf7-connect', array(__CLASS__, 'page_connect'), 'dashicons-spreadsheet', 58);
        add_submenu_page('scf7-connect', 'Connect', 'Connect', 'manage_options', 'scf7-connect', array(__CLASS__, 'page_connect'));
        add_submenu_page('scf7-connect', 'Feeds', 'Feeds', 'manage_options', 'scf7-feeds', array(__CLASS__, 'page_feeds'));
        add_submenu_page('scf7-connect', 'Entries', 'Entries', 'manage_options', 'scf7-entries', array(__CLASS__, 'page_entries'));
    }

    private static function guard() {
        if (!current_user_can('manage_options')) {
            wp_die('You do not have permission to do this.');
        }
    }

    private static function notice_html() {
        if (empty($_GET['scf7_notice'])) {
            return;
        }
        $messages = array(
            'connected' => 'Google account connected.',
            'connect_failed' => 'Google connection failed. Check the app credentials and try again.',
            'disconnected' => 'Google account disconnected.',
            'auth_saved' => 'Google app credentials saved.',
            'feed_saved' => 'Feed saved.',
            'feed_deleted' => 'Feed deleted.',
            'sheet_created' => 'Sheet created and headers written.',
            'sheet_failed' => 'Sheet creation failed. Check the Google connection and try again.',
            'headers_written' => 'Headers written to the sheet.',
            'headers_failed' => 'Writing headers failed. Check the Google connection and try again.',
            'test_queued' => 'Test entry stored and queued. Check the Entries screen for its status.',
            'resent' => 'Entry marked for resend.',
            'license_saved' => 'Pro license saved.',
        );
        $key = sanitize_key($_GET['scf7_notice']);
        if (isset($messages[$key])) {
            $class = (strpos($key, 'failed') !== false) ? 'notice-error' : 'notice-success';
            echo '<div class="notice ' . esc_attr($class) . '"><p>' . esc_html($messages[$key]) . '</p></div>';
        }
    }

    public static function maybe_oauth_callback() {
        if (!isset($_GET['page']) || $_GET['page'] !== 'scf7-connect') {
            return;
        }
        if (!isset($_GET['scf7_oauth']) || $_GET['scf7_oauth'] !== 'callback' || empty($_GET['code'])) {
            return;
        }
        self::guard();
        $state = isset($_GET['state']) ? sanitize_text_field(wp_unslash($_GET['state'])) : '';
        if (!SCF7_Google::verify_oauth_state($state)) {
            set_transient('scf7_connect_error_' . get_current_user_id(), 'The Google sign in could not be verified. Please start the connection again from this page.', 300);
            wp_safe_redirect(admin_url('admin.php?page=scf7-connect&scf7_notice=connect_failed'));
            exit;
        }
        $res = SCF7_Google::exchange_code(sanitize_text_field(wp_unslash($_GET['code'])));
        if (is_wp_error($res)) {
            set_transient('scf7_connect_error_' . get_current_user_id(), $res->get_error_message(), 300);
        }
        $notice = is_wp_error($res) ? 'connect_failed' : 'connected';
        wp_safe_redirect(admin_url('admin.php?page=scf7-connect&scf7_notice=' . $notice));
        exit;
    }

    public static function save_auth() {
        self::guard();
        check_admin_referer('scf7_save_auth');
        $auth = SCF7_Google::get_auth();
        $auth['client_id'] = isset($_POST['client_id']) ? sanitize_text_field(wp_unslash($_POST['client_id'])) : '';
        $auth['client_secret'] = isset($_POST['client_secret']) ? sanitize_text_field(wp_unslash($_POST['client_secret'])) : '';
        SCF7_Google::save_auth($auth);
        wp_safe_redirect(admin_url('admin.php?page=scf7-connect&scf7_notice=auth_saved'));
        exit;
    }

    public static function disconnect() {
        self::guard();
        check_admin_referer('scf7_disconnect');
        SCF7_Google::clear_auth();
        wp_safe_redirect(admin_url('admin.php?page=scf7-connect&scf7_notice=disconnected'));
        exit;
    }

    public static function page_connect() {
        self::guard();
        $auth = SCF7_Google::get_auth();
        $connected = SCF7_Google::is_connected();
        echo '<div class="wrap"><h1>Sheets Connector: Connect</h1>';
        self::notice_html();
        $connect_error = get_transient('scf7_connect_error_' . get_current_user_id());
        if ($connect_error) {
            echo '<div class="notice notice-error"><p>Google said: ' . esc_html($connect_error) . '</p></div>';
        }
        echo '<p>Entries are stored on this site first, then synced to Google Sheets from a queue. Nothing is lost when Google is slow or a sync fails.</p>';
        echo '<h2>Step 1: Google app credentials</h2>';
        echo '<form method="post" action="' . esc_url(admin_url('admin-post.php')) . '">';
        wp_nonce_field('scf7_save_auth');
        echo '<input type="hidden" name="action" value="scf7_save_auth">';
        echo '<table class="form-table"><tbody>';
        echo '<tr><th scope="row">Client ID</th><td><input type="text" class="regular-text" name="client_id" value="' . esc_attr(isset($auth['client_id']) ? $auth['client_id'] : '') . '"></td></tr>';
        echo '<tr><th scope="row">Client Secret</th><td><input type="password" class="regular-text" name="client_secret" value="' . esc_attr(isset($auth['client_secret']) ? $auth['client_secret'] : '') . '"></td></tr>';
        echo '</tbody></table>';
        echo '<p>Add this redirect address to the Google app: <code>' . esc_html(SCF7_Google::redirect_uri()) . '</code></p>';
        submit_button('Save credentials');
        echo '</form>';
        echo '<h2>Step 2: Connect the Google account</h2>';
        if ($connected) {
            echo '<p><strong>Status: connected.</strong> New entries will sync on the queue.</p>';
            echo '<form method="post" action="' . esc_url(admin_url('admin-post.php')) . '">';
            wp_nonce_field('scf7_disconnect');
            echo '<input type="hidden" name="action" value="scf7_disconnect">';
            submit_button('Disconnect', 'secondary');
            echo '</form>';
        } else {
            echo '<p>Status: not connected.</p>';
            if (!empty($auth['client_id']) && !empty($auth['client_secret'])) {
                echo '<p><a class="button button-primary" href="' . esc_url(SCF7_Google::auth_url()) . '">Connect Google account</a></p>';
            } else {
                echo '<p>Save the app credentials first, then the connect button will appear here.</p>';
            }
        }
        $health = SCF7_Google::health();
        if (!empty($health['status']) && $health['status'] !== 'ok') {
            echo '<div class="notice notice-warning"><p><strong>Connection health: ' . esc_html($health['status']) . '.</strong> ' . esc_html(isset($health['message']) ? $health['message'] : '') . '</p></div>';
        }
        echo '<h2>Step 3: Test the connection</h2>';
        echo '<p>The test checks the Google sign in and the access token, then reads the first feed sheet to confirm access. Use the Send test entry button on a feed to prove writing works end to end.</p>';
        echo '<form method="post" action="' . esc_url(admin_url('admin-post.php')) . '">';
        wp_nonce_field('scf7_test_connection');
        echo '<input type="hidden" name="action" value="scf7_test_connection">';
        submit_button('Run connection test', 'secondary', 'submit', false);
        echo '</form>';
        $result = get_transient('scf7_test_result_' . get_current_user_id());
        if (is_array($result)) {
            echo '<ul>';
            foreach ($result as $line) {
                echo '<li>' . esc_html($line) . '</li>';
            }
            echo '</ul>';
        }
        if (isset($_GET['scf7_bridge']) && $_GET['scf7_bridge'] === 'connected') {
            echo '<div class="notice notice-success"><p>Google account connected through the bridge.</p></div>';
        }
        if (isset($_GET['scf7_bridge']) && $_GET['scf7_bridge'] === 'error') {
            echo '<div class="notice notice-error"><p>The bridge connect did not finish. Run the connection test below, then try Connect again.</p></div>';
        }
        echo '<h2>Pro: hosted connect through our bridge</h2>';
        echo '<p>With a Pro license, our server holds the Google connection, so the Google Cloud app in Step 1 is not needed at all. Paste the license key from your purchase email, save, then use the Connect button that appears here.</p>';
        echo '<form method="post" action="' . esc_url(admin_url('admin-post.php')) . '">';
        wp_nonce_field('scf7_save_license');
        echo '<input type="hidden" name="action" value="scf7_save_license">';
        echo '<table class="form-table"><tbody>';
        echo '<tr><th scope="row">License key</th><td><input type="text" class="regular-text" name="license_key" value="' . esc_attr(SCF7_Bridge::license_key()) . '"></td></tr>';
        echo '<tr><th scope="row">Bridge address</th><td><input type="text" class="regular-text" name="base_url" value="' . esc_attr(SCF7_Bridge::base_url()) . '"></td></tr>';
        echo '</tbody></table>';
        submit_button('Save license');
        echo '</form>';
        $lic_result = get_transient('scf7_license_result_' . get_current_user_id());
        if (is_array($lic_result)) {
            echo '<ul>';
            foreach ($lic_result as $line) {
                echo '<li>' . esc_html($line) . '</li>';
            }
            echo '</ul>';
        }
        if (SCF7_Bridge::is_enabled()) {
            $start = SCF7_Bridge::connect_start(admin_url('admin.php?page=scf7-connect'));
            if (is_wp_error($start)) {
                echo '<p>Connect is not ready: ' . esc_html($start->get_error_message()) . '</p>';
            } else {
                echo '<p><a class="button button-primary" href="' . esc_url($start) . '">Connect Google through the bridge</a></p>';
            }
        }
        echo '<h2>What this plugin can see and do</h2>';
        echo '<p>The plugin asks Google for two permissions only: reading and writing spreadsheets it works with, and creating files it makes for you. It never asks for the broad permission that covers your whole Drive, your mail, or your other Google data. It can open only the sheets you point it at, plus the sheets it creates when you press Create Sheet.</p>';
        echo '</div>';
    }

    public static function test_connection() {
        self::guard();
        check_admin_referer('scf7_test_connection');
        $lines = array();
        $ready = false;
        if (SCF7_Transport::mode() === 'bridge') {
            $res = SCF7_Bridge::validate();
            if (is_wp_error($res)) {
                $lines[] = 'FAIL: License check. ' . $res->get_error_message();
            } elseif (empty($res['valid'])) {
                $lines[] = 'FAIL: Subscription status is ' . (isset($res['status']) ? $res['status'] : 'unknown') . '.';
            } else {
                $lines[] = 'PASS: Pro license active, and the bridge answered.';
                $ready = true;
            }
        } else {
            $token = SCF7_Google::access_token();
            if (is_wp_error($token)) {
                $lines[] = 'FAIL: Google sign in. ' . $token->get_error_message();
            } else {
                $lines[] = 'PASS: Google sign in and access token.';
                $ready = true;
            }
        }
        if ($ready) {
            $feeds = SCF7_DB::all_feeds();
            $checked = false;
            foreach ((array) $feeds as $feed) {
                if ($feed->sheet_id === '') {
                    continue;
                }
                $meta = SCF7_Transport::get_spreadsheet($feed->sheet_id);
                if (is_wp_error($meta)) {
                    $lines[] = 'FAIL: Sheet access for ' . $feed->form_title . '. ' . $meta->get_error_message();
                } else {
                    $title = isset($meta['properties']['title']) ? $meta['properties']['title'] : $feed->sheet_id;
                    $lines[] = 'PASS: Sheet access. Found sheet: ' . $title;
                }
                $checked = true;
                break;
            }
            if (!$checked) {
                $lines[] = 'SKIP: No feed has a sheet yet, so sheet access was not tested. Create a feed and a sheet, then run the test again.';
            }
        }
        set_transient('scf7_test_result_' . get_current_user_id(), $lines, 300);
        wp_safe_redirect(admin_url('admin.php?page=scf7-connect'));
        exit;
    }

    public static function save_license() {
        self::guard();
        check_admin_referer('scf7_save_license');
        $settings = SCF7_Bridge::get_settings();
        $settings['license_key'] = isset($_POST['license_key']) ? sanitize_text_field(wp_unslash($_POST['license_key'])) : '';
        $base = isset($_POST['base_url']) ? esc_url_raw(wp_unslash($_POST['base_url'])) : '';
        if ($base !== '') {
            $settings['base_url'] = $base;
        }
        SCF7_Bridge::save_settings($settings);
        if ($settings['license_key'] !== '') {
            $res = SCF7_Bridge::validate();
            if (is_wp_error($res)) {
                $lines = array('License check failed: ' . $res->get_error_message());
            } elseif (!empty($res['valid'])) {
                $lines = array('License active. Plan: ' . $res['plan'] . '. Sites used: ' . $res['sites_used'] . ' of ' . $res['sites_limit'] . '.');
            } else {
                $lines = array('License found, but the subscription status is ' . (isset($res['status']) ? $res['status'] : 'unknown') . '.');
            }
            set_transient('scf7_license_result_' . get_current_user_id(), $lines, 300);
        }
        wp_safe_redirect(admin_url('admin.php?page=scf7-connect&scf7_notice=license_saved'));
        exit;
    }

    private static function cf7_forms() {
        $forms = array();
        if (class_exists('WPCF7_ContactForm')) {
            $found = WPCF7_ContactForm::find(array('posts_per_page' => -1));
            foreach ((array) $found as $form) {
                $forms[] = array('id' => (int) $form->id(), 'title' => $form->title());
            }
        }
        return $forms;
    }

    private static function form_fields($form_id) {
        $fields = array();
        if (class_exists('WPCF7_ContactForm')) {
            $form = WPCF7_ContactForm::get_instance((int) $form_id);
            if ($form) {
                $tags = $form->scan_form_tags();
                foreach ((array) $tags as $tag) {
                    if (empty($tag->name)) {
                        continue;
                    }
                    if ($tag->type === 'submit') {
                        continue;
                    }
                    $fields[] = array('field' => $tag->name, 'type' => $tag->type);
                }
            }
        }
        $fields[] = array('field' => '_scf7_date', 'type' => 'special');
        $fields[] = array('field' => '_scf7_form', 'type' => 'special');
        $fields[] = array('field' => '_scf7_ip', 'type' => 'special');
        $fields[] = array('field' => '_scf7_page', 'type' => 'special');
        $fields[] = array('field' => '_scf7_post', 'type' => 'special');
        return $fields;
    }

    public static function page_feeds() {
        self::guard();
        if (isset($_GET['feed_id']) || isset($_GET['form_id'])) {
            self::page_feed_edit();
            return;
        }
        $feeds = SCF7_DB::all_feeds();
        $forms = self::cf7_forms();
        echo '<div class="wrap"><h1>Sheets Connector: Feeds</h1>';
        self::notice_html();
        echo '<p>A feed connects one Contact Form 7 form to one Google Sheet.</p>';
        echo '<p>Setup in order: 1) Connect the Google account on the Connect screen. 2) Create a feed here and pick its columns. 3) Press Create sheet with headers on the feed. 4) Press Send test entry and watch it land. 5) Submit the real form once and check the Entries screen.</p>';
        echo '<table class="widefat striped"><thead><tr><th>Form</th><th>Sheet</th><th>Tab</th><th>Active</th><th>Actions</th></tr></thead><tbody>';
        if (!$feeds) {
            echo '<tr><td colspan="5">No feeds yet. Pick a form below to create the first one.</td></tr>';
        }
        foreach ((array) $feeds as $feed) {
            $edit = admin_url('admin.php?page=scf7-feeds&feed_id=' . (int) $feed->id);
            echo '<tr>';
            echo '<td>' . esc_html($feed->form_title) . '</td>';
            echo '<td>' . esc_html($feed->sheet_title !== '' ? $feed->sheet_title : $feed->sheet_id) . '</td>';
            echo '<td>' . esc_html($feed->tab_name) . '</td>';
            echo '<td>' . ($feed->active ? 'Yes' : 'No') . '</td>';
            echo '<td><a href="' . esc_url($edit) . '">Edit</a></td>';
            echo '</tr>';
        }
        echo '</tbody></table>';
        echo '<h2>Create a feed</h2>';
        if (!$forms) {
            echo '<p>No Contact Form 7 forms found. Create a form first.</p>';
        } else {
            echo '<form method="get" action="' . esc_url(admin_url('admin.php')) . '">';
            echo '<input type="hidden" name="page" value="scf7-feeds">';
            echo '<select name="form_id">';
            foreach ($forms as $f) {
                echo '<option value="' . (int) $f['id'] . '">' . esc_html($f['title']) . '</option>';
            }
            echo '</select> ';
            submit_button('Set up feed', 'primary', 'submit', false);
            echo '</form>';
        }
        echo '</div>';
    }

    public static function page_feed_edit() {
        $feed = null;
        $form_id = 0;
        $form_title = '';
        if (isset($_GET['feed_id'])) {
            $feed = SCF7_DB::get_feed((int) $_GET['feed_id']);
            if (!$feed) {
                echo '<div class="wrap"><p>Feed not found.</p></div>';
                return;
            }
            $form_id = (int) $feed->form_id;
            $form_title = $feed->form_title;
        } elseif (isset($_GET['form_id'])) {
            $form_id = (int) $_GET['form_id'];
            foreach (self::cf7_forms() as $f) {
                if ($f['id'] === $form_id) {
                    $form_title = $f['title'];
                }
            }
        }
        $fields = self::form_fields($form_id);
        $mapping = array();
        if ($feed) {
            $saved = json_decode($feed->mapping, true);
            if (is_array($saved)) {
                $mapping = $saved;
            }
        }
        if (!$mapping) {
            $pos = 0;
            foreach ($fields as $fld) {
                $mapping[] = array('field' => $fld['field'], 'header' => $fld['field'], 'include' => 1, 'order' => $pos);
                $pos++;
            }
        }
        $by_field = array();
        foreach ($mapping as $col) {
            $by_field[$col['field']] = $col;
        }
        echo '<div class="wrap"><h1>Feed for ' . esc_html($form_title) . '</h1>';
        self::notice_html();
        echo '<form method="post" action="' . esc_url(admin_url('admin-post.php')) . '">';
        wp_nonce_field('scf7_save_feed');
        echo '<input type="hidden" name="action" value="scf7_save_feed">';
        echo '<input type="hidden" name="feed_id" value="' . ($feed ? (int) $feed->id : 0) . '">';
        echo '<input type="hidden" name="form_id" value="' . (int) $form_id . '">';
        echo '<input type="hidden" name="form_title" value="' . esc_attr($form_title) . '">';
        echo '<table class="form-table"><tbody>';
        echo '<tr><th scope="row">Sheet ID</th><td><input type="text" class="regular-text" name="sheet_id" value="' . esc_attr($feed ? $feed->sheet_id : '') . '"><p class="description">Leave blank and use Create Sheet after saving, and the plugin builds the sheet with the right headers for you.</p></td></tr>';
        echo '<tr><th scope="row">Sheet title</th><td><input type="text" class="regular-text" name="sheet_title" value="' . esc_attr($feed ? $feed->sheet_title : '') . '"></td></tr>';
        echo '<tr><th scope="row">Tab name</th><td><input type="text" class="regular-text" name="tab_name" value="' . esc_attr($feed ? $feed->tab_name : 'Sheet1') . '"></td></tr>';
        echo '<tr><th scope="row">Active</th><td><label><input type="checkbox" name="active" value="1"' . ($feed && !$feed->active ? '' : ' checked') . '> Sync submissions for this feed</label></td></tr>';
        echo '</tbody></table>';
        echo '<h2>Columns</h2>';
        echo '<p>Choose which fields land in the sheet, name each column, and set the order. What you see here is exactly what lands in the sheet.</p>';
        echo '<table class="widefat striped"><thead><tr><th>Include</th><th>Form field</th><th>Column header</th><th>Order</th></tr></thead><tbody>';
        $i = 0;
        foreach ($fields as $fld) {
            $col = isset($by_field[$fld['field']]) ? $by_field[$fld['field']] : array('header' => $fld['field'], 'include' => 0, 'order' => $i);
            echo '<tr>';
            echo '<td><input type="checkbox" name="map_include[' . $i . ']" value="1"' . (!empty($col['include']) ? ' checked' : '') . '></td>';
            echo '<td>' . esc_html($fld['field']) . ' <span class="description">(' . esc_html($fld['type']) . ')</span><input type="hidden" name="map_field[' . $i . ']" value="' . esc_attr($fld['field']) . '"></td>';
            echo '<td><input type="text" name="map_header[' . $i . ']" value="' . esc_attr($col['header']) . '"></td>';
            echo '<td><input type="number" name="map_order[' . $i . ']" value="' . (int) $col['order'] . '" style="width:70px"></td>';
            echo '</tr>';
            $i++;
        }
        echo '</tbody></table>';
        submit_button('Save feed');
        echo '</form>';
        if ($feed) {
            echo '<h2>Sheet actions</h2>';
            echo '<form method="post" action="' . esc_url(admin_url('admin-post.php')) . '" style="display:inline-block;margin-right:8px">';
            wp_nonce_field('scf7_create_sheet');
            echo '<input type="hidden" name="action" value="scf7_create_sheet"><input type="hidden" name="feed_id" value="' . (int) $feed->id . '">';
            submit_button('Create sheet with headers', 'secondary', 'submit', false);
            echo '</form>';
            echo '<form method="post" action="' . esc_url(admin_url('admin-post.php')) . '" style="display:inline-block;margin-right:8px">';
            wp_nonce_field('scf7_write_headers');
            echo '<input type="hidden" name="action" value="scf7_write_headers"><input type="hidden" name="feed_id" value="' . (int) $feed->id . '">';
            submit_button('Write headers to existing sheet', 'secondary', 'submit', false);
            echo '</form>';
            echo '<form method="post" action="' . esc_url(admin_url('admin-post.php')) . '" style="display:inline-block;margin-right:8px">';
            wp_nonce_field('scf7_test_entry');
            echo '<input type="hidden" name="action" value="scf7_test_entry"><input type="hidden" name="feed_id" value="' . (int) $feed->id . '">';
            submit_button('Send test entry', 'secondary', 'submit', false);
            echo '</form>';
            echo '<form method="post" action="' . esc_url(admin_url('admin-post.php')) . '" style="display:inline-block">';
            wp_nonce_field('scf7_delete_feed');
            echo '<input type="hidden" name="action" value="scf7_delete_feed"><input type="hidden" name="feed_id" value="' . (int) $feed->id . '">';
            submit_button('Delete feed', 'secondary', 'submit', false);
            echo '</form>';
        }
        echo '</div>';
    }

    public static function save_feed() {
        self::guard();
        check_admin_referer('scf7_save_feed');
        $feed_id = isset($_POST['feed_id']) ? (int) $_POST['feed_id'] : 0;
        $fields = isset($_POST['map_field']) && is_array($_POST['map_field']) ? wp_unslash($_POST['map_field']) : array();
        $headers = isset($_POST['map_header']) && is_array($_POST['map_header']) ? wp_unslash($_POST['map_header']) : array();
        $orders = isset($_POST['map_order']) && is_array($_POST['map_order']) ? wp_unslash($_POST['map_order']) : array();
        $includes = isset($_POST['map_include']) && is_array($_POST['map_include']) ? wp_unslash($_POST['map_include']) : array();
        $mapping = array();
        foreach ($fields as $i => $field) {
            $mapping[] = array(
                'field' => sanitize_text_field($field),
                'header' => isset($headers[$i]) ? sanitize_text_field($headers[$i]) : sanitize_text_field($field),
                'include' => isset($includes[$i]) ? 1 : 0,
                'order' => isset($orders[$i]) ? (int) $orders[$i] : (int) $i,
            );
        }
        usort($mapping, array(__CLASS__, 'sort_by_order'));
        $data = array(
            'form_id' => isset($_POST['form_id']) ? (int) $_POST['form_id'] : 0,
            'form_title' => isset($_POST['form_title']) ? sanitize_text_field(wp_unslash($_POST['form_title'])) : '',
            'sheet_id' => isset($_POST['sheet_id']) ? sanitize_text_field(wp_unslash($_POST['sheet_id'])) : '',
            'sheet_title' => isset($_POST['sheet_title']) ? sanitize_text_field(wp_unslash($_POST['sheet_title'])) : '',
            'tab_name' => isset($_POST['tab_name']) ? sanitize_text_field(wp_unslash($_POST['tab_name'])) : 'Sheet1',
            'mapping' => $mapping,
            'active' => isset($_POST['active']) ? 1 : 0,
        );
        $saved_id = SCF7_DB::save_feed($data, $feed_id);
        wp_safe_redirect(admin_url('admin.php?page=scf7-feeds&feed_id=' . $saved_id . '&scf7_notice=feed_saved'));
        exit;
    }

    public static function sort_by_order($a, $b) {
        if ($a['order'] === $b['order']) {
            return 0;
        }
        return $a['order'] < $b['order'] ? -1 : 1;
    }

    public static function delete_feed() {
        self::guard();
        check_admin_referer('scf7_delete_feed');
        SCF7_DB::delete_feed(isset($_POST['feed_id']) ? (int) $_POST['feed_id'] : 0);
        wp_safe_redirect(admin_url('admin.php?page=scf7-feeds&scf7_notice=feed_deleted'));
        exit;
    }

    private static function feed_headers($feed) {
        $mapping = json_decode($feed->mapping, true);
        $headers = array();
        if (is_array($mapping)) {
            foreach ($mapping as $col) {
                if (!empty($col['include'])) {
                    $headers[] = $col['header'];
                }
            }
        }
        return $headers;
    }

    public static function create_sheet() {
        self::guard();
        check_admin_referer('scf7_create_sheet');
        $feed = SCF7_DB::get_feed(isset($_POST['feed_id']) ? (int) $_POST['feed_id'] : 0);
        if (!$feed) {
            wp_safe_redirect(admin_url('admin.php?page=scf7-feeds&scf7_notice=sheet_failed'));
            exit;
        }
        $title = $feed->form_title !== '' ? $feed->form_title . ' Submissions' : 'Form Submissions';
        $created = SCF7_Transport::create_spreadsheet($title);
        if (is_wp_error($created)) {
            wp_safe_redirect(admin_url('admin.php?page=scf7-feeds&feed_id=' . (int) $feed->id . '&scf7_notice=sheet_failed'));
            exit;
        }
        $mapping = json_decode($feed->mapping, true);
        SCF7_DB::save_feed(array(
            'form_id' => (int) $feed->form_id,
            'form_title' => $feed->form_title,
            'sheet_id' => $created['id'],
            'sheet_title' => $created['title'],
            'tab_name' => $feed->tab_name,
            'mapping' => is_array($mapping) ? $mapping : array(),
            'active' => (int) $feed->active,
        ), (int) $feed->id);
        $headers = self::feed_headers($feed);
        if ($headers) {
            SCF7_Transport::write_headers($created['id'], $feed->tab_name, $headers);
        }
        wp_safe_redirect(admin_url('admin.php?page=scf7-feeds&feed_id=' . (int) $feed->id . '&scf7_notice=sheet_created'));
        exit;
    }

    public static function write_headers() {
        self::guard();
        check_admin_referer('scf7_write_headers');
        $feed = SCF7_DB::get_feed(isset($_POST['feed_id']) ? (int) $_POST['feed_id'] : 0);
        $ok = false;
        if ($feed && $feed->sheet_id !== '') {
            $headers = self::feed_headers($feed);
            if ($headers) {
                $res = SCF7_Transport::write_headers($feed->sheet_id, $feed->tab_name, $headers);
                $ok = !is_wp_error($res);
            }
        }
        $notice = $ok ? 'headers_written' : 'headers_failed';
        wp_safe_redirect(admin_url('admin.php?page=scf7-feeds&feed_id=' . ($feed ? (int) $feed->id : 0) . '&scf7_notice=' . $notice));
        exit;
    }

    public static function test_entry() {
        self::guard();
        check_admin_referer('scf7_test_entry');
        $feed = SCF7_DB::get_feed(isset($_POST['feed_id']) ? (int) $_POST['feed_id'] : 0);
        if ($feed) {
            $mapping = json_decode($feed->mapping, true);
            $headers = array();
            $values = array();
            if (is_array($mapping)) {
                foreach ($mapping as $col) {
                    if (empty($col['include'])) {
                        continue;
                    }
                    $headers[] = $col['header'];
                    if ($col['field'] === '_scf7_date') {
                        $values[] = current_time('mysql');
                    } elseif ($col['field'] === '_scf7_form') {
                        $values[] = $feed->form_title;
                    } else {
                        $values[] = 'TEST ' . $col['header'];
                    }
                }
            }
            if ($headers) {
                SCF7_DB::insert_entry((int) $feed->form_id, (int) $feed->id, array(
                    'sheet_id' => $feed->sheet_id,
                    'tab' => $feed->tab_name,
                    'headers' => $headers,
                    'values' => $values,
                ));
                wp_schedule_single_event(time() + 5, 'scf7_process_queue');
            }
        }
        wp_safe_redirect(admin_url('admin.php?page=scf7-feeds&feed_id=' . ($feed ? (int) $feed->id : 0) . '&scf7_notice=test_queued'));
        exit;
    }

    public static function resend() {
        self::guard();
        check_admin_referer('scf7_resend');
        SCF7_DB::resend_entry(isset($_POST['entry_id']) ? (int) $_POST['entry_id'] : 0);
        wp_schedule_single_event(time() + 5, 'scf7_process_queue');
        wp_safe_redirect(admin_url('admin.php?page=scf7-entries&scf7_notice=resent'));
        exit;
    }

    public static function page_entries() {
        self::guard();
        $entries = SCF7_DB::list_entries(100);
        echo '<div class="wrap"><h1>Sheets Connector: Entries</h1>';
        self::notice_html();
        echo '<p>Every stored submission and its sync status. Failed entries keep their error here and can be resent. Nothing disappears quietly.</p>';
        echo '<table class="widefat striped"><thead><tr><th>ID</th><th>Form</th><th>Stored</th><th>Status</th><th>Tries</th><th>Last error</th><th>Action</th></tr></thead><tbody>';
        if (!$entries) {
            echo '<tr><td colspan="7">No entries stored yet.</td></tr>';
        }
        foreach ((array) $entries as $e) {
            echo '<tr>';
            echo '<td>' . (int) $e->id . '</td>';
            echo '<td>' . (int) $e->form_id . '</td>';
            echo '<td>' . esc_html($e->created_at) . '</td>';
            echo '<td>' . esc_html($e->status) . '</td>';
            echo '<td>' . (int) $e->attempts . '</td>';
            echo '<td>' . esc_html($e->last_error ? $e->last_error : '') . '</td>';
            echo '<td>';
            if ($e->status === 'failed') {
                echo '<form method="post" action="' . esc_url(admin_url('admin-post.php')) . '">';
                wp_nonce_field('scf7_resend');
                echo '<input type="hidden" name="action" value="scf7_resend"><input type="hidden" name="entry_id" value="' . (int) $e->id . '">';
                submit_button('Resend', 'secondary', 'submit', false);
                echo '</form>';
            }
            echo '</td>';
            echo '</tr>';
        }
        echo '</tbody></table></div>';
    }
}
