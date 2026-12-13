<?php
/**
 * Shared helpers for Japan Post shipping rate books.
 *
 * @package Japan_Post_EMS
 */

if (!defined('ABSPATH')) {
    exit;
}

if (!function_exists('japan_post_shipping_kilogram_brackets')) {
    /**
     * Expand one cost per kilogram into contiguous gram brackets through the given cap.
     *
     * @param array $costs_by_kg Costs for 1 kg, 2 kg, ... in order.
     * @return array
     */
    function japan_post_shipping_kilogram_brackets(array $costs_by_kg)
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

if (!function_exists('japan_post_shipping_hundred_gram_brackets')) {
    /**
     * Expand one cost per 100 g step into contiguous gram brackets through 2 kg.
     *
     * @param array $costs_by_hundred_g Twenty costs: up to 100 g, 200 g, ... 2,000 g.
     * @return array
     */
    function japan_post_shipping_hundred_gram_brackets(array $costs_by_hundred_g)
    {
        if (20 !== count($costs_by_hundred_g)) {
            return array();
        }
        $rows = array();
        $step = 0;
        foreach ($costs_by_hundred_g as $cost) {
            $step++;
            $max = $step * 100;
            $rows[] = array(
                'min' => 1 === $step ? 0 : (($step - 1) * 100) + 1,
                'max' => $max,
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
     * Posted rates are Japanese yen.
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

if (!function_exists('japan_post_ems_kilogram_brackets')) {
    /**
     * @param array $costs_by_kg Costs for 1 kg, 2 kg, ... in order.
     * @return array
     */
    function japan_post_ems_kilogram_brackets(array $costs_by_kg)
    {
        return japan_post_shipping_kilogram_brackets($costs_by_kg);
    }
}