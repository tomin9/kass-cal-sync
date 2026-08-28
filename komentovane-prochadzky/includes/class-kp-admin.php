<?php
defined('ABSPATH') || exit;

class KP_Admin {

    public function __construct() {
        add_action('admin_menu', [$this, 'register_menus']);
        add_action('admin_enqueue_scripts', [$this, 'enqueue_scripts']);
        add_action('wp_ajax_kp_add_walk', [$this, 'ajax_add_walk']);
        add_action('wp_ajax_kp_delete_walk', [$this, 'ajax_delete_walk']);
        add_action('wp_ajax_kp_cancel_walk', [$this, 'ajax_cancel_walk']);
        add_action('wp_ajax_kp_reschedule_walk', [$this, 'ajax_reschedule_walk']);
        add_action('wp_ajax_kp_confirm_payment', [$this, 'ajax_confirm_payment']);
        add_action('wp_ajax_kp_cancel_booking', [$this, 'ajax_cancel_booking']);
        add_action('wp_ajax_kp_save_settings', [$this, 'ajax_save_settings']);
        add_action('wp_ajax_kp_gcal_disconnect', [$this, 'ajax_gcal_disconnect']);
    }

    public function register_menus() {
        add_menu_page(
            'Komentované Prechádzky',
            'Prechádzky',
            'manage_options',
            'kp-walks',
            [$this, 'page_walks'],
            'dashicons-location-alt',
            30
        );
        add_submenu_page('kp-walks', 'Termíny', 'Termíny', 'manage_options', 'kp-walks', [$this, 'page_walks']);
        add_submenu_page('kp-walks', 'Rezervácie', 'Rezervácie', 'manage_options', 'kp-bookings', [$this, 'page_bookings']);
        add_submenu_page('kp-walks', 'Nastavenia', 'Nastavenia', 'manage_options', 'kp-settings', [$this, 'page_settings']);
    }

    public function enqueue_scripts($hook) {
        if (strpos($hook, 'kp-') === false) return;
        wp_enqueue_style('kp-admin', KP_URL . 'assets/css/admin.css', [], KP_VERSION);
        wp_enqueue_script('kp-admin', KP_URL . 'assets/js/admin.js', ['jquery'], KP_VERSION, true);
        wp_localize_script('kp-admin', 'kp_admin', [
            'ajax_url' => admin_url('admin-ajax.php'),
            'nonce'    => wp_create_nonce('kp_admin_nonce'),
        ]);
    }

    // ---- Pages ----

