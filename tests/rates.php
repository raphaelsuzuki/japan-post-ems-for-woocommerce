<?php
/**
 * Continuity checks for dated Japan Post rate tables. No WordPress required.
 *
 * Usage: php tests/rates.php
 *
 * @package Japan_Post_EMS
 */

if (PHP_SAPI !== 'cli') {
    fwrite(STDERR, "Run from the command line.\n");
    exit(1);
}

define('ABSPATH', __DIR__);

$failures = array();

/**
 * Record a failed assertion.
 *
 * @param string $message Failure text.
 */
function japan_post_ems_fail($message)
{
    global $failures;
    $failures[] = $message;
}

/**
 * Validate one rate book.
 *
 * @param array    $book          Rate book.
 * @param int      $max_grams     Expected top bracket max in grams.
 * @param array    $expected_dates effective_from values in order.
 * @param string   $label         Book name for error messages.
 * @param callable $extra_checks  function( array $book, array $failures ) : void
 */
function japan_post_validate_book(array $book, $max_grams, array $expected_dates, $label, $extra_checks = null)
{
    if (empty($book['zones']) || empty($book['tables']) || !isset($book['suspended'])) {
        japan_post_ems_fail($label . ' is missing zones, tables, or suspended countries.');
        return;
    }

    $dates = array();
    foreach ($book['tables'] as $table) {
        $dates[] = $table['effective_from'];
        foreach ($book['zones'] as $zone => $countries) {
            if (!isset($table['rates'][$zone])) {
                japan_post_ems_fail($label . ' ' . $table['effective_from'] . ' has no rates for ' . $zone);
                continue;
            }
            $rows = $table['rates'][$zone];
            $previous_max = null;
            $previous_cost = null;
            foreach ($rows as $index => $row) {
                $where = $label . ' ' . $table['effective_from'] . ' ' . $zone . ' row ' . $index;
                if ($row['min'] > $row['max']) {
                    japan_post_ems_fail($where . ' has min above max');
                }
                if ($row['cost'] <= 0) {
                    japan_post_ems_fail($where . ' has a non-positive cost');
                }
                if (0 === $index && 0 !== $row['min']) {
                    japan_post_ems_fail($where . ' does not start at 0 g');
                }
                if (null !== $previous_max && $row['min'] !== $previous_max + 1) {
                    japan_post_ems_fail($where . ' leaves a gap or overlap after ' . $previous_max . ' g');
                }
                if (null !== $previous_cost && $row['cost'] <= $previous_cost) {
                    japan_post_ems_fail($where . ' does not increase the price');
                }
                $previous_max = $row['max'];
                $previous_cost = $row['cost'];
            }
            if ($max_grams !== $previous_max) {
                japan_post_ems_fail($label . ' ' . $table['effective_from'] . ' ' . $zone . ' should cap at ' . $max_grams . ' g');
            }
        }
    }

    if ($expected_dates !== $dates) {
        japan_post_ems_fail($label . ' table dates should be ' . implode(', ', $expected_dates) . '.');
    }

    if (is_callable($extra_checks)) {
        $extra_checks($book);
    }
}

$ems = require dirname(__DIR__) . '/includes/rate-tables.php';

japan_post_validate_book(
    $ems,
    30000,
    array('2022-06-01', '2027-02-01'),
    'EMS',
    function ($book) {
        $current = japan_post_ems_select_table($book['tables'], '2026-12-11');
        $revision = japan_post_ems_select_table($book['tables'], '2027-02-01');
        if (!is_array($current) || 1900 !== $current['rates']['Second Zone'][0]['cost']) {
            japan_post_ems_fail('EMS Second Zone up to 500 g should be 1900 yen before 2027-02-01.');
        }
        if (!is_array($revision) || 7400 !== $revision['rates']['Fourth Zone'][0]['cost']) {
            japan_post_ems_fail('EMS US up to 1 kg should be 7400 yen from 2027-02-01.');
        }

        $expected_suspended = array('BW', 'BY', 'CU', 'CY', 'DJ', 'FJ', 'GH', 'IR', 'IS', 'KW', 'MM', 'NC', 'PM', 'PY', 'RU', 'RW', 'SD', 'SL', 'SY', 'VE', 'ZW');
        $suspended = $book['suspended'];
        sort($suspended);
        if ($expected_suspended !== $suspended) {
            japan_post_ems_fail('EMS suspended list does not match the 2026-12-11 chart.');
        }
    }
);

$air = require dirname(__DIR__) . '/includes/air-packet-rates.php';

japan_post_validate_book(
    $air,
    2000,
    array('2026-06-01', '2027-02-01'),
    'Air Packet',
    function ($book) {
        $current = japan_post_ems_select_table($book['tables'], '2026-12-11');
        $revision = japan_post_ems_select_table($book['tables'], '2027-02-01');
        if (!is_array($current) || 20 !== count($current['rates']['First Zone'])) {
            japan_post_ems_fail('Air Packet should use twenty 100 g bands.');
        }
        if (!is_array($current) || 720 !== $current['rates']['First Zone'][0]['cost'] || 100 !== $current['rates']['First Zone'][0]['max']) {
            japan_post_ems_fail('Air Packet First Zone up to 100 g should be 720 yen.');
        }
        if (!is_array($current) || 2040 !== $current['rates']['Fourth Zone'][4]['cost']) {
            japan_post_ems_fail('Air Packet US up to 500 g should be 2040 yen.');
        }
        if (!is_array($revision) || 6620 !== $revision['rates']['Fourth Zone'][19]['cost']) {
            japan_post_ems_fail('Air Packet US up to 2 kg should be 6620 yen from 2027-02-01.');
        }

        $expected_suspended = array('BW', 'CU', 'CY', 'DJ', 'FJ', 'GH', 'IR', 'KW', 'PM', 'RU', 'RW', 'SD', 'SL', 'SY', 'VE', 'ZW');
        $suspended = $book['suspended'];
        sort($suspended);
        if ($expected_suspended !== $suspended) {
            japan_post_ems_fail('Air Packet suspended list should follow Letter-post Air on the 2026-12-11 chart.');
        }
        if (in_array('IS', $book['suspended'], true)) {
            japan_post_ems_fail('Iceland accepts Letter-post Air; Air Packet should not be suspended there.');
        }
    }
);

$before_switch = japan_post_ems_quotation_date(new DateTimeImmutable('2027-01-31 14:59:59', new DateTimeZone('UTC')));
$at_switch = japan_post_ems_quotation_date(new DateTimeImmutable('2027-01-31 15:00:00', new DateTimeZone('UTC')));
if ('2027-01-31' !== $before_switch || '2027-02-01' !== $at_switch) {
    japan_post_ems_fail('Quotation date should follow Asia/Tokyo at the February revision boundary.');
}

if (!japan_post_ems_currency_accepted('JPY')) {
    japan_post_ems_fail('JPY should be accepted.');
}

if ($failures) {
    fwrite(STDERR, implode(PHP_EOL, $failures) . PHP_EOL);
    exit(1);
}

echo "ok\n";