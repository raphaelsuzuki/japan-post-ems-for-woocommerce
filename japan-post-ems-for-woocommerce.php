<?php
/**
 * Plugin Name: Japan Post EMS for WooCommerce
 * Plugin URI: https://github.com/raphaelsuzuki/japan-post-ems-for-woocommerce/
 * Description: Japan Post EMS and International Air Packet shipping rates for WooCommerce
 * Version: 0.4.0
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
 * Warn in wp-admin when Japan Post methods are hidden because the store currency is not yen.
 */
function japan_post_ems_currency_admin_notice()
{
    if (!class_exists('WooCommerce') || !current_user_can('manage_woocommerce')) {
        return;
    }

    if (!function_exists('japan_post_ems_currency_accepted')) {
        require_once plugin_dir_path(__FILE__) . 'includes/helpers.php';
    }

    $currency = get_option('woocommerce_currency');
    if (japan_post_ems_currency_accepted($currency)) {
        return;
    }

    echo '<div class="notice notice-warning"><p>';
    echo esc_html(
        sprintf(
            /* translators: %s: store currency code */
            __('Japan Post shipping rates are in Japanese yen. The store currency is %s, so EMS and Air Packet are hidden at checkout.', 'japan-post-ems'),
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

    add_filter('woocommerce_shipping_methods', 'add_japan_post_shipping_methods');

    /**
     * Shared tariff-table shipping method (EMS, Air Packet, and similar).
     */
    abstract class Japan_Post_Zone_Rates extends WC_Shipping_Method
    {
        /**
         * Rate book loaded from includes/.
         *
         * @var array
         */
        protected $data;

        /**
         * Filter name for the rate book.
         *
         * @var string
         */
        protected $rates_filter_name;

        /**
         * Constructor.
         *
         * @param int    $instance_id         Instance id from the shipping zone, or 0.
         * @param string $id                  Method id.
         * @param string $title               Method title.
         * @param string $description         Method description for the zone picker.
         * @param string $book_relative_path  Path to the rate book under the plugin root.
         * @param string $rates_filter_name   Filter hook for the rate book.
         */
        public function __construct($instance_id, $id, $title, $description, $book_relative_path, $rates_filter_name)
        {
            $this->id = $id;
            $this->method_title = __($title, 'japan-post-ems');
            $this->method_description = __($description, 'japan-post-ems');
            $this->rates_filter_name = $rates_filter_name;
            $this->supports = array(
                'shipping-zones',
                'instance-settings',
                'instance-settings-modal',
            );

            $this->init_form_fields();
            $this->instance_form_fields = $this->form_fields;

            parent::__construct($instance_id);

            $this->enabled = $this->get_option('enabled');
            $this->title = $this->get_option('title');

            $this->data = include plugin_dir_path(__FILE__) . $book_relative_path;
        }

        /**
         * Customer notice when a line item has no positive weight.
         *
         * @return string
         */
        abstract protected function missing_weight_notice();

        /**
         * Customer notice when the parcel exceeds this method's maximum weight.
         *
         * @return string
         */
        abstract protected function overweight_notice();

        /**
         * Initialize form fields for the shipping method settings.
         */
        public function init_form_fields()
        {
            $this->form_fields = array(
                'enabled' => array(
                    'title' => __('Enable/Disable', 'japan-post-ems'),
                    'type' => 'checkbox',
                    'description' => __('Enable this Japan Post shipping method for this zone.', 'japan-post-ems'),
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
                return;
            }

            if (empty($package['contents']) || !is_array($package['contents'])) {
                return;
            }

            $line_weights = $this->get_line_weights($package);
            if (japan_post_ems_package_weight_is_missing($line_weights)) {
                $this->add_customer_notice($this->missing_weight_notice());
                return;
            }

            $total_weight_grams = $this->get_package_weight_in_grams($package);
            $rates = $table['rates'][$zone_key];

            $applied_cost = null;
            $is_overweight = false;

            foreach ($rates as $row) {
                if ($total_weight_grams >= $row['min'] && $total_weight_grams <= $row['max']) {
                    $applied_cost = $row['cost'];
                    break;
                }

                if ($total_weight_grams > $row['max']) {
                    $is_overweight = true;
                } else {
                    $is_overweight = false;
                }
            }

            if (null === $applied_cost && $is_overweight) {
                $overweight_notice = $this->overweight_notice();
                if ('' !== $overweight_notice) {
                    $this->add_customer_notice($overweight_notice);
                }
                return;
            }

            if (null !== $applied_cost) {
                $this->add_rate(
                    array(
                        'id' => $this->id . '_' . sanitize_title($zone_key),
                        'label' => $this->get_option('title'),
                        'cost' => $applied_cost,
                        'taxes' => false,
                    )
                );
            }
        }

        /**
         * Rate book after the service filter. A non-array return yields no rates.
         *
         * @return array
         */
        private function get_rate_book()
        {
            $book = apply_filters($this->rates_filter_name, $this->data);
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
     * Japan Post EMS.
     */
    class Japan_Post_EMS_Shipping extends Japan_Post_Zone_Rates
    {
        /**
         * @param int $instance_id Instance id from the shipping zone, or 0.
         */
        public function __construct($instance_id = 0)
        {
            parent::__construct(
                $instance_id,
                'japan_post_ems',
                'Japan Post EMS',
                'Express mail up to 30 kg with tracking.',
                'includes/rate-tables.php',
                'japan_post_ems_rates'
            );
        }

        /**
         * @return string
         */
        protected function missing_weight_notice()
        {
            return __('Japan Post EMS needs a weight greater than zero for every item in this shipment.', 'japan-post-ems');
        }

        /**
         * @return string
         */
        protected function overweight_notice()
        {
            return __('The total weight of your order exceeds the maximum limit for Japan Post EMS.', 'japan-post-ems');
        }
    }

    /**
     * Japan Post International Air Packet.
     */
    class Japan_Post_Air_Packet_Shipping extends Japan_Post_Zone_Rates
    {
        /**
         * @param int $instance_id Instance id from the shipping zone, or 0.
         */
        public function __construct($instance_id = 0)
        {
            parent::__construct(
                $instance_id,
                'japan_post_air_packet',
                'Japan Post Air Packet',
                'Trackable mailbox delivery for parcels up to 2 kg.',
                'includes/air-packet-rates.php',
                'japan_post_air_packet_rates'
            );
        }

        /**
         * @return string
         */
        protected function missing_weight_notice()
        {
            return __('Japan Post Air Packet needs a weight greater than zero for every item in this shipment.', 'japan-post-ems');
        }

        /**
         * @return string
         */
        protected function overweight_notice()
        {
            return '';
        }
    }

    /**
     * Register Japan Post shipping methods.
     *
     * @param array $methods Existing shipping methods.
     * @return array
     */
    function add_japan_post_shipping_methods($methods)
    {
        $methods['japan_post_ems'] = 'Japan_Post_EMS_Shipping';
        $methods['japan_post_air_packet'] = 'Japan_Post_Air_Packet_Shipping';
        return $methods;
    }
}