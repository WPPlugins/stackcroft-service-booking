<?php
if (!defined('ABSPATH')) { exit; }
final class Stackcroft_Easy_Booking_Core {
    private static function default_timezone() {
        // WordPress timezone strings may be offsets (e.g. +00:00). Those are
        // valid DateTimeZone values but cannot appear in timezone_identifiers_list.
        $tz = wp_timezone_string();
        return is_string($tz) && $tz !== '' ? $tz : 'UTC';
    }
    public static function defaults() {
        return array(
            'setup_complete' => 0, 'industry' => 'hair-salon', 'business_name' => get_bloginfo('name'),
            'business_email' => get_option('admin_email'), 'currency' => 'GBP',
            'timezone' => self::default_timezone(), 'open' => '09:00', 'close' => '17:00',
            'weekdays' => array(1,2,3,4,5), 'slot_step' => 30,
            'lead_hours' => 1, 'cancel_hours' => 12, 'booking_page_id' => 0,
            'booking_layout' => 'clean',
            'customer_email' => 1, 'admin_email' => 1, 'reminders_enabled' => 1, 'reminder_hours' => 24,
        );
    }
    public static function settings() {
        return wp_parse_args((array) get_option(stackcroft_sb_option_name('settings'), array()), self::defaults());
    }
    public static function timezone() {
        $settings = self::settings();
        try { return new DateTimeZone($settings['timezone']); }
        catch (Exception $e) { return wp_timezone(); }
    }
    public static function init() {
        // An update can replace files without re-running the activation hook.
        if (get_option(stackcroft_sb_option_name('db_version')) !== STACKCROFT_EB_VERSION . '-free') { self::activate(); }
        register_post_type('scb_service', array(
            'labels' => array('name' => __('Booking Services', 'stackcroft-service-booking')),
            'public' => false, 'show_ui' => false, 'show_in_rest' => false, 'supports' => array('title'),
            'capability_type' => 'post', 'map_meta_cap' => true,
        ));
    }
    public static function customer_notes_table() {
        global $wpdb;
        return $wpdb->prefix . 'scb_customer_notes';
    }
    public static function table() {
        global $wpdb;
        return $wpdb->prefix . 'scb_bookings';
    }
    public static function activate() {
        global $wpdb;
        require_once ABSPATH . 'wp-admin/includes/upgrade.php';
        $table = self::table();
        $charset = $wpdb->get_charset_collate();
        $sql = "CREATE TABLE {$table} (
            id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
            service_id bigint(20) unsigned NOT NULL,
            staff_id bigint(20) unsigned NOT NULL DEFAULT 0,
            resource_id bigint(20) unsigned NOT NULL DEFAULT 0,
            customer_name varchar(190) NOT NULL,
            customer_email varchar(190) NOT NULL,
            customer_phone varchar(80) NOT NULL DEFAULT '',
            start_utc datetime NOT NULL,
            end_utc datetime NOT NULL,
            status varchar(24) NOT NULL DEFAULT 'confirmed',
            industry varchar(80) NOT NULL DEFAULT '',
            service_name varchar(190) NOT NULL,
            service_minutes smallint(5) unsigned NOT NULL DEFAULT 0,
            buffer_minutes smallint(5) unsigned NOT NULL DEFAULT 0,
            price_snapshot varchar(32) NOT NULL DEFAULT '',
            total_price decimal(12,2) NULL DEFAULT NULL,
            wc_order_id bigint(20) unsigned NOT NULL DEFAULT 0,
            payment_amount decimal(12,2) NOT NULL DEFAULT 0,
            payment_expiry_utc datetime NULL DEFAULT NULL,
            reminder_sent_utc datetime NULL DEFAULT NULL,
            completed_utc datetime NULL DEFAULT NULL,
            followup_consent tinyint(1) NOT NULL DEFAULT 0,
            payment_closed_utc datetime NULL DEFAULT NULL,
            payment_close_reason varchar(24) NOT NULL DEFAULT '',
            currency varchar(8) NOT NULL DEFAULT 'GBP',
            booking_details longtext NULL,
            cancel_token_hash varchar(64) NOT NULL,
            created_utc datetime NOT NULL,
            PRIMARY KEY  (id),
            KEY appointment_span (start_utc,end_utc),
            KEY staff_span (staff_id,start_utc,end_utc),
            KEY resource_span (resource_id,start_utc,end_utc),
            KEY booking_status (status),
            KEY customer_email (customer_email)
        ) {$charset};";
        dbDelta($sql);
        $notes = self::customer_notes_table();
        dbDelta("CREATE TABLE {$notes} (
            customer_hash char(64) NOT NULL,
            note longtext NULL,
            tags varchar(190) NOT NULL DEFAULT '',
            updated_utc datetime NOT NULL,
            PRIMARY KEY  (customer_hash)
        ) {$charset};");
        add_option(stackcroft_sb_option_name('settings'), self::defaults());
        update_option(stackcroft_sb_option_name('db_version'), STACKCROFT_EB_VERSION . '-free');
    }
    public static function services($all = false) {
        return get_posts(array(
            'post_type' => 'scb_service', 'post_status' => $all ? array('publish', 'draft') : 'publish',
            'numberposts' => -1, 'orderby' => 'title', 'order' => 'ASC',
        ));
    }
    public static function service_data($post) {
        return array(
            'id' => (int) $post->ID, 'name' => $post->post_title,
            'duration' => (int) get_post_meta($post->ID, '_scb_duration', true),
            'price' => get_post_meta($post->ID, '_scb_price', true),
            'industry' => get_post_meta($post->ID, '_scb_preset_industry', true) ?: 'general',
            'staff_ids' => array(),
            'resource_id' => 0,
            'pricing_rules' => array(),
            'payment_mode' => 'onsite',
            'deposit_percent' => 25,
        );
    }
    public static function create_page() {
        $settings = self::settings();
        if ($settings['booking_page_id'] && get_post($settings['booking_page_id'])) {
            return (int) $settings['booking_page_id'];
        }
        $pages = get_posts(array('post_type' => 'page', 'post_status' => 'any', 'numberposts' => -1, 's' => 'Book an appointment'));
        foreach ($pages as $p) {
            if (has_shortcode($p->post_content, 'stackcroft_booking')) { return (int) $p->ID; }
        }
        $id = wp_insert_post(array('post_type' => 'page', 'post_title' => 'Book an Appointment',
            'post_name' => 'book-an-appointment', 'post_status' => 'publish',
            'post_content' => '<!-- wp:shortcode -->[stackcroft_booking]<!-- /wp:shortcode -->',
        ), true);
        return is_wp_error($id) ? 0 : (int) $id;
    }
    public static function save_settings($input, $setup = false) {
        $old = self::settings();
        $v = $old;
        if (isset($input['business_name'])) { $v['business_name'] = sanitize_text_field(wp_unslash($input['business_name'])); }
        if (isset($input['business_email'])) { $v['business_email'] = sanitize_email(wp_unslash($input['business_email'])); }
        if (isset($input['industry']) && Stackcroft_Easy_Booking_Presets::get(sanitize_key($input['industry']))) {
            $v['industry'] = sanitize_key($input['industry']);
        }
        if (isset($input['currency']) && in_array($input['currency'], array('GBP', 'USD', 'EUR', 'PLN', 'AUD', 'CAD'), true)) {
            $v['currency'] = $input['currency'];
        }
        if (isset($input['timezone'])) {
            $timezone = sanitize_text_field(wp_unslash($input['timezone']));
            if (in_array($timezone, timezone_identifiers_list(), true) || preg_match('/^[+-](0\d|1[0-4]):[0-5]\d$/', $timezone) || $timezone === 'UTC') { $v['timezone'] = $timezone; }
        }
        foreach (array('open', 'close') as $field) {
            if (isset($input[$field]) && preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $input[$field])) { $v[$field] = $input[$field]; }
        }
        if (isset($input['weekdays']) && is_array($input['weekdays'])) {
            $v['weekdays'] = array_values(array_unique(array_filter(array_map('intval', $input['weekdays']), function ($x) { return $x >= 1 && $x <= 7; })));
        } elseif (isset($input['weekdays_present'])) { $v['weekdays'] = array(); }
        if (isset($input['slot_step'])) { $v['slot_step'] = in_array((int)$input['slot_step'], array(15,30,60), true) ? (int)$input['slot_step'] : 30; }
        if (isset($input['lead_hours'])) { $v['lead_hours'] = max(0, min(168, (int)$input['lead_hours'])); }
        if (isset($input['cancel_hours'])) { $v['cancel_hours'] = max(0, min(168, (int)$input['cancel_hours'])); }
        if (isset($input['reminder_hours'])) { $v['reminder_hours'] = max(1, min(168, (int)$input['reminder_hours'])); }
        if (!$setup) {
            if (isset($input['reminders_enabled'])) { $v['reminders_enabled'] = !empty($input['reminders_enabled']) ? 1 : 0; }
            $v['admin_email'] = !empty($input['admin_email']) ? 1 : 0;
            $v['customer_email'] = !empty($input['customer_email']) ? 1 : 0;
        }
        if (isset($input['booking_layout']) && is_string($input['booking_layout']) && in_array($input['booking_layout'], array('clean','theme'), true)) { $v['booking_layout'] = $input['booking_layout']; }
        if ($setup) { $v['setup_complete'] = 1; }
        update_option(stackcroft_sb_option_name('settings'), $v);
        return $v;
    }
}
