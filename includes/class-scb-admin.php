<?php
if (!defined('ABSPATH')) { exit; }

final class Stackcroft_Easy_Booking_Admin {
    public static function init() {
        add_action('admin_menu', array(__CLASS__, 'menu'));
        add_action('admin_menu', array(__CLASS__, 'sort_menu'), 99);
        add_action('admin_enqueue_scripts', array(__CLASS__, 'assets'));
        add_action('admin_notices', array(__CLASS__, 'setup_notice'));
        add_action('admin_post_stackcroft_sb_complete_setup', array(__CLASS__, 'complete_setup'));
        add_action('admin_post_stackcroft_sb_save_settings', array(__CLASS__, 'save_settings'));
        add_action('admin_post_stackcroft_sb_import_preset', array(__CLASS__, 'import_preset'));
        add_action('admin_post_stackcroft_sb_save_service', array(__CLASS__, 'save_service'));
        add_action('admin_post_stackcroft_sb_bulk_services', array(__CLASS__, 'bulk_services'));
        add_action('admin_post_stackcroft_sb_change_status', array(__CLASS__, 'change_status'));
        add_action('admin_post_stackcroft_sb_export_csv', array(__CLASS__, 'export_csv'));
    }
    public static function menu() {
        add_menu_page('Service Booking', 'Service Booking', 'manage_options', 'scb-dashboard', array(__CLASS__, 'dashboard'), STACKCROFT_EB_URL . 'assets/brand/menu.png', 26);
        add_submenu_page('scb-dashboard', 'Dashboard', 'Dashboard', 'manage_options', 'scb-dashboard', array(__CLASS__, 'dashboard'));
        add_submenu_page('scb-dashboard', 'Setup Wizard', 'Setup Wizard', 'manage_options', 'scb-setup', array(__CLASS__, 'wizard'));
        add_submenu_page('scb-dashboard', 'Bookings', 'Bookings', 'manage_options', 'scb-bookings', array(__CLASS__, 'bookings'));
        add_submenu_page('scb-dashboard', 'Services', 'Services', 'manage_options', 'scb-services', array(__CLASS__, 'services'));
        add_submenu_page('scb-dashboard', 'Industry Templates', 'Industry Templates', 'manage_options', 'scb-templates', array(__CLASS__, 'templates'));
        add_submenu_page('scb-dashboard', 'Settings', 'Settings', 'manage_options', 'scb-settings', array(__CLASS__, 'settings'));
    }
    public static function sort_menu() {
        global $submenu;
        if (empty($submenu['scb-dashboard']) || !is_array($submenu['scb-dashboard'])) { return; }
        $order = array('scb-dashboard','scb-pro-calendar','scb-bookings','scb-pro-manual','scb-services','scb-templates','scb-settings','scb-setup');
        $items = $submenu['scb-dashboard'];
        $sorted = array();
        foreach ($order as $slug) {
            foreach ($items as $index => $item) {
                if (isset($item[2]) && $item[2] === $slug) { $sorted[] = $item; unset($items[$index]); }
            }
        }
        $submenu['scb-dashboard'] = array_merge($sorted, array_values($items));
    }
    public static function assets($hook) {
        if (strpos((string)$hook, 'scb-') === false) { return; }
        wp_enqueue_style('scb-admin', STACKCROFT_EB_URL . 'assets/css/admin.css', array(), STACKCROFT_EB_VERSION);
        wp_enqueue_script('scb-admin', STACKCROFT_EB_URL . 'assets/js/admin.js', array(), STACKCROFT_EB_VERSION, true);
        wp_localize_script('scb-admin', 'SCB_ADMIN', array('presets' => Stackcroft_Easy_Booking_Presets::all()));
    }
    private static function require_admin($action) {
        if (!Stackcroft_Easy_Booking_Workspace::can_manage()) { wp_die('Not permitted.', '', array('response' => 403)); }
        check_admin_referer($action);
    }
    private static function redirect($page, $message = '') {
        $url = Stackcroft_Easy_Booking_Workspace::nav('admin.php?page=' . $page);
        if ($message) { $url = add_query_arg('scb_notice', $message, $url); }
        wp_safe_redirect($url, 303);
        exit;
    }
    public static function setup_notice() {
        if (!current_user_can('manage_options') || wp_doing_ajax()) { return; }
        $screen = get_current_screen();
        if (!$screen || $screen->id !== 'toplevel_page_scb-dashboard') { return; }
        $s = Stackcroft_Easy_Booking_Core::settings();
        if (empty($s['setup_complete'])) {
            echo '<div class="notice notice-info"><p><strong>Stackcroft Service Booking:</strong> Ready to create your booking page? <a href="' . esc_url(Stackcroft_Easy_Booking_Workspace::nav('admin.php?page=scb-setup')) . '">Start the Setup Wizard</a>.</p></div>';
        }
    }
    private static function start($title, $subtitle = '') {
        echo '<div class="wrap scb-admin"><div class="scb-topbar"><div class="scb-brand"><img class="scb-brand-logo" src="' . esc_url(STACKCROFT_EB_URL . 'assets/brand/logo.png') . '" alt="Stackcroft" width="48" height="48"><div><span class="scb-eyebrow">STACKCROFT</span><strong>Service Booking</strong></div></div><span class="scb-release">FREE · ' . esc_html(STACKCROFT_EB_VERSION) . '</span></div>';
        echo '<div class="scb-page-head"><h1>' . esc_html($title) . '</h1>';
        if ($subtitle) { echo '<p>' . esc_html($subtitle) . '</p>'; }
        echo '</div>';
        if (!empty($_GET['scb_notice'])) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only display or filter; writes use separate nonce-protected handlers.
            $messages = array('saved' => 'Saved successfully.', 'imported' => 'Template added. Existing services and bookings were preserved.', 'replaced' => 'Template replaced. Other active services are now inactive. Existing bookings and customers were preserved.', 'import_failed' => 'Import could not be completed. Check Services for active services and newly created drafts before retrying.', 'import_confirm' => 'Choose an import mode and confirm replacement before continuing.', 'bulk_invalid' => 'Select services and an action. Permanent deletion requires confirmation.', 'bulk_busy' => 'The booking system is busy. No bulk changes were made. Please retry.', 'updated' => 'Booking updated.', 'error' => 'We could not complete that request.');
            $key = sanitize_key(wp_unslash($_GET['scb_notice'])); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only display or filter; writes use separate nonce-protected handlers.
            if (isset($messages[$key])) { echo '<div class="scb-alert">' . esc_html($messages[$key]) . '</div>'; }
        }
    }
    private static function end() { echo '</div>'; }
    private static function tz_select($current) {
        echo '<select name="timezone" class="scb-input">';
        if ($current !== 'UTC' && !in_array($current, timezone_identifiers_list(), true)) {
            echo '<option value="' . esc_attr($current) . '" selected>' . esc_html($current) . '</option>';
        }
        foreach (timezone_identifiers_list() as $zone) {
            echo '<option value="' . esc_attr($zone) . '" ' . selected($current, $zone, false) . '>' . esc_html(str_replace('_', ' ', $zone)) . '</option>';
        }
        echo '</select>';
    }
    private static function preset_visual($preset) {
        $category = strtolower((string)($preset['category'] ?? ''));
        $name = strtolower((string)($preset['name'] ?? ''));
        $name = preg_replace('/ pro$/', '', $name);
        $categories = array(
            'automotive' => array('accent' => 'automotive', 'tag' => 'Automotive', 'icon' => 'car'),
            'beauty' => array('accent' => 'beauty', 'tag' => 'Beauty', 'icon' => 'scissors'),
            'wellness' => array('accent' => 'wellness', 'tag' => 'Wellness', 'icon' => 'lotus'),
            'fitness' => array('accent' => 'fitness', 'tag' => 'Fitness', 'icon' => 'fitness'),
            'professional' => array('accent' => 'professional', 'tag' => 'Professional', 'icon' => 'briefcase'),
            'education' => array('accent' => 'education', 'tag' => 'Education', 'icon' => 'book'),
            'home services' => array('accent' => 'home', 'tag' => 'Home Services', 'icon' => 'home'),
            'home & pets' => array('accent' => 'home', 'tag' => 'Home & Pets', 'icon' => 'paw'),
            'creative' => array('accent' => 'creative', 'tag' => 'Creative', 'icon' => 'camera'),
            'technology' => array('accent' => 'creative', 'tag' => 'Technology', 'icon' => 'computer'),
        );
        $icons = array(
            'car detailing' => 'car',
            'auto repair garage' => 'wrench',
            'car wash' => 'wash',
            'tyre service' => 'wheel',
            'mobile mechanic' => 'wrench',
            'hair salon' => 'scissors',
            'barber shop' => 'barber',
            'nail salon' => 'nail',
            'lashes & brows' => 'eye',
            'beauty studio' => 'beauty',
            'massage therapist' => 'heart',
            'reiki practitioner' => 'sparkles',
            'spa therapist' => 'lotus',
            'personal trainer' => 'fitness',
            'yoga & pilates' => 'lotus',
            'life coach' => 'coach',
            'consultant' => 'briefcase',
            'private tutor' => 'book',
            'music teacher' => 'music',
            'cleaning service' => 'cleaning',
            'pet grooming' => 'paw',
            'home maintenance' => 'home',
            'photography studio' => 'camera',
            'computer repair' => 'computer',
        );
        $visual = $categories[$category] ?? array('accent' => 'default', 'tag' => 'Business', 'icon' => 'calendar');
        $visual['icon'] = $icons[$name] ?? $visual['icon'];
        return $visual;
    }
    private static function preset_visual_markup($preset) {
        $visual = self::preset_visual($preset);
        $icon_url = STACKCROFT_EB_URL . 'assets/icons/industry/' . $visual['icon'] . '.svg';
        return '<span class="scb-template-hero scb-template-hero--' . esc_attr($visual['accent']) . '"><span class="scb-template-hero-icon" aria-hidden="true"><img src="' . esc_url($icon_url) . '" alt="" width="30" height="30"></span><span class="scb-template-hero-label">' . esc_html($visual['tag']) . '</span></span>';
    }
    private static function weekdays($selected) {
        $days = array(1=>'Mon',2=>'Tue',3=>'Wed',4=>'Thu',5=>'Fri',6=>'Sat',7=>'Sun');
        echo '<input type="hidden" name="weekdays_present" value="1"><div class="scb-day-pills">';
        foreach ($days as $id => $name) {
            echo '<label><input type="checkbox" name="weekdays[]" value="' . esc_attr($id) . '" ' . checked(in_array($id, (array)$selected, true), true, false) . '><span>' . esc_html($name) . '</span></label>';
        }
        echo '</div>';
    }
    private static function import_options($active_count, $wizard = false) {
        echo '<div class="scb-import-options"><label class="scb-import-mode-label">Import mode<select class="scb-input" name="import_mode"><option value="add" selected>Add to existing services</option><option value="replace">Replace current services</option></select></label>';
        echo '<div class="scb-import-warning"><p>Replace makes other active services inactive (' . (int)$active_count . ' currently active). Existing bookings, customers and payments are preserved. Inactive services cannot receive new bookings or online rescheduling. ' . ($wizard ? 'Selected services will be published; review their prices.' : 'Imported drafts must be published before they can be booked.') . '</p><label class="scb-checkbox"><input type="checkbox" name="confirm_replace" value="1"><span>I confirm replacement.</span></label></div></div>';
    }
    private static function import_mode($input) {
        $mode = isset($input['import_mode']) && is_string($input['import_mode']) ? sanitize_key($input['import_mode']) : '';
        return in_array($mode,array('add','replace'),true) && ($mode !== 'replace' || (isset($input['confirm_replace']) && $input['confirm_replace'] === '1')) ? $mode : '';
    }
    public static function wizard() {
        self::start('Your booking system, ready in minutes', 'Choose a business template and we will prepare the services and booking page for you.');
        $s = Stackcroft_Easy_Booking_Core::settings();
        echo '<form id="scb-wizard" method="post" action="' . esc_url(Stackcroft_Easy_Booking_Workspace::nav('admin-post.php')) . '">';
        echo '<input type="hidden" name="action" value="stackcroft_sb_complete_setup">';
        wp_nonce_field('stackcroft_sb_complete_setup');
        echo '<div class="scb-wizard-tabs"><span class="is-active">1 · Business type</span><span>2 · Business</span><span>3 · Availability</span><span>4 · Services</span><span>5 · Launch</span></div>';
        echo '<div class="scb-panel scb-wizard-step is-active" data-step="0"><h2>What kind of business do you run?</h2><p>Pick a ready-to-use template. You can import other templates at any time.</p><label class="scb-field">Find an industry<input class="scb-input scb-template-search" type="search" placeholder="e.g. detailing, massage, salon"></label><div class="scb-template-grid">';
        foreach (Stackcroft_Easy_Booking_Presets::all() as $key => $p) {
            echo '<label class="scb-template-option"><input type="radio" name="industry" value="' . esc_attr($key) . '" ' . checked($key, $s['industry'], false) . '><span class="scb-template-body">' . wp_kses_post(self::preset_visual_markup($p)) . '<span class="scb-category">' . esc_html($p['category'] . (!empty($p['pro']) ? ' · PRO' : ' · BASIC')) . '</span><strong>' . esc_html($p['name']) . '</strong><small>' . esc_html($p['description']) . '</small></span></label>';
        }
        echo '</div></div>';
        echo '<div class="scb-panel scb-wizard-step" data-step="1"><h2>Tell us about your business</h2><p>We use these details in booking confirmations.</p><div class="scb-form-grid">';
        echo '<label>Business name<input class="scb-input" required name="business_name" value="' . esc_attr($s['business_name']) . '" maxlength="150"></label>';
        echo '<label>Notification email<input class="scb-input" required type="email" name="business_email" value="' . esc_attr($s['business_email']) . '"></label>';
        echo '<label>Currency<select class="scb-input" name="currency">';
        foreach (array('GBP'=>'GBP — Pound sterling','USD'=>'USD — US dollar','EUR'=>'EUR — Euro','PLN'=>'PLN — Polish złoty','AUD'=>'AUD — Australian dollar','CAD'=>'CAD — Canadian dollar') as $v => $label) { echo '<option value="' . esc_attr($v) . '" ' . selected($s['currency'], $v, false) . '>' . esc_html($label) . '</option>'; }
        echo '</select></label><label>Business timezone'; self::tz_select($s['timezone']); echo '</label></div></div>';
        echo '<div class="scb-panel scb-wizard-step" data-step="2"><h2>When are you open?</h2><p>We only show clients available appointments during these hours.</p><label class="scb-field-label">Working days</label>'; self::weekdays($s['weekdays']);
        echo '<div class="scb-form-grid scb-gap-top"><label>Opening time<input type="time" class="scb-input" name="open" value="' . esc_attr($s['open']) . '" required></label><label>Closing time<input type="time" class="scb-input" name="close" value="' . esc_attr($s['close']) . '" required></label></div></div>';
        echo '<div class="scb-panel scb-wizard-step" data-step="3"><h2>Your ready-made services</h2><p>We have preselected suitable services. Uncheck any you do not offer. You can edit their names, durations and prices later.</p><div id="scb-wizard-services" class="scb-service-checks"></div><div id="scb-wizard-pack-details"></div><div class="scb-hint">Prices are intentionally left unset; the public booking form will say “Price on request” until you enter yours.</div>';
        self::import_options(count(Stackcroft_Easy_Booking_Core::services()), true);
        echo '</div>';
        echo '<div class="scb-panel scb-wizard-step" data-step="4"><h2>Ready to launch?</h2><p>We will import the selected services, generate your booking page and activate the system.</p><div class="scb-launch-list"><p>✓ Your business settings</p><p>✓ Ready-to-edit services and industry-specific questions</p><p>✓ A responsive booking form with live availability</p><p>✓ Email confirmations and a bookings dashboard</p></div><div class="scb-hint">You can re-open this wizard later. Existing bookings will not be deleted.</div></div>';
        echo '<div class="scb-wizard-footer"><button type="button" class="button" id="scb-prev" disabled>Back</button><span id="scb-step-label">Step 1 of 5</span><button type="button" class="button button-primary scb-primary" id="scb-next">Continue</button><button type="submit" class="button button-primary scb-primary" id="scb-finish" hidden>Launch My Booking Page</button></div></form>';
        self::end();
    }
    public static function complete_setup() {
        if (!Stackcroft_Easy_Booking_Workspace::can_manage()) { wp_die('Not permitted.', '', array('response' => 403)); }
        check_admin_referer('stackcroft_sb_complete_setup');
        $input = wp_unslash($_POST);
        $industry = isset($input['industry']) ? sanitize_key($input['industry']) : '';
        $preset = Stackcroft_Easy_Booking_Presets::get($industry);
        if (!$preset) { self::redirect('scb-setup', 'error'); }
        $selected = isset($input['selected_services']) && is_array($input['selected_services'])
            ? array_values(array_map('sanitize_key', $input['selected_services'])) : array();
        if (empty($selected) || empty($input['business_name']) || empty($input['business_email'])
            || !is_email($input['business_email']) || empty($input['weekdays'])) { self::redirect('scb-setup', 'error'); }
        if (empty($input['open']) || empty($input['close']) || $input['open'] >= $input['close']) { self::redirect('scb-setup', 'error'); }
        $valid_keys = array_column($preset['services'], 'key');
        $selected = array_values(array_intersect($selected, $valid_keys));
        if (!$selected) { self::redirect('scb-setup', 'error'); }
        $mode = self::import_mode($input);
        if (!$mode) { self::redirect('scb-setup','import_confirm'); }
        $result = Stackcroft_Easy_Booking_Presets::import($industry, $selected, false, false, $mode, $mode === 'replace');
        if (is_wp_error($result)) { self::redirect('scb-setup','import_failed'); }
        $s = Stackcroft_Easy_Booking_Core::save_settings($input, true);
        $s['booking_page_id'] = Stackcroft_Easy_Booking_Core::create_page();
        update_option(stackcroft_sb_option_name('settings'), $s);
        self::redirect('scb-dashboard', $mode === 'replace' ? 'replaced' : 'imported');
    }
    public static function dashboard() {
        global $wpdb;
        self::start('Booking overview', 'Everything you need to run your appointments in one place.');
        $s = Stackcroft_Easy_Booking_Core::settings();
        if (empty($s['setup_complete'])) {
            echo '<div class="scb-panel scb-hero"><h2>Start with a business template</h2><p>Choose your industry, confirm your services and publish your booking page in a few steps.</p><a class="button button-primary scb-primary" href="' . esc_url(Stackcroft_Easy_Booking_Workspace::nav('admin.php?page=scb-setup')) . '">Start Setup Wizard →</a></div>';
        } else {
            $booking_url = $s['booking_page_id'] ? get_permalink($s['booking_page_id']) : '';
            echo '<div class="scb-dashboard-actions"><a class="button button-primary scb-primary" href="' . esc_url($booking_url) . '" target="_blank" rel="noopener">View booking page ↗</a><a class="button" href="' . esc_url(Stackcroft_Easy_Booking_Workspace::nav('admin.php?page=scb-pro-manual')) . '">+ Add booking</a><a class="button" href="' . esc_url(Stackcroft_Easy_Booking_Workspace::nav('admin.php?page=scb-pro-calendar')) . '">Weekly calendar</a><a class="button" href="' . esc_url(Stackcroft_Easy_Booking_Workspace::nav('admin.php?page=scb-services')) . '">Manage services</a><a class="button" href="' . esc_url(Stackcroft_Easy_Booking_Workspace::nav('admin.php?page=scb-templates')) . '">Add industry pack</a></div>';
        }
        $table = Stackcroft_Easy_Booking_Core::table();
        $now = current_time('mysql', true);
        $count_all = (int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM %i", $table));
        $count_future = (int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM %i WHERE start_utc >= %s AND status = 'confirmed'", $table, $now));
        $count_done = (int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM %i WHERE status = 'completed'", $table));
        $count_cancel = (int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM %i WHERE status = 'cancelled'", $table));
        echo '<div class="scb-kpi-grid">';
        foreach (array('All bookings' => $count_all,'Upcoming' => $count_future,'Completed' => $count_done,'Cancelled' => $count_cancel) as $label=>$n) {
            echo '<div class="scb-kpi"><span>' . esc_html($label) . '</span><strong>' . esc_html($n) . '</strong></div>';
        }
        echo '</div>';
        $month = isset($_GET['month']) && is_string($_GET['month']) ? sanitize_text_field(wp_unslash($_GET['month'])) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only display or filter; writes use separate nonce-protected handlers.
        if (!preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $month)) { $month = (new DateTimeImmutable('now', Stackcroft_Easy_Booking_Core::timezone()))->format('Y-m'); }
        $month_date = DateTimeImmutable::createFromFormat('!Y-m-d', $month . '-01', Stackcroft_Easy_Booking_Core::timezone());
        if (!$month_date) { $month_date = new DateTimeImmutable('first day of this month', Stackcroft_Easy_Booking_Core::timezone()); }
        $next_month = $month_date->modify('first day of next month');
        $month_start = $month_date->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d H:i:s');
        $month_end = $next_month->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d H:i:s');
        $rows = $wpdb->get_results($wpdb->prepare("SELECT * FROM %i WHERE start_utc >= %s AND start_utc < %s ORDER BY start_utc ASC", $table, $month_start, $month_end));
        $by_date = array();
        foreach ((array) $rows as $b) {
            $d = (new DateTimeImmutable($b->start_utc, new DateTimeZone('UTC')))->setTimezone(Stackcroft_Easy_Booking_Core::timezone())->format('Y-m-d');
            if ($b->status !== 'cancelled') { $by_date[$d] = isset($by_date[$d]) ? $by_date[$d] + 1 : 1; }
        }
        $prev_url = Stackcroft_Easy_Booking_Workspace::nav_query(array('page'=>'scb-dashboard','month'=>$month_date->modify('-1 month')->format('Y-m')), Stackcroft_Easy_Booking_Workspace::nav('admin.php'));
        $next_url = Stackcroft_Easy_Booking_Workspace::nav_query(array('page'=>'scb-dashboard','month'=>$next_month->format('Y-m')), Stackcroft_Easy_Booking_Workspace::nav('admin.php'));
        echo '<div class="scb-panel"><div class="scb-calendar-head"><h2>' . esc_html($month_date->format('F Y')) . '</h2><div><a class="button" href="' . esc_url($prev_url) . '">←</a> <a class="button" href="' . esc_url($next_url) . '">→</a></div></div>';
        echo '<div class="scb-calendar-grid">';
        foreach (array('Mon','Tue','Wed','Thu','Fri','Sat','Sun') as $d) { echo '<div class="scb-calendar-label">' . esc_html($d) . '</div>'; }
        $offset = (int)$month_date->format('N') - 1;
        for ($i=0; $i<$offset; $i++) { echo '<div class="scb-calendar-blank"></div>'; }
        $days = (int)$month_date->format('t');
        for ($day=1; $day<=$days; $day++) {
            $date = $month_date->setDate((int)$month_date->format('Y'), (int)$month_date->format('m'), $day)->format('Y-m-d');
            $n = isset($by_date[$date]) ? $by_date[$date] : 0;
            echo '<div class="scb-calendar-day"><span>' . esc_html($day) . '</span>';
            if ($n) { echo '<a href="' . esc_url(Stackcroft_Easy_Booking_Workspace::nav('admin.php?page=scb-bookings&date=' . $date)) . '">' . esc_html($n) . ' booked</a>'; }
            echo '</div>';
        }
        echo '</div></div>';
        $upcoming = $wpdb->get_results($wpdb->prepare("SELECT * FROM %i WHERE start_utc >= %s AND status = 'confirmed' ORDER BY start_utc ASC LIMIT 8", $table, $now));
        echo '<div class="scb-panel"><h2>Next appointments</h2>'; self::booking_table($upcoming); echo '</div>';
        if (function_exists('stackcroft_sb_fs') && stackcroft_sb_fs()) { echo '<p><a class="button button-primary" href="'.esc_url(stackcroft_sb_fs()->get_upgrade_url()).'">Upgrade to Pro</a> <a class="button" href="'.esc_url(stackcroft_sb_fs()->get_trial_url()).'">Try Pro free for 7 days</a></p>'; }
        self::end();
    }
    private static function booking_table($rows) {
        if (!$rows) { echo '<p class="scb-muted">No bookings to display yet.</p>'; return; }
        echo '<div class="scb-table-wrap"><table class="widefat striped scb-table"><thead><tr><th>When</th><th>Customer</th><th>Service</th><th>Status</th><th>Actions</th></tr></thead><tbody>';
        foreach ($rows as $b) {
            $when = (new DateTimeImmutable($b->start_utc, new DateTimeZone('UTC')))->setTimezone(Stackcroft_Easy_Booking_Core::timezone());
            echo '<tr><td><strong>' . esc_html($when->format('d M Y')) . '</strong><br><span class="scb-muted">' . esc_html($when->format('H:i')) . '</span></td>';
            echo '<td>' . esc_html($b->customer_name) . '<br><a href="mailto:' . esc_attr($b->customer_email) . '">' . esc_html($b->customer_email) . '</a>';
            if ($b->customer_phone) { echo '<br><span class="scb-muted">' . esc_html($b->customer_phone) . '</span>'; }
            $details = json_decode($b->booking_details, true);
            if (is_array($details) && $details) { echo '<details class="scb-details"><summary>Client details</summary>'; foreach ($details as $k=>$v) { echo '<div><b>' . esc_html($k) . ':</b> ' . esc_html($v) . '</div>'; } echo '</details>'; }
            echo '</td><td>' . esc_html($b->service_name);
            if ($b->price_snapshot !== '') {
                echo '<br><span class="scb-muted">' . esc_html($b->currency . ' ' . $b->price_snapshot) . '</span>';
                if (!empty($b->wc_order_id)) {
                    $woo_order = function_exists('wc_get_order') ? wc_get_order((int)$b->wc_order_id) : false;
                    $order_url = !Stackcroft_Easy_Booking_Workspace::active() && $woo_order && method_exists($woo_order, 'get_edit_order_url') ? $woo_order->get_edit_order_url() : '';
                    echo '<br><span class="scb-muted">WooCommerce order #' . (int)$b->wc_order_id . '</span>';
                    if ($order_url) { echo ' <a href="' . esc_url($order_url) . '">View order</a>'; }
                    $balance = max(0,(float)$b->total_price - (float)$b->payment_amount);
                    echo '<br><span class="scb-muted">' . esc_html($b->currency . ' ' . number_format((float)$b->payment_amount,2) . ' online · ' . $b->currency . ' ' . number_format($balance,2) . ' balance at venue') . '</span>';
                    if ($b->status === 'pending_payment') { echo '<br><span class="scb-muted">Awaiting payment</span>'; }
                    if ($woo_order && $woo_order->get_meta('_scb_booking_needs_attention',true)) { echo '<br><strong style="color:#b91c1c">Payment review required</strong>'; }
                } else { echo '<br><span class="scb-muted">Payable on site</span>'; }
            }
            echo '</td><td><span class="scb-status scb-status-' . esc_attr($b->status) . '">' . esc_html(ucwords(str_replace('_',' ',$b->status))) . '</span></td><td>';
            if ($b->status === 'confirmed' && empty($b->wc_order_id)) {
                foreach (array('completed'=>'Complete','cancelled'=>'Cancel','no_show'=>'No-show') as $status=>$label) {
                    echo '<form class="scb-inline-form" method="post" action="' . esc_url(Stackcroft_Easy_Booking_Workspace::nav('admin-post.php')) . '"><input type="hidden" name="action" value="stackcroft_sb_change_status"><input type="hidden" name="booking_id" value="' . esc_attr($b->id) . '"><input type="hidden" name="status" value="' . esc_attr($status) . '">';
                    wp_nonce_field('scb_change_status_' . $b->id);
                    echo '<button type="submit" class="button button-small">' . esc_html($label) . '</button></form> ';
                }
            } else { echo '<span class="scb-muted">—</span>'; }
            echo '<br><a href="' . esc_url(Stackcroft_Easy_Booking_Experience::ics_link($b->id)) . '">Download .ics</a>';
            echo '</td></tr>';
        }
        echo '</tbody></table></div>';
    }
    public static function bookings() {
        global $wpdb;
        self::start('Bookings', 'Review clients, service details and appointment statuses.');
        echo '<p><a class="button button-primary" href="' . esc_url(Stackcroft_Easy_Booking_Workspace::nav('admin.php?page=scb-pro-manual')) . '">+ Add booking</a> <a class="button" href="' . esc_url(Stackcroft_Easy_Booking_Workspace::nav('admin.php?page=scb-pro-calendar')) . '">Weekly calendar</a>  <a class="button" href="' . esc_url(wp_nonce_url(Stackcroft_Easy_Booking_Workspace::nav('admin-post.php?action=stackcroft_sb_export_csv'), 'stackcroft_sb_export_csv')) . '">Export all bookings (CSV)</a></p>';
        $table = Stackcroft_Easy_Booking_Core::table();
        $page = isset($_GET['paged']) && is_string($_GET['paged']) ? max(1, absint($_GET['paged'])) : 1; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only display or filter; writes use separate nonce-protected handlers.
        $limit = 30; $offset = ($page - 1) * $limit;
        $status = isset($_GET['status']) && is_string($_GET['status']) ? sanitize_key(wp_unslash($_GET['status'])) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only display or filter; writes use separate nonce-protected handlers.
        $date = isset($_GET['date']) && is_string($_GET['date']) ? sanitize_text_field(wp_unslash($_GET['date'])) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only display or filter; writes use separate nonce-protected handlers.
        $status_filter = in_array($status, array('confirmed','completed','cancelled','no_show','pending_payment'), true) ? $status : '';
        $start_filter = ''; $end_filter = '';
        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) {
            try {
                $start = new DateTimeImmutable($date . ' 00:00:00', Stackcroft_Easy_Booking_Core::timezone());
                $end = $start->modify('+1 day');
                $start_filter = $start->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d H:i:s');
                $end_filter = $end->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d H:i:s');
            } catch (Exception $e) { /* Ignore invalid filter. */ }
        }
        $count = (int)$wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM %i WHERE (%s = '' OR status = %s) AND (%s = '' OR (start_utc >= %s AND start_utc < %s))", $table, $status_filter, $status_filter, $start_filter, $start_filter, $end_filter));
        $rows = $wpdb->get_results($wpdb->prepare("SELECT * FROM %i WHERE (%s = '' OR status = %s) AND (%s = '' OR (start_utc >= %s AND start_utc < %s)) ORDER BY start_utc DESC LIMIT %d OFFSET %d", $table, $status_filter, $status_filter, $start_filter, $start_filter, $end_filter, $limit, $offset));
        echo '<div class="scb-panel"><div class="scb-filter-row"><a class="button" href="' . esc_url(Stackcroft_Easy_Booking_Workspace::nav('admin.php?page=scb-bookings')) . '">All</a>';
        foreach (array('confirmed'=>'Confirmed','completed'=>'Completed','cancelled'=>'Cancelled','no_show'=>'No-show') as $k=>$label) {
            echo '<a class="button" href="' . esc_url(Stackcroft_Easy_Booking_Workspace::nav('admin.php?page=scb-bookings&status=' . $k)) . '">' . esc_html($label) . '</a>';
        }
        echo '</div>'; self::booking_table($rows);
        if ($count > $limit) { echo '<div class="scb-pagination">'; for ($i=1; $i<=ceil($count/$limit); $i++) {
            $url = Stackcroft_Easy_Booking_Workspace::nav_query(array('page'=>'scb-bookings','paged'=>$i,'status'=>$status,'date'=>$date),Stackcroft_Easy_Booking_Workspace::nav('admin.php'));
            echo '<a class="button ' . ($i === $page ? 'button-primary' : '') . '" href="' . esc_url($url) . '">' . esc_html($i) . '</a> ';
        } echo '</div>'; }
        echo '</div>'; self::end();
    }
    public static function change_status() {
        $id = isset($_POST['booking_id']) ? absint($_POST['booking_id']) : 0;
        if (!Stackcroft_Easy_Booking_Workspace::can_manage()) { wp_die('Not permitted.', '', array('response' => 403)); }
        check_admin_referer('scb_change_status_' . $id);
        $status = isset($_POST['status']) ? sanitize_key(wp_unslash($_POST['status'])) : '';
        if ($id && in_array($status, array('completed','cancelled','no_show'), true)) {
            global $wpdb;
            $data = array('status'=>$status);
            if ($status === 'completed') { $data['completed_utc'] = gmdate('Y-m-d H:i:s'); }
            $wpdb->update(Stackcroft_Easy_Booking_Core::table(), $data, array('id'=>$id,'status'=>'confirmed','wc_order_id'=>0));
        }
        self::redirect('scb-bookings', 'updated');
    }
    public static function services() {
        self::start('Services', 'Set accurate durations and prices before your customers book.');
        $edit_id = isset($_GET['edit']) && is_string($_GET['edit']) ? absint($_GET['edit']) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only display or filter; writes use separate nonce-protected handlers.
        $edit = $edit_id ? get_post($edit_id) : null;
        if (!$edit || $edit->post_type !== 'scb_service' || !in_array($edit->post_status, array('publish','draft'), true)) { $edit = null; $edit_id = 0; }
        $data = $edit ? Stackcroft_Easy_Booking_Core::service_data($edit) : array('name'=>'','duration'=>60,'price'=>'','industry'=>Stackcroft_Easy_Booking_Core::settings()['industry']);
        $services = Stackcroft_Easy_Booking_Core::services(true);
        $active_count = count(array_filter($services, static function($post) { return $post->post_status === 'publish'; }));
        global $wpdb;
        // Include every booking status and all historical references, not just upcoming appointments.
        $refs = $wpdb->get_col($wpdb->prepare('SELECT DISTINCT service_id FROM %i', Stackcroft_Easy_Booking_Core::table()));
        $references_known = empty($wpdb->last_error) && is_array($refs);
        $protected = $references_known ? array_fill_keys(array_map('intval', $refs), true) : array();
        if (isset($_GET['scb_bulk']) && is_string($_GET['scb_bulk']) && sanitize_text_field(wp_unslash($_GET['scb_bulk'])) === '1') { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only display or filter; writes use separate nonce-protected handlers.
            $count = static function($key) { return isset($_GET[$key]) && is_scalar($_GET[$key]) ? absint($_GET[$key]) : 0; }; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only display or filter; writes use separate nonce-protected handlers.
            echo '<div class="scb-alert" role="status">' . esc_html(sprintf('Bulk result: %d changed, %d permanently deleted, %d protected by booking history, %d already unchanged, %d failed or unavailable.', $count('scb_changed'), $count('scb_deleted'), $count('scb_protected'), $count('scb_unchanged'), $count('scb_failed'))) . '</div>';
        }
        echo '<div class="scb-split"><div class="scb-panel"><h2>Current services</h2><p class="scb-muted">' . esc_html(sprintf('%d total · %d active · %d inactive', count($services), $active_count, count($services)-$active_count)) . '</p>';
        echo '<form id="scb-bulk-services" method="post" action="' . esc_url(Stackcroft_Easy_Booking_Workspace::nav('admin-post.php')) . '"><input type="hidden" name="action" value="stackcroft_sb_bulk_services">';
        wp_nonce_field('stackcroft_sb_bulk_services');
        echo '<div class="scb-bulk-filters"><label class="scb-field">Search services<input class="scb-input" type="search" id="scb-service-search" placeholder="Name or industry"></label><label class="scb-field">Status<select class="scb-input" id="scb-service-filter"><option value="all">All services</option><option value="draft">Inactive only</option><option value="publish">Active only</option></select></label></div>';
        echo '<div class="scb-bulk-tools"><label class="scb-bulk-check"><input type="checkbox" id="scb-services-select-all"> Select all visible</label><button type="button" class="button" id="scb-services-select-inactive">Select inactive</button><button type="button" class="button" id="scb-services-clear">Clear selection</button><span id="scb-services-selection" role="status" aria-live="polite">0 selected</span></div>';
        echo '<div class="scb-bulk-actions"><label class="scb-field">Bulk actions<select class="scb-input" name="bulk_operation" required><option value="">Choose action</option><option value="publish">Activate selected</option><option value="draft">Deactivate selected</option><option value="delete">Delete selected permanently</option></select></label><button type="submit" class="button button-primary scb-primary">Apply</button></div>';
        echo '<div class="scb-bulk-confirm"><label class="scb-checkbox"><input type="checkbox" name="confirm_delete" value="1"> I confirm permanent deletion of selected services without booking history.</label><p>Services linked to any booking are never deleted. Deactivate them instead. Bookings, customers and payments are not removed.</p></div>';
        if (!$references_known) { echo '<p class="scb-alert">Booking history could not be checked. Deletion will be refused if the database check fails.</p>'; }
        echo '<div class="scb-service-list">';
        foreach ($services as $post) {
            $d = Stackcroft_Easy_Booking_Core::service_data($post);
            $preset = Stackcroft_Easy_Booking_Presets::get($d['industry']);
            $industry = $preset ? $preset['name'] : $d['industry'];
            $is_active = $post->post_status === 'publish';
            $has_history = isset($protected[(int)$post->ID]);
            echo '<div class="scb-service-row scb-bulk-service-row" data-status="' . esc_attr($post->post_status) . '" data-search="' . esc_attr($d['name'].' '.$industry) . '"><label class="scb-bulk-row-choice"><input type="checkbox" name="service_ids[]" value="' . esc_attr($post->ID) . '" aria-label="' . esc_attr('Select '.$d['name']) . '"><span><strong>' . esc_html($d['name']) . '</strong><small>' . esc_html($d['duration']) . ' min · ' . ($d['price'] === '' ? 'Price on request' : esc_html(Stackcroft_Easy_Booking_Core::settings()['currency'] . ' ' . $d['price'])) . ' · ' . esc_html($industry) . '</small><span class="scb-bulk-badges"><span class="scb-service-state ' . ($is_active ? 'is-active' : 'is-inactive') . '">' . ($is_active ? 'Active' : 'Inactive') . '</span>' . ($has_history ? '<span class="scb-history-badge">Booking history protected</span>' : '') . '</span></span></label><a class="button" href="' . esc_url(Stackcroft_Easy_Booking_Workspace::nav('admin.php?page=scb-services&edit=' . $post->ID)) . '">Edit</a></div>';
        }
        echo '<p id="scb-services-empty"' . ($services ? ' hidden' : '') . '>No matching services.</p></div></form></div><div class="scb-panel"><h2>' . ($edit ? 'Edit service' : 'Add a service') . '</h2>';
        echo '<form method="post" action="' . esc_url(Stackcroft_Easy_Booking_Workspace::nav('admin-post.php')) . '"><input type="hidden" name="action" value="stackcroft_sb_save_service"><input type="hidden" name="service_id" value="' . esc_attr($edit_id) . '">'; wp_nonce_field('stackcroft_sb_save_service');
        echo '<label class="scb-field">Service name<input class="scb-input" type="text" name="scb_service_name" maxlength="190" required value="' . esc_attr($data['name']) . '"></label>';
        echo '<label class="scb-field">Duration in minutes<input class="scb-input" type="number" name="duration" min="5" max="1440" required value="' . esc_attr($data['duration']) . '"></label>';
        echo '<label class="scb-field">Price (optional)<input class="scb-input" type="number" name="price" min="0" max="999999" step="0.01" value="' . esc_attr($data['price']) . '"><small>Leave blank for "Price on request".</small></label>';
        echo '<label class="scb-field">Industry pack<select class="scb-input" name="industry">';
        foreach (Stackcroft_Easy_Booking_Presets::all() as $k=>$p) { echo '<option value="' . esc_attr($k) . '" ' . selected($data['industry'], $k, false) . '>' . esc_html($p['name']) . '</option>'; }
        echo '</select><small>Controls which questions appear for this service.</small></label>';
        if ($edit && !Stackcroft_Easy_Booking_Free::service_allowed($edit->ID)) {
            echo '<p class="scb-alert">This service uses previous Pro settings. Choose a basic industry and explicitly enable booking without online payment to accept new appointments in Free. Original payment settings will be retained.</p><label class="scb-checkbox"><input type="checkbox" name="scb_free_convert" value="1"> Allow booking without online payment in Free</label>';
        }
        echo '<label class="scb-checkbox"><input type="checkbox" name="active" value="1" ' . checked(!$edit || $edit->post_status === 'publish', true, false) . '> Active — available for online booking</label>';
        echo '<button class="button button-primary scb-primary">Save service</button></form></div></div>';
        self::end();
    }
    public static function save_service() {
        if (!Stackcroft_Easy_Booking_Workspace::can_manage()) { wp_die('Not permitted.', '', array('response' => 403)); }
        check_admin_referer('stackcroft_sb_save_service');
        $id = isset($_POST['service_id']) ? absint($_POST['service_id']) : 0;
        $name = isset($_POST['scb_service_name']) && is_string($_POST['scb_service_name']) ? sanitize_text_field(wp_unslash($_POST['scb_service_name'])) : '';
        if (!isset($_POST['scb_service_name']) && isset($_POST['name']) && is_string($_POST['name'])) {
            $name = sanitize_text_field(wp_unslash($_POST['name']));
        }
        $duration = isset($_POST['duration']) && is_scalar($_POST['duration']) ? (int)sanitize_text_field(wp_unslash((string)$_POST['duration'])) : 60;
        $industry = isset($_POST['industry']) ? sanitize_key(wp_unslash($_POST['industry'])) : '';
        $raw_price = isset($_POST['price']) ? sanitize_text_field(wp_unslash($_POST['price'])) : '';
        $price = $raw_price === '' ? '' : (is_numeric($raw_price) && (float)$raw_price >= 0 && (float)$raw_price <= 999999 ? number_format((float)$raw_price,2,'.','') : '');
        if (!$name || (function_exists('mb_strlen') ? mb_strlen($name) : strlen($name)) > 190 || $duration < 5 || $duration > 1440 || !Stackcroft_Easy_Booking_Presets::get($industry)) { self::redirect('scb-services', 'error'); }
        if ($id) { $post = get_post($id); if (!$post || $post->post_type !== 'scb_service' || !in_array($post->post_status, array('publish','draft'), true)) { self::redirect('scb-services', 'error'); } }
        $payload = array('post_type'=>'scb_service','post_title'=>$name,'post_status'=>empty($_POST['active'])?'draft':'publish');
        if ($id) { $payload['ID'] = $id; }
        $saved = $id ? wp_update_post($payload, true) : wp_insert_post($payload, true);
        if (is_wp_error($saved) || !$saved) { self::redirect('scb-services', 'error'); }
        if (!empty($_POST['active'])) { delete_post_meta($saved, '_scb_retired_by_import'); }
        update_post_meta($saved, '_scb_duration', $duration);
        update_post_meta($saved, '_scb_price', $price);
        update_post_meta($saved, '_scb_preset_industry', $industry);
        if (!empty($_POST['scb_free_convert'])) { update_post_meta($saved,'_scb_free_booking_enabled',1); }
        self::redirect('scb-services', 'saved');
    }
    /** Apply a bulk action to explicit IDs only. Shared booking lock protects the history check. */
    public static function apply_service_bulk($ids, $operation, $confirmed = false) {
        if (!in_array($operation, array('publish','draft','delete'), true) || ($operation === 'delete' && !$confirmed) || !is_array($ids)) {
            return new WP_Error('scb_bulk_invalid', 'Invalid action or missing deletion confirmation.');
        }
        $valid = array();
        foreach ($ids as $id) {
            if ((is_int($id) || is_string($id)) && preg_match('/^[1-9][0-9]*$/D', (string)$id) && (string)(int)$id === (string)$id) { $valid[(int)$id] = (int)$id; }
        }
        if (!$valid) { return new WP_Error('scb_bulk_invalid', 'No valid services selected.'); }
        global $wpdb;
        $lock = 'scb_' . md5(home_url('/'));
        if ((int)$wpdb->get_var($wpdb->prepare('SELECT GET_LOCK(%s, 10)', $lock)) !== 1) {
            return new WP_Error('scb_bulk_busy', 'Booking system busy.');
        }
        $result = array('changed'=>0,'deleted'=>0,'protected'=>0,'unchanged'=>0,'failed'=>0);
        try {
            foreach ($valid as $id) {
                // Fetch the current post after acquiring the same lock used by the booking writer.
                wp_cache_delete($id, 'posts');
                $post = get_post($id);
                if (!$post || $post->post_type !== 'scb_service' || !in_array($post->post_status, array('publish','draft'), true)) { ++$result['failed']; continue; }
                if ($operation === 'delete') {
                    $count = $wpdb->get_var($wpdb->prepare('SELECT COUNT(*) FROM %i WHERE service_id = %d', Stackcroft_Easy_Booking_Core::table(), $id));
                    if ($count === null || !empty($wpdb->last_error) || !is_numeric($count)) { ++$result['failed']; continue; }
                    if ((int)$count > 0) { ++$result['protected']; continue; }
                    // No history; permanently delete only this explicitly selected service and its WP metadata.
                    $deleted = wp_delete_post($id, true);
                    if ($deleted && !is_wp_error($deleted) && !get_post($id)) { ++$result['deleted']; } else { ++$result['failed']; }
                } elseif ($post->post_status === $operation) {
                    ++$result['unchanged'];
                } else {
                    $updated = wp_update_post(array('ID'=>$id,'post_status'=>$operation), true);
                    if (!$updated || is_wp_error($updated) || get_post_status($id) !== $operation) { ++$result['failed']; continue; }
                    if ($operation === 'publish') { delete_post_meta($id, '_scb_retired_by_import'); }
                    ++$result['changed'];
                }
            }
        } finally {
            $wpdb->get_var($wpdb->prepare('SELECT RELEASE_LOCK(%s)', $lock));
        }
        return $result;
    }
    public static function bulk_services() {
        if (!isset($_SERVER['REQUEST_METHOD']) || $_SERVER['REQUEST_METHOD'] !== 'POST') { wp_die('Method not allowed.', '', array('response'=>405)); }
        if (!Stackcroft_Easy_Booking_Workspace::can_manage()) { wp_die('Not permitted.', '', array('response' => 403)); }
        check_admin_referer('stackcroft_sb_bulk_services');
        $operation = isset($_POST['bulk_operation']) && is_string($_POST['bulk_operation']) ? sanitize_key(wp_unslash($_POST['bulk_operation'])) : '';
        $ids = isset($_POST['service_ids']) && is_array($_POST['service_ids']) ? array_map('sanitize_text_field', wp_unslash($_POST['service_ids'])) : array();
        $confirmed = isset($_POST['confirm_delete']) && is_string($_POST['confirm_delete']) && sanitize_text_field(wp_unslash($_POST['confirm_delete'])) === '1';
        $result = self::apply_service_bulk($ids, $operation, $confirmed);
        if (is_wp_error($result)) { self::redirect('scb-services', $result->get_error_code() === 'scb_bulk_busy' ? 'bulk_busy' : 'bulk_invalid'); }
        $url = Stackcroft_Easy_Booking_Workspace::nav('admin.php?page=scb-services');
        $args = array('scb_bulk'=>'1');
        foreach ($result as $key=>$value) { $args['scb_'.$key] = $value; }
        wp_safe_redirect(add_query_arg($args,$url));
        exit;
    }
    public static function templates() {
        self::start('Industry Templates', 'Add to your catalogue or replace its active services safely.');
        $active_count = count(Stackcroft_Easy_Booking_Core::services());
        $s = Stackcroft_Easy_Booking_Core::settings();
        echo '<div class="scb-alert">8 ready-to-use industry packs. Choose Add or Replace for each pack. Existing bookings, prices and service edits remain untouched. Review prices and services before activating new services.</div><label class="scb-field">Find an industry<input class="scb-input scb-template-search" type="search" placeholder="Search by business, category or service"></label><div class="scb-template-grid scb-template-library">';
        foreach (Stackcroft_Easy_Booking_Presets::all() as $key => $p) {
            $advanced = !empty($p['pro']);
            echo '<div class="scb-panel scb-preset-panel">' . wp_kses_post(self::preset_visual_markup($p)) . '<span class="scb-category">' . esc_html($p['category'] . ($advanced ? ' · PRO' : ' · BASIC')) . '</span><h2>' . esc_html($p['name']) . '</h2><p>' . esc_html($p['description']) . '</p><small>' . count($p['services']) . ' sample services · ' . count($p['fields']) . ' intake fields · <span class="scb-pack-state">' . ($advanced ? 'Drafts' : 'Active') . '</span></small>';
            echo '<form method="post" action="' . esc_url(Stackcroft_Easy_Booking_Workspace::nav('admin-post.php')) . '"><input type="hidden" name="action" value="stackcroft_sb_import_preset"><input type="hidden" name="industry" value="' . esc_attr($key) . '">'; wp_nonce_field('stackcroft_sb_import_preset');
            echo '<details class="scb-pack-details scb-pack-customize"><summary>Customize <span class="scb-pack-count">' . count($p['services']) . ' selected</span></summary><div class="scb-pack-services"><strong class="scb-pack-subhead">Choose services</strong>';
            foreach ($p['services'] as $service) {
                echo '<label class="scb-checkbox"><input type="checkbox" name="selected_services[]" checked value="' . esc_attr($service['key']) . '"> <span>' . esc_html($service['name']) . '<small>' . (int)$service['duration'] . ' min' . (!empty($service['buffer']) ? ' + '.(int)$service['buffer'].' min buffer' : '') . '</small></span></label>';
            }
            echo '</div><details class="scb-pack-details scb-pack-nested"><summary>Booking questions <span class="scb-pack-count">' . count($p['fields']) . '</span></summary><ul class="scb-pack-fields">';
            foreach ($p['fields'] as $field) { echo '<li>' . esc_html($field['label'] . (!empty($field['required']) ? ' *' : '')) . (!empty($field['options']) ? '<small>' . esc_html(implode(' / ', $field['options'])) . '</small>' : '') . '</li>'; }
            echo '</ul></details>';
            echo '<details class="scb-pack-details scb-pack-settings scb-pack-nested"><summary>Import settings <span class="scb-pack-count">' . ($advanced ? 'Drafts' : 'Active') . '</span></summary>';
            echo '<label class="scb-checkbox"><input type="checkbox" name="draft" value="1" ' . checked($advanced,true,false) . '> Import as inactive drafts (review before publishing)</label>';
            echo '<label class="scb-checkbox"><input type="checkbox" name="make_primary" value="1" ' . checked($s['industry'] === $key,true,false) . '> Set as primary industry</label></details></details>';
            self::import_options($active_count);
            echo '<button class="button button-primary scb-pack-import">Import selected services</button></form></div>';
        }
        echo '</div>'; self::end();
    }
    public static function import_preset() {
        if (!Stackcroft_Easy_Booking_Workspace::can_manage()) { wp_die('Not permitted.', '', array('response' => 403)); }
        check_admin_referer('stackcroft_sb_import_preset');
        $industry = isset($_POST['industry']) ? sanitize_key(wp_unslash($_POST['industry'])) : '';
        if (!Stackcroft_Easy_Booking_Presets::get($industry)) { self::redirect('scb-templates','error'); }
        $preset = Stackcroft_Easy_Booking_Presets::get($industry);
        $selected = isset($_POST['selected_services']) && is_array($_POST['selected_services']) ? array_filter(array_map('sanitize_key', wp_unslash($_POST['selected_services']))) : array();
        $selected = array_values(array_intersect($selected, array_column($preset['services'], 'key')));
        if (!$selected) { self::redirect('scb-templates','error'); }
        $mode = self::import_mode(wp_unslash($_POST));
        if (!$mode) { self::redirect('scb-templates','import_confirm'); }
        $result = Stackcroft_Easy_Booking_Presets::import($industry, $selected, false, !empty($_POST['draft']), $mode, $mode === 'replace');
        if (is_wp_error($result)) { self::redirect('scb-templates','import_failed'); }
        if ($mode === 'replace' || !empty($_POST['make_primary'])) {
            $s = Stackcroft_Easy_Booking_Core::settings(); $s['industry'] = $industry; update_option(stackcroft_sb_option_name('settings'), $s);
        }
        self::redirect('scb-templates', $mode === 'replace' ? 'replaced' : 'imported');
    }
    public static function settings() {
        self::start('Settings', 'Fine-tune operating hours, customer emails and booking policies.');

        $s = Stackcroft_Easy_Booking_Core::settings();
        echo '<div class="scb-dashboard-actions">';
        if (!empty($s['booking_page_id']) && get_post($s['booking_page_id'])) {
            echo '<a class="button button-primary" target="_blank" rel="noopener" href="' . esc_url(get_permalink($s['booking_page_id'])) . '">Show your booking page ↗</a>';
        }
        foreach (array('scb-templates'=>'Industry templates') as $page=>$label) {
            echo '<a class="button" href="' . esc_url(Stackcroft_Easy_Booking_Workspace::nav('admin.php?page='.$page)) . '">' . esc_html($label) . '</a>';
        }
        echo '</div><form class="scb-panel scb-settings-panel" method="post" action="' . esc_url(Stackcroft_Easy_Booking_Workspace::nav('admin-post.php')) . '"><input type="hidden" name="action" value="stackcroft_sb_save_settings">'; wp_nonce_field('stackcroft_sb_save_settings');
        echo '<h2>Business details</h2><div class="scb-form-grid"><label>Business name<input class="scb-input" name="business_name" value="' . esc_attr($s['business_name']) . '" required></label><label>Business email<input class="scb-input" type="email" name="business_email" value="' . esc_attr($s['business_email']) . '" required></label>';
        echo '<label>Currency<select class="scb-input" name="currency">'; foreach (array('GBP','USD','EUR','PLN','AUD','CAD') as $c) { echo '<option ' . selected($s['currency'],$c,false) . '>' . esc_html($c) . '</option>'; } echo '</select></label><label>Timezone'; self::tz_select($s['timezone']); echo '</label></div>';
        echo '<h2>Booking page design</h2><label class="scb-field">Page layout<select class="scb-input" name="booking_layout"><option value="clean" ' . selected($s['booking_layout'],'clean',false) . '>Clean standalone page (recommended)</option><option value="theme" ' . selected($s['booking_layout'],'theme',false) . '>Use website theme and navigation</option></select></label><p class="scb-muted">Clean layout displays only the booking form on the designated booking page. Other pages, including WooCommerce checkout, are unchanged. Theme layout displays your original page content.</p>';
        echo '<h2>Business hours</h2>'; self::weekdays($s['weekdays']); echo '<div class="scb-form-grid scb-gap-top"><label>Open<input class="scb-input" type="time" name="open" value="' . esc_attr($s['open']) . '" required></label><label>Close<input class="scb-input" type="time" name="close" value="' . esc_attr($s['close']) . '" required></label></div>';
        echo '<h2>Booking rules</h2><div class="scb-form-grid"><label>Slot interval<select class="scb-input" name="slot_step">'; foreach (array(15,30,60) as $m) { echo '<option value="' . esc_html($m) . '" ' . selected($s['slot_step'],$m,false) . '>' . esc_html($m) . ' minutes</option>'; } echo '</select></label><label>Minimum notice (hours)<input class="scb-input" type="number" name="lead_hours" min="0" max="168" value="' . esc_attr($s['lead_hours']) . '"></label><label>Cancellation cutoff (hours before start)<input class="scb-input" type="number" name="cancel_hours" min="0" max="168" value="' . esc_attr($s['cancel_hours']) . '"></label></div>';
        echo '<h2>Email delivery master switches</h2><p>These switches control all transactional and automated emails for each recipient type. </p><label class="scb-checkbox"><input type="checkbox" name="customer_email" value="1" ' . checked((bool)$s['customer_email'],true,false) . '> Enable customer emails</label><label class="scb-checkbox"><input type="checkbox" name="admin_email" value="1" ' . checked((bool)$s['admin_email'],true,false) . '> Enable business booking emails</label>';
        echo '<p class="scb-muted">Delivery depends on your WordPress mail configuration. For reliable emails, install and configure an SMTP provider.</p>';
        echo '<button class="button button-primary scb-primary">Save settings</button></form>';
        self::end();
    }
    public static function save_settings() {
        if (!Stackcroft_Easy_Booking_Workspace::can_manage()) { wp_die('Not permitted.', '', array('response' => 403)); }
        check_admin_referer('stackcroft_sb_save_settings');
        $input = wp_unslash($_POST);
        if (empty($input['business_name']) || empty($input['business_email']) || !is_email($input['business_email'])
            || empty($input['open']) || empty($input['close']) || $input['open'] >= $input['close']) { self::redirect('scb-settings','error'); }
        Stackcroft_Easy_Booking_Core::save_settings($input);
        self::redirect('scb-settings','saved');
    }
    public static function export_csv() {
        if (!Stackcroft_Easy_Booking_Workspace::can_manage()) { wp_die('Not permitted.', '', array('response' => 403)); }
        check_admin_referer('stackcroft_sb_export_csv');
        global $wpdb;
        $table = Stackcroft_Easy_Booking_Core::table();
        if (headers_sent()) { wp_die('Headers were already sent.'); }
        nocache_headers();
        header('Content-Type: text/csv; charset=utf-8');
        header('Content-Disposition: attachment; filename="stackcroft-bookings-' . gmdate('Y-m-d') . '.csv"');
        $out = fopen('php://output', 'w');
        if (!$out) { exit; }
        fputcsv($out, array('ID','Service','Date/time (UTC)','Status','Customer','Email','Phone','Currency','Price','Details'), ',', '"', '');
        $offset = 0;
        do {
            $rows = $wpdb->get_results($wpdb->prepare("SELECT * FROM %i ORDER BY id ASC LIMIT %d OFFSET %d", $table, 250, $offset));
            foreach ($rows as $b) {
                // Neutralise cells starting with spreadsheet formula characters.
                $safe = static function ($value) {
                    $value = (string) $value;
                    return preg_match('/^[\x00-\x20]*[=+@-]/', $value) ? "'" . $value : $value;
                };
                fputcsv($out, array_map($safe, array(
                    $b->id, $b->service_name, $b->start_utc, $b->status,
                    $b->customer_name, $b->customer_email, $b->customer_phone,
                    $b->currency, $b->price_snapshot, $b->booking_details,
                )), ',', '"', '');
            }
            $offset += 250;
        } while (count($rows) === 250);
        fclose($out); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- php://output stream, not a filesystem file.
        exit;
    }

}
