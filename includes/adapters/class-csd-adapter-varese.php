<?php
/**
 * Adapter for the Varese Corsi data model (catalog written by ASP Italia).
 *
 * @package Course_Structured_Data
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Reads a course from product attributes, the ACF lesson plan and the
 * term meta of the teacher and venue attributes.
 *
 * Products are simple: one product is one class. Variable products are not
 * used on this site (none on 2026-11-21) and are skipped.
 */
class CSD_Adapter_Varese implements CSD_Adapter {

	const TIMEZONE = 'Europe/Rome';

	/**
	 * Italian weekday names as shown in pa_giorno.
	 *
	 * @var array
	 */
	private $days = array(
		'lunedi'    => 'Monday',
		'martedi'   => 'Tuesday',
		'mercoledi' => 'Wednesday',
		'giovedi'   => 'Thursday',
		'venerdi'   => 'Friday',
		'sabato'    => 'Saturday',
		'domenica'  => 'Sunday',
	);

	/**
	 * {@inheritdoc}
	 */
	public function get_course( WC_Product $product ) {
		if ( ! $product->is_type( 'simple' ) ) {
			return null;
		}

		// A course is a product with the school system id: gift cards and other products have none.
		if ( '' === $this->attribute( $product, 'uid' ) ) {
			return null;
		}

		$code    = $this->attribute( $product, 'pa_codice_corso' );
		$lessons = $this->lessons( $product );

		$instance = array(
			'code'     => $code,
			'mode'     => $this->mode( $this->attribute( $product, 'pa_modalita_corso' ) ),
			'timezone' => self::TIMEZONE,
			'by_day'   => $this->by_day( $this->attribute( $product, 'pa_giorno' ) ),
			'teachers' => $this->teachers( $product ),
			'venue'    => $this->venue( $product ),
			'offer'    => $this->offer( $product ),
		);

		if ( $lessons ) {
			$first                   = reset( $lessons );
			$last                    = end( $lessons );
			$instance['start_date']  = $first['start']->format( 'Y-m-d' );
			$instance['end_date']    = $last['start']->format( 'Y-m-d' );
			$instance['start_time']  = $first['start']->format( 'H:i' );
			$instance['end_time']    = $first['end']->format( 'H:i' );
		} else {
			$instance['start_date'] = $this->date( $this->attribute( $product, 'data-inizio' ) );
			$instance['end_date']   = $this->date( $this->attribute( $product, 'data-fine' ) );
			$instance['start_time'] = $this->attribute( $product, 'pa_ora_inizio' );
			$instance['end_time']   = $this->attribute( $product, 'pa_ora_fine' );
		}

		$count = $this->attribute( $product, 'numero-di-lezioni' );
		if ( is_numeric( $count ) ) {
			$instance['repeat_count'] = (int) $count;
		} elseif ( $lessons ) {
			$instance['repeat_count'] = count( $lessons );
		}
		if ( is_numeric( $this->attribute( $product, 'periodicita' ) ) ) {
			$instance['weekly_frequency'] = (int) $this->attribute( $product, 'periodicita' );
		}

		$image = wp_get_attachment_image_url( $product->get_image_id(), 'full' );

		return array(
			'name'        => $product->get_name(),
			'description' => $this->description( $product ),
			'url'         => get_permalink( $product->get_id() ),
			'image'       => $image ? $image : null,
			'code'        => $code,
			'subject'     => $this->attribute( $product, 'pa_materia' ),
			'instances'   => array( $instance ),
		);
	}

	/**
	 * Offer with the availability the course page shows (theme: varese_corsi_change_stock_message
	 * and show_cart_or_waiting_button_shortcode):
	 *   not purchasable              -> "Iscrizioni Chiuse"            -> OutOfStock
	 *   in stock, under 5 places or
	 *   under half of the max seats  -> "Rimangono pochi posti"        -> LimitedAvailability
	 *   in stock                     -> "Ci sono ancora posti liberi"  -> InStock
	 *   out of stock with waitlist   -> "Lista attesa disponibile"     -> SoldOut, with that note
	 *   out of stock                 -> "Non ci sono più posti liberi" -> SoldOut
	 *
	 * @param WC_Product $product Product.
	 * @return array
	 */
	private function offer( WC_Product $product ) {
		$offer = array(
			'price'    => $product->get_price(),
			'currency' => get_woocommerce_currency(),
		);

		if ( ! $product->is_purchasable() ) {
			$offer['availability'] = 'OutOfStock';
		} elseif ( $product->is_in_stock() ) {
			$offer['availability'] = 'InStock';
			if ( $product->managing_stock() ) {
				$stock     = (int) $product->get_stock_quantity();
				$max_seats = (int) get_post_meta( $product->get_id(), 'scse_product_maxseats', true );
				if ( $stock < 5 || ( $max_seats > 0 && $max_seats / 2 > $stock ) ) {
					$offer['availability'] = 'LimitedAvailability';
				}
			}
		} else {
			$offer['availability'] = 'SoldOut';
			if ( '' !== (string) get_post_meta( $product->get_id(), 'scse_product_enablewaitinglist', true ) && '0' !== (string) get_post_meta( $product->get_id(), 'scse_product_enablewaitinglist', true ) ) {
				$offer['note'] = 'Lista di attesa disponibile';
			}
		}
		return $offer;
	}

