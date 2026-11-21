<?php
/**
 * Settings: option, fallbacks to constants, admin page under Settings.
 *
 * @package Course_Structured_Data
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Settings of the plugin.
 *
 * A saved option wins; until the page is saved, the CSD_* constants (wp-config.php
 * or a site mu-plugin) give the values, then the defaults.
 */
class CSD_Settings {

	const OPTION = 'csd_settings';
	const PAGE   = 'course-structured-data';

	/**
	 * Adapters that can be chosen, key => class.
	 *
	 * @var array
	 */
	public static $adapters = array(
		'scuolasemplice' => 'CSD_Adapter_ScuolaSemplice',
		'asp'            => 'CSD_Adapter_ASP',
	);

	/**
	 * Modules that can be switched on.
	 *
	 * @return array key => label
	 */
	public static function module_labels() {
		return array(
			'courses' => __( 'Courses: Course, classes, offer and teacher', 'course-structured-data' ),
			'venues'  => __( 'Venues: place of each class, from the venue attribute and its address fields', 'course-structured-data' ),
		);
	}

	/**
	 * Saved settings, or null when the page was never saved.
	 *
	 * @return array|null
	 */
	private static function saved() {
		$saved = get_option( self::OPTION, null );
		return is_array( $saved ) ? $saved : null;
	}

	/**
	 * Adapter key.
	 *
	 * @return string
	 */
	public static function adapter_key() {
		$saved = self::saved();
		if ( $saved && isset( $saved['adapter'] ) ) {
			return (string) $saved['adapter'];
		}
		return defined( 'CSD_ADAPTER' ) ? (string) CSD_ADAPTER : '';
	}

	/**
	 * Enabled modules.
	 *
	 * @return string[]
	 */
	public static function modules() {
		$saved = self::saved();
		if ( $saved && isset( $saved['modules'] ) ) {
			return array_values( (array) $saved['modules'] );
		}
		$modules = defined( 'CSD_MODULES' ) ? CSD_MODULES : 'courses,venues';
		return array_values( array_filter( array_map( 'trim', explode( ',', $modules ) ) ) );
	}

	/**
	 * Subject values (term names) left out of "about".
	 *
	 * @return string[]
	 */
	public static function excluded_subjects() {
		$saved = self::saved();
		if ( $saved && isset( $saved['exclude_subjects'] ) ) {
			return array_values( (array) $saved['exclude_subjects'] );
		}
		if ( ! defined( 'CSD_EXCLUDE_SUBJECTS' ) ) {
			return array();
		}
		return array_values( array_filter( array_map( 'trim', explode( ',', CSD_EXCLUDE_SUBJECTS ) ) ) );
	}

	/**
	 * Courses limited to these subjects (term slugs of the subject taxonomy); empty for all.
	 *
	 * Without a saved page, CSD_ONLY_TERMS ('taxonomy:slug' pairs) is read by CSD_Plugin.
	 *
	 * @return string[]|null Null when the page was never saved.
	 */
	public static function only_subjects() {
		$saved = self::saved();
		if ( $saved && isset( $saved['only_subjects'] ) ) {
			return array_values( (array) $saved['only_subjects'] );
		}
		return null;
	}

	/**
	 * Hooks the admin page.
	 */
	public static function init_admin() {
		add_action( 'admin_menu', array( __CLASS__, 'add_page' ) );
		add_action( 'admin_init', array( __CLASS__, 'register' ) );
		add_filter( 'plugin_action_links_' . plugin_basename( CSD_FILE ), array( __CLASS__, 'action_links' ) );
	}

	/**
	 * Adds the page under Settings.
	 */
	public static function add_page() {
		add_options_page(
			__( 'Course Structured Data', 'course-structured-data' ),
			__( 'Course Structured Data', 'course-structured-data' ),
			'manage_options',
			self::PAGE,
			array( __CLASS__, 'render' )
		);
	}

	/**
	 * Settings link on the plugins screen.
	 *
	 * @param array $links Links.
	 * @return array
	 */
	public static function action_links( $links ) {
		$url = admin_url( 'options-general.php?page=' . self::PAGE );
		array_unshift( $links, '<a href="' . esc_url( $url ) . '">' . esc_html__( 'Settings', 'course-structured-data' ) . '</a>' );
		return $links;
	}

	/**
	 * Registers the option.
	 */
	public static function register() {
		register_setting(
			self::PAGE,
			self::OPTION,
			array(
				'type'              => 'array',
				'sanitize_callback' => array( __CLASS__, 'sanitize' ),
				'default'           => null,
			)
		);
	}

	/**
	 * Sanitizes the submitted settings.
	 *
	 * @param mixed $input Submitted value.
	 * @return array
	 */
	public static function sanitize( $input ) {
		$input  = is_array( $input ) ? $input : array();
		$names  = array_map( 'sanitize_text_field', (array) ( $input['exclude_subjects'] ?? array() ) );
		$slugs  = array_map( 'sanitize_title', (array) ( $input['only_subjects'] ?? array() ) );
		$adapter = sanitize_key( $input['adapter'] ?? '' );

		return array(
			'adapter'          => isset( self::$adapters[ $adapter ] ) ? $adapter : '',
			'modules'          => array_values( array_intersect( array_keys( self::module_labels() ), (array) ( $input['modules'] ?? array() ) ) ),
			'exclude_subjects' => array_values( array_filter( $names ) ),
			'only_subjects'    => array_values( array_filter( $slugs ) ),
		);
	}

