<?php
/**
 * Plugin Name: Japan Post EMS for WooCommerce
 * Plugin URI: https://github.com/raphaelsuzuki/japan-post-ems-for-woocommerce/
 * Description: Adds Japan Post's EMS rates for WooCommerce
 * Version: 0.3.2
 * Author: Raphael Suzuki
 * Author URI: https://github.com/raphaelsuzuki/
 * License: GPLv3
 * Text Domain: japan-post-ems
 *
 * @package Japan_Post_EMS
 */

if (!defined('ABSPATH')) {
    exit; // Exit if accessed directly.
}

add_action('plugins_loaded', 'initialize_japan_post_ems');
add_action('init', 'japan_post_ems_load_textdomain');

/**
 * Load translation files for the plugin.
 */
function japan_post_ems_load_textdomain()
{
    load_plugin_textdomain('japan-post-ems', false, dirname(plugin_basename(__FILE__)) . '/languages/');
}

add_action('admin_notices', 'japan_post_ems_currency_admin_notice');

/**
 * Warn in wp-admin when EMS is hidden because the store currency is not yen.
 */
function japan_post_ems_currency_admin_notice()
{
    if (!class_exists('WooCommerce') || !current_user_can('manage_woocommerce')) {
        return;
    }

    if (!function_exists('japan_post_ems_currency_accepted')) {
        include plugin_dir_path(__FILE__) . 'includes/rate-tables.php';
    }

    $currency = get_option('woocommerce_currency');
    if (japan_post_ems_currency_accepted($currency)) {
        return;
    }

    echo '<div class="notice notice-warning"><p>';
    echo esc_html(
        sprintf(
            /* translators: %s: store currency code */
            __('Japan Post EMS rates are in Japanese yen. The store currency is %s, so the method is hidden at checkout.', 'japan-post-ems'),
            $currency ? $currency : __('unset', 'japan-post-ems')
        )
    );
    echo '</p></div>';
}

/**
 * Main initialization function for the plugin.
 */
