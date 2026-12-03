<?php
/**
 * Yoast SEO graph piece. Loaded only from the wpseo_schema_graph_pieces filter,
 * when Yoast's abstract class exists.
 *
 * @package Course_Structured_Data
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

use Yoast\WP\SEO\Generators\Schema\Abstract_Schema_Piece;

/**
 * Adds Course, Person and Place nodes to the graph of a single product page.
 */
class CSD_Graph_Piece extends Abstract_Schema_Piece {

	/**
	 * Product of the current page.
	 *
	 * @var WC_Product|null
	 */
	private $product = null;

	/**
	 * Constructor.
	 *
	 * @param object $context Yoast meta tags context.
	 */
	public function __construct( $context ) {
		$this->context = $context;
	}

	/**
	 * Only on single product pages that the adapter recognizes as courses.
	 *
	 * @return bool
	 */
	public function is_needed() {
		if ( ! is_singular( 'product' ) ) {
			return false;
		}
		$product       = wc_get_product( get_queried_object_id() );
		$this->product = $product ? $product : null;
		return null !== $this->product;
	}

	/**
	 * Returns the nodes, or false to add nothing.
	 *
	 * @return array|false
	 */
	public function generate() {
		$page_id         = $this->context->main_schema_id;
		$organization_id = $this->context->site_url . '#organization';
		if ( class_exists( 'Yoast\WP\SEO\Config\Schema_IDs' ) ) {
			$organization_id = $this->context->site_url . \Yoast\WP\SEO\Config\Schema_IDs::ORGANIZATION_HASH;
		}

		$nodes = CSD_Plugin::nodes_for( $this->product, $page_id, $organization_id );
		return $nodes ? $nodes : false;
	}
}
