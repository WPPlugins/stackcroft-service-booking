<?php
if (!defined('ABSPATH')) { exit; }

final class Stackcroft_Easy_Booking_Public {
    public static function init() {
        add_shortcode('stackcroft_booking', array(__CLASS__, 'shortcode'));
        add_action('wp_enqueue_scripts', array(__CLASS__, 'assets'));
        add_action('template_redirect', array(__CLASS__, 'secure_manage_page'));
        add_filter('template_include', array(__CLASS__, 'booking_template'), 99);
        add_filter('show_admin_bar', array(__CLASS__, 'booking_admin_bar'));
        add_filter('wp_privacy_personal_data_exporters', array(__CLASS__, 'register_exporter'));
        add_filter('wp_privacy_personal_data_erasers', array(__CLASS__, 'register_eraser'));
    }
    /** Apply only to the explicitly configured booking page, not every shortcode. */
    public static function is_clean_page() {
        $s = Stackcroft_Easy_Booking_Core::settings();
        $id = (int) $s['booking_page_id'];
        if ($s['booking_layout'] !== 'clean' || !$id || !is_page($id) || is_feed() || is_embed() || is_preview()) { return false; }
        $page = get_post($id);
        return $page && $page->post_status === 'publish' && !post_password_required($page) && has_shortcode($page->post_content, 'stackcroft_booking');
    }
    public static function booking_template($template) {
        return self::is_clean_page() ? STACKCROFT_EB_PATH . 'templates/booking-clean.php' : $template;
    }
    public static function booking_admin_bar($show) {
        return self::is_clean_page() ? false : $show;
    }
    public static function assets() {
        // Enqueue BEFORE the page renders, not from within the shortcode. On some
        // themes/block renderers, scripts enqueued only during shortcode rendering
        // never reach wp_footer(), leaving service buttons inert.
        wp_enqueue_style('scb-public', STACKCROFT_EB_URL . 'assets/css/public.css', array(), STACKCROFT_EB_VERSION);
        wp_enqueue_script('scb-public', STACKCROFT_EB_URL . 'assets/js/public.js', array(), STACKCROFT_EB_VERSION, true);
        $s = Stackcroft_Easy_Booking_Core::settings();
        $services = array_map(array('Stackcroft_Easy_Booking_Core', 'service_data'), array_values(array_filter(Stackcroft_Easy_Booking_Core::services(),static function($post){return Stackcroft_Easy_Booking_Free::service_allowed($post->ID);})));
        $fields = array();
        foreach (Stackcroft_Easy_Booking_Presets::all() as $key => $preset) {
            $fields[$key] = $preset['fields'];
        }
        $staff_by_service = array();
        foreach ($services as $service) {
            $staff_by_service[(string)$service['id']] = array_map(static function($member) {
                return array('id'=>(int)$member->id,'name'=>$member->name);
            }, array((object)array('id'=>0,'name'=>'Business')));
        }
        wp_localize_script('scb-public', 'SCB_FRONT', array(
            'api' => esc_url_raw(rest_url('stackcroft-sb/v1/')),
            'availabilityUrl' => esc_url_raw(rest_url('stackcroft-sb/v1/availability')),
            'bookingUrl' => esc_url_raw(rest_url('stackcroft-sb/v1/bookings')),
            'bookingTokenUrl' => esc_url_raw(rest_url('stackcroft-sb/v1/booking-token')),
            'services' => $services, 'staffByService'=>$staff_by_service,
            'fields' => $fields,
            'businessName' => $s['business_name'],
            'timezone' => $s['timezone'],
            'currency' => $s['currency'],
            'configured' => (bool) $s['setup_complete'],
            'version' => STACKCROFT_EB_VERSION,
            'paymentMode' => 'onsite',
            'depositPercent' => 25,
        ));
    }
    public static function secure_manage_page() {
        if (isset($_GET['scb_manage'])) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only display; booking access uses the secret token, and changes require POST nonce.
            nocache_headers();
            if (!headers_sent()) { header('Referrer-Policy: no-referrer'); }
        }
    }
    public static function shortcode() {
        // Assets and configuration are enqueued in wp_enqueue_scripts above.
        // Keep a defensive fallback for unusual templates that invoke a shortcode
        // before the normal frontend enqueue action.
        if (!wp_script_is('scb-public', 'enqueued')) { self::assets(); }
        $s = Stackcroft_Easy_Booking_Core::settings();
        $services = array_map(array('Stackcroft_Easy_Booking_Core', 'service_data'), array_values(array_filter(Stackcroft_Easy_Booking_Core::services(),static function($post){return Stackcroft_Easy_Booking_Free::service_allowed($post->ID);})));
        ob_start();
        if (!empty($_GET['scb_cancelled'])) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only display; booking access uses the secret token, and changes require POST nonce.
            echo '<div class="scb-public-notice">Your appointment has been cancelled.</div>';
        }
        $token = isset($_GET['scb_manage']) && is_string($_GET['scb_manage']) ? sanitize_text_field(wp_unslash($_GET['scb_manage'])) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only display; booking access uses the secret token, and changes require POST nonce.
        if ($token) {
            // The cancellation token grants access only to the associated appointment.
            if (!headers_sent()) { nocache_headers(); }
            $booking = Stackcroft_Easy_Booking_Bookings::find_by_token($token);
            echo '<div class="scb-booking-shell"><div class="scb-public-header"><span class="scb-wordmark">STACKCROFT SERVICE BOOKING</span><h2>Manage your appointment</h2></div>';
            if ($booking) {
                $start = (new DateTimeImmutable($booking->start_utc, new DateTimeZone('UTC')))->setTimezone(Stackcroft_Easy_Booking_Core::timezone());
                echo '<div class="scb-manage-details"><p><strong>Service:</strong> ' . esc_html($booking->service_name) . '</p><p><strong>When:</strong> ' . esc_html($start->format('l j F Y, H:i')) . ' (' . esc_html($s['timezone']) . ')</p><p><strong>Status:</strong> ' . esc_html(ucwords($booking->status)) . '</p><p><a class="scb-btn" href="' . esc_url(Stackcroft_Easy_Booking_Experience::ics_link($booking->id,$token)) . '">Download calendar event (.ics)</a></p></div>';
                if (Stackcroft_Easy_Booking_Bookings::can_cancel($booking)) {
                    echo '<form method="post" action="' . esc_url(admin_url('admin-post.php')) . '"><input type="hidden" name="action" value="stackcroft_sb_cancel"><input type="hidden" name="token" value="' . esc_attr($token) . '">';
                    wp_nonce_field('scb_cancel_' . $booking->id);
                    echo '<button class="scb-btn scb-btn-danger" type="submit">Cancel my appointment</button></form>';
                } else { echo '<p class="scb-muted">Online cancellation is no longer available for this booking. Please contact the business if you need help.</p>'; }
            } else { echo '<p>We could not find an appointment for this link.</p>'; }
            echo '<p><a href="' . esc_url(get_permalink()) . '">← Book another appointment</a></p></div>';
            return ob_get_clean();
        }
        echo '<div class="scb-booking-app">';
        echo '<div class="scb-public-header"><span class="scb-wordmark">ONLINE BOOKING</span><h2>' . esc_html($s['business_name']) . '</h2><p>Choose your service and a time that works for you.</p></div>';
        if (empty($s['setup_complete']) || empty($services)) {
            echo '<div class="scb-empty">Online booking is not available yet. Please check back soon.</div></div>';
            return ob_get_clean();
        }
        $payment = array('mode'=>'onsite');
        echo '<div class="scb-public-progress"><span class="is-current">1. Service</span><span>2. Date & time</span><span>3. Your details</span></div>';
        echo '<section data-scb-step="1" class="scb-step is-current"><h3>Select a service</h3>';
        echo '<div class="scb-runtime-message" role="status">Loading the booking form… If this stays visible, refresh the page. If it still does not work, ask the site owner to check JavaScript loading.</div>';
        echo '<noscript><div class="scb-runtime-noscript">JavaScript is required to book an appointment. Please enable JavaScript in your browser.</div></noscript>';
        echo '<div class="scb-payment-note">Payment is arranged directly with the business.</div>';
        echo '<div class="scb-public-services">';
        foreach ($services as $service) {
            $price = $service['price'] !== '' ? $s['currency'] . ' ' . number_format((float)$service['price'],2) : 'Price on request';
            $unpriced = false;
            $price .= ' · Book only / pay at venue';
            echo '<button type="button" class="scb-service-choice" data-id="' . esc_attr($service['id']) . '"' . ($unpriced ? ' disabled' : '') . '><span><strong>' . esc_html($service['name']) . '</strong><small>' . esc_html($service['duration']) . ' minutes · ' . esc_html($price) . '</small></span><span class="scb-circle">→</span></button>';
        }
        echo '</div></section>';
        echo '<section data-scb-step="2" class="scb-step" hidden><button type="button" class="scb-text-back" data-scb-back="1">← Services</button><h3>Choose a date and time</h3><div class="scb-staff-row" hidden><select class="scb-staff-select" aria-label="Business calendar"></select></div><div class="scb-date-row"><label>Select date<input class="scb-date-input" type="date" required></label><span class="scb-timezone">Timezone: ' . esc_html($s['timezone']) . '</span></div><div class="scb-slots-message" aria-live="polite">Choose a date to see available times.</div><div class="scb-slot-grid"></div></section>';
        echo '<section data-scb-step="3" class="scb-step" hidden><button type="button" class="scb-text-back" data-scb-back="2">← Date & time</button><h3>Almost done</h3><div class="scb-booking-summary"></div><form class="scb-customer-form">';
        echo '<div class="scb-form-row"><label>Your name <span>*</span><input name="name" maxlength="190" autocomplete="name" required></label><label>Email address <span>*</span><input name="email" type="email" autocomplete="email" maxlength="190" required></label></div>';
        echo '<label>Phone number (optional)<input name="phone" type="tel" maxlength="80" autocomplete="tel"></label><div class="scb-industry-fields"></div>';
        echo '<div class="scb-honey" aria-hidden="true"><label>Website<input type="text" name="website" tabindex="-1" autocomplete="off"></label></div>';
        $privacy = get_privacy_policy_url();
        echo '<label class="scb-consent"><input type="checkbox" required><span>I understand my details will be used to manage this appointment.';
        if ($privacy) { echo ' <a href="' . esc_url($privacy) . '" target="_blank" rel="noopener noreferrer">Privacy policy</a>'; }
        echo '</span></label>';
        echo '<div class="scb-form-error" role="alert" aria-live="assertive" hidden></div><button class="scb-btn scb-submit" type="submit">' . 'Confirm appointment' . ' <span>→</span></button></form></section>';
        echo '<section data-scb-step="4" class="scb-step" hidden><div class="scb-confirmation-icon">✓</div><h3>Appointment confirmed!</h3><p class="scb-confirmation-copy">Your appointment is booked. Your confirmation details are shown below.</p><div class="scb-confirmation-summary"></div><p class="scb-muted">If email confirmations are enabled, we will also send a message to your inbox.</p><button class="scb-btn scb-restart" type="button">Book another appointment</button></section>';
        echo '</div>';
        return ob_get_clean();
    }
    public static function register_exporter($exporters) {
        $exporters['scb-bookings'] = array('exporter_friendly_name' => 'Stackcroft booking history', 'callback' => array(__CLASS__, 'export_data'));
        return $exporters;
    }
    public static function register_eraser($erasers) {
        $erasers['scb-bookings'] = array('eraser_friendly_name' => 'Stackcroft booking customer details', 'callback' => array(__CLASS__, 'erase_data'));
        return $erasers;
    }
    public static function export_data($email, $page = 1) {
        global $wpdb;
        $table = Stackcroft_Easy_Booking_Core::table();
        $per_page = 25;
        $rows = $wpdb->get_results($wpdb->prepare("SELECT * FROM %i WHERE customer_email = %s ORDER BY id ASC LIMIT %d OFFSET %d", $table, $email, $per_page, ($page - 1) * $per_page));
        $items = array();
        foreach ($rows as $b) {
            $details = json_decode($b->booking_details, true);
            $data = array(
                array('name'=>'Customer name', 'value'=>$b->customer_name),
                array('name'=>'Customer email', 'value'=>$b->customer_email),
                array('name'=>'Customer phone', 'value'=>$b->customer_phone),
                array('name'=>'Service', 'value'=>$b->service_name),
                array('name'=>'Start (UTC)', 'value'=>$b->start_utc),
                array('name'=>'Status', 'value'=>$b->status),
                array('name'=>'Optional follow-up consent', 'value'=>!empty($b->followup_consent)?'Yes':'No'),
                array('name'=>'Additional details', 'value'=>is_array($details) ? wp_json_encode($details) : ''),
            );
            $items[] = array('group_id'=>'scb-bookings', 'group_label'=>'Booking history', 'item_id'=>'booking-' . $b->id, 'data'=>$data);
        }
        return array('data'=>$items, 'done'=>count($rows) < $per_page);
    }
    public static function erase_data($email, $page = 1) {
        global $wpdb;
        $table = Stackcroft_Easy_Booking_Core::table();
        // Always operate on the first page because anonymised rows no longer match the email.
        $rows = $wpdb->get_results($wpdb->prepare("SELECT id FROM %i WHERE customer_email = %s ORDER BY id ASC LIMIT 25", $table, $email));
        $removed = false;
        foreach ($rows as $row) {
            $ok = $wpdb->update($table, array(
                'customer_name'=>'Erased customer', 'customer_email'=>'', 'customer_phone'=>'',
                'booking_details'=>'{}', 'cancel_token_hash'=>'', 'followup_consent'=>0,
            ), array('id'=>$row->id));
            if ($ok !== false) { $removed = true; }
        }
        return array('items_removed'=>$removed, 'items_retained'=>false,
            'messages'=>array(), 'done'=>count($rows) < 25);
    }
}
