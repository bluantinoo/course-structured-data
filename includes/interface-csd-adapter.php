<?php
/**
 * Contract between a site's data model and the schema builder.
 *
 * @package Course_Structured_Data
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * An adapter reads one site's fields and returns a normalized course.
 *
 * Normalized course (keys omitted or null when unknown):
 *   name, description, url, image, code, subject, level,
 *   instances: list of
 *     code, mode ('onsite'|'online'|'blended'),
 *     start_date, end_date (Y-m-d), start_time, end_time (H:i),
 *     by_day (list of English day names), repeat_count (int),
 *     weekly_frequency (int), timezone (IANA),
 *     teachers: list of { id, name, description, url },
 *     venue: { id, name, url, street, postal_code, locality, region, country, latitude, longitude },
 *     offer: { price, currency, availability (schema.org ItemAvailability name), note (text shown on the page, e.g. waiting list), valid_from, valid_through (ISO 8601, enrollment window) }
 *
 * Only data that the course page shows must be returned. Which products are courses is the
 * adapter's call: on the sites in use, a course is a product with the school system id (uid).
 */
interface CSD_Adapter {

	/**
	 * Returns the normalized course for a product, or null if the product is not a course.
	 *
	 * @param WC_Product $product Product.
	 * @return array|null
	 */
	public function get_course( WC_Product $product );
}
