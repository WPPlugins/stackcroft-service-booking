<?php
/** Standalone view for the designated Service Booking page only. */
if (!defined('ABSPATH')) { exit; }
?><!doctype html>
<html <?php language_attributes(); ?>>
<head>
<meta charset="<?php bloginfo('charset'); ?>">
<meta name="viewport" content="width=device-width, initial-scale=1">
<?php wp_head(); ?>
</head>
<body <?php body_class('scb-clean-page'); ?>>
<?php wp_body_open(); ?>
<main class="scb-clean-main" id="scb-booking-main">
    <h1 class="scb-clean-title"><?php esc_html_e('Book an appointment', 'stackcroft-service-booking'); ?></h1>
    <?php echo Stackcroft_Easy_Booking_Public::shortcode(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Renderer escapes dynamic values and emits required forms. ?>
</main>
<?php wp_footer(); ?>
</body>
</html>
