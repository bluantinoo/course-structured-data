<?php
/**
 * Adapter for catalogs synced from ScuolaSemplice.
 *
 * @package Course_Structured_Data
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Reads a course from the synced product data.
 *
 * A course is a product with pa_uid. Variable products are a course model with
 * one class per variation: class data are flat pa_* post meta on the variation.
 * Simple products are a single class: the same data are product attributes and
 * the lesson calendar is the pa_calendario meta of the product.
 *
 * Availability follows the site's sale window and low stock threshold, given by
 * the theme through the 'csd_sale_state' and 'csd_low_stock_threshold' filters,
 * so the schema says what the class box says.
 */
class CSD_Adapter_ScuolaSemplice implements CSD_Adapter {

	/**
	 * Taxonomy of the subject attribute, listed on the settings page.
	 *
	 * @return string
	 */
	public function subject_taxonomy() {
		return 'pa_subject';
	}

	/**
	 * {@inheritdoc}
	 */
	public function get_course( WC_Product $product ) {
		if ( '' === $this->attribute( $product, 'pa_uid' ) ) {
			return null;
		}

		$instances = array();
		if ( $product->is_type( 'variable' ) ) {
			foreach ( $product->get_children() as $variation_id ) {
				$variation = wc_get_product( $variation_id );
				if ( ! $variation || 'publish' !== $variation->get_status() ) {
					continue;
				}
				$instances[] = $this->instance( $variation, array( $this, 'meta' ) );
			}
		} elseif ( $product->is_type( 'simple' ) ) {
			$instances[] = $this->instance( $product, array( $this, 'attribute' ) );
		}
		if ( ! $instances ) {
			return null;
		}

		$level = $this->attribute( $product, 'pa_sublevel' );
		$code  = '' !== $level ? $level : $this->attribute( $product, 'pa_codice-corso' );
		$image = wp_get_attachment_image_url( $product->get_image_id(), 'full' );

		return array(
			'name'        => $product->get_name(),
			'description' => $this->description( $product ),
			'url'         => get_permalink( $product->get_id() ),
			'image'       => $image ? $image : null,
			'code'        => $code,
			'subject'     => $this->list_attribute( $product, 'pa_subject' ),
			'level'       => $this->attribute( $product, 'pa_start-level' ),
			'instances'   => $instances,
		);
	}

	/**
	 * Builds one class.
	 *
	 * @param WC_Product $item   Variation, or simple product.
	 * @param callable   $reader Reads a pa_* value from $item.
	 * @return array
	 */
	private function instance( WC_Product $item, callable $reader ) {
		$lessons  = $this->lessons( $item->get_id() );
		$instance = array(
			'code'     => $reader( $item, 'pa_codice-corso' ),
			'mode'     => $this->mode( $reader( $item, 'pa_presenza-online' ) ),
			'timezone' => wp_timezone_string(),
			'teachers' => $this->teachers( $reader( $item, 'pa_docente' ) ),
			'venue'    => CSD_Venue::from_name( $reader( $item, 'pa_sede' ) ),
			'offer'    => $this->offer( $item ),
		);

		if ( $lessons ) {
			$first                  = reset( $lessons );
			$last                   = end( $lessons );
			$instance['start_date'] = $first['start']->format( 'Y-m-d' );
			$instance['end_date']   = $last['start']->format( 'Y-m-d' );
			$instance['start_time'] = $first['start']->format( 'H:i' );
			$instance['end_time']   = $first['end']->format( 'H:i' );
			$instance['by_day']     = array_values( array_unique( array_map( function ( $lesson ) {
				return $lesson['start']->format( 'l' );
			}, $lessons ) ) );
		}

		$count = $reader( $item, 'pa_numero-di-lezioni' );
		if ( is_numeric( $count ) ) {
			$instance['repeat_count'] = (int) $count;
		} elseif ( $lessons ) {
			$instance['repeat_count'] = count( $lessons );
		}
		if ( is_numeric( $reader( $item, 'pa_periodicita' ) ) ) {
			$instance['weekly_frequency'] = (int) $reader( $item, 'pa_periodicita' );
		}

		return $instance;
	}

