<?php
/**
 * Testy cenovej logiky bez WordPressu.
 * Spustenie:  php tests/test-pricing.php
 */
define('ABSPATH', true);
define('KP_PRICE_PER_PERSON', 9.00);

$GLOBALS['opts'] = [];
function get_option($k, $d = false) { return array_key_exists($k, $GLOBALS['opts']) ? $GLOBALS['opts'][$k] : $d; }

require __DIR__ . '/../includes/class-kp-pricing.php';

$fail = 0;
function is_eq($got, $want, $label) {
    global $fail;
    $ok = $got === $want;
    if (!$ok) $fail++;
    printf("%s %-52s got=%s want=%s\n", $ok ? 'OK  ' : 'FAIL', $label, var_export($got, true), var_export($want, true));
}

$walk = function ($p) { return (object) ['price_per_person' => $p]; };

// Bez nastavenej option padáme na konstantu
is_eq(KP_Pricing::base(), 9.0, 'base() bez option = konstanta');

// Termin bez vlastnej ceny
is_eq(KP_Pricing::for_walk($walk(null)), 9.0, 'for_walk(NULL) = zakladna');
is_eq(KP_Pricing::for_walk($walk('')),   9.0, 'for_walk("") = zakladna');
is_eq(KP_Pricing::is_custom($walk(null)), false, 'is_custom(NULL) = false');

// Zlava na konkretny termin
is_eq(KP_Pricing::for_walk($walk('5.00')), 5.0, 'for_walk(5.00) = 5.0');
is_eq(KP_Pricing::is_custom($walk('5.00')), true, 'is_custom(5.00) = true');
is_eq(KP_Pricing::is_discounted($walk('5.00')), true, 'is_discounted(5.00) = true');

// Vyssia cena nie je zlava
is_eq(KP_Pricing::is_discounted($walk('12.00')), false, 'is_discounted(12.00) = false');
is_eq(KP_Pricing::is_custom($walk('12.00')), true, 'is_custom(12.00) = true');

// Rovnaka ako zakladna sa nepocita ako vlastna
is_eq(KP_Pricing::is_custom($walk('9.00')), false, 'is_custom(9.00) = false');

// Celkova cena
is_eq(KP_Pricing::total($walk('5.00'), 3), 15.0, 'total(5 EUR, 3 osoby) = 15');
is_eq(KP_Pricing::total($walk(null), 2),   18.0, 'total(zakladna, 2 osoby) = 18');
is_eq(KP_Pricing::total($walk('7.50'), 0),  7.5, 'total(.., 0 osob) = min 1 osoba');

// Zmena zakladnej ceny cez option
$GLOBALS['opts']['kp_price_per_person'] = '11.00';
is_eq(KP_Pricing::base(), 11.0, 'base() z option = 11.0');
is_eq(KP_Pricing::is_discounted($walk('9.00')), true, 'pri zakladnej 11 je 9 zlava');

// Sanitizacia vstupov
is_eq(KP_Pricing::sanitize('7,50'), 7.5,  'sanitize("7,50") = 7.5');
is_eq(KP_Pricing::sanitize('1 234,56'), 1234.56, 'sanitize("1 234,56") = 1234.56');
is_eq(KP_Pricing::sanitize('-5'), 0.0,    'sanitize("-5") = 0 (nezaporne)');
is_eq(KP_Pricing::sanitize('abc'), 0.0,   'sanitize("abc") = 0');
is_eq(KP_Pricing::sanitize('7.555'), 7.56,'sanitize("7.555") = 7.56');

// Formatovanie
is_eq(KP_Pricing::format(7.5), '7,50', 'format(7.5) = "7,50"');
is_eq(KP_Pricing::format(1234.5), '1 234,50', 'format(1234.5) = "1 234,50"');

echo $fail === 0 ? "\nVSETKY TESTY PRESLI\n" : "\nZLYHALO: $fail\n";
exit($fail === 0 ? 0 : 1);
