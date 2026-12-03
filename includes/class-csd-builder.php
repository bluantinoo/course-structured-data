<?php
/**
 * Turns a normalized course into schema.org nodes.
 *
 * @package Course_Structured_Data
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Builds Course, Person and Place nodes, linked by @id.
 *
 * Two modules: 'courses' (Course, CourseInstance, Offer, Person) and
 * 'venues' (Place with address and coordinates). An onsite class without a
 * venue with an address, or with the venues module off, has no location.
 */
class CSD_Builder {

	/**
	 * Enabled modules.
	 *
	 * @var string[]
	 */
	private $modules;

	/**
	 * Constructor.
	 *
	 * @param string[] $modules Enabled modules.
	 */
	public function __construct( array $modules ) {
		$this->modules = $modules;
	}

	/**
	 * Builds the graph nodes for a course.
	 *
	 * @param array  $course          Normalized course.
	 * @param string $page_id         @id of the WebPage the course is the main entity of.
	 * @param string $organization_id @id of the provider organization.
	 * @return array List of nodes.
	 */
	public function build( array $course, $page_id, $organization_id ) {
		$course_id = $course['url'] . '#course';
		$nodes     = array();
		$people    = array();
		$places    = array();
		$instances = array();

		foreach ( $course['instances'] as $instance ) {
			$node = array(
				'@type'      => 'CourseInstance',
				'courseMode' => $this->course_mode( $instance['mode'] ?? null ),
			);
			if ( ! empty( $instance['code'] ) ) {
				$node['identifier'] = $instance['code'];
			}

			$schedule = $this->schedule( $instance );
			if ( $schedule ) {
				$node['courseSchedule'] = $schedule;
			}
			if ( ! empty( $schedule['startDate'] ) ) {
				$node['startDate'] = $schedule['startDate'];
			}
			if ( ! empty( $schedule['endDate'] ) ) {
				$node['endDate'] = $schedule['endDate'];
			}

			/**
			 * Teachers of a class, as the adapter read them: a site can leave out
			 * the ones it does not show publicly.
			 *
			 * @param array $teachers List of { id, name, description, url }.
			 * @param array $instance Normalized class.
			 * @param array $course   Normalized course.
			 */
			$teachers = apply_filters( 'csd_teachers', $instance['teachers'] ?? array(), $instance, $course );
			foreach ( (array) $teachers as $teacher ) {
				$person_id                 = $this->entity_id( $teacher, 'person' );
				$node['instructor'][]      = array( '@id' => $person_id );
				$people[ $person_id ]      = $this->person( $person_id, $teacher );
			}

			$location = $this->location( $instance, $places );
			if ( $location ) {
				$node['location'] = $location;
			}

			$offer = $this->offer( $instance['offer'] ?? array(), $course['url'] );
			if ( $offer ) {
				$node['offers'] = $offer;
			}

			$instances[] = $node;
		}

		$course_node = array(
			'@type'            => 'Course',
			'@id'              => $course_id,
			'name'             => $course['name'],
			'url'              => $course['url'],
			'mainEntityOfPage' => array( '@id' => $page_id ),
			'provider'         => array( '@id' => $organization_id ),
			'inLanguage'       => $course['language'] ?? null,
		);
		if ( ! empty( $course['description'] ) ) {
			$course_node['description'] = $course['description'];
		}
		if ( ! empty( $course['image'] ) ) {
			$course_node['image'] = $course['image'];
		}
		if ( ! empty( $course['code'] ) ) {
			$course_node['courseCode'] = $course['code'];
		}
		if ( ! empty( $course['subject'] ) ) {
			$course_node['about'] = $course['subject'];
		}
		if ( ! empty( $course['level'] ) ) {
			$course_node['educationalLevel'] = $course['level'];
		}
		if ( $instances ) {
			$course_node['hasCourseInstance'] = $instances;
			// Google reads offers on the Course: repeat the first instance offer there.
			foreach ( $instances as $instance ) {
				if ( ! empty( $instance['offers'] ) ) {
					$course_node['offers'] = $instance['offers'];
					break;
				}
			}
		}

		$nodes[] = array_filter( $course_node, array( $this, 'is_set' ) );

		return array_merge( $nodes, array_values( $people ), array_values( $places ) );
	}

	/**
	 * Maps the normalized mode to the values Google documents for courseMode.
	 *
	 * @param string|null $mode Normalized mode.
	 * @return string
	 */
	private function course_mode( $mode ) {
		$map = array(
			'onsite'  => 'Onsite',
			'online'  => 'Online',
			'blended' => 'Blended',
		);
		return $map[ $mode ] ?? 'Onsite';
	}

