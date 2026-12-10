<?php

/**
 * Plugin Name: Stackcroft Service Booking
 * Description: Appointment booking, ready-made industry templates and a responsive booking page.
 * Version: 0.9.7
 * Requires at least: 6.2
 * Requires PHP: 7.4
 * Author: Stackcroft
 * Author URI: https://stackcroft.com/
 * License: GPL-2.0-or-later
 * Text Domain: stackcroft-service-booking
 */
if ( !defined( 'ABSPATH' ) ) {
    exit;
}
if ( !defined( 'STACKCROFT_EB_VERSION' ) ) {
    if ( !function_exists( 'stackcroft_sb_fs' ) ) {
        function stackcroft_sb_fs() {
            global $stackcroft_sb_fs;
            if ( !isset( $stackcroft_sb_fs ) ) {
                require_once __DIR__ . '/vendor/freemius/start.php';
                $stackcroft_sb_fs = fs_dynamic_init( array(
                    'id'               => '45732',
                    'slug'             => 'stackcroft-service-booking',
                    'type'             => 'plugin',
                    'public_key'       => 'pk_0b12c91421a4a88bee984868fad44',
                    'is_premium'       => false,
                    'premium_suffix'   => 'Pro',
                    'has_addons'       => false,
                    'has_paid_plans'   => true,
                    'is_org_compliant' => true,
                    'trial'            => array(
                        'days'               => 7,
                        'is_require_payment' => false,
                    ),
                    'menu'             => array(
                        'slug'    => 'scb-dashboard',
                        'support' => false,
                    ),
                    'is_live'          => true,
                ) );
            }
            return $stackcroft_sb_fs;
        }

        stackcroft_sb_fs();
        do_action( 'stackcroft_sb_fs_loaded' );
    }
    $stackcroft_easy_booking_licensed = false;
    define( 'STACKCROFT_EB_LICENSED', $stackcroft_easy_booking_licensed );
    unset($stackcroft_easy_booking_licensed);
    /** Preserve the option schema on upgraded sites; use a unique prefix on fresh sites. */
    function stackcroft_sb_option_name(  $suffix  ) {
        // Do not copy or delete legacy settings: both editions and existing installs share them.
        $legacy = get_option( 'scb_settings', null ) !== null || get_option( 'scb_db_version', null ) !== null;
        return (( $legacy ? 'scb_' : 'stackcroft_sb_' )) . $suffix;
    }

    /** Clear superseded cron events on upgrade, without touching stored appointments. */
    function stackcroft_sb_clear_legacy_jobs() {
        foreach ( array('scb_automations_tick', 'scb_expire_payment_holds', 'scb_send_due_reminders') as $hook ) {
            if ( wp_next_scheduled( $hook ) ) {
                wp_clear_scheduled_hook( $hook );
            }
        }
    }

    add_action( 'init', 'stackcroft_sb_clear_legacy_jobs', 20 );
    /** WooCommerce HPOS compatibility: we access order data exclusively using WC CRUD. */
    add_action( 'before_woocommerce_init', function () {
        if ( class_exists( '\\Automattic\\WooCommerce\\Utilities\\FeaturesUtil' ) ) {
            \Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'custom_order_tables', __FILE__, true );
        }
    } );
    /**
     * Isolated bootstrap with project-specific class names.
     */
    if ( !defined( 'STACKCROFT_EB_VERSION' ) ) {
        define( 'STACKCROFT_EB_VERSION', '0.9.7' );
        define( 'STACKCROFT_EB_PATH', plugin_dir_path( __FILE__ ) . (( STACKCROFT_EB_LICENSED ? 'premium/' : '' )) );
        define( 'STACKCROFT_EB_URL', plugin_dir_url( __FILE__ ) . (( STACKCROFT_EB_LICENSED ? 'premium/' : '' )) );
    }
    /**
     * Keep WordPress accessible when a plugin dependency raises a runtime error.
     * Only administrators see the diagnostic detail. Visitors never see PHP paths.
     */
    function stackcroft_easy_booking_boot_error(  $error, $phase = 'startup'  ) {
        if ( !isset( $GLOBALS['stackcroft_easy_booking_errors'] ) ) {
            $GLOBALS['stackcroft_easy_booking_errors'] = array();
        }
        $message = $error->getMessage();
        $origin = basename( $error->getFile() ) . ':' . $error->getLine();
        $GLOBALS['stackcroft_easy_booking_errors'][] = array(
            'phase'   => (string) $phase,
            'type'    => get_class( $error ),
            'message' => $message,
            'origin'  => $origin,
        );
        if ( !has_action( 'admin_notices', 'stackcroft_easy_booking_boot_notice' ) ) {
            add_action( 'admin_notices', 'stackcroft_easy_booking_boot_notice' );
        }
    }

    function stackcroft_easy_booking_boot_notice() {
        if ( !current_user_can( 'manage_options' ) ) {
            return;
        }
        foreach ( (array) ($GLOBALS['stackcroft_easy_booking_errors'] ?? array()) as $detail ) {
            echo '<div class="notice notice-error"><p><strong>Stackcroft Service Booking 0.9.7:</strong> Service Booking could not initialise. Review the diagnostic below or contact support.</p>';
            echo '<p><strong>Phase:</strong> ' . esc_html( $detail['phase'] ) . ' &nbsp; <strong>Type:</strong> ' . esc_html( $detail['type'] ) . '</p>';
            echo '<p><strong>Diagnostic:</strong> <code>' . esc_html( $detail['message'] ) . '</code></p>';
            echo '<p><strong>Source:</strong> ' . esc_html( $detail['origin'] ) . '</p></div>';
        }
    }

    try {
        require_once STACKCROFT_EB_PATH . 'includes/class-scb-presets.php';
        require_once STACKCROFT_EB_PATH . 'includes/class-scb-core.php';
        require_once STACKCROFT_EB_PATH . 'includes/class-scb-bookings.php';
        require_once STACKCROFT_EB_PATH . 'includes/class-scb-admin.php';
        require_once STACKCROFT_EB_PATH . 'includes/class-scb-public.php';
        if ( !STACKCROFT_EB_LICENSED ) {
            require_once STACKCROFT_EB_PATH . 'includes/class-scb-experience.php';
            require_once STACKCROFT_EB_PATH . 'includes/class-scb-workspace.php';
            require_once STACKCROFT_EB_PATH . 'includes/class-scb-free.php';
        }
    } catch ( Throwable $error ) {
        stackcroft_easy_booking_boot_error( $error, 'load-files' );
        return;
    }
    register_activation_hook( __FILE__, 'stackcroft_easy_booking_activate' );
    register_deactivation_hook( __FILE__, 'stackcroft_easy_booking_deactivate' );
    /** Stop this plugin’s scheduled jobs without deleting customer or booking data. */
    function stackcroft_easy_booking_deactivate() {
        stackcroft_sb_clear_legacy_jobs();
        foreach ( array('stackcroft_sb_automations_tick', 'stackcroft_sb_expire_payment_holds', 'stackcroft_sb_send_due_reminders') as $hook ) {
            wp_clear_scheduled_hook( $hook );
        }
    }

    function stackcroft_easy_booking_activate() {
        try {
            Stackcroft_Easy_Booking_Core::activate();
        } catch ( Throwable $error ) {
            // Fail activation in a controlled way, without exposing the raw error.
            wp_die( 'Service Booking could not be activated. Please contact Stackcroft support.', 'Service Booking activation failed', array(
                'response' => 500,
            ) );
        }
    }

    add_action( 'plugins_loaded', 'stackcroft_easy_booking_initialize' );
    function stackcroft_easy_booking_initialize() {
        try {
            // Register custom post types only on the WordPress init hook.
            add_action( 'init', 'stackcroft_easy_booking_register_types', 5 );
            Stackcroft_Easy_Booking_Bookings::init();
            Stackcroft_Easy_Booking_Admin::init();
            Stackcroft_Easy_Booking_Public::init();
            if ( !STACKCROFT_EB_LICENSED ) {
                Stackcroft_Easy_Booking_Experience::init();
                Stackcroft_Easy_Booking_Free::init();
            }
        } catch ( Throwable $error ) {
            stackcroft_easy_booking_boot_error( $error, 'plugins-loaded' );
        }
    }

    /** Route the init callback through the same safe diagnostic handler. */
    function stackcroft_easy_booking_register_types() {
        try {
            Stackcroft_Easy_Booking_Core::init();
        } catch ( Throwable $error ) {
            stackcroft_easy_booking_boot_error( $error, 'init-post-types' );
        }
    }

} else {
    add_action( 'admin_notices', function () {
        if ( current_user_can( 'manage_options' ) ) {
            echo '<div class="notice notice-error"><p>Deactivate the other Stackcroft Service Booking installation before activating this package.</p></div>';
        }
    } );
}