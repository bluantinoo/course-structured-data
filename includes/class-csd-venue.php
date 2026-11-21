<?php
/**
 * Reads a venue from a pa_sede term and its custom fields.
 *
 * @package Course_Structured_Data
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Venue term meta, shared by the adapters: scse_location_address, _cap,
 * _city, _province, _state, _latitude, _longitude (the field names of the
 * ASP Italia catalog, reused by the other adapters).
 */
class CSD_Venue {

	/**
	 * Normalized venue from a term, or null when the term has no address.
	 *
	 * @param WP_Term $term Venue term.
	 * @return array|null
	 */
	public static function from_term( WP_Term $term ) {
		$meta = function ( $key ) use ( $term ) {
			$value = trim( (string) get_term_meta( $term->term_id, 'scse_location_' . $key, true ) );
			return '' !== $value ? $value : null;
		};
		if ( null === $meta( 'address' ) ) {
			return null;
		}

		$url = null;
		if ( is_taxonomy_viewable( $term->taxonomy ) ) {
			$link = get_term_link( $term );
			$url  = is_wp_error( $link ) ? null : $link;
		}

		return array(
			'id'          => $term->slug,
			'name'        => $term->name,
			'url'         => $url,
			'street'      => $meta( 'address' ),
			'postal_code' => $meta( 'cap' ),
			'locality'    => $meta( 'city' ),
			'region'      => $meta( 'province' ),
			'country'     => $meta( 'state' ),
			'latitude'    => $meta( 'latitude' ),
			'longitude'   => $meta( 'longitude' ),
		);
	}

	/**
	 * Normalized venue from a term name, or null.
	 *
	 * @param string $name     Term name as stored on the class.
	 * @param string $taxonomy Venue taxonomy.
	 * @return array|null
	 */
	public static function from_name( $name, $taxonomy = 'pa_sede' ) {
		if ( '' === trim( $name ) || ! taxonomy_exists( $taxonomy ) ) {
			return null;
		}
		$term = get_term_by( 'name', trim( $name ), $taxonomy );
		return $term ? self::from_term( $term ) : null;
	}
}
