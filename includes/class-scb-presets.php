<?php
if (!defined('ABSPATH')) { exit; }

final class Stackcroft_Easy_Booking_Presets {
    /** Industry packs are configuration, never destructive migrations. */
    public static function all() {
        static $registry = null;
        if ($registry !== null) { return $registry; }
        $basic = array(
            'car-detailing' => array(
                'name' => 'Car Detailing', 'category' => 'Automotive', 'icon' => 'car',
                'description' => 'Car sizes, cleaning packages and vehicle details.',
                'services' => array(
                    array('key' => 'exterior-wash', 'name' => 'Exterior Wash', 'duration' => 60),
                    array('key' => 'interior-clean', 'name' => 'Interior Deep Clean', 'duration' => 120),
                    array('key' => 'full-detail', 'name' => 'Full Detail', 'duration' => 240),
                    array('key' => 'paint-correction', 'name' => 'Paint Correction Consultation', 'duration' => 45),
                ),
                'fields' => array(
                    array('key' => 'vehicle_size', 'label' => 'Vehicle size', 'type' => 'select', 'required' => true, 'options' => array('Small', 'Medium', 'Large / SUV', 'Van / XL')),
                    array('key' => 'vehicle_make', 'label' => 'Vehicle make and model', 'type' => 'text', 'required' => true),
                    array('key' => 'registration', 'label' => 'Registration (optional)', 'type' => 'text', 'required' => false),
                ),
            ),
            'auto-repair' => array(
                'name' => 'Auto Repair Garage', 'category' => 'Automotive', 'icon' => 'wrench',
                'description' => 'Diagnostic appointments and vehicle intake details.',
                'services' => array(
                    array('key' => 'diagnostic', 'name' => 'Vehicle Diagnostics', 'duration' => 60),
                    array('key' => 'inspection', 'name' => 'Vehicle Inspection', 'duration' => 60),
                    array('key' => 'oil-service', 'name' => 'Oil & Filter Service', 'duration' => 90),
                    array('key' => 'brakes', 'name' => 'Brake Inspection', 'duration' => 60),
                ),
                'fields' => array(
                    array('key' => 'vehicle_registration', 'label' => 'Vehicle registration', 'type' => 'text', 'required' => true),
                    array('key' => 'vehicle_make', 'label' => 'Vehicle make and model', 'type' => 'text', 'required' => true),
                    array('key' => 'issue', 'label' => 'What would you like us to check?', 'type' => 'textarea', 'required' => false),
                ),
            ),
            'hair-salon' => array(
                'name' => 'Hair Salon', 'category' => 'Beauty', 'icon' => 'scissors',
                'description' => 'Cuts, styling, hair-length questions and appointments.',
                'services' => array(
                    array('key' => 'haircut', 'name' => 'Haircut & Styling', 'duration' => 45),
                    array('key' => 'blow-dry', 'name' => 'Wash & Blow Dry', 'duration' => 45),
                    array('key' => 'root-colour', 'name' => 'Root Colour', 'duration' => 120),
                    array('key' => 'consultation', 'name' => 'Hair Consultation', 'duration' => 30),
                ),
                'fields' => array(
                    array('key' => 'hair_length', 'label' => 'Hair length', 'type' => 'select', 'required' => false, 'options' => array('Short', 'Medium', 'Long', 'Not sure')),
                    array('key' => 'notes', 'label' => 'Anything we should know?', 'type' => 'textarea', 'required' => false),
                ),
            ),
            'barber' => array(
                'name' => 'Barber Shop', 'category' => 'Beauty', 'icon' => 'scissors',
                'description' => 'Cuts, fades and beard-trim bookings.',
                'services' => array(
                    array('key' => 'classic-cut', 'name' => 'Classic Haircut', 'duration' => 30),
                    array('key' => 'skin-fade', 'name' => 'Skin Fade', 'duration' => 45),
                    array('key' => 'beard-trim', 'name' => 'Beard Trim', 'duration' => 20),
                    array('key' => 'cut-and-beard', 'name' => 'Haircut & Beard', 'duration' => 60),
                ),
                'fields' => array(
                    array('key' => 'style_notes', 'label' => 'Style or instructions (optional)', 'type' => 'textarea', 'required' => false),
                ),
            ),
            'massage' => array(
                'name' => 'Massage Therapist', 'category' => 'Wellness', 'icon' => 'heart',
                'description' => 'Ready-made massage services and configurable session lengths.',
                'services' => array(
                    array('key' => 'swedish', 'name' => 'Swedish Massage', 'duration' => 60),
                    array('key' => 'deep-tissue', 'name' => 'Deep Tissue Massage', 'duration' => 60),
                    array('key' => 'relaxation', 'name' => 'Relaxation Massage', 'duration' => 60),
                    array('key' => 'hot-stone', 'name' => 'Hot Stone Massage', 'duration' => 75),
                ),
                'fields' => array(
                    array('key' => 'session_notes', 'label' => 'Anything you would like us to know? (optional)', 'type' => 'textarea', 'required' => false),
                ),
            ),
            'reiki' => array(
                'name' => 'Reiki Practitioner', 'category' => 'Wellness', 'icon' => 'sparkles',
                'description' => 'In-person and distance sessions with minimal client forms.',
                'services' => array(
                    array('key' => 'reiki-30', 'name' => 'Reiki Session — 30 minutes', 'duration' => 30),
                    array('key' => 'reiki-60', 'name' => 'Reiki Session — 60 minutes', 'duration' => 60),
                    array('key' => 'distance-reiki', 'name' => 'Distance Reiki Session', 'duration' => 60),
                    array('key' => 'initial-consultation', 'name' => 'Initial Consultation', 'duration' => 30),
                ),
                'fields' => array(
                    array('key' => 'session_mode', 'label' => 'Session preference', 'type' => 'select', 'required' => true, 'options' => array('In person', 'Online')),
                    array('key' => 'message', 'label' => 'Message (optional)', 'type' => 'textarea', 'required' => false),
                ),
            ),
            'personal-trainer' => array(
                'name' => 'Personal Trainer', 'category' => 'Fitness', 'icon' => 'activity',
                'description' => 'Training sessions, consultations and location preference.',
                'services' => array(
                    array('key' => 'pt-60', 'name' => 'Personal Training — 60 minutes', 'duration' => 60),
                    array('key' => 'pt-30', 'name' => 'Express Training — 30 minutes', 'duration' => 30),
                    array('key' => 'consultation', 'name' => 'Introductory Consultation', 'duration' => 30),
                    array('key' => 'fitness-assessment', 'name' => 'Fitness Assessment', 'duration' => 45),
                ),
                'fields' => array(
                    array('key' => 'training_location', 'label' => 'Preferred location', 'type' => 'select', 'required' => false, 'options' => array('Studio', 'Online', 'Other')),
                    array('key' => 'goals', 'label' => 'Training goals (optional)', 'type' => 'textarea', 'required' => false),
                ),
            ),
            'cleaning' => array(
                'name' => 'Cleaning Service', 'category' => 'Home Services', 'icon' => 'home',
                'description' => 'Property information, cleaning packages and visit windows.',
                'services' => array(
                    array('key' => 'regular-clean', 'name' => 'Regular Home Cleaning', 'duration' => 120),
                    array('key' => 'deep-clean', 'name' => 'Deep Cleaning', 'duration' => 240),
                    array('key' => 'end-tenancy', 'name' => 'End of Tenancy Assessment', 'duration' => 60),
                    array('key' => 'office-clean', 'name' => 'Office Cleaning Assessment', 'duration' => 60),
                ),
                'fields' => array(
                    array('key' => 'postcode', 'label' => 'Property postcode', 'type' => 'text', 'required' => true),
                    array('key' => 'property_size', 'label' => 'Property size', 'type' => 'select', 'required' => false, 'options' => array('Studio / 1 bed', '2 beds', '3 beds', '4+ beds', 'Commercial')),
                    array('key' => 'notes', 'label' => 'Property details (optional)', 'type' => 'textarea', 'required' => false),
                ),
            ),
        );
        $registry = $basic;
        return $registry;
    }