    public function page_walks() {
        $walks = KP_Database::get_walks(['status' => 'all', 'limit' => 200]);
        ?>
        <div class="wrap kp-wrap">
            <h1>Termíny prechádzok <button class="button button-primary" id="kp-add-walk-btn">+ Pridať termín</button></h1>

            <?php if (isset($_GET['msg'])): ?>
                <div class="notice notice-success is-dismissible"><p><?php echo esc_html(urldecode($_GET['msg'])); ?></p></div>
            <?php endif; ?>

            <!-- Add Walk Modal -->
            <div id="kp-modal-add-walk" class="kp-modal" style="display:none;">
                <div class="kp-modal-content">
                    <h2>Pridať nový termín</h2>
                    <form id="kp-form-add-walk">
                        <table class="form-table">
                            <tr>
                                <th><label for="walk_date">Dátum a čas *</label></th>
                                <td><input type="datetime-local" name="walk_date" id="walk_date" required class="regular-text"></td>
                            </tr>
                            <tr>
                                <th><label for="meeting_point">Miesto stretnutia</label></th>
                                <td><input type="text" name="meeting_point" id="meeting_point" class="regular-text" placeholder="napr. Hlavné námestie, fontána"></td>
                            </tr>
                            <tr>
                                <th><label for="description">Popis (voliteľný)</label></th>
                                <td><textarea name="description" id="description" rows="3" class="large-text"></textarea></td>
                            </tr>
                            <tr>
                                <th><label>Kapacita</label></th>
                                <td>
                                    Min: <input type="number" name="min_capacity" value="10" min="1" max="50" style="width:60px">
                                    Max: <input type="number" name="max_capacity" value="20" min="1" max="100" style="width:60px">
                                </td>
                            </tr>
                        </table>
                        <p>
                            <button type="submit" class="button button-primary">Uložiť</button>
                            <button type="button" class="button kp-modal-close">Zrušiť</button>
                        </p>
                        <div class="kp-msg"></div>
                    </form>
                </div>
            </div>

            <!-- Reschedule Modal -->
            <div id="kp-modal-reschedule" class="kp-modal" style="display:none;">
                <div class="kp-modal-content">
                    <h2>Presunúť termín</h2>
                    <form id="kp-form-reschedule">
                        <input type="hidden" name="walk_id" id="rs_walk_id">
                        <table class="form-table">
                            <tr>
                                <th><label>Nový dátum a čas *</label></th>
                                <td><input type="datetime-local" name="new_date" id="rs_new_date" required class="regular-text"></td>
                            </tr>
                            <tr>
                                <th><label>Nové miesto stretnutia</label></th>
                                <td><input type="text" name="new_meeting_point" id="rs_meeting_point" class="regular-text"></td>
                            </tr>
                            <tr>
                                <th><label>Dôvod presunutia</label></th>
                                <td><textarea name="reason" rows="2" class="large-text"></textarea></td>
                            </tr>
                        </table>
                        <p class="description">Všetkým prihláseným bude zaslaný email o novom termíne.</p>
                        <p>
                            <button type="submit" class="button button-primary">Presunúť a notifikovať</button>
                            <button type="button" class="button kp-modal-close">Zrušiť</button>
                        </p>
                        <div class="kp-msg"></div>
                    </form>
                </div>
            </div>

            <!-- Cancel Modal -->
            <div id="kp-modal-cancel" class="kp-modal" style="display:none;">
                <div class="kp-modal-content">
                    <h2>Zrušiť termín</h2>
                    <form id="kp-form-cancel">
                        <input type="hidden" name="walk_id" id="cancel_walk_id">
                        <table class="form-table">
                            <tr>
                                <th><label>Dôvod zrušenia</label></th>
                                <td><textarea name="reason" rows="2" class="large-text"></textarea></td>
                            </tr>
                        </table>
                        <p class="description">Všetkým prihláseným bude zaslaný email o zrušení.</p>
                        <p>
                            <button type="submit" class="button button-primary kp-btn-danger">Zrušiť termín a notifikovať</button>
                            <button type="button" class="button kp-modal-close">Späť</button>
                        </p>
                        <div class="kp-msg"></div>
                    </form>
                </div>
            </div>

            <table class="wp-list-table widefat fixed striped kp-table">
                <thead>
                    <tr>
                        <th>Dátum a čas</th>
                        <th>Miesto</th>
                        <th>Kapacita</th>
                        <th>Prihlásení</th>
                        <th>Stav</th>
                        <th>Akcie</th>
                    </tr>
                </thead>
                <tbody>
                <?php if (empty($walks)): ?>
                    <tr><td colspan="6">Zatiaľ žiadne termíny. <a href="#" id="kp-add-walk-btn-empty">Pridajte prvý termín.</a></td></tr>
                <?php else: foreach ($walks as $w): ?>
                    <?php
                    $date = date_i18n('j. F Y (l), H:i', strtotime($w->walk_date));
                    $spots_left = $w->max_capacity - $w->total_people;
                    $capacity_class = $w->total_people < $w->min_capacity ? 'kp-low' : ($spots_left <= 2 ? 'kp-full' : 'kp-ok');
                    $status_labels = [
                        'active'      => '<span class="kp-badge kp-badge-green">Aktívny</span>',
                        'cancelled'   => '<span class="kp-badge kp-badge-red">Zrušený</span>',
                        'rescheduled' => '<span class="kp-badge kp-badge-orange">Presunutý</span>',
                        'completed'   => '<span class="kp-badge kp-badge-gray">Ukončený</span>',
                    ];
                    ?>
                    <tr>
                        <td><strong><?php echo esc_html($date); ?></strong></td>
                        <td><?php echo esc_html($w->meeting_point ?: '—'); ?></td>
                        <td>
                            <span class="<?php echo $capacity_class; ?>">
                                <?php echo (int)$w->total_people; ?> / <?php echo (int)$w->max_capacity; ?>
                                (min <?php echo (int)$w->min_capacity; ?>)
                            </span>
                        </td>
                        <td>
                            <?php if ($w->total_bookings > 0): ?>
                                <a href="<?php echo admin_url('admin.php?page=kp-bookings&walk_id=' . $w->id); ?>">
                                    <?php echo (int)$w->total_bookings; ?> rezervácií
                                </a>
                            <?php else: echo '0 rezervácií'; endif; ?>
                        </td>
                        <td><?php echo $status_labels[$w->status] ?? esc_html($w->status); ?></td>
                        <td class="kp-actions">
                            <?php if ($w->status === 'active'): ?>
                                <button class="button kp-btn-reschedule"
                                    data-id="<?php echo $w->id; ?>"
                                    data-meeting="<?php echo esc_attr($w->meeting_point); ?>">Presunúť</button>
                                <button class="button kp-btn-cancel-walk"
                                    data-id="<?php echo $w->id; ?>">Zrušiť</button>
                            <?php endif; ?>
                            <?php if ($w->total_bookings == 0): ?>
                                <button class="button kp-btn-delete-walk"
                                    data-id="<?php echo $w->id; ?>">Odstrániť</button>
                            <?php endif; ?>
                        </td>
                    </tr>
                <?php endforeach; endif; ?>
                </tbody>
            </table>
        </div>
        <?php
    }

