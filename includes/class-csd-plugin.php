<?php
/**
 * Wiring: adapter choice, Yoast graph piece, WP-CLI command.
 *
 * @package Course_Structured_Data
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Entry point.
 *
 * Configuration: Settings, Course Structured Data (CSD_Settings). Until that page is
 * saved, the CSD_* constants give the values: CSD_ADAPTER, CSD_MODULES,
 * CSD_EXCLUDE_SUBJECTS, CSD_ONLY_TERMS ('taxonomy:slug' pairs). Filters:
 * 'csd_adapter' (adapter object), 'csd_product_enabled' (bool, product).
 */
class CSD_Plugin {

	/**
	 * Whether the Yoast graph of the current page has the Course of this plugin.
	 *
	 * @var bool
	 */
	private static $course_in_graph = false;

	/**
	 * Hooks everything once WooCommerce and Yoast SEO are loaded.
	 */
	public static function init() {
		if ( ! class_exists( 'WooCommerce' ) || ! defined( 'WPSEO_VERSION' ) ) {
			return;
		}
		if ( is_admin() ) {
			CSD_Settings::init_admin();
		}
		if ( ! self::adapter() ) {
			return;
		}

		add_filter( 'wpseo_schema_graph_pieces', array( __CLASS__, 'add_graph_piece' ), 11, 2 );
		add_filter( 'wpseo_schema_graph', array( __CLASS__, 'note_course' ), PHP_INT_MAX );
		add_filter( 'woocommerce_structured_data_type_for_page', array( __CLASS__, 'drop_product_types' ) );

		if ( defined( 'WP_CLI' ) && WP_CLI ) {
			WP_CLI::add_command( 'course-schema show', array( __CLASS__, 'cli_show' ) );
		}
	}

	/**
	 * Returns the adapter configured for this site.
	 *
	 * @return CSD_Adapter|null
	 */
	public static function adapter() {
		static $adapter = false;
		if ( false !== $adapter ) {
			return $adapter;
		}

		$key      = CSD_Settings::adapter_key();
		$instance = isset( CSD_Settings::$adapters[ $key ] ) ? new CSD_Settings::$adapters[ $key ]() : null;

		/**
		 * Filters the adapter that reads the site's course data.
		 *
		 * @param CSD_Adapter|null $instance Adapter from the settings, or null.
		 */
		$instance = apply_filters( 'csd_adapter', $instance );
		$adapter  = $instance instanceof CSD_Adapter ? $instance : null;

		return $adapter;
	}

	/**
	 * Enabled modules.
	 *
	 * @return string[]
	 */
	public static function modules() {
		return CSD_Settings::modules();
	}

	/**
	 * Whether a product gets the course schema.
	 *
	 * @param WC_Product $product Product.
	 * @return bool
	 */
	public static function is_enabled_for( WC_Product $product ) {
		$enabled = true;
		$only    = CSD_Settings::only_subjects();
		$adapter = self::adapter();
		if ( null !== $only ) {
			if ( $only && $adapter && method_exists( $adapter, 'subject_taxonomy' ) ) {
				$enabled = has_term( $only, $adapter->subject_taxonomy(), $product->get_id() );
			}
		} elseif ( defined( 'CSD_ONLY_TERMS' ) && '' !== CSD_ONLY_TERMS ) {
			$enabled = false;
			foreach ( array_filter( array_map( 'trim', explode( ',', CSD_ONLY_TERMS ) ) ) as $pair ) {
				list( $taxonomy, $slug ) = array_pad( explode( ':', $pair, 2 ), 2, '' );
				if ( '' !== $slug && has_term( $slug, $taxonomy, $product->get_id() ) ) {
					$enabled = true;
					break;
				}
			}
		}

		/**
		 * Filters whether a product gets the course schema.
		 *
		 * @param bool       $enabled Enabled.
		 * @param WC_Product $product Product.
		 */
		return (bool) apply_filters( 'csd_product_enabled', $enabled, $product );
	}

	/**
	 * Returns the schema nodes for a product, or an empty list.
	 *
	 * @param WC_Product $product         Product.
	 * @param string     $page_id         WebPage @id.
	 * @param string     $organization_id Organization @id.
	 * @return array
	 */
	public static function nodes_for( WC_Product $product, $page_id, $organization_id ) {
		if ( ! in_array( 'courses', self::modules(), true ) || ! self::is_enabled_for( $product ) ) {
			return array();
		}
		$course = self::adapter()->get_course( $product );
		if ( ! $course ) {
			return array();
		}
		if ( ! empty( $course['subject'] ) ) {
			$course['subject'] = array_values( array_diff( (array) $course['subject'], CSD_Settings::excluded_subjects() ) );
		}
		$builder = new CSD_Builder( self::modules() );
		return $builder->build( $course, $page_id, $organization_id );
	}

	/**
	 * Adds the course piece to the Yoast graph.
	 *
	 * @param array  $pieces  Graph pieces.
	 * @param object $context Yoast meta tags context.
	 * @return array
	 */
	public static function add_graph_piece( $pieces, $context ) {
		require_once CSD_DIR . 'includes/class-csd-graph-piece.php';
		$pieces[] = new CSD_Graph_Piece( $context );
		return $pieces;
	}

	/**
	 * Notes whether the finished Yoast graph has the Course, last of all filters:
	 * another filter may have taken it out.
	 *
	 * @param array $graph Yoast schema graph.
	 * @return array The same graph.
	 */
	public static function note_course( $graph ) {
		self::$course_in_graph = false;
		foreach ( is_array( $graph ) ? $graph : array() as $node ) {
			if ( isset( $node['@type'], $node['@id'] ) && in_array( 'Course', (array) $node['@type'], true ) && '#course' === substr( $node['@id'], -7 ) ) {
				self::$course_in_graph = true;
				break;
			}
		}
		return $graph;
	}

	/**
	 * Leaves WooCommerce's own Product, and the Review nodes that describe one, out of
	 * the pages that got a Course.
	 *
	 * WooCommerce asks for the types in the footer, after Yoast has built its graph
	 * in the head. Since WooCommerce 11.4 the Product is printed there even when the
	 * page template never runs woocommerce_single_product_summary. A product without
	 * a Course in the graph keeps its Product.
	 *
	 * @param string[] $types Structured data types WooCommerce prints on this page.
	 * @return string[]
	 */
	public static function drop_product_types( $types ) {
		if ( ! self::$course_in_graph ) {
			return $types;
		}
		return array_diff( (array) $types, array( 'product', 'review' ) );
	}

	/**
	 * Prints the course schema of a product.
	 *
	 * ## OPTIONS
	 *
	 * <id>
	 * : Product ID.
	 *
	 * @param array $args Positional arguments.
	 */
	public static function cli_show( $args ) {
		$product = wc_get_product( (int) $args[0] );
		if ( ! $product ) {
			WP_CLI::error( 'Product not found.' );
		}
		$url   = get_permalink( $product->get_id() );
		$nodes = self::nodes_for( $product, $url, home_url( '/#organization' ) );
		if ( ! $nodes ) {
			WP_CLI::error( 'No course schema for this product (not enabled, or not a course).' );
		}
		WP_CLI::line( wp_json_encode( $nodes, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE ) );
	}
}