	/**
	 * Builds the Schedule node of an instance.
	 *
	 * @param array $instance Normalized instance.
	 * @return array|null
	 */
	private function schedule( array $instance ) {
		$schedule = array(
			'@type'            => 'Schedule',
			'startDate'        => $instance['start_date'] ?? null,
			'endDate'          => $instance['end_date'] ?? null,
			'startTime'        => $instance['start_time'] ?? null,
			'endTime'          => $instance['end_time'] ?? null,
			'scheduleTimezone' => $instance['timezone'] ?? null,
		);
		if ( ! empty( $instance['by_day'] ) ) {
			$schedule['byDay'] = array_map(
				function ( $day ) {
					return 'https://schema.org/' . $day;
				},
				$instance['by_day']
			);
		}
		if ( ! empty( $instance['weekly_frequency'] ) ) {
			$schedule['repeatFrequency'] = 'P1W';
		}
		if ( ! empty( $instance['repeat_count'] ) ) {
			$schedule['repeatCount'] = (int) $instance['repeat_count'];
		}

		$schedule = array_filter( $schedule, array( $this, 'is_set' ) );
		return count( $schedule ) > 1 ? $schedule : null;
	}

	/**
	 * Returns the location of an instance and collects the Place node.
	 *
	 * @param array $instance Normalized instance.
	 * @param array $places   Collected Place nodes, by @id.
	 * @return array|null
	 */
	private function location( array $instance, array &$places ) {
		$mode = $instance['mode'] ?? 'onsite';
		if ( 'online' === $mode ) {
			return array( '@type' => 'VirtualLocation' );
		}

		// location takes a Place: without a venue the property is left out.
		$venue = $instance['venue'] ?? null;
		if ( ! $venue || ! in_array( 'venues', $this->modules, true ) ) {
			return null;
		}

		$place_id            = $this->entity_id( $venue, 'place' );
		$places[ $place_id ] = $this->place( $place_id, $venue );
		return array( '@id' => $place_id );
	}

	/**
	 * Builds a Place node.
	 *
	 * @param string $id    Node @id.
	 * @param array  $venue Normalized venue.
	 * @return array
	 */
	private function place( $id, array $venue ) {
		$node = array(
			'@type' => 'Place',
			'@id'   => $id,
			'name'  => $venue['name'],
			'url'   => $venue['url'] ?? null,
		);

		$address = array_filter(
			array(
				'@type'           => 'PostalAddress',
				'streetAddress'   => $venue['street'] ?? null,
				'postalCode'      => $venue['postal_code'] ?? null,
				'addressLocality' => $venue['locality'] ?? null,
				'addressRegion'   => $venue['region'] ?? null,
				'addressCountry'  => $venue['country'] ?? null,
			),
			array( $this, 'is_set' )
		);
		if ( count( $address ) > 1 ) {
			$node['address'] = $address;
		}

		if ( isset( $venue['latitude'], $venue['longitude'] ) && is_numeric( $venue['latitude'] ) && is_numeric( $venue['longitude'] ) ) {
			$node['geo'] = array(
				'@type'     => 'GeoCoordinates',
				'latitude'  => (float) $venue['latitude'],
				'longitude' => (float) $venue['longitude'],
			);
		}

		return array_filter( $node, array( $this, 'is_set' ) );
	}

	/**
	 * Builds a Person node.
	 *
	 * @param string $id      Node @id.
	 * @param array  $teacher Normalized teacher.
	 * @return array
	 */
	private function person( $id, array $teacher ) {
		return array_filter(
			array(
				'@type'       => 'Person',
				'@id'         => $id,
				'name'        => $teacher['name'],
				'description' => $teacher['description'] ?? null,
				'url'         => $teacher['url'] ?? null,
			),
			array( $this, 'is_set' )
		);
	}

	/**
	 * Builds the Offer node.
	 *
	 * @param array  $offer Normalized offer.
	 * @param string $url   Course URL.
	 * @return array|null
	 */
	private function offer( array $offer, $url ) {
		if ( ! isset( $offer['price'] ) || '' === $offer['price'] ) {
			return null;
		}
		return array_filter(
			array(
				'@type'         => 'Offer',
				'category'      => 'Paid',
				'price'         => (string) $offer['price'],
				'priceCurrency' => $offer['currency'] ?? null,
				'availability'  => isset( $offer['availability'] ) ? 'https://schema.org/' . $offer['availability'] : null,
				'description'   => $offer['note'] ?? null,
				'validFrom'     => $offer['valid_from'] ?? null,
				'validThrough'  => $offer['valid_through'] ?? null,
				'url'           => $url,
			),
			array( $this, 'is_set' )
		);
	}

	/**
	 * Returns a stable @id for a teacher or a venue.
	 *
	 * Teacher and venue pages, when they exist, are the natural anchor;
	 * otherwise the id lives under the site root.
	 *
	 * @param array  $entity Normalized teacher or venue.
	 * @param string $kind   'person' or 'place'.
	 * @return string
	 */
	private function entity_id( array $entity, $kind ) {
		if ( ! empty( $entity['url'] ) ) {
			return $entity['url'] . '#' . $kind;
		}
		return home_url( '/#/schema/' . $kind . '/' . sanitize_title( $entity['id'] ?? $entity['name'] ) );
	}

	/**
	 * Keeps a value unless it is null or an empty string.
	 *
	 * @param mixed $value Value.
	 * @return bool
	 */
	private function is_set( $value ) {
		return null !== $value && '' !== $value && array() !== $value;
	}
}
