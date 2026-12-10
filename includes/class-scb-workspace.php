<?php
if (!defined('ABSPATH')) { exit; }
final class Stackcroft_Easy_Booking_Workspace {
 public static function active() { return false; }
 public static function can_manage() { return current_user_can('manage_options'); }
 public static function nav($path) { return admin_url($path); }
 public static function nav_query($args,$base) { return add_query_arg($args,$base); }
 public static function view_field($page) { return '<input type="hidden" name="page" value="'.esc_attr($page).'">'; }
}