	/**
	 * Reads an attribute as plain text ('' when missing).
	 *
	 * @param WC_Product $product Product.
	 * @param string     $name    Attribute name.
	 * @return string
	 */
	private function attribute( WC_Product $product, $name ) {
		return trim( wp_strip_all_tags( (string) $product->get_attribute( $name ) ) );
	}

	/**
	 * Lessons from the ACF lesson plan, in local time, sorted.
	 *
	 * @param WC_Product $product Product.
	 * @return array List of [ 'start' => DateTimeImmutable, 'end' => DateTimeImmutable ].
	 */
	private function lessons( WC_Product $product ) {
		$plan = get_post_meta( $product->get_id(), 'scse_product_lessonplan', true );
		if ( ! is_array( $plan ) ) {
			return array();
		}

		$zone    = new DateTimeZone( self::TIMEZONE );
		$lessons = array();
		foreach ( $plan as $lesson ) {
			if ( empty( $lesson['start'] ) || empty( $lesson['end'] ) ) {
				continue;
			}
			try {
				$lessons[] = array(
					'start' => ( new DateTimeImmutable( $lesson['start'] ) )->setTimezone( $zone ),
					'end'   => ( new DateTimeImmutable( $lesson['end'] ) )->setTimezone( $zone ),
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
	 * Converts d/m/Y to Y-m-d.
	 *
	 * @param string $value Date as shown on the site.
	 * @return string|null
	 */
	private function date( $value ) {
		$date = DateTimeImmutable::createFromFormat( 'd/m/Y', $value );
		return $date ? $date->format( 'Y-m-d' ) : null;
	}

	/**
	 * Normalizes the course mode.
	 *
	 * @param string $value pa_modalita_corso.
	 * @return string
	 */
	private function mode( $value ) {
		$value = remove_accents( strtolower( $value ) );
		if ( false !== strpos( $value, 'online' ) && false !== strpos( $value, 'presenza' ) ) {
			return 'blended';
		}
		if ( false !== strpos( $value, 'online' ) ) {
			return 'online';
		}
		return 'onsite';
	}

	/**
	 * Weekday names in English from pa_giorno.
	 *
	 * @param string $value Comma separated Italian day names.
	 * @return string[]
	 */
	private function by_day( $value ) {
		$days = array();
		foreach ( preg_split( '/[,|]/', $value ) as $day ) {
			$key = remove_accents( strtolower( trim( $day ) ) );
			if ( isset( $this->days[ $key ] ) ) {
				$days[] = $this->days[ $key ];
			}
		}
		return array_values( array_unique( $days ) );
	}

	/**
	 * Teachers: term name and biography, the two fields the course page shows.
	 *
	 * Teacher terms carry personal data synced from the school system: only
	 * the fields named here are ever read.
	 *
	 * @param WC_Product $product Product.
	 * @return array
	 */
	private function teachers( WC_Product $product ) {
		$teachers = array();
		foreach ( wc_get_product_terms( $product->get_id(), 'pa_docente' ) as $term ) {
			$bio        = trim( wp_strip_all_tags( (string) get_term_meta( $term->term_id, 'scse_teacher_biografia_docente', true ) ) );
			$link       = get_term_link( $term );
			$teachers[] = array(
				'id'          => $term->slug,
				'name'        => $term->name,
				'description' => '' !== $bio ? $bio : null,
				'url'         => is_wp_error( $link ) ? null : $link,
			);
		}
		return $teachers;
	}

	/**
	 * Venue: name, address and coordinates from the pa_sede term.
	 *
	 * @param WC_Product $product Product.
	 * @return array|null
	 */
	private function venue( WC_Product $product ) {
		$terms = wc_get_product_terms( $product->get_id(), 'pa_sede' );
		if ( ! $terms ) {
			return null;
		}
		$term = $terms[0];
		$meta = function ( $key ) use ( $term ) {
			$value = trim( (string) get_term_meta( $term->term_id, 'scse_location_' . $key, true ) );
			return '' !== $value ? $value : null;
		};
		$link = get_term_link( $term );

		return array(
			'id'          => $term->slug,
			'name'        => $term->name,
			'url'         => is_wp_error( $link ) ? null : $link,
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
	 * Short description: the excerpt, or the start of the content shown in the Descrizione tab.
	 *
	 * @param WC_Product $product Product.
	 * @return string|null
	 */
	private function description( WC_Product $product ) {
		$text = $product->get_short_description();
		if ( '' === trim( wp_strip_all_tags( $text ) ) ) {
			$text = $product->get_description();
		}
		$text = trim( preg_replace( '/\s+/', ' ', wp_strip_all_tags( strip_shortcodes( $text ) ) ) );
		if ( '' === $text ) {
			return null;
		}
		return wp_trim_words( $text, 60, '…' );
	}
}
