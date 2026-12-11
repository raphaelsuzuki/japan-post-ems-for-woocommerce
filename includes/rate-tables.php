<?php
/**
 * Dated EMS rate book.
 *
 * The method uses the newest table whose effective_from is on or before
 * today's date in Japan (Asia/Tokyo). Zones are shared. The suspended list is independent
 * of the rate revision: it is the destinations this plugin would otherwise
 * price, where Japan Post's availability chart marks EMS not acceptable.
 *
 * Sources, checked 2026-12-11:
 * - Current totals (base + Zone 3/4 special surcharge), in force 2022-06-01:
 *   https://www.post.japanpost.jp/send/oversea/charge/list-ems/all.html
 * - Revision effective 2027-02-01 (1 kg steps, surcharge 0), 別紙 EMS郵便物:
 *   https://www.post.japanpost.jp/service/send/oversea/information/fee_revision_2027/charges.pdf
 * - Availability chart updated 2026-12-11:
 *   https://www.post.japanpost.jp/service/send/oversea/information/overview_en.html
 *
 * @package Japan_Post_EMS
 */

if (!defined('ABSPATH')) {
    exit;
}

if (!function_exists('japan_post_ems_kilogram_brackets')) {
    /**
     * Expand one cost per kilogram into contiguous gram brackets, 0 g through 30 kg.
     *
     * @param array $costs_by_kg Costs for 1 kg, 2 kg, ... in order.
     * @return array
     */
    function japan_post_ems_kilogram_brackets(array $costs_by_kg)
    {
        $rows = array();
        $kg = 0;
        foreach ($costs_by_kg as $cost) {
            $kg++;
            $rows[] = array(
                'min' => 1 === $kg ? 0 : (($kg - 1) * 1000) + 1,
                'max' => $kg * 1000,
                'cost' => $cost,
            );
        }
        return $rows;
    }
}

if (!function_exists('japan_post_ems_select_table')) {
    /**
     * Pick the newest rate table effective on a Y-m-d date.
     *
     * @param array  $tables Dated tables with effective_from and rates.
     * @param string $today  Japan-local date, Y-m-d.
     * @return array|null
     */
    function japan_post_ems_select_table(array $tables, $today)
    {
        $selected = null;
        foreach ($tables as $table) {
            if (!is_array($table) || empty($table['effective_from']) || !isset($table['rates']) || !is_array($table['rates'])) {
                continue;
            }
            if ($table['effective_from'] > $today) {
                continue;
            }
            if (null === $selected || $table['effective_from'] > $selected['effective_from']) {
                $selected = $table;
            }
        }
        return $selected;
    }
}

if (!function_exists('japan_post_ems_quotation_date')) {
    /**
     * Calendar date Japan Post uses for a rate change.
     *
     * @param DateTimeInterface|null $now Instant to convert. Null means the current instant.
     * @return string Y-m-d in Asia/Tokyo.
     */
    function japan_post_ems_quotation_date($now = null)
    {
        $tokyo = new DateTimeZone('Asia/Tokyo');
        if ($now instanceof DateTimeInterface) {
            $moment = new DateTimeImmutable($now->format('c'));
            return $moment->setTimezone($tokyo)->format('Y-m-d');
        }
        return (new DateTimeImmutable('now', $tokyo))->format('Y-m-d');
    }
}

if (!function_exists('japan_post_ems_currency_accepted')) {
    /**
     * EMS costs in this plugin are Japanese yen.
     *
     * @param mixed $currency Store currency code.
     * @return bool
     */
    function japan_post_ems_currency_accepted($currency)
    {
        return 'JPY' === strtoupper(trim((string) $currency));
    }
}

if (!function_exists('japan_post_ems_package_weight_is_missing')) {
    /**
     * True when any shipped item has no positive numeric weight.
     *
     * An empty list is missing too: there is nothing to weigh.
     *
     * @param array $weights Raw product weights, one per shipped line.
     * @return bool
     */
    function japan_post_ems_package_weight_is_missing(array $weights)
    {
        if (array() === $weights) {
            return true;
        }
        foreach ($weights as $weight) {
            if (!is_numeric($weight) || (float) $weight <= 0) {
                return true;
            }
        }
        return false;
    }
}

$current = include __DIR__ . '/data.php';

$revision_2027 = array(
    'First Zone' => array(2850, 4300, 5550, 6800, 8050, 9600, 10700, 11800, 12900, 14000, 15650, 16800, 17950, 19100, 20250, 21400, 22550, 23700, 24850, 26000, 27150, 28300, 29450, 30600, 31750, 32900, 34050, 35200, 36350, 37500),
    'Second Zone' => array(3800, 5450, 6900, 8350, 9800, 11550, 12850, 14150, 15450, 16750, 18600, 19950, 21300, 22650, 24000, 25350, 26700, 28050, 29400, 30750, 32100, 33450, 34800, 36150, 37500, 38850, 40200, 41550, 42900, 44250),
    'Third Zone' => array(5100, 7700, 10100, 12500, 14900, 17600, 20050, 22500, 24950, 27400, 30400, 32900, 35400, 37900, 40400, 42900, 45400, 47900, 50400, 52900, 55400, 57900, 60400, 62900, 65400, 67900, 70400, 72900, 75400, 77900),
    'Fourth Zone' => array(7400, 10300, 13000, 15700, 18400, 21400, 24150, 26900, 29650, 32400, 35700, 38500, 41300, 44100, 46900, 49700, 52500, 55300, 58100, 60900, 63700, 66500, 69300, 72100, 74900, 77700, 80500, 83300, 86100, 88900),
    'Fifth Zone' => array(5800, 9100, 12400, 15700, 19000, 22600, 25350, 28100, 30850, 33600, 36900, 39700, 42500, 45300, 48100, 50900, 53700, 56500, 59300, 62100, 64900, 67700, 70500, 73300, 76100, 78900, 81700, 84500, 87300, 90100),
);

$rates_2027 = array();
foreach ($revision_2027 as $zone => $costs) {
    $rates_2027[$zone] = japan_post_ems_kilogram_brackets($costs);
}

return array(
    'zones' => $current['zones'],
    'tables' => array(
        array(
            'effective_from' => '2022-06-01',
            'rates' => $current['rates'],
        ),
        array(
            'effective_from' => '2027-02-01',
            'rates' => $rates_2027,
        ),
    ),
    /*
     * EMS column is "not acceptable" on the 2026-12-11 chart, and the country
     * is in a zone above. Kazakhstan, Kyrgyzstan, Haiti, and Namibia are absent
     * here because they are not in any zone, so they already receive no rate.
     */
    'suspended' => array(
        'BW', // Botswana
        'BY', // Belarus
        'CU', // Cuba
        'CY', // Cyprus
        'DJ', // Djibouti
        'FJ', // Fiji
        'GH', // Ghana
        'IR', // Iran
        'IS', // Iceland
        'KW', // Kuwait
        'MM', // Myanmar
        'NC', // New Caledonia
        'PM', // St. Pierre and Miquelon
        'PY', // Paraguay
        'RU', // Russia
        'RW', // Rwanda
        'SD', // Sudan
        'SL', // Sierra Leone
        'SY', // Syria
        'VE', // Venezuela
        'ZW', // Zimbabwe
    ),
);
