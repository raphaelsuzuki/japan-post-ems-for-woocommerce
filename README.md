# Japan Post EMS for WooCommerce

**This plugin adds Japan Post EMS and International Air Packet shipping rates to your WooCommerce store.** See [EMS](https://www.post.japanpost.jp/int/ems/index_en.html) and [Air Packet](https://www.post.japanpost.jp/service/send/oversea/list/delivery/airpacket_en.html) on Japan Post’s site.

## Features

* **EMS and Air Packet:** Two shipping-zone methods—express EMS (up to 30 kg) and trackable mailbox Air Packet (up to 2 kg, 100 g steps).
* **Supports multiple zones:** Both use Japan Post’s five tariff zones (First Zone, Second Zone, etc. EMS countries: [all_en](https://www.post.japanpost.jp/int/ems/country/all_en.html)).
* **Dated rates:** Uses the chart in force on the date in Japan (Asia/Tokyo). EMS switches to revised 1 kg brackets on 2027-02-01; Air Packet includes that revision too.
* **Suspensions:** EMS follows the chart’s EMS column; Air Packet follows the Letter-post Air column ([availability chart](https://www.post.japanpost.jp/service/send/oversea/information/overview_en.html), 11 December 2026), when the destination is otherwise in a zone.
* **Weight unit conversion:** Automatically converts your store's weight units (kg, lbs, oz, g) to the grams required for EMS rate calculation.
* **Optimized performance:** Uses a lightweight data structure for fast rate lookups.
* **Internationalization:** Ready for translation into other languages.
* **Easy configuration:** Basic settings can be configured within the WooCommerce Shipping settings.

## Roadmap

* **Support for Cool EMS.**
* **Better user notices.**
* **Delivery time estimates.**
* **Admin UI for rate overrides.**

## Installation

1. **Download:** Download the plugin ZIP file.
2. **Upload:** Upload the ZIP file to your WordPress site and activate the plugin.
3. **Configure:** 
    * Go to **WooCommerce > Settings > Shipping** and open a shipping zone.
    * Add **Japan Post EMS** and/or **Japan Post Air Packet** (often both for light international orders).
    * Use each zone row to enable or disable that instance, and **Edit** to change the checkout title.
    * **Important:** You need to configure selling and shipping locations in **WooCommerce > Settings > General**.
    * No other configuration needed.
  
* This plugin can also be installed as a mu-plugin.

## Usage

1. **Add products to the cart.**
2. Proceed to checkout.
3. EMS and/or Air Packet appear when the destination is in a zone, weights are set, and Japan Post is accepting mail to that country.
4. Checkout shows the **title you set in the zone** (not internal zone names such as “Fourth Zone”).
5. Air Packet is mailbox delivery; Japan Post requires the correct Air Packet label when you ship.

## Notes

*   **Prices** are denominated in Japanese Yen (JPY). The method is hidden when the store currency is not JPY.
*   **Weights** must be set and greater than zero on every shipped item, or EMS is not offered. Values are converted to grams from the store unit (kg, lbs, oz, or g).
*   **Overrides:** `japan_post_ems_rates` and `japan_post_air_packet_rates` receive each rate book (`zones`, `tables`, `suspended`) and should return the book to use.

## Changelog

### 0.4.0

* Add International Air Packet (100 g steps to 2 kg, dated tables from 2026-06-01 and 2027-02-01).
* Show only the checkout title you configure—no internal zone name in the label.
* Suspend Air Packet using the availability chart’s Letter-post Air column (not the EMS column).

### 0.3.2

* Configure EMS per shipping zone: enable, disable, and rename each instance from the zone row.
* Skip the missing-weight notice when a package has no contents.

### 0.3.1

* Hide EMS unless the store currency is JPY, and say so in wp-admin.
* Hide EMS when a shipped item has no weight greater than zero, and tell the customer on the cart and checkout.
* Choose the rate table by the date in Japan, not the store timezone.
* Show the overweight notice on the cart as well as checkout.

### 0.3.0

* Select the EMS table by date, and include the 2027-02-01 revision.
* Hide EMS for destinations suspended on the 11 December 2026 availability chart.
* Load translations on `init`.

## Support

For support, please create an issue in the plugin's Github page.

## License

This plugin is released under the GPLv3 or later license.

## Disclaimer

This plugin has no affiliation with Japan Post Group or WooCommerce and is provided "as is" without any warranty. Use at your own risk.
