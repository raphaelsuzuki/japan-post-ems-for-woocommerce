# Japan Post EMS for WooCommerce

**This plugin adds Japan Post EMS shipping rates to your WooCommerce store.** Please refer to their site for more information. [https://www.post.japanpost.jp/int/ems/index_en.html](https://www.post.japanpost.jp/int/ems/index_en.html)

## Features

* **Supports multiple zones:** Calculates shipping costs based on predefined zones (First Zone, Second Zone, etc. Check them all on [https://www.post.japanpost.jp/int/ems/country/all_en.html](https://www.post.japanpost.jp/int/ems/country/all_en.html)).
* **Dated rates:** Uses the Japan Post chart in force on the date in Japan (Asia/Tokyo). On 2027-02-01 it switches to the revised 1 kg brackets (the Zone 3/4 special surcharge ends with that revision) without a plugin update.
* **Suspensions:** EMS is not offered for destinations the [availability chart](https://www.post.japanpost.jp/service/send/oversea/information/overview_en.html) marked not acceptable on 11 December 2026, when those destinations are otherwise in a zone.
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
    * Add **Japan Post EMS**.
    * Use the zone row to enable or disable that instance, and **Edit** to change the title shown at checkout.
    * **Important:** You need to configure selling and shipping locations in **WooCommerce > Settings > General**.
    * No other configuration needed.
  
* This plugin can also be installed as a mu-plugin.

## Usage

1. **Add products to the cart.**
2. Proceed to checkout.
3. The "Japan Post EMS" shipping method will be displayed as an option if the destination country falls within a defined zone and the package weight is within the allowed limits.
4. Select "Japan Post EMS" and proceed with the checkout process.

## Notes

*   **Prices** are denominated in Japanese Yen (JPY). The method is hidden when the store currency is not JPY.
*   **Weights** must be set and greater than zero on every shipped item, or EMS is not offered. Values are converted to grams from the store unit (kg, lbs, oz, or g).
*   **Overrides:** `japan_post_ems_rates` receives the rate book (`zones`, `tables`, `suspended`) and should return the book to use.

## Changelog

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
