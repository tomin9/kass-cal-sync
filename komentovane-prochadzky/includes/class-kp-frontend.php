<?php
defined('ABSPATH') || exit;

class KP_Frontend {

    public function __construct() {
        add_shortcode('kp_booking', [$this, 'render_booking']);
        add_action('wp_enqueue_scripts', [$this, 'enqueue_scripts']);
        add_action('wp_ajax_nopriv_kp_get_walks', [$this, 'ajax_get_walks']);
        add_action('wp_ajax_kp_get_walks', [$this, 'ajax_get_walks']);
        add_action('wp_ajax_nopriv_kp_submit_booking', [$this, 'ajax_submit_booking']);
        add_action('wp_ajax_kp_submit_booking', [$this, 'ajax_submit_booking']);
    }

    public function enqueue_scripts() {
        if (!is_singular()) return;
        global $post;
        if (!has_shortcode($post->post_content, 'kp_booking')) return;

        wp_enqueue_style('kp-montserrat', 'https://fonts.googleapis.com/css2?family=Montserrat:wght@400;600&display=swap', [], null);
        wp_enqueue_style('kp-frontend', KP_URL . 'assets/css/frontend.css', ['kp-montserrat'], KP_VERSION);
        wp_enqueue_script('kp-frontend', KP_URL . 'assets/js/frontend.js', ['jquery'], KP_VERSION, true);
        wp_localize_script('kp-frontend', 'kp_data', [
            'ajax_url'     => admin_url('admin-ajax.php'),
            'nonce'        => wp_create_nonce('kp_frontend_nonce'),
            'price'        => KP_Pricing::base(),
            'darujme_url'  => get_option('kp_darujme_url', ''),
        ]);
    }

    public function render_booking($atts) {
        ob_start();
        include KP_DIR . 'templates/booking-form.php';
        return ob_get_clean();
    }

    public function ajax_get_walks() {
        check_ajax_referer('kp_frontend_nonce', 'nonce');

        $walks = KP_Database::get_walks(['status' => 'active', 'future_only' => true, 'limit' => 50]);
        $result = [];
        foreach ($walks as $w) {
            $spots_left = $w->max_capacity - $w->total_people;
            if ($spots_left <= 0) continue;
            $price = KP_Pricing::for_walk($w);
            $result[] = [
                'id'          => $w->id,
                'date'        => $w->walk_date,
                'date_label'  => date_i18n('j. F Y (l), H:i', strtotime($w->walk_date)),
                'meeting'     => $w->meeting_point,
                'description' => $w->description,
                'spots_left'  => $spots_left,
                'max'         => $w->max_capacity,
                'price'       => $price,
                'discounted'  => KP_Pricing::is_discounted($w),
            ];
        }
        wp_send_json_success($result);
    }

    public function ajax_submit_booking() {
        check_ajax_referer('kp_frontend_nonce', 'nonce');

        $walk_id    = absint($_POST['walk_id'] ?? 0);
        $first_name = sanitize_text_field($_POST['first_name'] ?? '');
        $last_name  = sanitize_text_field($_POST['last_name'] ?? '');
        $email      = sanitize_email($_POST['email'] ?? '');
        $phone      = sanitize_text_field($_POST['phone'] ?? '');
        $num_people = absint($_POST['num_people'] ?? 1);

        // Validate
        $errors = [];
        if (!$walk_id)    $errors[] = 'Vyberte termín.';
        if (!$first_name) $errors[] = 'Meno je povinné.';
        if (!$last_name)  $errors[] = 'Priezvisko je povinné.';
        if (!is_email($email)) $errors[] = 'Neplatný email.';
        if (strlen($phone) < 9) $errors[] = 'Neplatné telefónne číslo.';
        if ($num_people < 1) $errors[] = 'Počet osôb musí byť aspoň 1.';

        if (!empty($errors)) {
            wp_send_json_error(['msg' => implode(' ', $errors)]);
        }

        // Check capacity
        $walk = KP_Database::get_walk($walk_id);
        if (!$walk || $walk->status !== 'active') {
            wp_send_json_error(['msg' => 'Zvolený termín nie je dostupný.']);
        }

        $spots_left = $walk->max_capacity - $walk->total_people;
        if ($num_people > $spots_left) {
            wp_send_json_error(['msg' => "Na tento termín zostáva už len {$spots_left} voľných miest."]);
        }

        // Check duplicate
        global $wpdb;
        $existing = $wpdb->get_var($wpdb->prepare(
            "SELECT id FROM {$wpdb->prefix}kp_bookings WHERE walk_id = %d AND email = %s AND status != 'cancelled'",
            $walk_id, $email
        ));
        if ($existing) {
            wp_send_json_error(['msg' => 'Na tento termín ste už prihlásený s týmto emailom.']);
        }

        $booking_id = KP_Database::insert_booking([
            'walk_id'    => $walk_id,
            'first_name' => $first_name,
            'last_name'  => $last_name,
            'email'      => $email,
            'phone'      => $phone,
            'num_people' => $num_people,
            'status'     => 'pending',
        ]);

        if (!$booking_id) {
            wp_send_json_error(['msg' => 'Chyba pri ukladaní rezervácie. Skúste znova.']);
        }

        $booking = KP_Database::get_booking($booking_id);
        KP_Emails::send_booking_confirmation($booking);

        // Update Google Calendar
        $gcal = new KP_Google_Calendar();
        $gcal->update_event($walk);

        $total_price = KP_Pricing::format(KP_Pricing::total($walk, $num_people));

        wp_send_json_success([
            'msg'         => "Rezervácia bola úspešne prijatá! Potvrdenie sme poslali na {$email}.",
            'total_price' => $total_price,
            'darujme_url' => get_option('kp_darujme_url', ''),
            'date_label'  => date_i18n('j. F Y, H:i', strtotime($walk->walk_date)),
        ]);
    }
}