    public function page_bookings() {
        $walk_id = isset($_GET['walk_id']) ? (int)$_GET['walk_id'] : null;
        $walks = KP_Database::get_walks(['status' => 'all', 'limit' => 200]);
        $bookings = KP_Database::get_bookings(['walk_id' => $walk_id, 'limit' => 500]);
        $current_walk = $walk_id ? KP_Database::get_walk($walk_id) : null;
        ?>
        <div class="wrap kp-wrap">
            <h1>Rezervácie</h1>

            <form method="get" style="margin-bottom:16px;">
                <input type="hidden" name="page" value="kp-bookings">
                <select name="walk_id" onchange="this.form.submit()" style="margin-right:8px;">
                    <option value="">— Všetky termíny —</option>
                    <?php foreach ($walks as $w): ?>
                        <option value="<?php echo $w->id; ?>" <?php selected($walk_id, $w->id); ?>>
                            <?php echo esc_html(date_i18n('j. F Y H:i', strtotime($w->walk_date))); ?>
                            (<?php echo (int)$w->total_people; ?>/<?php echo (int)$w->max_capacity; ?>)
                        </option>
                    <?php endforeach; ?>
                </select>
            </form>

            <?php if ($current_walk): ?>
                <div class="kp-walk-info">
                    <strong>Termín:</strong> <?php echo date_i18n('j. F Y (l), H:i', strtotime($current_walk->walk_date)); ?>
                    | <strong>Miesto:</strong> <?php echo esc_html($current_walk->meeting_point ?: '—'); ?>
                    | <strong>Prihlásení:</strong> <?php echo (int)$current_walk->total_people; ?> / <?php echo (int)$current_walk->max_capacity; ?>
                </div>
            <?php endif; ?>

            <table class="wp-list-table widefat fixed striped kp-table">
                <thead>
                    <tr>
                        <th>Meno</th>
                        <th>Email</th>
                        <th>Telefón</th>
                        <th>Termín</th>
                        <th>Osôb</th>
                        <th>Suma</th>
                        <th>Platba</th>
                        <th>Stav</th>
                        <th>Akcie</th>
                    </tr>
                </thead>
                <tbody>
                <?php if (empty($bookings)): ?>
                    <tr><td colspan="9">Žiadne rezervácie.</td></tr>
                <?php else: foreach ($bookings as $b):
                    $price = number_format($b->num_people * KP_PRICE_PER_PERSON, 2, ',', ' ');
                    ?>
                    <tr id="kp-booking-<?php echo $b->id; ?>">
                        <td><strong><?php echo esc_html($b->first_name . ' ' . $b->last_name); ?></strong></td>
                        <td><a href="mailto:<?php echo esc_attr($b->email); ?>"><?php echo esc_html($b->email); ?></a></td>
                        <td><?php echo esc_html($b->phone); ?></td>
                        <td><?php echo esc_html(date_i18n('j.n.Y H:i', strtotime($b->walk_date))); ?></td>
                        <td><?php echo (int)$b->num_people; ?></td>
                        <td><?php echo $price; ?> €</td>
                        <td>
                            <?php if ($b->payment_confirmed): ?>
                                <span class="kp-badge kp-badge-green">✓ Zaplatené</span>
                            <?php else: ?>
                                <span class="kp-badge kp-badge-orange">Čaká</span>
                            <?php endif; ?>
                        </td>
                        <td>
                            <?php
                            $status_map = ['pending' => 'Prihlásený', 'confirmed' => 'Potvrdený', 'cancelled' => 'Zrušený'];
                            echo esc_html($status_map[$b->status] ?? $b->status);
                            ?>
                        </td>
                        <td class="kp-actions">
                            <?php if (!$b->payment_confirmed && $b->status !== 'cancelled'): ?>
                                <button class="button button-primary kp-btn-confirm-payment" data-id="<?php echo $b->id; ?>">
                                    Potvrdiť platbu
                                </button>
                            <?php endif; ?>
                            <?php if ($b->status !== 'cancelled'): ?>
                                <button class="button kp-btn-cancel-booking" data-id="<?php echo $b->id; ?>">
                                    Zrušiť
                                </button>
                            <?php endif; ?>
                        </td>
                    </tr>
                <?php endforeach; endif; ?>
                </tbody>
            </table>
        </div>
        <?php
    }