function initialize_japan_post_ems()
{
    // Check if WooCommerce is active.
    if (!class_exists('WooCommerce')) {
        return;
    }

    // Include WooCommerce abstract class if it doesn't exist.
    if (!class_exists('WC_Shipping_Method')) {
        include_once WP_PLUGIN_DIR . '/woocommerce/includes/abstracts/abstract-wc-shipping-method.php';
    }

    add_filter('woocommerce_shipping_methods', 'add_japan_post_ems_methods');

    /**
     * Japan Post EMS Shipping Method Class.
     */
    class Japan_Post_EMS extends WC_Shipping_Method
    {
        /**
         * Rate book: zones, dated tables, and suspended country codes.
         *
         * @var array
         */
        protected $data;

        /**
         * Constructor for the shipping class.
         *
         * @param int    $instance_id Instance id from the shipping zone, or 0.
         * @param string $id          Unique ID for the shipping method.
         * @param string $title       Title for the shipping method.
         * @param string $description Description for the shipping method.
         */
        public function __construct($instance_id, $id, $title, $description)
        {
            $this->id = $id;
            $this->method_title = __($title, 'japan-post-ems');
            $this->method_description = __($description, 'japan-post-ems');
            $this->supports = array(
                'shipping-zones',
                'instance-settings',
                'instance-settings-modal',
            );

            $this->init_form_fields();
            $this->instance_form_fields = $this->form_fields;

            // WooCommerce passes the zone instance id as the constructor argument.
            parent::__construct($instance_id);

            $this->enabled = $this->get_option('enabled');
            $this->title = $this->get_option('title');

            // Load the dated rate book. Filters are applied per calculation.
            $this->data = include plugin_dir_path(__FILE__) . 'includes/rate-tables.php';
        }

        /**
         * Initialize form fields for the shipping method settings.
         */
        public function init_form_fields()
        {
            $this->form_fields = array(
                'enabled' => array(
                    'title' => __('Enable/Disable', 'japan-post-ems'),
                    'type' => 'checkbox',
                    'description' => __('Enable the Japan Post EMS shipping method.', 'japan-post-ems'),
                    'default' => 'yes',
                ),
                'title' => array(
                    'title' => __('Title', 'japan-post-ems'),
                    'type' => 'text',
                    'description' => __('This controls the title which the user sees during checkout.', 'japan-post-ems'),
                    'default' => $this->method_title,
                ),
            );
        }

        /**
         * Calculate shipping rates for a given package.
         *
         * @param array $package Shipping package information.
         */
        public function calculate_shipping($package = array())
        {
            if ('no' === $this->get_option('enabled')) {
                return;
            }

            if (!japan_post_ems_currency_accepted(get_option('woocommerce_currency'))) {
                return;
            }

            $book = $this->get_rate_book();
            $table = japan_post_ems_select_table(
                isset($book['tables']) && is_array($book['tables']) ? $book['tables'] : array(),
                japan_post_ems_quotation_date()
            );
            if (null === $table) {
                return;
            }

            $country = isset($package['destination']['country']) ? sanitize_text_field($package['destination']['country']) : '';
            $suspended = array();
            if (!empty($book['suspended']) && is_array($book['suspended'])) {
                $suspended = array_map('strtoupper', array_map('strval', $book['suspended']));
            }
            if (in_array(strtoupper($country), $suspended, true)) {
                return;
            }

            $zone_key = $this->get_zone_for_country($country, isset($book['zones']) ? $book['zones'] : array());

            if (!$zone_key || !isset($table['rates'][$zone_key])) {
                return; // Country not supported or no rates defined.
            }

            if (empty($package['contents']) || !is_array($package['contents'])) {
                return;
            }

            $line_weights = $this->get_line_weights($package);
            if (japan_post_ems_package_weight_is_missing($line_weights)) {
                $this->add_customer_notice(__('Japan Post EMS needs a weight greater than zero for every item in this shipment.', 'japan-post-ems'));
                return;
            }

            $total_weight_grams = $this->get_package_weight_in_grams($package);
            $rates = $table['rates'][$zone_key];

            $applied_cost = null;
            $is_overweight = false;

            // Find the applicable rate in the table.
            foreach ($rates as $row) {
                if ($total_weight_grams >= $row['min'] && $total_weight_grams <= $row['max']) {
                    $applied_cost = $row['cost'];
                    break;
                }

                // Track if we are over the absolute maximum defined for this zone.
                if ($total_weight_grams > $row['max']) {
                    $is_overweight = true;
                } else {
                    // If we are below the min of a bracket and didn't find a match yet,
                    // we continue (though tables are usually contiguous).
                    $is_overweight = false;
                }
            }

            // If we didn't find a match but exceed the last bracket's max.
            if (null === $applied_cost && $is_overweight) {
                $this->add_customer_notice(__('The total weight of your order exceeds the maximum limit for Japan Post EMS.', 'japan-post-ems'));
                return;
            }

            if (null !== $applied_cost) {
                $this->add_rate(
                    array(
                        'id' => $this->id . '_' . sanitize_title($zone_key),
                        /* translators: %s: zone name */
                        'label' => sprintf('%s (%s)', $this->get_option('title'), __($zone_key, 'japan-post-ems')), // phpcs:ignore WordPress.WP.I18n.NonSingularStringLiteralText
                        'cost' => $applied_cost,
                        'taxes' => false,
                    )
                );
            }
        }

        /**
         * Rate book after japan_post_ems_rates. A non-array return yields no rates.
         *
         * @return array
         */
        private function get_rate_book()
        {
            /**
             * Filter the EMS rate book before a rate is chosen.
             *
             * The book has zones (zone name => ISO codes), tables (each with
             * effective_from as Y-m-d and rates), and suspended (ISO codes Japan
             * Post is not accepting). Return the book to use.
             *
             * @param array $book Rate book from includes/rate-tables.php.
             */
            $book = apply_filters('japan_post_ems_rates', $this->data);
            return is_array($book) ? $book : array();
        }

        /**
         * Get the zone key for a specific country code.
         *
         * @param string $country_code ISO Country Code.
         * @param array  $zones        Zone name => ISO codes.
         * @return string|bool Zone key or false if not found.
         */
        private function get_zone_for_country($country_code, $zones)
        {
            foreach ($zones as $zone => $countries) {
                if (is_array($countries) && in_array($country_code, $countries, true)) {
                    return $zone;
                }
            }
            return false;
        }

        /**
         * Add one customer-facing error, including on the cart page.
         *
         * @param string $message Notice text.
         */
        private function add_customer_notice($message)
        {
            if (!wc_has_notice($message, 'error')) {
                wc_add_notice($message, 'error');
            }
        }

        /**
         * Raw weights for shipped lines, before unit conversion.
         *
         * @param array $package Shipping package information.
         * @return array
         */
        private function get_line_weights($package)
        {
            $weights = array();
            if (empty($package['contents']) || !is_array($package['contents'])) {
                return $weights;
            }
            foreach ($package['contents'] as $item) {
                if (empty($item['quantity'])) {
                    continue;
                }
                $weights[] = (isset($item['data']) && is_object($item['data']) && method_exists($item['data'], 'get_weight'))
                    ? $item['data']->get_weight()
                    : '';
            }
            return $weights;
        }

        /**
         * Calculate total package weight and convert to grams based on WooCommerce settings.
         *
         * @param array $package Shipping package information.
         * @return float Total weight in grams.
         */
        private function get_package_weight_in_grams($package)
        {
            $total_weight = 0;
            foreach ($package['contents'] as $item) {
                $weight = $item['data']->get_weight();
                $total_weight += (is_numeric($weight) ? floatval($weight) : 0) * $item['quantity'];
            }

            $store_unit = get_option('woocommerce_weight_unit');

            switch ($store_unit) {
                case 'kg':
                    return $total_weight * 1000;
                case 'lbs':
                    return $total_weight * 453.592;
                case 'oz':
                    return $total_weight * 28.3495;
                case 'g':
                default:
                    return $total_weight;
            }
        }

    }

    /**
     * Concrete implementation of the Japan Post EMS Shipping method.
     */
    class Japan_Post_EMS_Shipping extends Japan_Post_EMS
    {
        /**
         * Constructor.
         *
         * @param int $instance_id Instance id from the shipping zone, or 0.
         */
        public function __construct($instance_id = 0)
        {
            parent::__construct(
                $instance_id,
                'japan_post_ems',
                'Japan Post EMS',
                'Adds Japan Post EMS shipping method for WooCommerce'
            );
        }
    }

    /**
     * Add the Japan Post EMS shipping method to WooCommerce.
     *
     * @param array $methods Existing shipping methods.
     * @return array Modified shipping methods.
     */
    function add_japan_post_ems_methods($methods)
    {
        $methods['japan_post_ems'] = 'Japan_Post_EMS_Shipping';
        return $methods;
    }

}
