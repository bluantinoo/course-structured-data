=== Course Structured Data ===
Contributors: bluantinoo
Tags: schema, structured data, course, woocommerce, yoast
Requires at least: 6.5
Tested up to: 7.1
Requires PHP: 7.4
Stable tag: 0.4.1
License: GPL-2.0-or-later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Describes courses sold as WooCommerce products with schema.org Course, CourseInstance and Offer, plus the teacher and the venue, inside the Yoast SEO graph.

== Description ==

Course pages of a school selling classes with WooCommerce show dates, weekday and time, number of lessons, mode, price, availability, teacher and venue, but their structured data say none of it. This plugin adds Course, CourseInstance, Offer, Person and Place nodes to the Yoast SEO graph of each course page, so search engines and AI assistants can read what the page already shows. It never declares data the page does not show.

The site's catalog is read by an adapter. Two are included: catalogs synced from ScuolaSemplice and catalogs written by ASP Italia. Other catalogs can plug in their own adapter with the csd_adapter filter.

Documentation, filters and constants: https://github.com/bluantinoo/course-structured-data

== Installation ==

1. Upload course-structured-data.zip from the latest GitHub release in Plugins > Add New > Upload Plugin.
2. Activate it. WooCommerce and Yoast SEO must be active.
3. Choose the data model in Settings > Course Structured Data.
4. Check a course with `wp course-schema show <product-id>`.

== Frequently Asked Questions ==

= Where do updates come from? =

From the GitHub releases of the plugin (https://github.com/bluantinoo/course-structured-data/releases), not from wordpress.org, through the bundled Plugin Update Checker library. They appear in Dashboard > Updates like any other plugin. The site asks the GitHub API for the latest release about every 12 hours; GitHub sees the server's IP address, the WordPress version and the site URL.

= Does it work without Yoast SEO? =

No. The nodes are added to the Yoast graph, so the page has a single block of JSON-LD.

= My catalog is not ScuolaSemplice or ASP Italia =

Then the plugin does nothing until an adapter is written for your data model: a class implementing CSD_Adapter, returned by the csd_adapter filter.

== Changelog ==

= 0.4.1 =
* Course pages no longer carry the Product (and Review) markup that WooCommerce prints on its own, since 11.4 also on pages built with a page builder: a page with a Course no longer describes itself as a Product too. Products without a Course keep their Product markup.

= 0.4.0 =
* Updates from the GitHub releases of the plugin.
* First public release.

== Upgrade Notice ==

= 0.4.1 =
Removes the Product markup of WooCommerce from course pages, where the Course already describes the page.

= 0.4.0 =
From this version the plugin updates itself from its GitHub releases.