    public function page_settings() {
        $gcal = new KP_Google_Calendar();
        $connected = $gcal->is_connected();
        $calendars = $connected ? $gcal->get_calendars() : [];

        if (isset($_GET['gcal_connected'])): ?>
            <div class="notice notice-success"><p>Google Kalendár bol úspešne prepojený!</p></div>
        <?php endif;
        if (isset($_GET['gcal_error'])): ?>
            <div class="notice notice-error"><p>Chyba pri pripájaní Google Kalendára. Skúste znova.</p></div>
        <?php endif; ?>

        <div class="wrap kp-wrap">
            <h1>Nastavenia — Komentované Prechádzky</h1>
            <form id="kp-settings-form">
                <h2>Základné nastavenia</h2>
                <table class="form-table">
                    <tr>
                        <th><label>darujme.sk odkaz</label></th>
                        <td>
                            <input type="url" name="kp_darujme_url" value="<?php echo esc_attr(get_option('kp_darujme_url', '')); ?>" class="large-text" placeholder="https://darujme.sk/...">
                            <p class="description">Odkaz na Vašu kampaň na darujme.sk (cena: <?php echo KP_PRICE_PER_PERSON; ?> €/os.)</p>
                        </td>
                    </tr>
                    <tr>
                        <th><label>Meno odosielateľa emailov</label></th>
                        <td><input type="text" name="kp_email_from_name" value="<?php echo esc_attr(get_option('kp_email_from_name', get_bloginfo('name'))); ?>" class="regular-text"></td>
                    </tr>
                    <tr>
                        <th><label>Email odosielateľa</label></th>
                        <td><input type="email" name="kp_email_from" value="<?php echo esc_attr(get_option('kp_email_from', get_option('admin_email'))); ?>" class="regular-text"></td>
                    </tr>
                    <tr>
                        <th><label>Kontrola kapacity (dni vopred)</label></th>
                        <td>
                            <input type="number" name="kp_days_ahead_check" value="<?php echo esc_attr(get_option('kp_days_ahead_check', 7)); ?>" min="1" max="30" style="width:70px"> dní
                            <p class="description">Ak je menej ako minimum prihlásených X dní pred termínom, dostanete email upozornenie.</p>
                        </td>
                    </tr>
                </table>

                <h2>Google Kalendár</h2>
                <table class="form-table">
                    <?php if (!$connected): ?>
                    <tr>
                        <th><label>Google Client ID</label></th>
                        <td>
                            <input type="text" name="kp_gcal_client_id" value="<?php echo esc_attr(get_option('kp_gcal_client_id', '')); ?>" class="large-text" placeholder="....apps.googleusercontent.com">
                        </td>
                    </tr>
                    <tr>
                        <th><label>Google Client Secret</label></th>
                        <td>
                            <input type="password" name="kp_gcal_client_secret" value="<?php echo esc_attr(get_option('kp_gcal_client_secret', '')); ?>" class="regular-text">
                            <p class="description">
                                <a href="https://console.cloud.google.com/apis/credentials" target="_blank">Vytvorte OAuth 2.0 credentials</a> v Google Cloud Console.
                                Povolený redirect URI: <code><?php echo esc_html(add_query_arg('kp_oauth_callback', '1', home_url('/'))); ?></code>
                            </p>
                        </td>
                    </tr>
                    <?php else: ?>
                    <tr>
                        <th>Stav</th>
                        <td>
                            <span class="kp-badge kp-badge-green">✓ Prepojený</span>
                            <button type="button" class="button" id="kp-gcal-disconnect">Odpojiť</button>
                        </td>
                    </tr>
                    <tr>
                        <th><label>Kalendár</label></th>
                        <td>
                            <select name="kp_gcal_calendar_id">
                                <?php foreach ($calendars as $cal): ?>
                                    <option value="<?php echo esc_attr($cal['id']); ?>" <?php selected(get_option('kp_gcal_calendar_id', 'primary'), $cal['id']); ?>>
                                        <?php echo esc_html($cal['summary']); ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </td>
                    </tr>
                    <?php endif; ?>
                </table>

                <p>
                    <button type="submit" class="button button-primary">Uložiť nastavenia</button>
                    <?php if (!$connected && get_option('kp_gcal_client_id')): ?>
                        <a href="<?php echo esc_url($gcal->get_auth_url()); ?>" class="button" style="margin-left:8px;">Pripojiť Google Kalendár</a>
                    <?php endif; ?>
                </p>
                <div class="kp-msg"></div>
            </form>
        </div>
        <?php
    }