	/**
	 * Terms of the subject taxonomy of the current adapter.
	 *
	 * @return WP_Term[]
	 */
	private static function subject_terms() {
		$adapter = CSD_Plugin::adapter();
		if ( ! $adapter || ! method_exists( $adapter, 'subject_taxonomy' ) ) {
			return array();
		}
		$taxonomy = $adapter->subject_taxonomy();
		if ( ! taxonomy_exists( $taxonomy ) ) {
			return array();
		}
		$terms = get_terms(
			array(
				'taxonomy'   => $taxonomy,
				'hide_empty' => false,
				'orderby'    => 'count',
				'order'      => 'DESC',
			)
		);
		return is_wp_error( $terms ) ? array() : $terms;
	}

	/**
	 * Renders the page.
	 */
	public static function render() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$adapter  = self::adapter_key();
		$modules  = self::modules();
		$excluded = self::excluded_subjects();
		$only     = (array) self::only_subjects();
		$terms    = self::subject_terms();
		$name     = self::OPTION;
		?>
		<div class="wrap">
			<h1><?php esc_html_e( 'Course Structured Data', 'course-structured-data' ); ?></h1>
			<p><?php esc_html_e( 'Describes each course page with schema.org Course, its classes, offer, teacher and venue, inside the Yoast SEO graph. Only data the page already shows are used.', 'course-structured-data' ); ?></p>
			<?php if ( null === self::saved() ) : ?>
				<div class="notice notice-info inline"><p><?php esc_html_e( 'Not saved yet: the values below come from the CSD_* constants of the site, or the defaults. Saving this page makes them the settings of the site.', 'course-structured-data' ); ?></p></div>
			<?php endif; ?>
			<form method="post" action="options.php">
				<?php settings_fields( self::PAGE ); ?>
				<table class="form-table" role="presentation">
					<tr>
						<th scope="row"><label for="csd-adapter"><?php esc_html_e( 'Data model', 'course-structured-data' ); ?></label></th>
						<td>
							<select id="csd-adapter" name="<?php echo esc_attr( $name ); ?>[adapter]">
								<option value=""><?php esc_html_e( 'None (no structured data)', 'course-structured-data' ); ?></option>
								<option value="scuolasemplice" <?php selected( $adapter, 'scuolasemplice' ); ?>><?php esc_html_e( 'ScuolaSemplice: one class per variation, or a simple product', 'course-structured-data' ); ?></option>
								<option value="asp" <?php selected( $adapter, 'asp' ); ?>><?php esc_html_e( 'ASP Italia: one product per class, lesson plan in custom fields', 'course-structured-data' ); ?></option>
							</select>
							<p class="description"><?php esc_html_e( 'Where the plugin reads the course data. A course is a product with the school system id (uid).', 'course-structured-data' ); ?></p>
						</td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'Modules', 'course-structured-data' ); ?></th>
						<td>
							<?php foreach ( self::module_labels() as $key => $label ) : ?>
								<label><input type="checkbox" name="<?php echo esc_attr( $name ); ?>[modules][]" value="<?php echo esc_attr( $key ); ?>" <?php checked( in_array( $key, $modules, true ) ); ?>> <?php echo esc_html( $label ); ?></label><br>
							<?php endforeach; ?>
						</td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'Subjects left out', 'course-structured-data' ); ?></th>
						<td>
							<?php if ( ! $terms ) : ?>
								<p class="description"><?php esc_html_e( 'Choose and save a data model first.', 'course-structured-data' ); ?></p>
							<?php else : ?>
								<p class="description"><?php esc_html_e( 'Values of the subject attribute that are course features, not subjects: they are not declared as what the course is about.', 'course-structured-data' ); ?></p>
								<fieldset style="columns: 16em; margin-top: .5em;">
									<?php foreach ( $terms as $term ) : ?>
										<label style="display:block"><input type="checkbox" name="<?php echo esc_attr( $name ); ?>[exclude_subjects][]" value="<?php echo esc_attr( $term->name ); ?>" <?php checked( in_array( $term->name, $excluded, true ) ); ?>> <?php echo esc_html( $term->name ); ?> <span class="count">(<?php echo (int) $term->count; ?>)</span></label>
									<?php endforeach; ?>
								</fieldset>
							<?php endif; ?>
						</td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'Only these subjects', 'course-structured-data' ); ?></th>
						<td>
							<?php if ( $terms ) : ?>
								<p class="description"><?php esc_html_e( 'Limits the structured data to courses with one of these subjects, for a trial. Nothing ticked: all courses.', 'course-structured-data' ); ?></p>
								<fieldset style="columns: 16em; margin-top: .5em;">
									<?php foreach ( $terms as $term ) : ?>
										<label style="display:block"><input type="checkbox" name="<?php echo esc_attr( $name ); ?>[only_subjects][]" value="<?php echo esc_attr( $term->slug ); ?>" <?php checked( in_array( $term->slug, $only, true ) ); ?>> <?php echo esc_html( $term->name ); ?></label>
									<?php endforeach; ?>
								</fieldset>
							<?php endif; ?>
						</td>
					</tr>
				</table>
				<?php submit_button(); ?>
			</form>
			<p class="description"><?php esc_html_e( 'Check a product from the command line: wp course-schema show <product ID>', 'course-structured-data' ); ?></p>
		</div>
		<?php
	}
}
