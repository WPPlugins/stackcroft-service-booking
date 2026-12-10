<?php
if (!defined('ABSPATH')) { exit; }
/** Basic business calendar, manual appointments and private ICS. */
final class Stackcroft_Easy_Booking_Experience {
    public static function init() {
        add_action('admin_menu', array(__CLASS__, 'menu'), 12);
        add_action('admin_post_stackcroft_sb_manual_booking', array(__CLASS__, 'save_manual_booking'));
        add_action('admin_post_stackcroft_sb_calendar_ics', array(__CLASS__, 'download_ics'));
        add_action('admin_post_nopriv_stackcroft_sb_calendar_ics', array(__CLASS__, 'download_ics'));
        // Previously sent customer calendar links remain valid.
        add_action('admin_post_scb_calendar_ics', array(__CLASS__, 'download_ics'));
        add_action('admin_post_nopriv_scb_calendar_ics', array(__CLASS__, 'download_ics'));
        add_action('admin_enqueue_scripts', array(__CLASS__, 'assets'));
        add_filter('wp_privacy_personal_data_exporters', array(__CLASS__, 'privacy_exporters'));
        add_filter('wp_privacy_personal_data_erasers', array(__CLASS__, 'privacy_erasers'));
    }
    public static function menu() {
        add_submenu_page('scb-dashboard', 'Weekly Calendar', 'Weekly Calendar', 'manage_options', 'scb-pro-calendar', array(__CLASS__, 'calendar_page'));
        add_submenu_page('scb-dashboard', 'Add Booking', 'Add Booking', 'manage_options', 'scb-pro-manual', array(__CLASS__, 'manual_page'));
    }
    public static function assets($hook) {
        if (strpos((string)$hook, 'scb-pro-manual') === false) { return; }
        wp_enqueue_script('scb-experience', STACKCROFT_EB_URL . 'assets/js/experience.js', array(), STACKCROFT_EB_VERSION, true);
        wp_localize_script('scb-experience', 'SCB_MANUAL', array('availability' => rest_url('stackcroft-sb/v1/availability')));
    }
    private static function permission() {
        if (!Stackcroft_Easy_Booking_Workspace::can_manage()) { wp_die('You are not permitted to view this information.', 'Forbidden', array('response'=>403)); }
    }
    private static function check($action) {
        self::permission();
        check_admin_referer($action);
    }
    private static function wrap($title, $subtitle='') {
        self::permission();
        echo '<div class="wrap scb-admin scb-experience"><div class="scb-topbar"><div class="scb-brand"><img class="scb-brand-logo" src="' . esc_url(STACKCROFT_EB_URL . 'assets/brand/logo.png') . '" alt="Stackcroft" width="48" height="48"><div><span class="scb-eyebrow">STACKCROFT</span><strong>Service Booking</strong></div></div><span class="scb-release">FREE · ' . esc_html(STACKCROFT_EB_VERSION) . '</span></div>';
        echo '<div class="scb-page-head"><h1>'.esc_html($title).'</h1><p>'.esc_html($subtitle).'</p></div>';
    }
    private static function finish() { echo '</div>'; }
    private static function local($date) {
        return (new DateTimeImmutable($date, new DateTimeZone('UTC')))->setTimezone(Stackcroft_Easy_Booking_Core::timezone());
    }
    public static function calendar_page() {
        self::wrap('Weekly Calendar', 'A clear, printable-by-browser overview of all scheduled work. Times use your business timezone.');
        $tz = Stackcroft_Easy_Booking_Core::timezone();
        $current = isset($_GET['week']) ? sanitize_text_field(wp_unslash($_GET['week'])) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only display in permission-checked admin view.
        $start = DateTimeImmutable::createFromFormat('!Y-m-d', $current, $tz);
        if (!$start || $start->format('Y-m-d') !== $current) { $start = new DateTimeImmutable('today', $tz); }
        $start = $start->modify('monday this week');
        $next = $start->modify('+7 days');
        $end = $next->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d H:i:s');
        $start_utc = $start->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d H:i:s');
        global $wpdb;
        $table = Stackcroft_Easy_Booking_Core::table();
        $rows = $wpdb->get_results($wpdb->prepare("SELECT * FROM %i WHERE start_utc >= %s AND start_utc < %s ORDER BY start_utc ASC LIMIT 1000", $table, $start_utc, $end));
        $groups = array(); $counts = array('confirmed'=>0, 'completed'=>0, 'cancelled'=>0, 'no_show'=>0);
        foreach ((array)$rows as $booking) {
            $local = self::local($booking->start_utc);
            $key = $local->format('Y-m-d');
            if (!isset($groups[$key])) { $groups[$key] = array(); }
            $groups[$key][] = array('booking'=>$booking,'local'=>$local);
            if (isset($counts[$booking->status])) { $counts[$booking->status]++; }
        }
        echo '<div class="scb-panel scb-week-toolbar"><div><strong>'.esc_html($start->format('j M')).' – '.esc_html($start->modify('+6 days')->format('j M Y')).'</strong><p>'.esc_html(Stackcroft_Easy_Booking_Core::settings()['timezone']).'</p></div><nav><a class="button" href="'.esc_url(Stackcroft_Easy_Booking_Workspace::nav('admin.php?page=scb-pro-calendar&week='.$start->modify('-7 days')->format('Y-m-d'))).'">← Previous</a> <a class="button" href="'.esc_url(Stackcroft_Easy_Booking_Workspace::nav('admin.php?page=scb-pro-calendar')).'">Today</a> <a class="button" href="'.esc_url(Stackcroft_Easy_Booking_Workspace::nav('admin.php?page=scb-pro-calendar&week='.$next->format('Y-m-d'))).'">Next →</a> <a class="button button-primary" href="'.esc_url(Stackcroft_Easy_Booking_Workspace::nav('admin.php?page=scb-pro-manual')).'">+ Add booking</a></nav></div>';
        echo '<div class="scb-week-summary"><span>Confirmed <strong>'.(int)$counts['confirmed'].'</strong></span><span>Completed <strong>'.(int)$counts['completed'].'</strong></span><span>Cancelled <strong>'.(int)$counts['cancelled'].'</strong></span><span>No-show <strong>'.(int)$counts['no_show'].'</strong></span></div>';
        echo '<div class="scb-week-board">';
        for ($i=0; $i<7; $i++) {
            $day = $start->modify('+'.$i.' days'); $key = $day->format('Y-m-d');
            echo '<section class="scb-week-day"><div class="scb-week-day-head"><strong>'.esc_html($day->format('D')).'</strong><span>'.esc_html($day->format('j M')).'</span><small>'.count($groups[$key]??array()).' appointments</small></div>';
            if (empty($groups[$key])) { echo '<p class="scb-week-empty">No bookings</p>'; }
            foreach (($groups[$key]??array()) as $item) {
                $b = $item['booking']; $when = $item['local'];
                echo '<article class="scb-week-appointment scb-week-'.esc_attr(sanitize_html_class($b->status)).'"><time>'.esc_html($when->format('H:i')).'</time><strong>'.esc_html($b->service_name).'</strong><span>'.esc_html($b->customer_name).'</span>';
                $staff = null;
                if ($staff) { echo '<small>'.esc_html($staff->name).'</small>'; }
                echo '<em>'.esc_html(str_replace('_',' ',ucfirst($b->status))).'</em>';
                echo '</article>';
            }
            echo '</section>';
        }
        echo '</div>'; self::finish();
    }
    public static function manual_page() {
        self::wrap('Add a Booking', 'Take bookings by phone or in person. The same availability checks protect your calendar.');
        $id = isset($_GET['service_id']) ? absint($_GET['service_id']) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only display in permission-checked admin view.
        $services = array_values(array_filter(Stackcroft_Easy_Booking_Core::services(),static function($post){return Stackcroft_Easy_Booking_Free::service_allowed($post->ID);}));
        $service = $id ? get_post($id) : null;
        if (!$service || $service->post_type !== 'scb_service' || $service->post_status !== 'publish') { $service = null; $id = 0; }
        echo '<div class="scb-panel"><form method="get" action="'.esc_url(Stackcroft_Easy_Booking_Workspace::nav('admin.php')).'" class="scb-pro-inline scb-experience-toolbar">' . wp_kses(Stackcroft_Easy_Booking_Workspace::view_field('scb-pro-manual'), array('input'=>array('type'=>true,'name'=>true,'value'=>true))) . '<label class="scb-toolbar-field"><span>Choose a service</span><select name="service_id" class="scb-input" required><option value="">Select a service</option>';
        foreach ($services as $item) { echo '<option value="'.(int)$item->ID.'" '.selected($id,$item->ID,false).'>'.esc_html($item->post_title).'</option>'; }
        echo '</select></label><button type="submit" class="button button-primary">Continue</button></form></div>';
        if (!$service) { echo '<div class="scb-panel"><p>Select a service to load the correct industry questions and calendar availability.</p></div>'; self::finish(); return; }
        $preset = Stackcroft_Easy_Booking_Presets::get(get_post_meta($id,'_scb_preset_industry',true));
        $members = array();
        $error_code = isset($_GET['scb_error']) ? sanitize_key(wp_unslash($_GET['scb_error'])) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only display in permission-checked admin view.
        if ($error_code) { echo '<div class="notice notice-error"><p>Booking not created: '.esc_html(str_replace('_',' ',$error_code)).'. Choose another free slot and verify the details.</p></div>'; }
        if (!empty($_GET['scb_created'])) { echo '<div class="notice notice-success"><p>Booking confirmed. Customer and business notifications follow the current email settings.</p></div>'; } // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only display in permission-checked admin view.
        echo '<div class="scb-panel scb-manual-card"><form method="post" action="'.esc_url(Stackcroft_Easy_Booking_Workspace::nav('admin-post.php')).'" class="scb-pro-form"><input type="hidden" name="action" value="stackcroft_sb_manual_booking"><input type="hidden" name="service_id" value="'.(int)$id.'">';
        wp_nonce_field('stackcroft_sb_manual_booking');
        echo '<h2>1. Appointment</h2><div class="scb-form-grid"><label hidden>Calendar<select class="scb-input scb-manual-staff" name="staff_id"><option value="0">Business</option>';
        foreach ($members as $person) { if ((int)$person->id>0) { echo '<option value="'.(int)$person->id.'">'.esc_html($person->name).'</option>'; } }
        echo '</select></label><label>Date<input class="scb-input scb-manual-date" type="date" name="date" min="'.esc_attr(wp_date('Y-m-d')).'" required></label></div>';
        echo '<label class="scb-field">Time<select class="scb-input scb-manual-time" name="time" required><option value="">Choose date first</option></select><small class="scb-manual-status" role="status" aria-live="polite"></small></label>';
        echo '<h2>2. Customer</h2><div class="scb-form-grid"><label>Name<input class="scb-input" name="name" maxlength="190" required></label><label>Email<input class="scb-input" name="email" type="email" maxlength="190" required></label></div><label class="scb-field">Phone (optional)<input class="scb-input" name="phone" maxlength="80"></label>';
        if ($preset && !empty($preset['fields'])) {
            echo '<h2>3. '.esc_html($preset['name']).' details</h2><div class="scb-form-grid">';
            foreach ($preset['fields'] as $field) {
                $key = $field['key']; $required = !empty($field['required']);
                echo '<label>'.esc_html($field['label']).($required?' *':'');
                if ($field['type']==='select') {
                    echo '<select class="scb-input" name="details['.esc_attr($key).']" '.($required?'required':'').'><option value="">Choose...</option>';
                    foreach ($field['options'] as $opt) { echo '<option value="'.esc_attr($opt).'">'.esc_html($opt).'</option>'; }
                    echo '</select>';
                } elseif ($field['type']==='textarea') {
                    echo '<textarea class="scb-input" name="details['.esc_attr($key).']" rows="3" maxlength="1500" '.($required?'required':'').'></textarea>';
                } else { echo '<input class="scb-input" name="details['.esc_attr($key).']" maxlength="1500" '.($required?'required':'').'>'; }
                echo '</label>';
            }
            echo '</div>';
        }
        echo '<p><label class="scb-checkbox"><input name="consent" type="checkbox" value="1" required> I confirm the customer agreed to provide these details for this booking.</label></p>';
        echo '<button type="submit" class="button button-primary">Confirm booking</button><p class="scb-muted">No payment is taken. This creates a confirmed booking and may email the client.</p></form></div>';
        self::finish();
    }
    public static function save_manual_booking() {
        self::permission();
        check_admin_referer('stackcroft_sb_manual_booking');
        $id = isset($_POST['service_id']) ? absint($_POST['service_id']) : 0;
        $input = array(
            'service_id'=>$id,
            'staff_id'=>isset($_POST['staff_id'])?absint($_POST['staff_id']):0,
            'date'=>isset($_POST['date'])?sanitize_text_field(wp_unslash($_POST['date'])):'',
            'time'=>isset($_POST['time'])?sanitize_text_field(wp_unslash($_POST['time'])):'',
            'name'=>isset($_POST['name'])?sanitize_text_field(wp_unslash($_POST['name'])):'',
            'email'=>isset($_POST['email'])?sanitize_email(wp_unslash($_POST['email'])):'',
            'phone'=>isset($_POST['phone'])?sanitize_text_field(wp_unslash($_POST['phone'])):'',
            'details'=>isset($_POST['details']) && is_array($_POST['details']) ? array_map('sanitize_textarea_field', wp_unslash($_POST['details'])) : array(),
            'consent'=>!empty($_POST['consent']), 'website'=>'',
        );
        $result = Stackcroft_Easy_Booking_Bookings::book_internal($input, true);
        $query = array('page'=>'scb-pro-manual','service_id'=>$id);
        if (is_wp_error($result)) { $query['scb_error'] = sanitize_key($result->get_error_code()); }
        else { $query['scb_created'] = 1; }
        wp_safe_redirect(Stackcroft_Easy_Booking_Workspace::nav_query($query,Stackcroft_Easy_Booking_Workspace::nav('admin.php')));
        exit;
    }
    public static function ics_link($booking_id, $token='') {
        $args = array('action'=>'stackcroft_sb_calendar_ics');
        if ($token !== '') { $args['token'] = $token; }
        else { $args['booking_id'] = (int)$booking_id; }
        $url = add_query_arg($args,admin_url('admin-post.php'));
        return $token !== '' ? $url : wp_nonce_url($url, 'scb_calendar_ics_'.(int)$booking_id);
    }
    private static function ics_escape($v) {
        $v = str_replace(array('\\', ';', ','), array('\\\\','\\;','\\,'), (string)$v);
        return str_replace(array("\r\n", "\r", "\n"), '\\n', $v);
    }
    private static function ics_fold($line) {
        // RFC 5545 folds lines to 75 octets; preserve UTF-8 boundaries.
        $result = ''; $count = 0;
        foreach (preg_split('//u',$line,-1,PREG_SPLIT_NO_EMPTY) as $char) {
            $size=strlen($char);
            if ($count + $size > 73) { $result .= "\r\n "; $count=1; }
            $result.=$char; $count+=$size;
        }
        return $result;
    }
    public static function ics_content($booking) {
        $business = Stackcroft_Easy_Booking_Core::settings()['business_name'];
        $end = new DateTimeImmutable($booking->end_utc, new DateTimeZone('UTC'));
        $duration = !empty($booking->service_minutes) ? (int)$booking->service_minutes : (int)get_post_meta((int)$booking->service_id,'_scb_duration',true);
        if ($duration >= 5 && $duration <= 1440) {
            $end = (new DateTimeImmutable($booking->start_utc, new DateTimeZone('UTC')))->modify('+'.$duration.' minutes');
        }
        $lines = array('BEGIN:VCALENDAR','VERSION:2.0','PRODID:-//Stackcroft//Service Booking//EN','CALSCALE:GREGORIAN','METHOD:PUBLISH','BEGIN:VEVENT',
            'UID:scb-'.(int)$booking->id.'@'.preg_replace('/[^a-z0-9.-]/i','',wp_parse_url(home_url('/'),PHP_URL_HOST)?:'local'),
            'DTSTAMP:'.gmdate('Ymd\THis\Z'),
            'DTSTART:'.gmdate('Ymd\THis\Z',strtotime($booking->start_utc.' UTC')),
            'DTEND:'.$end->format('Ymd\THis\Z'),
            'SUMMARY:'.self::ics_escape($booking->service_name.' — '.$business),
            'DESCRIPTION:'.self::ics_escape('Appointment with '.$business.'. Booking #'.(int)$booking->id),
            'STATUS:'.($booking->status==='cancelled'?'CANCELLED':'CONFIRMED'),
            'END:VEVENT','END:VCALENDAR');
        return implode("\r\n",array_map(array(__CLASS__,'ics_fold'),$lines))."\r\n";
    }
    public static function download_ics() {
        $booking = null;
        $token = isset($_GET['token']) ? sanitize_text_field(wp_unslash($_GET['token'])) : '';
        if ($token !== '') { $booking = Stackcroft_Easy_Booking_Bookings::find_by_token($token); }
        else {
            self::permission();
            $id = isset($_GET['booking_id'])?absint($_GET['booking_id']):0;
            check_admin_referer('scb_calendar_ics_'.$id);
            if ($id) {
                global $wpdb;
                $booking = $wpdb->get_row($wpdb->prepare('SELECT * FROM %i WHERE id = %d', Stackcroft_Easy_Booking_Core::table(),$id));
            }
        }
        if (!$booking) { wp_die('Calendar event not found.', 'Not found', array('response'=>404)); }
        if (headers_sent()) { wp_die('Unable to download calendar file.', 'Download error', array('response'=>500)); }
        nocache_headers();
        header('Content-Type: text/calendar; charset=utf-8');
        header('Content-Disposition: attachment; filename="appointment-'.(int)$booking->id.'.ics"');
        header('X-Content-Type-Options: nosniff');
        // Calendar format requires CRLF and literal text; ics_content escapes RFC 5545 values.
        echo self::ics_content($booking); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Not HTML; escaped calendar payload.
        exit;
    }
    private static function customer_hash($email) { return hash('sha256',strtolower(trim($email))); }
    public static function privacy_exporters($items) {
        $items['scb-customer-notes'] = array('exporter_friendly_name'=>'Service Booking private customer notes', 'callback'=>array(__CLASS__,'privacy_export'));
        return $items;
    }
    public static function privacy_erasers($items) {
        $items['scb-customer-notes'] = array('eraser_friendly_name'=>'Service Booking private customer notes', 'callback'=>array(__CLASS__,'privacy_erase'));
        return $items;
    }
    public static function privacy_export($email,$page=1) {
        if ($page>1) {return array('data'=>array(),'done'=>true);}
        global $wpdb;
        $row = $wpdb->get_row($wpdb->prepare('SELECT * FROM %i WHERE customer_hash = %s', Stackcroft_Easy_Booking_Core::customer_notes_table(),self::customer_hash($email)));
        if (!$row) {return array('data'=>array(),'done'=>true);}
        return array('data'=>array(array('group_id'=>'scb-customer-notes','group_label'=>'Customer notes','item_id'=>'customer-notes-'.self::customer_hash($email),'data'=>array(array('name'=>'Private notes','value'=>$row->note),array('name'=>'Tags','value'=>$row->tags)))),'done'=>true);
    }
    public static function privacy_erase($email,$page=1) {
        global $wpdb;
        $deleted = $wpdb->delete(Stackcroft_Easy_Booking_Core::customer_notes_table(),array('customer_hash'=>self::customer_hash($email)),array('%s'));
        return array('items_removed'=>(bool)$deleted,'items_retained'=>false,'messages'=>array(),'done'=>true);
    }
}
