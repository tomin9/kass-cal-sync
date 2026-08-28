<?php
defined('ABSPATH') || exit;

/**
 * Centrálna cenová logika.
 *
 * Základná cena za osobu je v option kp_price_per_person (default KP_PRICE_PER_PERSON).
 * Jednotlivý termín ju môže prebiť stĺpcom kp_walks.price_per_person – tak sa nastaví
 * zľava na konkrétny dátum. NULL v stĺpci znamená "použi základnú cenu".
 */
class KP_Pricing {

    const OPTION_BASE_PRICE = 'kp_price_per_person';

    /**
     * Základná cena za osobu.
     */
    public static function base() {
        $price = get_option(self::OPTION_BASE_PRICE, '');
        if ($price === '' || $price === null) {
            return (float) KP_PRICE_PER_PERSON;
        }
        return self::sanitize($price);
    }

    /**
     * Cena za osobu pre daný termín – zľavnená, ak ju termín má nastavenú.
     *
     * $walk je objekt termínu, alebo riadok rezervácie, ktorý má price_per_person
     * z JOINu na kp_walks.
     */
    public static function for_walk($walk) {
        if (is_object($walk) && isset($walk->price_per_person) && $walk->price_per_person !== null && $walk->price_per_person !== '') {
            return self::sanitize($walk->price_per_person);
        }
        return self::base();
    }

    /**
     * Má termín vlastnú cenu odlišnú od základnej?
     */
    public static function is_custom($walk) {
        return is_object($walk) && isset($walk->price_per_person)
            && $walk->price_per_person !== null && $walk->price_per_person !== ''
            && self::sanitize($walk->price_per_person) !== self::base();
    }

    /**
     * Je cena termínu nižšia ako základná (t. j. zľava)?
     */
    public static function is_discounted($walk) {
        return self::is_custom($walk) && self::for_walk($walk) < self::base();
    }

    /**
     * Celková cena rezervácie.
     */
    public static function total($walk, $num_people) {
        return round(self::for_walk($walk) * max(1, (int) $num_people), 2);
    }

    /**
     * Suma v slovenskom formáte bez symbolu meny, napr. "7,50".
     */
    public static function format($amount) {
        return number_format((float) $amount, 2, ',', ' ');
    }

    /**
     * Nezáporná suma na 2 desatinné miesta. Akceptuje aj "7,50" a "7 50".
     */
    public static function sanitize($value) {
        $value = str_replace([' ', ','], ['', '.'], (string) $value);
        return round(max(0, (float) $value), 2);
    }
}
