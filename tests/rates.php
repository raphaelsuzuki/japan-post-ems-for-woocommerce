<?php
/**
 * Continuity checks for the dated EMS tables. No WordPress required.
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

$book = require dirname(__DIR__) . '/includes/rate-tables.php';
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

if (!is_array($book) || empty($book['zones']) || empty($book['tables']) || empty($book['suspended'])) {
    japan_post_ems_fail('Rate book is missing zones, tables, or suspended countries.');
    $book = array('zones' => array(), 'tables' => array(), 'suspended' => array());
}

$dates = array();
foreach ($book['tables'] as $table) {
    $dates[] = $table['effective_from'];
    foreach ($book['zones'] as $zone => $countries) {
        if (!isset($table['rates'][$zone])) {
            japan_post_ems_fail($table['effective_from'] . ' has no rates for ' . $zone);
            continue;
        }
        $rows = $table['rates'][$zone];
        $previous_max = null;
        $previous_cost = null;
        foreach ($rows as $index => $row) {
            $where = $table['effective_from'] . ' ' . $zone . ' row ' . $index;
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
        if (30000 !== $previous_max) {
            japan_post_ems_fail($table['effective_from'] . ' ' . $zone . ' does not cap at 30 kg');
        }
    }
}

if (array('2022-06-01', '2027-02-01') !== $dates) {
    japan_post_ems_fail('Expected tables dated 2022-06-01 then 2027-02-01.');
}

$current = japan_post_ems_select_table($book['tables'], '2026-12-11');
$revision = japan_post_ems_select_table($book['tables'], '2027-02-01');
$day_before = japan_post_ems_select_table($book['tables'], '2027-01-31');
$before_any = japan_post_ems_select_table($book['tables'], '2022-05-31');

if (!is_array($current) || '2022-06-01' !== $current['effective_from']) {
    japan_post_ems_fail('2026-12-11 should use the 2022-06-01 table.');
}
if (!is_array($day_before) || '2022-06-01' !== $day_before['effective_from']) {
    japan_post_ems_fail('2027-01-31 should still use the 2022-06-01 table.');
}
if (!is_array($revision) || '2027-02-01' !== $revision['effective_from']) {
    japan_post_ems_fail('2027-02-01 should use the revision.');
}
if (null !== $before_any) {
    japan_post_ems_fail('A date before 2022-06-01 should match no table.');
}

$utc = new DateTimeZone('UTC');
$before_switch = japan_post_ems_quotation_date(new DateTimeImmutable('2027-01-31 14:59:59', $utc));
$at_switch = japan_post_ems_quotation_date(new DateTimeImmutable('2027-01-31 15:00:00', $utc));
if ('2027-01-31' !== $before_switch) {
    japan_post_ems_fail('14:59:59 UTC on 31 January is still 31 January in Japan.');
}
if ('2027-02-01' !== $at_switch) {
    japan_post_ems_fail('15:00:00 UTC on 31 January is 1 February in Japan.');
}
$tokyo_table = japan_post_ems_select_table($book['tables'], $at_switch);
if (!is_array($tokyo_table) || '2027-02-01' !== $tokyo_table['effective_from']) {
    japan_post_ems_fail('The Japan-local switch instant should select the 2027-02-01 table.');
}

if (!japan_post_ems_currency_accepted('JPY') || !japan_post_ems_currency_accepted(' jpy ')) {
    japan_post_ems_fail('JPY should be accepted.');
}
foreach (array('USD', 'EUR', '', null) as $currency) {
    if (japan_post_ems_currency_accepted($currency)) {
        japan_post_ems_fail('Currency ' . var_export($currency, true) . ' should be refused.');
    }
}

$usable = array('0.2', 1, '500');
$missing_cases = array(
    array(),
    array(''),
    array(null),
    array(0),
    array('0'),
    array('1', ''),
    array(-1),
);
if (japan_post_ems_package_weight_is_missing($usable)) {
    japan_post_ems_fail('Positive numeric weights should be usable.');
}
foreach ($missing_cases as $weights) {
    if (!japan_post_ems_package_weight_is_missing($weights)) {
        japan_post_ems_fail('Weights ' . json_encode($weights) . ' should be treated as missing.');
    }
}

if (is_array($current)) {
    if (1900 !== $current['rates']['Second Zone'][0]['cost'] || 500 !== $current['rates']['Second Zone'][0]['max']) {
        japan_post_ems_fail('Current Second Zone up to 500 g should be 1900 yen.');
    }
    if (3900 !== $current['rates']['Fourth Zone'][0]['cost']) {
        japan_post_ems_fail('Current Fourth Zone up to 500 g should be 3900 yen.');
    }
}

if (is_array($revision)) {
    $anchors = array(
        'First Zone' => 2850,
        'Second Zone' => 3800,
        'Third Zone' => 5100,
        'Fourth Zone' => 7400,
        'Fifth Zone' => 5800,
    );
    foreach ($anchors as $zone => $cost) {
        $row = $revision['rates'][$zone][0];
        if (30 !== count($revision['rates'][$zone])) {
            japan_post_ems_fail($zone . ' revision should have 30 one-kilogram bands.');
        }
        if (0 !== $row['min'] || 1000 !== $row['max'] || $cost !== $row['cost']) {
            japan_post_ems_fail($zone . ' up to 1 kg should cost ' . $cost . ' yen.');
        }
        $last = $revision['rates'][$zone][29];
        if (30000 !== $last['max']) {
            japan_post_ems_fail($zone . ' revision should end at 30 kg.');
        }
    }
    if (88900 !== $revision['rates']['Fourth Zone'][29]['cost']) {
        japan_post_ems_fail('Fourth Zone up to 30 kg should be 88900 yen from 2027-02-01.');
    }
}

$expected_suspended = array('BW', 'BY', 'CU', 'CY', 'DJ', 'FJ', 'GH', 'IR', 'IS', 'KW', 'MM', 'NC', 'PM', 'PY', 'RU', 'RW', 'SD', 'SL', 'SY', 'VE', 'ZW');
$suspended = $book['suspended'];
sort($suspended);
if ($expected_suspended !== $suspended) {
    japan_post_ems_fail('Suspended list does not match the 2026-12-11 chart for countries in the zone tables.');
}

$zoned = array();
foreach ($book['zones'] as $countries) {
    foreach ($countries as $code) {
        $zoned[$code] = true;
    }
}
foreach ($expected_suspended as $code) {
    if (empty($zoned[$code])) {
        japan_post_ems_fail($code . ' is suspended but not in a zone.');
    }
}
foreach (array('CN', 'KR', 'TW', 'US', 'GB', 'AU') as $open) {
    if (in_array($open, $book['suspended'], true)) {
        japan_post_ems_fail($open . ' is still accepted and should not be suspended.');
    }
}

if ($failures) {
    fwrite(STDERR, implode(PHP_EOL, $failures) . PHP_EOL);
    exit(1);
}

echo "ok\n";