	/**
	 * Offer with the availability the class box shows.
	 *
	 * Sale window closed before opening: no availability, validFrom says when
	 * enrollment opens (the page shows it). Closed after: OutOfStock. Open:
	 * SoldOut with no stock, LimitedAvailability at or under the seat symbol
	 * threshold (the △ band, or the "N places left" number), InStock otherwise.
	 *
	 * @param WC_Product $item Variation, or simple product.
	 * @return array
	 */
	private function offer( WC_Product $item ) {
		$offer = array(
			'price'    => $item->get_price(),
			'currency' => get_woocommerce_currency(),
		);

		/**
		 * Filters the sale window of a class or simple course.
		 *
		 * Null when the site has none; otherwise an array with 'open' (bool),
		 * 'phase' ('before' or 'after' when closed), 'from' and 'to'
		 * (DateTimeInterface or null).
		 *
		 * @param array|null $state Sale window.
		 * @param WC_Product $item  Variation or simple product.
		 */
		$state = apply_filters( 'csd_sale_state', null, $item );
		if ( is_array( $state ) && isset( $state['open'] ) ) {
			if ( $state['from'] instanceof DateTimeInterface ) {
				$offer['valid_from'] = $state['from']->format( 'c' );
			}
			if ( $state['to'] instanceof DateTimeInterface ) {
				$offer['valid_through'] = $state['to']->format( 'c' );
			}
			if ( ! $state['open'] ) {
				if ( 'before' !== $state['phase'] ) {
					$offer['availability'] = 'OutOfStock';
				}
				return $offer;
			}
		}

		if ( ! $item->is_in_stock() ) {
			$offer['availability'] = 'SoldOut';
			return $offer;
		}

		$offer['availability'] = 'InStock';
		/**
		 * Filters the number of places at or under which a class counts as almost full.
		 *
		 * @param int $threshold Places left.
		 */
		$threshold             = (int) apply_filters( 'csd_low_stock_threshold', 4 );
		if ( $item->managing_stock() && (int) $item->get_stock_quantity() <= $threshold ) {
			$offer['availability'] = 'LimitedAvailability';
		}
		return $offer;
	}

	/**
	 * Reads a product attribute as plain text ('' when missing).
	 *
	 * @param WC_Product $product Product.
	 * @param string     $name    Attribute name.
	 * @return string
	 */
	public function attribute( WC_Product $product, $name ) {
		return trim( wp_strip_all_tags( (string) $product->get_attribute( $name ) ) );
	}

	/**
	 * Reads a variation's flat pa_* meta as plain text; arrays are joined.
	 *
	 * @param WC_Product $variation Variation.
	 * @param string     $name      Meta key.
	 * @return string
	 */
	public function meta( WC_Product $variation, $name ) {
		$value = get_post_meta( $variation->get_id(), $name, true );
		if ( is_array( $value ) ) {
			$value = implode( ', ', $value );
		}
		return trim( wp_strip_all_tags( (string) $value ) );
	}

	/**
	 * Attribute values as a list.
	 *
	 * @param WC_Product $product Product.
	 * @param string     $name    Attribute name.
	 * @return string[]|null
	 */
	private function list_attribute( WC_Product $product, $name ) {
		$values = array_filter( array_map( 'trim', explode( ',', $this->attribute( $product, $name ) ) ) );
		return $values ? array_values( $values ) : null;
	}

	/**
	 * Lessons from pa_calendario (JSON, local times), sorted.
	 *
	 * @param int $id Variation or product ID.
	 * @return array List of [ 'start' => DateTimeImmutable, 'end' => DateTimeImmutable ].
	 */
	private function lessons( $id ) {
		$plan = json_decode( (string) get_post_meta( $id, 'pa_calendario', true ), true );
		if ( ! is_array( $plan ) ) {
			return array();
		}

		$zone    = wp_timezone();
		$lessons = array();
		foreach ( $plan as $lesson ) {
			if ( empty( $lesson['starttime'] ) || empty( $lesson['endtime'] ) ) {
				continue;
			}
			try {
				$lessons[] = array(
					'start' => new DateTimeImmutable( $lesson['starttime'], $zone ),
					'end'   => new DateTimeImmutable( $lesson['endtime'], $zone ),
				);
			} catch ( Exception $e ) {
				continue;
			}
		}
		usort(
			$lessons,
			function ( $a, $b ) {
				return $a['start'] <=> $b['start'];
			}
		);
		return $lessons;
	}

	/**
	 * Normalizes pa_presenza-online.
	 *
	 * @param string $value 対面レッスン, オンラインレッスン, ハイブリッド...
	 * @return string
	 */
	private function mode( $value ) {
		if ( false !== mb_strpos( $value, 'ハイブリッド' ) ) {
			return 'blended';
		}
		if ( false !== mb_strpos( $value, 'オンライン' ) && false === mb_strpos( $value, '対面' ) ) {
			return 'online';
		}
		return 'onsite';
	}

	/**
	 * Teachers by name, as the class box shows them; linked to the teacher page
	 * only where the site has public teacher pages.
	 *
	 * @param string $value Comma separated names.
	 * @return array
	 */
	private function teachers( $value ) {
		$teachers = array();
		foreach ( array_filter( array_map( 'trim', explode( ',', $value ) ) ) as $name ) {
			$url  = null;
			$term = is_taxonomy_viewable( 'pa_docente' ) ? get_term_by( 'name', $name, 'pa_docente' ) : false;
			if ( $term ) {
				$link = get_term_link( $term );
				$url  = is_wp_error( $link ) ? null : $link;
			}
			$teachers[] = array(
				'id'   => $term ? $term->slug : $name,
				'name' => $name,
				'url'  => $url,
			);
		}
		return $teachers;
	}

	/**
	 * Short description: the lead text shown under the title.
	 *
	 * @param WC_Product $product Product.
	 * @return string|null
	 */
	private function description( WC_Product $product ) {
		$text = trim( preg_replace( '/\s+/u', ' ', wp_strip_all_tags( strip_shortcodes( $product->get_short_description() ) ) ) );
		return '' !== $text ? $text : null;
	}
}