    public static function get($key) {
        $all = self::all();
        return isset($all[$key]) ? $all[$key] : null;
    }

    /** Add to the catalogue or replace its active selection without deleting records. */
    public static function import($industry, $keys = array(), $create_resource = false, $draft = false, $mode = 'add', $confirmed = false) {
        $preset = self::get($industry);
        if (!$preset || !in_array($mode, array('add','replace'), true) || ($mode === 'replace' && !$confirmed)) {
            return new WP_Error('scb_import_invalid', 'Invalid import or missing replacement confirmation.');
        }
        $keys = array_values(array_unique(array_intersect((array)$keys, array_column($preset['services'], 'key'))));
        if (!$keys) { return new WP_Error('scb_import_empty', 'Select at least one service.'); }
        global $wpdb;
        // Use the booking engine lock so a new reservation cannot be committed during retirement.
        $lock = 'scb_' . md5(home_url('/'));
        if ((int)$wpdb->get_var($wpdb->prepare('SELECT GET_LOCK(%s, 10)', $lock)) !== 1) {
            return new WP_Error('scb_import_busy', 'Booking system busy. Please try again.');
        }
        $inserted = 0; $retired = 0; $restored = 0; $keep = array(); $activate = array();
        $changes = array();
        try {
            $active_before = Stackcroft_Easy_Booking_Core::services();
            $resource_id = 0;
            foreach ($preset['services'] as $service) {
                if (!in_array($service['key'], $keys, true)) { continue; }
                $existing = get_posts(array(
                    'post_type'=>'scb_service', 'post_status'=>array('publish','draft'), 'numberposts'=>-1,
                    'orderby'=>'ID', 'order'=>'ASC',
                    'meta_query'=>array('relation'=>'AND',
                        array('key'=>'_scb_preset_industry','value'=>$industry),
                        array('key'=>'_scb_preset_key','value'=>$service['key']),
                    ),
                ));
                if ($existing) {
                    // Keep existing edits and IDs; prefer an already published matching service.
                    $match = $existing[0];
                    foreach ($existing as $candidate) { if ($candidate->post_status === 'publish') { $match = $candidate; break; } }
                    $id = (int)$match->ID; $keep[] = $id;
                    if (!$draft && $match->post_status === 'draft' && ($mode === 'replace' || get_post_meta($id, '_scb_retired_by_import', true))) {
                        $activate[] = $id; ++$restored;
                    }
                    continue;
                }
                // Stage every new service as a draft before touching the public catalogue.
                $id = wp_insert_post(array('post_type'=>'scb_service','post_status'=>'draft','post_title'=>$service['name']), true);
                if (is_wp_error($id) || !$id) { return new WP_Error('scb_import_failed', 'Could not create all services. Existing active services were preserved; check inactive drafts.'); }
                $id = (int)$id;
                $meta = array('_scb_duration'=>$service['duration'], '_scb_price'=>'', '_scb_preset_industry'=>$industry, '_scb_preset_key'=>$service['key']);
                foreach ($meta as $key=>$value) {
                    update_post_meta($id,$key,$value);
                    if ((string)get_post_meta($id,$key,true) !== (string)$value) {
                        return new WP_Error('scb_import_failed','Could not save service settings. Existing active services were preserved.');
                    }
                }
                $keep[] = $id; ++$inserted;
                if (!$draft) { $activate[] = $id; }
            }
            // Publish selected services first; in replace mode retire only the other active services.
            $targets = array();
            foreach ($activate as $id) { $targets[$id] = 'publish'; }
            if ($mode === 'replace') {
                foreach ($active_before as $post) {
                    if (!in_array((int)$post->ID,$keep,true)) { $targets[(int)$post->ID] = 'draft'; }
                }
            }
            foreach ($targets as $id=>$status) {
                $old = get_post($id);
                if (!$old || $old->post_type !== 'scb_service') { throw new RuntimeException('Service unavailable.'); }
                $changes[$id] = $old->post_status;
                $updated = wp_update_post(array('ID'=>$id,'post_status'=>$status),true);
                if (is_wp_error($updated) || !$updated || get_post_status($id) !== $status) { throw new RuntimeException('Service status update failed.'); }
                if ($status === 'draft') { ++$retired; }
            }
            foreach ($targets as $id=>$status) {
                if ($status === 'draft') { update_post_meta($id,'_scb_retired_by_import',1); }
                else { delete_post_meta($id,'_scb_retired_by_import'); }
            }
            return array('inserted'=>$inserted,'retired'=>$retired,'restored'=>$restored);
        } catch (Throwable $error) {
            // Best-effort restoration if WordPress rejects a status change. Never delete posts.
            foreach (array_reverse($changes,true) as $id=>$status) {
                try { wp_update_post(array('ID'=>$id,'post_status'=>$status),true); } catch (Throwable $ignored) {}
            }
            return new WP_Error('scb_import_failed','Import interrupted. Check the active services and any newly created drafts before retrying.');
        } finally {
            $wpdb->get_var($wpdb->prepare('SELECT RELEASE_LOCK(%s)', $lock));
        }
    }
}