    // ---- AJAX Handlers ----

    private function verify_nonce() {
        check_ajax_referer('kp_admin_nonce', 'nonce');
        if (!current_user_can('manage_options')) wp_send_json_error(['msg' => 'Prístup zamietnutý.']);
    }

    public function ajax_add_walk() {
        $this->verify_nonce();

        $walk_date = sanitize_text_field($_POST['walk_date'] ?? '');
        if (!$walk_date) wp_send_json_error(['msg' => 'Dátum je povinný.']);

        $dt = DateTime::createFromFormat('Y-m-d\TH:i', $walk_date);
        if (!$dt) wp_send_json_error(['msg' => 'Neplatný formát dátumu.']);

        $id = KP_Database::insert_walk([
            'walk_date'     => $dt->format('Y-m-d H:i:s'),
            'meeting_point' => sanitize_text_field($_POST['meeting_point'] ?? ''),
            'description'   => sanitize_textarea_field($_POST['description'] ?? ''),
            'min_capacity'  => absint($_POST['min_capacity'] ?? 10),
            'max_capacity'  => absint($_POST['max_capacity'] ?? 20),
        ]);

        if (!$id) wp_send_json_error(['msg' => 'Chyba pri ukladaní.']);

        $walk = KP_Database::get_walk($id);
        $gcal = new KP_Google_Calendar();
        $gcal->create_event($walk);

        wp_send_json_success(['msg' => 'Termín bol pridaný.']);
    }

    public function ajax_delete_walk() {
        $this->verify_nonce();
        $id = absint($_POST['walk_id'] ?? 0);
        $walk = KP_Database::get_walk($id);
        if (!$walk) wp_send_json_error(['msg' => 'Termín nenájdený.']);

        $gcal = new KP_Google_Calendar();
        $gcal->delete_event($walk);
        KP_Database::delete_walk($id);
        wp_send_json_success(['msg' => 'Termín bol odstránený.']);
    }

    public function ajax_cancel_walk() {
        $this->verify_nonce();
        $id     = absint($_POST['walk_id'] ?? 0);
        $reason = sanitize_textarea_field($_POST['reason'] ?? '');
        $walk   = KP_Database::get_walk($id);
        if (!$walk) wp_send_json_error(['msg' => 'Termín nenájdený.']);

        KP_Database::update_walk($id, ['status' => 'cancelled', 'cancel_reason' => $reason]);

        $bookings = KP_Database::get_bookings(['walk_id' => $id, 'status' => 'all']);
        foreach ($bookings as $b) {
            if ($b->status !== 'cancelled') {
                KP_Emails::send_walk_cancelled($b, $walk, $reason);
            }
        }

        $gcal = new KP_Google_Calendar();
        $gcal->delete_event($walk);

        wp_send_json_success(['msg' => 'Termín bol zrušený a emaily odoslané.']);
    }

