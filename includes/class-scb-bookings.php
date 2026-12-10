<?php
if (!defined('ABSPATH')) { exit; }

final class Stackcroft_Easy_Booking_Bookings {
    public static function init() {
        add_action('rest_api_init', function () {
            foreach (array('stackcroft-sb/v1', 'scb/v1') as $namespace) {
                register_rest_route($namespace, '/availability', array(
                    'methods' => 'GET', 'callback' => array(__CLASS__, 'rest_availability'),
                    'permission_callback' => '__return_true',
                ));
                // Public visitors may book without an account. A fresh, action-specific
                // nonce is required for writes; availability remains read-only.
                register_rest_route($namespace, '/booking-token', array(
                    'methods' => 'GET', 'callback' => array(__CLASS__, 'rest_booking_token'),
                    'permission_callback' => array(__CLASS__, 'rest_booking_origin'),
                ));
                register_rest_route($namespace, '/bookings', array(
                    'methods' => 'POST', 'callback' => array(__CLASS__, 'rest_book'),
                    'permission_callback' => array(__CLASS__, 'rest_booking_permission'),
                ));
            }
        });
        add_action('admin_post_nopriv_stackcroft_sb_cancel', array(__CLASS__, 'cancel'));
        add_action('admin_post_stackcroft_sb_cancel', array(__CLASS__, 'cancel'));
    }

