<?php
defined('ABSPATH') || exit;

class KP_Emails {

    private static function get_from() {
        return [
            'name'  => get_option('kp_email_from_name', get_bloginfo('name')),
            'email' => get_option('kp_email_from', get_option('admin_email')),
        ];
    }

    private static function headers() {
        $from = self::get_from();
        return [
            'Content-Type: text/html; charset=UTF-8',
            "From: {$from['name']} <{$from['email']}>",
        ];
    }

    private static function wrap($content, $title) {
        $site = get_bloginfo('name');
        $logo_url = KP_URL . 'assets/img/logo.png';
        return "
        <!DOCTYPE html>
        <html>
        <head><meta charset='UTF-8'><style>
            body { font-family: Arial, sans-serif; background:#f4f4f4; margin:0; padding:0; }
            .wrap { max-width:600px; margin:30px auto; background:#fff; border-radius:8px; overflow:hidden; }
            .header { background:#000; color:#fff; padding:28px 32px; }
            .header h1 { margin:0; font-size:22px; }
            .body { padding:32px; color:#333; line-height:1.7; }
            .info-box { background:#f5f5f5; border-left:4px solid #000; padding:16px 20px; border-radius:4px; margin:20px 0; }
            .info-box p { margin:4px 0; }
            .btn { display:inline-block; background:#000; color:#fff !important; padding:14px 28px; border-radius:100px; text-decoration:none; font-weight:bold; margin:20px 0; }
            .footer { background:#f5f5f5; padding:16px 32px; font-size:12px; color:#666; text-align:center; }
        </style></head>
        <body>
        <div class='wrap'>
            <div class='header'><h1>{$site} — Komentované Prechádzky</h1></div>
            <div class='body'>{$content}</div>
            <div class='footer'>&copy; " . date('Y') . " {$site}</div>
        </div>
        </body></html>";
    }

    public static function send_booking_confirmation($booking) {
        $walk = KP_Database::get_walk($booking->walk_id);
        if (!$walk) return;

        $date = date_i18n('j. F Y (l) \o H:i', strtotime($walk->walk_date));
        $total_price = number_format($booking->num_people * KP_PRICE_PER_PERSON, 2, ',', ' ');
        $darujme_url = get_option('kp_darujme_url', '');
        $meeting = $walk->meeting_point ? esc_html($walk->meeting_point) : 'Bude upresnené';

        $people_text = $booking->num_people == 1 ? '1 osoba' : "{$booking->num_people} osoby/osôb";

        $content = "
        <p>Dobrý deň, <strong>{$booking->first_name} {$booking->last_name}</strong>,</p>
        <p>ďakujeme za prihlásenie na komentovanú prechádzku. Vaša rezervácia bola úspešne prijatá.</p>

        <div class='info-box'>
            <p><strong>Termín:</strong> {$date}</p>
            <p><strong>Miesto stretnutia:</strong> {$meeting}</p>
            <p><strong>Počet osôb:</strong> {$people_text}</p>
            <p><strong>Cena spolu:</strong> {$total_price} €</p>
        </div>

        <p><strong>Platba cez darujme.sk</strong><br>
        Prosíme Vás, dokončite registráciu zaplatením sumy <strong>{$total_price} €</strong> cez darujme.sk. Rezervácia bude potvrdená po overení platby.</p>

        <a href='" . esc_url($darujme_url) . "' class='btn'>Zaplatiť cez darujme.sk</a>

        <p>Do poznámky na darujme.sk uveďte prosím Vaše <strong>meno a dátum prechádzky</strong>, aby sme platbu vedeli priradiť.</p>
        <p>V prípade otázok nás kontaktujte na <a href='mailto:" . antispambot(get_option('admin_email')) . "'>" . antispambot(get_option('admin_email')) . "</a>.</p>
        <p>Tešíme sa na Vás!</p>
        ";

        wp_mail(
            $booking->email,
            'Potvrdenie rezervácie — Komentovaná prechádzka',
            self::wrap($content, 'Potvrdenie rezervácie'),
            self::headers()
        );
    }

    public static function send_payment_confirmed($booking) {
        $walk = KP_Database::get_walk($booking->walk_id);
        if (!$walk) return;

        $date = date_i18n('j. F Y (l) \o H:i', strtotime($walk->walk_date));
        $meeting = $walk->meeting_point ? esc_html($walk->meeting_point) : 'Bude upresnené';

        $content = "
        <p>Dobrý deň, <strong>{$booking->first_name} {$booking->last_name}</strong>,</p>
        <p>Vaša platba bola potvrdená. Tešíme sa na Vás na prechádzke!</p>

        <div class='info-box'>
            <p><strong>Termín:</strong> {$date}</p>
            <p><strong>Miesto stretnutia:</strong> {$meeting}</p>
            <p><strong>Počet osôb:</strong> {$booking->num_people}</p>
        </div>

        <p>Nezabudnite sa dostaviť niekoľko minút pred začiatkom. V prípade otázok nás kontaktujte.</p>
        <p>Dovidenia na prechádzke!</p>
        ";

        wp_mail(
            $booking->email,
            'Platba potvrdená — Komentovaná prechádzka',
            self::wrap($content, 'Platba potvrdená'),
            self::headers()
        );
    }

    public static function send_walk_cancelled($booking, $walk, $reason = '') {
        $date = date_i18n('j. F Y (l) \o H:i', strtotime($walk->walk_date));
        $reason_text = $reason ? "<p><strong>Dôvod:</strong> " . esc_html($reason) . "</p>" : '';

        $content = "
        <p>Dobrý deň, <strong>{$booking->first_name} {$booking->last_name}</strong>,</p>
        <p>s ľútosťou Vám oznamujeme, že komentovaná prechádzka plánovaná na <strong>{$date}</strong> bola <strong>zrušená</strong>.</p>
        {$reason_text}
        <p>Ak ste už zaplatili cez darujme.sk, kontaktujte nás na <a href='mailto:" . antispambot(get_option('admin_email')) . "'>" . antispambot(get_option('admin_email')) . "</a> pre vybavenie vrátenia platby.</p>
        <p>Ospravedlňujeme sa za vzniknuté nepríjemnosti.</p>
        ";

        wp_mail(
            $booking->email,
            'Zrušenie prechádzky — Komentovaná prechádzka',
            self::wrap($content, 'Zrušenie prechádzky'),
            self::headers()
        );
    }

    public static function send_walk_rescheduled($booking, $walk, $new_walk, $reason = '') {
        $old_date = date_i18n('j. F Y (l) \o H:i', strtotime($walk->walk_date));
        $new_date = date_i18n('j. F Y (l) \o H:i', strtotime($new_walk->walk_date));
        $reason_text = $reason ? "<p><strong>Dôvod:</strong> " . esc_html($reason) . "</p>" : '';
        $meeting = $new_walk->meeting_point ? esc_html($new_walk->meeting_point) : 'Bude upresnené';
        $admin_email = antispambot(get_option('admin_email'));

        $content = "
        <p>Dobrý deň, <strong>{$booking->first_name} {$booking->last_name}</strong>,</p>
        <p>oznamujeme Vám, že komentovaná prechádzka plánovaná na <strong>{$old_date}</strong> bola <strong>presunutá</strong> na nový termín.</p>
        {$reason_text}
        <div class='info-box'>
            <p><strong>Nový termín:</strong> {$new_date}</p>
            <p><strong>Miesto stretnutia:</strong> {$meeting}</p>
        </div>
        <p>Ak Vám nový termín nevyhovuje, dajte nám vedieť na <a href='mailto:{$admin_email}'>{$admin_email}</a> a dohodneme sa na riešení.</p>
        <p>Ďakujeme za pochopenie!</p>
        ";

        wp_mail(
            $booking->email,
            'Zmena termínu prechádzky — Komentovaná prechádzka',
            self::wrap($content, 'Zmena termínu'),
            self::headers()
        );
    }

    public static function send_low_capacity_alert($walk) {
        $admin_email = get_option('admin_email');
        $date = date_i18n('j. F Y (l) \o H:i', strtotime($walk->walk_date));
        $subject = "Upozornenie: nízka kapacita — {$date}";

        $content = "
        <p>Táto správa je automatické upozornenie pre administrátora.</p>
        <div class='info-box'>
            <p><strong>Termín:</strong> {$date}</p>
            <p><strong>Prihlásených:</strong> {$walk->total_people} / {$walk->max_capacity}</p>
            <p><strong>Minimálna kapacita:</strong> {$walk->min_capacity}</p>
        </div>
        <p>Počet prihlásených je nižší ako minimálna kapacita. Zvážte zrušenie alebo presunutie termínu.</p>
        <p><a href='" . admin_url('admin.php?page=kp-walks') . "' class='btn'>Spravovať termíny</a></p>
        ";

        wp_mail(
            $admin_email,
            $subject,
            self::wrap($content, 'Upozornenie na kapacitu'),
            self::headers()
        );
    }
}
