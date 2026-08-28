<?php
defined('ABSPATH') || exit;

class KP_Google_Calendar {

    private $client_id;
    private $client_secret;
    private $calendar_id;
    private $access_token;
    private $token_data;

    public function __construct() {
        $this->client_id     = get_option('kp_gcal_client_id', '');
        $this->client_secret = get_option('kp_gcal_client_secret', '');
        $this->calendar_id   = get_option('kp_gcal_calendar_id', 'primary');
        $this->token_data    = get_option('kp_gcal_token', []);

        add_action('init', [$this, 'handle_oauth_callback']);
    }

    public function is_connected() {
        return !empty($this->client_id) && !empty($this->client_secret) && !empty($this->token_data);
    }

    public function get_auth_url() {
        $redirect_uri = $this->redirect_uri();
        $params = http_build_query([
            'client_id'     => $this->client_id,
            'redirect_uri'  => $redirect_uri,
            'response_type' => 'code',
            'scope'         => 'https://www.googleapis.com/auth/calendar',
            'access_type'   => 'offline',
            'prompt'        => 'consent',
            'state'         => wp_create_nonce('kp_oauth'),
        ]);
        return "https://accounts.google.com/o/oauth2/auth?{$params}";
    }

    public function handle_oauth_callback() {
        if (!isset($_GET['kp_oauth_callback']) || $_GET['kp_oauth_callback'] !== '1') return;
        if (!isset($_GET['code'])) return;
        if (!wp_verify_nonce($_GET['state'] ?? '', 'kp_oauth')) {
            wp_die('Neplatný bezpečnostný token.');
        }
        if (!current_user_can('manage_options')) {
            wp_die('Prístup zamietnutý.');
        }

        $code = sanitize_text_field($_GET['code']);
        $response = wp_remote_post('https://oauth2.googleapis.com/token', [
            'body' => [
                'code'          => $code,
                'client_id'     => $this->client_id,
                'client_secret' => $this->client_secret,
                'redirect_uri'  => $this->redirect_uri(),
                'grant_type'    => 'authorization_code',
            ],
        ]);

        if (is_wp_error($response)) {
            wp_redirect(admin_url('admin.php?page=kp-settings&gcal_error=1'));
            exit;
        }

        $token = json_decode(wp_remote_retrieve_body($response), true);
        if (!empty($token['access_token'])) {
            $token['created'] = time();
            update_option('kp_gcal_token', $token);
            wp_redirect(admin_url('admin.php?page=kp-settings&gcal_connected=1'));
        } else {
            wp_redirect(admin_url('admin.php?page=kp-settings&gcal_error=1'));
        }
        exit;
    }

    public function disconnect() {
        delete_option('kp_gcal_token');
    }

    private function redirect_uri() {
        return add_query_arg('kp_oauth_callback', '1', home_url('/'));
    }

    private function get_access_token() {
        if (empty($this->token_data)) return null;

        $expires_at = ($this->token_data['created'] ?? 0) + ($this->token_data['expires_in'] ?? 3600) - 60;
        if (time() < $expires_at) {
            return $this->token_data['access_token'];
        }

        if (empty($this->token_data['refresh_token'])) return null;

        $response = wp_remote_post('https://oauth2.googleapis.com/token', [
            'body' => [
                'client_id'     => $this->client_id,
                'client_secret' => $this->client_secret,
                'refresh_token' => $this->token_data['refresh_token'],
                'grant_type'    => 'refresh_token',
            ],
        ]);

        if (is_wp_error($response)) return null;

        $new_token = json_decode(wp_remote_retrieve_body($response), true);
        if (!empty($new_token['access_token'])) {
            $new_token['refresh_token'] = $this->token_data['refresh_token'];
            $new_token['created'] = time();
            update_option('kp_gcal_token', $new_token);
            $this->token_data = $new_token;
            return $new_token['access_token'];
        }

        return null;
    }

    private function api_request($method, $endpoint, $body = null) {
        $token = $this->get_access_token();
        if (!$token) return null;

        $args = [
            'method'  => $method,
            'headers' => [
                'Authorization' => "Bearer {$token}",
                'Content-Type'  => 'application/json',
            ],
        ];
        if ($body) {
            $args['body'] = json_encode($body);
        }

        $url = "https://www.googleapis.com/calendar/v3/calendars/{$this->calendar_id}/events" . $endpoint;
        $response = wp_remote_request($url, $args);

        if (is_wp_error($response)) return null;
        return json_decode(wp_remote_retrieve_body($response), true);
    }

    private function build_event_body($walk, $bookings = []) {
        $date_i = new DateTime($walk->walk_date);
        $date_end = clone $date_i;
        $date_end->modify('+2 hours');

        $total = array_sum(array_column($bookings, 'num_people'));
        $desc_lines = ["Komentovaná prechádzka\n"];
        $desc_lines[] = "Prihlásení ({$total}/{$walk->max_capacity}):";
        foreach ($bookings as $i => $b) {
            $paid = $b->payment_confirmed ? '✓' : '○';
            $desc_lines[] = ($i + 1) . ". {$paid} {$b->first_name} {$b->last_name} | {$b->email} | {$b->phone} | {$b->num_people} os.";
        }
        $desc_lines[] = "\nMin: {$walk->min_capacity} | Max: {$walk->max_capacity}";
        if ($walk->meeting_point) {
            $desc_lines[] = "Miesto: {$walk->meeting_point}";
        }

        return [
            'summary'     => 'Komentovaná prechádzka',
            'description' => implode("\n", $desc_lines),
            'start'       => ['dateTime' => $date_i->format('c'), 'timeZone' => 'Europe/Bratislava'],
            'end'         => ['dateTime' => $date_end->format('c'), 'timeZone' => 'Europe/Bratislava'],
            'location'    => $walk->meeting_point ?? '',
        ];
    }

    public function create_event($walk) {
        if (!$this->is_connected()) return null;
        $bookings = KP_Database::get_bookings(['walk_id' => $walk->id, 'status' => 'pending']);
        $result = $this->api_request('POST', '', $this->build_event_body($walk, $bookings));
        if (!empty($result['id'])) {
            KP_Database::update_walk($walk->id, ['google_event_id' => $result['id']]);
            return $result['id'];
        }
        return null;
    }

    public function update_event($walk) {
        if (!$this->is_connected() || empty($walk->google_event_id)) return;
        $bookings = KP_Database::get_bookings(['walk_id' => $walk->id, 'status' => 'pending']);
        $this->api_request('PUT', '/' . $walk->google_event_id, $this->build_event_body($walk, $bookings));
    }

    public function delete_event($walk) {
        if (!$this->is_connected() || empty($walk->google_event_id)) return;
        $this->api_request('DELETE', '/' . $walk->google_event_id);
    }

    public function get_calendars() {
        $token = $this->get_access_token();
        if (!$token) return [];

        $response = wp_remote_get('https://www.googleapis.com/calendar/v3/users/me/calendarList', [
            'headers' => ['Authorization' => "Bearer {$token}"],
        ]);

        if (is_wp_error($response)) return [];
        $data = json_decode(wp_remote_retrieve_body($response), true);
        return $data['items'] ?? [];
    }
}
