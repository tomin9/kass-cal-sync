<?php
defined('ABSPATH') || exit;

class KP_Database {

    /** Zvýš pri každej zmene schémy, aby sa spustila migrácia. */
    const DB_VERSION        = '1.1.0';
    const OPTION_DB_VERSION = 'kp_db_version';

    /**
     * Dorovná schému existujúcej instalácie na DB_VERSION.
     * Beží pri aktivácii aj pri načítaní pluginu (lacný option check).
     */
    public static function maybe_upgrade() {
        if (get_option(self::OPTION_DB_VERSION) === self::DB_VERSION) {
            return;
        }
        self::create_tables();
        self::add_walk_price_column();
        update_option(self::OPTION_DB_VERSION, self::DB_VERSION);
    }

    /**
     * Pridá kp_walks.price_per_person.
     *
     * dbDelta() nedokáže doplniť stĺpce do už existujúcej tabuľky, keď je dotaz
     * napísaný ako "CREATE TABLE IF NOT EXISTS" – názov tabuľky si z neho prečíta
     * ako "IF" a diff schémy preskočí. Preto stĺpec pridávame explicitne
     * a idempotentne.
     */
    private static function add_walk_price_column() {
        global $wpdb;
        $table = $wpdb->prefix . 'kp_walks';

        $exists = $wpdb->get_var($wpdb->prepare(
            "SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS
             WHERE table_schema = DATABASE() AND table_name = %s AND column_name = 'price_per_person'",
            $table
        ));

        if (!$exists) {
            $wpdb->query("ALTER TABLE {$table} ADD COLUMN price_per_person DECIMAL(6,2) DEFAULT NULL AFTER meeting_point");
        }
    }

    public static function create_tables() {
        global $wpdb;
        $charset = $wpdb->get_charset_collate();

        $walks_table = $wpdb->prefix . 'kp_walks';
        $bookings_table = $wpdb->prefix . 'kp_bookings';

        $sql = "
        CREATE TABLE IF NOT EXISTS {$walks_table} (
            id              INT AUTO_INCREMENT PRIMARY KEY,
            walk_date       DATETIME NOT NULL,
            description     TEXT,
            meeting_point   VARCHAR(255),
            price_per_person DECIMAL(6,2) DEFAULT NULL,
            max_capacity    INT DEFAULT 20,
            min_capacity    INT DEFAULT 10,
            status          ENUM('active','cancelled','rescheduled','completed') DEFAULT 'active',
            google_event_id VARCHAR(255),
            cancel_reason   TEXT,
            rescheduled_to  INT DEFAULT NULL,
            created_at      DATETIME DEFAULT CURRENT_TIMESTAMP
        ) {$charset};

        CREATE TABLE IF NOT EXISTS {$bookings_table} (
            id                    INT AUTO_INCREMENT PRIMARY KEY,
            walk_id               INT NOT NULL,
            first_name            VARCHAR(100) NOT NULL,
            last_name             VARCHAR(100) NOT NULL,
            email                 VARCHAR(255) NOT NULL,
            phone                 VARCHAR(50) NOT NULL,
            num_people            INT DEFAULT 1,
            status                ENUM('pending','confirmed','cancelled') DEFAULT 'pending',
            payment_confirmed     TINYINT(1) DEFAULT 0,
            payment_confirmed_at  DATETIME,
            payment_confirmed_by  INT DEFAULT NULL,
            notes                 TEXT,
            created_at            DATETIME DEFAULT CURRENT_TIMESTAMP
        ) {$charset};
        ";

        require_once ABSPATH . 'wp-admin/includes/upgrade.php';
        dbDelta($sql);
    }

    // --- Walks ---