    public function ajax_reschedule_walk() {
        $this->verify_nonce();
        $id        = absint($_POST['walk_id'] ?? 0);
        $new_date  = sanitize_text_field($_POST['new_date'] ?? '');
        $reason    = sanitize_textarea_field($_POST['reason'] ?? '');
        $new_mp    = sanitize_text_field($_POST['new_meeting_point'] ?? '');

        if (!$new_date) wp_send_json_error(['msg' => 'Nový dátum je povinný.']);
        $dt = DateTime::createFromFormat('Y-m-d\TH:i', $new_date);
        if (!$dt) wp_send_json_error(['msg' => 'Neplatný formát dátumu.']);

        $old_walk = KP_Database::get_walk($id);
        if (!$old_walk) wp_send_json_error(['msg' => 'Termín nenájdený.']);

        // Create new walk
        $new_id = KP_Database::insert_walk([
            'walk_date'     => $dt->format('Y-m-d H:i:s'),
            'meeting_point' => $new_mp ?: $old_walk->meeting_point,
            'description'   => $old_walk->description,
            'min_capacity'  => $old_walk->min_capacity,
            'max_capacity'  => $old_walk->max_capacity,
        ]);

        KP_Database::update_walk($id, ['status' => 'rescheduled', 'rescheduled_to' => $new_id, 'cancel_reason' => $reason]);

        $new_walk = KP_Database::get_walk($new_id);
        $gcal     = new KP_Google_Calendar();
        $gcal->delete_event($old_walk);
        $gcal->create_event($new_walk);

        $bookings = KP_Database::get_bookings(['walk_id' => $id, 'status' => 'all']);
        foreach ($bookings as $b) {
            if ($b->status !== 'cancelled') {
                KP_Emails::send_walk_rescheduled($b, $old_walk, $new_walk, $reason);
            }
        }

        wp_send_json_success(['msg' => 'Termín bol presunutý a emaily odoslané.']);
    }

    public function ajax_confirm_payment() {
        $this->verify_nonce();
        $id      = absint($_POST['booking_id'] ?? 0);
        $booking = KP_Database::get_booking($id);
        if (!$booking) wp_send_json_error(['msg' => 'Rezervácia nenájdená.']);

        KP_Database::update_booking($id, [
            'payment_confirmed'    => 1,
            'payment_confirmed_at' => current_time('mysql'),
            'payment_confirmed_by' => get_current_user_id(),
            'status'               => 'confirmed',
        ]);

        KP_Emails::send_payment_confirmed($booking);

        // Update Google Calendar
        $walk = KP_Database::get_walk($booking->walk_id);
        $gcal = new KP_Google_Calendar();
        $gcal->update_event($walk);

        wp_send_json_success(['msg' => 'Platba potvrdená a email odoslaný.']);
    }

    public function ajax_cancel_booking() {
        $this->verify_nonce();
        $id      = absint($_POST['booking_id'] ?? 0);
        $booking = KP_Database::get_booking($id);
        if (!$booking) wp_send_json_error(['msg' => 'Rezervácia nenájdená.']);

        KP_Database::update_booking($id, ['status' => 'cancelled']);

        $walk = KP_Database::get_walk($booking->walk_id);
        $gcal = new KP_Google_Calendar();
        $gcal->update_event($walk);

        wp_send_json_success(['msg' => 'Rezervácia bola zrušená.']);
    }

    public function ajax_save_settings() {
        $this->verify_nonce();
        $fields = [
            'kp_darujme_url'        => 'esc_url_raw',
            'kp_email_from_name'    => 'sanitize_text_field',
            'kp_email_from'         => 'sanitize_email',
            'kp_days_ahead_check'   => 'absint',
            'kp_gcal_client_id'     => 'sanitize_text_field',
            'kp_gcal_client_secret' => 'sanitize_text_field',
            'kp_gcal_calendar_id'   => 'sanitize_text_field',
        ];
        foreach ($fields as $key => $sanitize) {
            if (isset($_POST[$key])) {
                update_option($key, $sanitize($_POST[$key]));
            }
        }
        wp_send_json_success(['msg' => 'Nastavenia uložené.']);
    }

    public function ajax_gcal_disconnect() {
        $this->verify_nonce();
        $gcal = new KP_Google_Calendar();
        $gcal->disconnect();
        wp_send_json_success(['msg' => 'Google Kalendár bol odpojený.']);
    }
}
