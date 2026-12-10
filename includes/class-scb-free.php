<?php
if (!defined('ABSPATH')) { exit; }
final class Stackcroft_Easy_Booking_Free {
 public static function init() {
  add_filter('woocommerce_is_purchasable',array(__CLASS__,'protect_product'),10,2);
  add_filter('woocommerce_order_needs_payment',array(__CLASS__,'protect_order'),10,2);
  add_action('admin_notices',array(__CLASS__,'notice'));
  foreach (array('stackcroft_business_workspace','stackcroft_customer_portal','stackcroft_staff_portal') as $tag) { add_shortcode($tag,array(__CLASS__,'portal_unavailable')); }
 }
 public static function service_allowed($id) {
  $industry = get_post_meta($id,'_scb_preset_industry',true);
  if (!Stackcroft_Easy_Booking_Presets::get($industry)) { return false; }
  if (get_post_meta($id,'_scb_free_booking_enabled',true)) { return true; }
  $policy = get_post_meta($id,'_scb_payment_mode',true);
  if (!in_array($policy,array('onsite','full','deposit'),true)) { $policy = (string)(((array)get_option(stackcroft_sb_option_name('payment_settings'),array()))['mode'] ?? ''); }
  return !in_array($policy,array('full','deposit'),true) && !get_post_meta($id,'_scb_resource_id',true) && !array_filter((array)get_post_meta($id,'_scb_staff_ids',true)) && !array_filter((array)get_post_meta($id,'_scb_pricing_rules',true));
 }
 public static function protect_product($allowed,$product) {
  if (is_object($product) && method_exists($product,'get_meta') && ((int)$product->get_meta('_scb_linked_service_id',true)>0 || ((int)$product->get_id()>0 && (int)$product->get_id()===(int)get_option(stackcroft_sb_option_name('woo_product_id'),0)))) {return false;}
  return $allowed;
 }
 public static function protect_order($allowed,$order) {
  return is_object($order) && method_exists($order,'get_meta') && (int)$order->get_meta('_scb_booking_id',true)>0 ? false : $allowed;
 }
 public static function notice() {
  if (!current_user_can('manage_options') || !get_option(stackcroft_sb_option_name('workspace_install'))) {return;}
  $screen = get_current_screen();
  if (!$screen || $screen->id !== 'toplevel_page_scb-dashboard') {return;}
  echo '<div class="notice notice-warning"><p>Service Booking is running in Free mode. Existing booking data is retained. Review outstanding WooCommerce orders manually before releasing any holds. Services with previous Pro requirements are paused until explicitly configured for Free or a Pro licence is restored.</p></div>';
 }
 public static function portal_unavailable() {return '<p>This portal is currently unavailable. Please contact the business for assistance with your appointment.</p>';}
}