    public static function get_walks($args = []) {
        global $wpdb;
        $defaults = [
            'status'     => 'active',
            'future_only' => false,
            'limit'      => 50,
        ];
        $args = wp_parse_args($args, $defaults);

        $where = ['1=1'];
        $params = [];

        if ($args['status'] !== 'all') {
            $where[] = 'w.status = %s';
            $params[] = $args['status'];
        }
        if ($args['future_only']) {
            $where[] = 'w.walk_date >= NOW()';
        }

        $where_sql = implode(' AND ', $where);
        $limit_sql = absint($args['limit']);

        $query = "
            SELECT w.*,
                COALESCE(SUM(CASE WHEN b.status != 'cancelled' THEN b.num_people ELSE 0 END), 0) AS total_people,
                COUNT(CASE WHEN b.status != 'cancelled' THEN b.id END) AS total_bookings,
                COUNT(CASE WHEN b.status != 'cancelled' AND b.payment_confirmed = 1 THEN b.id END) AS confirmed_bookings
            FROM {$wpdb->prefix}kp_walks w
            LEFT JOIN {$wpdb->prefix}kp_bookings b ON b.walk_id = w.id
            WHERE {$where_sql}
            GROUP BY w.id
            ORDER BY w.walk_date ASC
            LIMIT {$limit_sql}
        ";

        if (!empty($params)) {
            $query = $wpdb->prepare($query, $params);
        }

        return $wpdb->get_results($query);
    }

    public static function get_walk($id) {
        global $wpdb;
        return $wpdb->get_row($wpdb->prepare(
            "SELECT w.*,
                COALESCE(SUM(CASE WHEN b.status != 'cancelled' THEN b.num_people ELSE 0 END), 0) AS total_people
             FROM {$wpdb->prefix}kp_walks w
             LEFT JOIN {$wpdb->prefix}kp_bookings b ON b.walk_id = w.id
             WHERE w.id = %d
             GROUP BY w.id",
            $id
        ));
    }

    public static function insert_walk($data) {
        global $wpdb;
        $wpdb->insert($wpdb->prefix . 'kp_walks', $data);
        return $wpdb->insert_id;
    }

    public static function update_walk($id, $data) {
        global $wpdb;
        return $wpdb->update($wpdb->prefix . 'kp_walks', $data, ['id' => $id]);
    }

    public static function delete_walk($id) {
        global $wpdb;
        return $wpdb->delete($wpdb->prefix . 'kp_walks', ['id' => $id]);
    }

    // --- Bookings ---

    public static function get_bookings($args = []) {
        global $wpdb;
        $defaults = ['walk_id' => null, 'status' => 'all', 'limit' => 100];
        $args = wp_parse_args($args, $defaults);

        $where = ['1=1'];
        $params = [];

        if ($args['walk_id']) {
            $where[] = 'b.walk_id = %d';
            $params[] = $args['walk_id'];
        }
        if ($args['status'] !== 'all') {
            $where[] = 'b.status = %s';
            $params[] = $args['status'];
        }

        $where_sql = implode(' AND ', $where);
        $limit_sql = absint($args['limit']);

        $query = "
            SELECT b.*, w.walk_date, w.price_per_person
            FROM {$wpdb->prefix}kp_bookings b
            JOIN {$wpdb->prefix}kp_walks w ON w.id = b.walk_id
            WHERE {$where_sql}
            ORDER BY b.created_at DESC
            LIMIT {$limit_sql}
        ";

        if (!empty($params)) {
            $query = $wpdb->prepare($query, $params);
        }

        return $wpdb->get_results($query);
    }

    public static function get_booking($id) {
        global $wpdb;
        return $wpdb->get_row($wpdb->prepare(
            "SELECT b.*, w.walk_date, w.meeting_point, w.description, w.price_per_person
             FROM {$wpdb->prefix}kp_bookings b
             JOIN {$wpdb->prefix}kp_walks w ON w.id = b.walk_id
             WHERE b.id = %d",
            $id
        ));
    }

    public static function insert_booking($data) {
        global $wpdb;
        $wpdb->insert($wpdb->prefix . 'kp_bookings', $data);
        return $wpdb->insert_id;
    }

    public static function update_booking($id, $data) {
        global $wpdb;
        return $wpdb->update($wpdb->prefix . 'kp_bookings', $data, ['id' => $id]);
    }

    public static function get_available_spots($walk_id) {
        global $wpdb;
        $walk = self::get_walk($walk_id);
        if (!$walk) return 0;
        return max(0, $walk->max_capacity - $walk->total_people);
    }
}
