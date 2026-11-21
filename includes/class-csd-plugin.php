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
 * Configuration, from wp-config.php or a site mu-plugin:
 *   CSD_ADAPTER          adapter key ('iic' or 'varese'); filter 'csd_adapter' can return an object instead.
 *   CSD_MODULES          comma separated modules, default 'courses,venues'.
 *   CSD_EXCLUDE_SUBJECTS comma separated subject values left out of 'about' (course features
 *                        stored in the subject attribute, e.g. 'trial lesson available').
 *   CSD_ONLY_TERMS       comma separated 'taxonomy:slug' pairs, e.g. 'pa_materia:yoga,pa_materia:pilates':
 *                        limits output to those courses (pilot). Product categories are generic on
 *                        these sites: the subject attribute is the precise one.
 */
class CSD_Plugin {

	/**
	 * Hooks everything once WooCommerce and Yoast SEO are loaded.
	 */
	public static function init() {
		if ( ! class_exists( 'WooCommerce' ) || ! defined( 'WPSEO_VERSION' ) ) {
			return;
		}
		if ( ! self::adapter() ) {
			return;
		}

		add_filter( 'wpseo_schema_graph_pieces', array( __CLASS__, 'add_graph_piece' ), 11, 2 );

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

		$key      = defined( 'CSD_ADAPTER' ) ? CSD_ADAPTER : '';
		$adapters = array(
			'iic'    => 'CSD_Adapter_IIC',
			'varese' => 'CSD_Adapter_Varese',
		);
		$instance = isset( $adapters[ $key ] ) ? new $adapters[ $key ]() : null;

		/**
		 * Filters the adapter that reads the site's course data.
		 *
		 * @param CSD_Adapter|null $instance Adapter from CSD_ADAPTER, or null.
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
		$modules = defined( 'CSD_MODULES' ) ? CSD_MODULES : 'courses,venues';
		return array_filter( array_map( 'trim', explode( ',', $modules ) ) );
	}

	/**
	 * Whether a product gets the course schema.
	 *
	 * @param WC_Product $product Product.
	 * @return bool
	 */
	public static function is_enabled_for( WC_Product $product ) {
		$enabled = true;
		if ( defined( 'CSD_ONLY_TERMS' ) && '' !== CSD_ONLY_TERMS ) {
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
		if ( ! empty( $course['subject'] ) && defined( 'CSD_EXCLUDE_SUBJECTS' ) ) {
			$excluded          = array_map( 'trim', explode( ',', CSD_EXCLUDE_SUBJECTS ) );
			$course['subject'] = array_values( array_diff( (array) $course['subject'], $excluded ) );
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