    private static function valid_date($date) {
        return is_string($date) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)
            && DateTimeImmutable::createFromFormat('!Y-m-d', $date) !== false
            && DateTimeImmutable::createFromFormat('!Y-m-d', $date)->format('Y-m-d') === $date;
    }
    private static function local_time($date, $time) {
        if (!self::valid_date($date) || !is_string($time) || !preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $time)) { return null; }
        $dt = DateTimeImmutable::createFromFormat('!Y-m-d H:i', $date . ' ' . $time, Stackcroft_Easy_Booking_Core::timezone());
        return $dt && $dt->format('Y-m-d H:i') === $date . ' ' . $time ? $dt : null;
    }
    private static function booking_window($date, $service_id) {
        $service = get_post($service_id);
        if (!$service || $service->post_type !== 'scb_service' || $service->post_status !== 'publish' || !Stackcroft_Easy_Booking_Free::service_allowed($service_id)) { return array(); }
        $minutes = (int) get_post_meta($service_id, '_scb_duration', true);
        if ($minutes < 5 || $minutes > 1440 || !self::valid_date($date)) { return array(); }
        $s = Stackcroft_Easy_Booking_Core::settings();
        $midnight = self::local_time($date, '00:00');
        if (!$midnight) { return array(); }
        $weekday = (int) $midnight->format('N');
        if (!in_array($weekday, $s['weekdays'], true)) { return array(); }
        $from = self::local_time($date, $s['open']);
        $until = self::local_time($date, $s['close']);
        if (!$from || !$until || $until <= $from) { return array(); }
        $now = new DateTimeImmutable('now', new DateTimeZone('UTC'));
        $min_start = $now->modify('+' . (int) $s['lead_hours'] . ' hours');
        $max_start = $now->modify('+90 days');
        $slot_step = (int) $s['slot_step'];
        $utc = new DateTimeZone('UTC');
        $slots = array();
        $buffer = max(0, min(120, (int)get_post_meta($service_id, '_scb_buffer_after', true)));
        $duration_seconds = ($minutes + $buffer) * 60;
        // Generate within configured local business hours; check each UTC interval for overlaps.
        $first = $from->getTimestamp();
        $last = $until->getTimestamp();
        for ($t = $first; $t + $duration_seconds <= $last; $t += $slot_step * 60) {
            $start = (new DateTimeImmutable('@' . $t))->setTimezone(Stackcroft_Easy_Booking_Core::timezone());
            if ($start->format('Y-m-d') !== $date) { continue; }
            $end = (new DateTimeImmutable('@' . ($t + $duration_seconds)))->setTimezone($utc);
            $start_utc = $start->setTimezone($utc);
            if ($start_utc < $min_start || $start_utc > $max_start) { continue; }
            $slots[] = array(
                'time' => $start->format('H:i'), 'start' => $start_utc->format('Y-m-d H:i:s'),
                'end' => $end->format('Y-m-d H:i:s'),
            );
        }
        return $slots;
    }
    private static function occupied($start_utc, $end_utc, $staff_id, $resource_id) {
        global $wpdb;
        $table = Stackcroft_Easy_Booking_Core::table();
        return (bool)$wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM %i WHERE status IN ('confirmed','pending','pending_payment') AND start_utc < %s AND end_utc > %s", $table, $end_utc, $start_utc));
    }
    private static function eligible_staff($date,$service_id,$slot,$requested_staff=0) {
        return !$requested_staff && !self::occupied($slot['start'],$slot['end'],0,0) ? array(0) : array();
    }
    public static function slots($date, $service_id, $staff_id=0) {
        $candidates = self::booking_window($date, $service_id);
        $times = array();
        foreach ($candidates as $slot) {
            if (self::eligible_staff($date, $service_id, $slot, $staff_id)) { $times[$slot['time']] = true; }
        }
        return array_keys($times);
    }
    public static function rest_availability($request) {
        $date = sanitize_text_field((string)$request->get_param('date'));
        $service_id = absint($request->get_param('service_id'));
        $staff_id = absint($request->get_param('staff_id'));
        if (!self::valid_date($date) || !$service_id) {
            return new WP_Error('scb_invalid_input', 'Choose a valid service and date.', array('status' => 400));
        }
        $allowed = array(0);
        if ($staff_id && !in_array($staff_id,$allowed,true)) {
            return new WP_Error('scb_staff', 'Selected team member is not available for this service.', array('status'=>400));
        }
        return rest_ensure_response(array('slots'=>self::slots($date, $service_id, $staff_id)));
    }
    private static function validated_details($service_id, $input) {
        $industry = get_post_meta($service_id, '_scb_preset_industry', true);
        $preset = Stackcroft_Easy_Booking_Presets::get($industry);
        $details = array();
        if (!$preset) { return $details; }
        $input = is_array($input) ? $input : array();
        foreach ($preset['fields'] as $field) {
            $key = $field['key'];
            $value = isset($input[$key]) && is_scalar($input[$key]) ? (string) $input[$key] : '';
            $value = $field['type'] === 'textarea' ? sanitize_textarea_field($value) : sanitize_text_field($value);
            $value = function_exists('mb_substr') ? mb_substr($value, 0, 1500) : substr($value, 0, 1500);
            if ($field['type'] === 'select' && $value !== '' && !in_array($value, $field['options'], true)) {
                return new WP_Error('scb_bad_details', 'Invalid selection for ' . $field['label'] . '.', array('status' => 400));
            }
            if (!empty($field['required']) && $value === '') {
                return new WP_Error('scb_missing_field', 'Please complete: ' . $field['label'], array('status' => 400));
            }
            if ($value !== '') { $details[$field['label']] = $value; }
        }
        return $details;
    }
    /** Reject cross-site browser requests; this is not a privileged REST operation. */
    public static function rest_booking_origin($request) {
        $origin = $request->get_header('origin');
        if ($origin === null || $origin === '') { return true; }
        $normalize = static function($url) {
            $parts = wp_parse_url($url);
            if (!is_array($parts) || empty($parts['host']) || empty($parts['scheme'])) { return ''; }
            $scheme = strtolower($parts['scheme']);
            if (!in_array($scheme, array('http', 'https'), true)) { return ''; }
            $port = isset($parts['port']) ? (int)$parts['port'] : ($scheme === 'https' ? 443 : 80);
            return $scheme . '://' . strtolower($parts['host']) . ':' . $port;
        };
        $source = $normalize($origin);
        if ($source !== '' && in_array($source, array($normalize(home_url('/')), $normalize(rest_url())), true)) { return true; }
        return new WP_Error('stackcroft_sb_origin', 'Booking requests must originate from this site.', array('status'=>403));
    }
    public static function rest_booking_token($request) {
        $response = rest_ensure_response(array('nonce'=>wp_create_nonce('stackcroft_sb_public_booking')));
        $response->header('Cache-Control', 'private, no-store, max-age=0, must-revalidate');
        return $response;
    }
    public static function rest_booking_permission($request) {
        $origin = self::rest_booking_origin($request);
        if (is_wp_error($origin)) { return $origin; }
        $nonce = $request->get_header('x-stackcroft-booking-nonce');
        if (!is_string($nonce) || !wp_verify_nonce(sanitize_text_field($nonce), 'stackcroft_sb_public_booking')) {
            return new WP_Error('stackcroft_sb_nonce', 'Security check failed. Please refresh and try again.', array('status'=>403));
        }
        return true;
    }
    public static function rest_book($request) {
        $p = $request->get_json_params();
        return self::book_internal($p, false);
    }
    public static function book_internal($p, $trusted_admin=false) {
        if (!is_array($p)) { return new WP_Error('scb_invalid_request', 'Invalid request.', array('status' => 400)); }
        if (empty($p['consent'])) { return new WP_Error('scb_consent', 'Please acknowledge the booking privacy notice.', array('status' => 400)); }
        if (!empty($p['website'])) { return new WP_Error('scb_blocked', 'Could not process booking.', array('status' => 400)); }
        if (!Stackcroft_Easy_Booking_Core::settings()['setup_complete']) { return new WP_Error('scb_not_setup', 'Booking is not enabled yet.', array('status' => 503)); }
        // Staff-created appointments are authorized by WP admin nonce/capability and
        // must not consume the public visitor's IP-based anti-abuse allowance.
        if (!$trusted_admin) {
            $ip = isset($_SERVER['REMOTE_ADDR']) ? sanitize_text_field(wp_unslash($_SERVER['REMOTE_ADDR'])) : 'unknown';
            $key = 'scb_rate_' . md5($ip);
            $attempts = (int) get_transient($key);
            if ($attempts >= 12) { return new WP_Error('scb_rate', 'Too many requests. Try again later.', array('status' => 429)); }
            set_transient($key, $attempts + 1, HOUR_IN_SECONDS);
        }
        $service_id = absint(isset($p['service_id']) ? $p['service_id'] : 0);
        $requested_staff = absint(isset($p['staff_id']) ? $p['staff_id'] : 0);
        $date = isset($p['date']) ? sanitize_text_field((string)$p['date']) : '';
        $time = isset($p['time']) ? sanitize_text_field((string)$p['time']) : '';
        $name = isset($p['name']) ? sanitize_text_field((string)$p['name']) : '';
        $email = isset($p['email']) ? sanitize_email((string)$p['email']) : '';
        $phone = isset($p['phone']) ? sanitize_text_field((string)$p['phone']) : '';
        if ((function_exists('mb_strlen') ? mb_strlen($name) : strlen($name)) < 2 || (function_exists('mb_strlen') ? mb_strlen($name) : strlen($name)) > 190 || !is_email($email) || (function_exists('mb_strlen') ? mb_strlen($phone) : strlen($phone)) > 80) {
            return new WP_Error('scb_customer', 'Enter your name and a valid email address.', array('status' => 400));
        }
        $details = self::validated_details($service_id, isset($p['details']) ? $p['details'] : array());
        if (is_wp_error($details)) { return $details; }
        // A site-wide MySQL advisory lock serializes availability check and insert.
        // This prevents races even when services have different durations.
        global $wpdb;
        $lock_name = 'scb_' . md5(home_url('/'));
        $locked = (int) $wpdb->get_var($wpdb->prepare('SELECT GET_LOCK(%s, 10)', $lock_name));
        if ($locked !== 1) { return new WP_Error('scb_busy', 'Booking system is busy. Please retry.', array('status' => 503)); }
        try {
            // A concurrent catalogue operation may have deleted or deactivated this service.
            // Read directly under the lock rather than trusting an earlier object-cache entry.
            $live_status = $wpdb->get_var($wpdb->prepare("SELECT post_status FROM %i WHERE ID = %d AND post_type = %s", $wpdb->posts, $service_id, 'scb_service'));
            if ($live_status !== 'publish' || !empty($wpdb->last_error)) { return new WP_Error('scb_unavailable', 'This service is no longer available.', array('status'=>409)); }
            wp_cache_delete($service_id, 'posts');
            $chosen = null;
            foreach (self::booking_window($date, $service_id) as $slot) {
                if ($slot['time'] === $time) { $chosen = $slot; break; }
            }
            if (!$chosen) { return new WP_Error('scb_unavailable', 'That time is not available.', array('status' => 409)); }
            $allowed = array(0);
            if ($requested_staff && !in_array($requested_staff, $allowed, true)) {
                return new WP_Error('scb_staff', 'Selected team member cannot perform this service.', array('status'=>400));
            }
            $eligible = self::eligible_staff($date, $service_id, $chosen, $requested_staff);
            if (!$eligible) { return new WP_Error('scb_taken', 'That time has just been booked. Please choose another.', array('status'=>409)); }
            $staff_id = (int)$eligible[0];
            $resource_id = 0;
            $raw_price = get_post_meta($service_id, '_scb_price', true);
            $quoted_price = $raw_price === '' ? null : number_format((float)$raw_price,2,'.','');
            $online_payment = false;
            $expiry = null;
            $post = get_post($service_id);
            $settings = Stackcroft_Easy_Booking_Core::settings();
            $token = bin2hex(random_bytes(32));
            $data = array(
                'service_id' => $service_id, 'staff_id' => $staff_id, 'resource_id' => $resource_id,
                'service_name' => $post->post_title,
                'service_minutes' => (int)get_post_meta($service_id,'_scb_duration',true),
                'buffer_minutes' => max(0,min(120,(int)get_post_meta($service_id,'_scb_buffer_after',true))),
                'customer_name' => $name, 'customer_email' => $email, 'customer_phone' => $phone,
                'start_utc' => $chosen['start'], 'end_utc' => $chosen['end'], 'status' => $online_payment ? 'pending_payment' : 'confirmed',
                'industry' => (string) get_post_meta($service_id, '_scb_preset_industry', true),
                'price_snapshot' => $quoted_price === null ? '' : $quoted_price,
                'total_price' => $quoted_price,
                'wc_order_id' => 0, 'payment_amount' => 0,
                'payment_expiry_utc' => $expiry,
                'currency' => $settings['currency'],
                'booking_details' => wp_json_encode($details), 'cancel_token_hash' => hash('sha256', $token),
                'created_utc' => current_time('mysql', true),
                'followup_consent' => 0,
            );
            $ok = $wpdb->insert(Stackcroft_Easy_Booking_Core::table(), $data);
            if (!$ok) { return new WP_Error('scb_storage', 'Unable to save booking. Please retry.', array('status' => 500)); }
            $booking_id = (int) $wpdb->insert_id;
        } finally {
            $wpdb->get_var($wpdb->prepare('SELECT RELEASE_LOCK(%s)', $lock_name));
        }
        self::send_emails($booking_id, $token);
        return rest_ensure_response(array('success' => true, 'booking_id' => $booking_id,
            'message' => 'Your booking is confirmed.', 'date' => $date, 'time' => $time, 'quoted_price' => $quoted_price));
    }
    private static function send_emails($id, $token) {
        global $wpdb;
        $booking = $wpdb->get_row($wpdb->prepare('SELECT * FROM %i WHERE id = %d', Stackcroft_Easy_Booking_Core::table(), $id));
        if (!$booking) { return; }
        $s = Stackcroft_Easy_Booking_Core::settings();
        $date = (new DateTimeImmutable($booking->start_utc, new DateTimeZone('UTC')))->setTimezone(Stackcroft_Easy_Booking_Core::timezone());
        $when = $date->format('l, j F Y \a\t H:i');
        $business = $s['business_name'];
        $body = "Hello {$booking->customer_name},\n\nYour appointment with {$business} is confirmed.\n\nService: {$booking->service_name}\nWhen: {$when}\nTimezone: {$s['timezone']}\n";
        $page = $s['booking_page_id'] ? get_permalink($s['booking_page_id']) : home_url('/');
        if ($page) { $body .= "\nManage or cancel: " . add_query_arg('scb_manage', $token, $page) . "\n"; }
        $body .= "\nThank you,\n{$business}";
        if (!empty($s['customer_email'])) { wp_mail($booking->customer_email, 'Booking confirmed — ' . $business, $body); }
        if (!empty($s['admin_email']) && is_email($s['business_email'])) {
            $admin = "New appointment #{$booking->id}\nService: {$booking->service_name}\nWhen: {$when} ({$s['timezone']})\nCustomer: {$booking->customer_name}\nEmail: {$booking->customer_email}\nPhone: {$booking->customer_phone}\n";
            $details = json_decode($booking->booking_details, true);
            if (is_array($details)) { foreach ($details as $label => $value) { $admin .= "{$label}: {$value}\n"; } }
            wp_mail($s['business_email'], 'New booking #' . $id . ' — ' . $business, $admin);
        }
    }
    public static function find_by_token($token) {
        if (!is_string($token) || !preg_match('/^[a-f0-9]{64}$/D', $token)) { return null; }
        global $wpdb;
        return $wpdb->get_row($wpdb->prepare('SELECT * FROM %i WHERE cancel_token_hash = %s LIMIT 1', Stackcroft_Easy_Booking_Core::table(), hash('sha256', $token)));
    }
    public static function can_cancel($booking) {
        $s = Stackcroft_Easy_Booking_Core::settings();
        return $booking && empty($booking->wc_order_id) && $booking->status === 'confirmed'
            && strtotime($booking->start_utc . ' UTC') - time() >= (int)$s['cancel_hours'] * HOUR_IN_SECONDS;
    }
    public static function cancel() {
        $token = isset($_POST['token']) ? sanitize_text_field(wp_unslash($_POST['token'])) : '';
        $booking = self::find_by_token($token);
        if (!$booking) { wp_die('Invalid booking link.', 'Booking not found', array('response' => 404)); }
        check_admin_referer('scb_cancel_' . $booking->id);
        if (!self::can_cancel($booking)) { wp_die('This booking can no longer be cancelled online.', 'Cancellation unavailable', array('response' => 400)); }
        global $wpdb;
        $wpdb->update(Stackcroft_Easy_Booking_Core::table(), array('status' => 'cancelled'), array('id' => $booking->id, 'status' => 'confirmed'), array('%s'), array('%d','%s'));
        $s = Stackcroft_Easy_Booking_Core::settings();
        $page_url = $s['booking_page_id'] ? get_permalink($s['booking_page_id']) : home_url('/');
        if (!empty($s['customer_email'])) { wp_mail($booking->customer_email, 'Appointment cancelled', 'Your appointment with '.$s['business_name'].' has been cancelled.'); }
        if (!empty($s['admin_email']) && is_email($s['business_email'])) { wp_mail($s['business_email'], 'Appointment cancelled #'.(int)$booking->id, 'A customer cancelled an appointment.'); }
        wp_safe_redirect(add_query_arg('scb_cancelled', '1', $page_url));
        exit;
    }
}
