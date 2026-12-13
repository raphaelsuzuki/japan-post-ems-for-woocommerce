<?php
/**
 * Dated International Air Packet rate book.
 *
 * Rates include the international acceptance-record fee (¥370 through 2027-01-31;
 * the 2027-02-01 chart reflects the revised fee in the totals).
 *
 * Sources, checked 2026-12-13:
 * - From 2026-06-01 (name change from ePacket Light, worldwide except suspensions):
 *   https://www.post.japanpost.jp/service/send/oversea/list/delivery/airpacket_en.html
 * - Revision effective 2027-02-01, 別紙3 国際エアパケット:
 *   https://www.post.japanpost.jp/service/send/oversea/information/fee_revision_2027/charges.pdf
 * - Suspensions: Letter-post Air column, chart updated 2026-12-11:
 *   https://www.post.japanpost.jp/service/send/oversea/information/overview_en.html
 *
 * @package Japan_Post_EMS
 */

if (!defined('ABSPATH')) {
    exit;
}

require_once __DIR__ . '/helpers.php';

$zone_data = include __DIR__ . '/data.php';

$current = array(
    'First Zone' => array(720, 820, 920, 1020, 1120, 1220, 1320, 1420, 1520, 1620, 1720, 1820, 1920, 2020, 2120, 2220, 2320, 2420, 2520, 2620),
    'Second Zone' => array(750, 870, 990, 1110, 1230, 1350, 1470, 1590, 1710, 1830, 1950, 2070, 2190, 2310, 2430, 2550, 2670, 2790, 2910, 3030),
    'Third Zone' => array(880, 1060, 1240, 1420, 1600, 1780, 1960, 2140, 2320, 2500, 2680, 2860, 3040, 3220, 3400, 3580, 3760, 3940, 4120, 4300),
    'Fourth Zone' => array(1200, 1410, 1620, 1830, 2040, 2250, 2460, 2670, 2880, 3090, 3300, 3510, 3720, 3930, 4140, 4350, 4560, 4770, 4980, 5190),
    'Fifth Zone' => array(920, 1180, 1440, 1700, 1960, 2220, 2480, 2740, 3000, 3260, 3520, 3780, 4040, 4300, 4560, 4820, 5080, 5340, 5600, 5860),
);

$revision_2027 = array(
    'First Zone' => array(1010, 1160, 1310, 1460, 1610, 1760, 1910, 2060, 2210, 2360, 2510, 2660, 2810, 2960, 3110, 3260, 3410, 3560, 3710, 3860),
    'Second Zone' => array(1070, 1220, 1370, 1520, 1670, 1820, 1970, 2120, 2270, 2420, 2570, 2720, 2870, 3020, 3170, 3320, 3470, 3620, 3770, 3920),
    'Third Zone' => array(1190, 1380, 1570, 1760, 1950, 2140, 2330, 2520, 2710, 2900, 3090, 3280, 3470, 3660, 3850, 4040, 4230, 4420, 4610, 4800),
    'Fourth Zone' => array(1680, 1940, 2200, 2460, 2720, 2980, 3240, 3500, 3760, 4020, 4280, 4540, 4800, 5060, 5320, 5580, 5840, 6100, 6360, 6620),
    'Fifth Zone' => array(1340, 1610, 1880, 2150, 2420, 2690, 2960, 3230, 3500, 3770, 4040, 4310, 4580, 4850, 5120, 5390, 5660, 5930, 6200, 6470),
);

$rates_current = array();
$rates_2027 = array();
foreach ($current as $zone => $costs) {
    $rates_current[$zone] = japan_post_shipping_hundred_gram_brackets($costs);
}
foreach ($revision_2027 as $zone => $costs) {
    $rates_2027[$zone] = japan_post_shipping_hundred_gram_brackets($costs);
}

return array(
    'zones' => $zone_data['zones'],
    'tables' => array(
        array(
            'effective_from' => '2026-06-01',
            'rates' => $rates_current,
        ),
        array(
            'effective_from' => '2027-02-01',
            'rates' => $rates_2027,
        ),
    ),
    /*
     * Letter-post Air is "not acceptable" on the 2026-12-11 chart for these
     * ISO codes, and each code appears in a zone above. Iceland and Belarus
     * accept Letter-post Air and are omitted here even though EMS may be suspended.
     */
    'suspended' => array(
        'BW',
        'CU',
        'CY',
        'DJ',
        'FJ',
        'GH',
        'IR',
        'KW',
        'PM',
        'RU',
        'RW',
        'SD',
        'SL',
        'SY',
        'VE',
        'ZW',
    ),
);