<?php

namespace TechSpokes\SearchSuggest;


use WP_Query;

/**
 * Class Core
 *
 * @package TechSpokes\SearchSuggest
 */
class Core {

	/** @var string BASENAME Settings page slug and scripts handle. */
	const BASENAME = 'search-suggest';

	/** @var string AJAX actions. Pages cached by older versions still call them, so the names are fixed. */
	const ACTION_SUGGESTIONS = 'get_search_suggestions';
	const ACTION_SELECT = 'get_suggestion_url';
	const ACTION_TOKENS = 'get_search_suggest_tokens';

	/** @var string Nonce actions. */
	const NONCE_SUGGESTIONS = self::BASENAME . '-suggestions';
	const NONCE_SELECT = self::BASENAME . '-select';

	/** @var string Option names. */
	const OPTION_EXCLUDED = 'ts_search_suggest_excluded_post_types';
	const OPTION_DELAY = 'ts_search_suggest_suggest_delay';

	/** @var int DEFAULT_DELAY Milliseconds. */
	const DEFAULT_DELAY = 750;

	/** @var int MIN_CHARS Shortest query that returns suggestions. */
	const MIN_CHARS = 3;

	/**
	 * @var \TechSpokes\SearchSuggest\Core|null $instance
	 */
	protected static ?Core $instance = null;

	/** @var bool Whether the script configuration has been added to the page. */
	protected bool $localized = false;

	/**
	 * @return \TechSpokes\SearchSuggest\Core
	 */
	public static function getInstance(): Core {

		if ( ! ( self::$instance instanceof Core ) ) {
			self::setInstance( new self() );
		}

		return self::$instance;
	}

	/**
	 * @param \TechSpokes\SearchSuggest\Core|null $instance
	 */
	protected static function setInstance( ?Core $instance = null ): void {

		self::$instance = $instance;
	}

	/**
	 * Core constructor.
	 */
	protected function __construct() {

		/** register UI */
		add_action( 'admin_menu', array( $this, 'register_ui' ), 10, 0 );
		add_action( 'admin_init', array( $this, 'register_settings' ), 10, 0 );

		/** register scripts */
		add_action( 'wp_enqueue_scripts', array( $this, 'register_scripts' ), 9, 0 );
		add_action( 'pre_get_search_form', array( $this, 'enqueue_scripts' ), 10, 0 );

		/** add ajax */
		add_action( 'wp_ajax_' . self::ACTION_SUGGESTIONS, array( $this, 'ajax_get_search_suggestions' ), 10, 0 );
		add_action( 'wp_ajax_nopriv_' . self::ACTION_SUGGESTIONS, array( $this, 'ajax_get_search_suggestions' ), 10, 0 );
		add_action( 'wp_ajax_' . self::ACTION_SELECT, array( $this, 'get_suggestion_url' ), 10, 0 );
		add_action( 'wp_ajax_nopriv_' . self::ACTION_SELECT, array( $this, 'get_suggestion_url' ), 10, 0 );
		add_action( 'wp_ajax_' . self::ACTION_TOKENS, array( $this, 'ajax_get_tokens' ), 10, 0 );
		add_action( 'wp_ajax_nopriv_' . self::ACTION_TOKENS, array( $this, 'ajax_get_tokens' ), 10, 0 );
	}

	/**
	 * Prints nonces for the current session.
	 *
	 * Pages held in a full-page cache can outlive the nonces printed into them, or be
	 * served to another session. The script calls this only after a nonce is rejected.
	 * No CORS headers are added here, so other origins cannot read the response.
	 */
	public function ajax_get_tokens(): void {

		nocache_headers();
		header( 'Cache-Control: no-store, private' );

		wp_send_json_success( $this->create_tokens() );
	}

	/**
	 * Prints suggestion URL in AJAX. Prints nothing unless exactly one post matches the title.
	 *
	 * @noinspection PhpNoReturnAttributeCanBeAddedInspection
	 */
	public function get_suggestion_url(): void {

		/** check ajax referer */
		check_ajax_referer(
			self::NONCE_SELECT,
			'id'
		);

		$title = is_string( $_POST['title'] ?? null )
			? $this->normalize_title( sanitize_text_field( wp_unslash( $_POST['title'] ) ) )
			: '';

		$post_types = $this->allowed_post_types();

		if ( '' !== $title && ! empty( $post_types ) ) {

			/** Same query as the suggestions, so both apply the same visibility rules. */
			$query_args = array_merge(
				$this->query_args( $title, $post_types ),
				array(
					'posts_per_page' => 100,
					'search_columns' => array( 'post_title' ),
					'no_found_rows'  => true
				)
			);

			$query = $this->search( $query_args );

			$matches = array();
			foreach ( $query->posts as $post ) {
				if ( $post instanceof \WP_Post && $title === $this->normalize_title( $post->post_title ) ) {
					$matches[] = $post->ID;
				}
			}

			/** Duplicate titles are ambiguous: let the ordinary search list them. */
			if ( 1 === count( $matches ) ) {
				$url = (string) get_permalink( $matches[0] );
				/** The script follows only full or root-relative addresses. */
				echo esc_url_raw( str_starts_with( $url, '//' ) ? set_url_scheme( $url ) : $url );
			}
		}

		wp_die();
	}

	/**
	 * Prints search suggestions in AJAX, one HTML-escaped title per line.
	 *
	 * @noinspection PhpNoReturnAttributeCanBeAddedInspection
	 */
	public function ajax_get_search_suggestions(): void {

		/** check ajax referer */
		check_ajax_referer(
			self::NONCE_SUGGESTIONS,
			'id'
		);

		header( 'Content-Type: text/plain; charset=' . get_option( 'blog_charset' ) );

		$s = is_string( $_GET['q'] ?? null ) ? trim( sanitize_text_field( wp_unslash( $_GET['q'] ) ) ) : '';

		$post_types = $this->allowed_post_types();

		if ( mb_strlen( $s ) >= self::MIN_CHARS && ! empty( $post_types ) ) {

			$query  = $this->search( $this->query_args( $s, $post_types ) );
			$titles = array();
			foreach ( $query->posts as $post ) {
				if ( $post instanceof \WP_Post ) {
					$titles[] = $this->normalize_title( $post->post_title );
				}
			}

			/** Older cached copies of the script insert lines as HTML, so escape them. */
			echo join(
				"\n",
				array_map(
					static function ( string $title ): string {
						return htmlspecialchars( $title, ENT_NOQUOTES, 'UTF-8' );
					},
					array_unique( array_filter( $titles, 'strlen' ) )
				)
			);
		}

		/** exit here */
		wp_die();
	}

	/**
	 * Runs a title search. A title such as "Sale -50% off" must not be read as an exclusion.
	 */
	protected function search( array $query_args ): WP_Query {

		add_filter( 'wp_query_search_exclusion_prefix', '__return_empty_string' );
		$query = new WP_Query( $query_args );
		remove_filter( 'wp_query_search_exclusion_prefix', '__return_empty_string' );

		return $query;
	}

	/**
	 * @return string[] Post types that may appear in suggestions.
	 */
	protected function allowed_post_types(): array {

		/** @var array $post_types Allowed post types */
		$post_types = apply_filters(
			'search_suggest_allowed_post_types',
			array_diff(
				get_post_types( array( 'public' => true ) ),
				array_filter( (array) get_option( self::OPTION_EXCLUDED ) )
			)
		);

		return array_values( array_filter( (array) $post_types ) );
	}

	/**
	 * @param string   $search     Unslashed search string.
	 * @param string[] $post_types Allowed post types.
	 *
	 * @return array Query arguments.
	 */
	protected function query_args( string $search, array $post_types ): array {

		return (array) apply_filters(
			'search_suggest_query_args',
			array(
				// WP_Query strips slashes from the search string.
				's'              => wp_slash( $search ),
				'post_type'      => $post_types,
				'post_status'    => 'publish',
				'posts_per_page' => 7
			)
		);
	}

	/**
	 * @param string $title Stored or submitted title.
	 *
	 * @return string Plain text, as a visitor reads it.
	 */
	protected function normalize_title( string $title ): string {

		$title = html_entity_decode( wp_strip_all_tags( $title ), ENT_QUOTES | ENT_HTML5, 'UTF-8' );

		return trim( (string) preg_replace( '/\s+/u', ' ', $title ) );
	}

	/**
	 * @return array{suggestionsId: string, selectId: string}
	 */
	protected function create_tokens(): array {

		return array(
			'suggestionsId' => wp_create_nonce( self::NONCE_SUGGESTIONS ),
			'selectId'      => wp_create_nonce( self::NONCE_SELECT )
		);
	}

	/**
	 * Enqueues scripts from inside the search form.
	 */
	public function enqueue_scripts(): void {

		/** enqueue javascript */
		wp_enqueue_script( self::BASENAME );

		/** enqueue style */
		wp_enqueue_style( self::BASENAME );

		/** Print the configuration once, however many search forms the page has. */
		if ( $this->localized ) {
			return;
		}

		$tokens          = $this->create_tokens();
		$this->localized = wp_localize_script(
			self::BASENAME,
			'searchSuggest',
			array(
				'suggestionsUrl' => add_query_arg(
					array(
						'action' => self::ACTION_SUGGESTIONS,
						'id'     => $tokens['suggestionsId']
					),
					admin_url( 'admin-ajax.php' )
				),
				'selectUrl'      => admin_url( 'admin-ajax.php' ),
				'selectAction'   => self::ACTION_SELECT,
				'selectId'       => $tokens['selectId'],
				'minChars'       => self::MIN_CHARS,
				'suggestDelay'   => absint( get_option( self::OPTION_DELAY, self::DEFAULT_DELAY ) )
			)
		);
	}

	/**
	 * Registers scripts.
	 */
	public function register_scripts(): void {

		/** register javascript */
		wp_register_script(
			self::BASENAME,
			plugins_url(
				$this->maybe_minify_resource( 'resources/js/search-suggest.js' ),
				dirname( __FILE__ )
			),
			array(),
			TS_SEARCH_SUGGEST_VERSION,
			true
		);

		/** register CSS */
		wp_register_style(
			self::BASENAME,
			plugins_url(
				$this->maybe_minify_resource( 'resources/css/search-suggest.css' ),
				dirname( __FILE__ )
			),
			array(),
			TS_SEARCH_SUGGEST_VERSION
		);
	}

	/**
	 * Registers UI.
	 */
	public function register_ui(): void {

		/** add settings page */
		add_options_page(
			__( 'Search Suggest', 'ts-search-suggest' ),
			__( 'Search Suggest', 'ts-search-suggest' ),
			'manage_options',
			self::BASENAME,
			array( $this, 'settings_page' )
		);

		/** add settings sections */
		add_settings_section(
			'default',
			'',
			'__return_empty_string',
			self::BASENAME
		);

		/** add settings field */
		add_settings_field(
			'excluded-post-types',
			__( 'Excluded post types', 'ts-search-suggest' ),
			array( $this, 'excluded_post_types_settings_field' ),
			self::BASENAME
		);

		add_settings_field(
			'suggest-delay',
			__( 'Suggest delay', 'ts-search-suggest' ),
			array( $this, 'suggest_delay_settings_field' ),
			self::BASENAME
		);
	}

	/**
	 * Registers settings.
	 */
	public function register_settings(): void {
		// excluded post types setting
		register_setting(
			self::BASENAME,
			self::OPTION_EXCLUDED,
			array(
				'type'              => 'string',
				'description'       => __( 'Serialized array of post type names excluded from search suggestion', 'ts-search-suggest' ),
				'sanitize_callback' => array( $this, 'sanitize_option_excluded_post_types' )
			)
		);
		// the suggest delay setting
		register_setting(
			self::BASENAME,
			self::OPTION_DELAY,
			array(
				'type'              => 'integer',
				'description'       => __( 'Delay in milliseconds before fetching suggestions', 'ts-search-suggest' ),
				'sanitize_callback' => 'absint'
			)
		);
	}

	/**
	 * @param mixed $value
	 *
	 * @return array
	 * @noinspection PhpUnused
	 */
	public function sanitize_option_excluded_post_types( mixed $value ): array {
		return array_filter( array_map( 'sanitize_key', (array) $value ) );
	}

	/**
	 * Displays settings page.
	 */
	public function settings_page(): void {
		/** @noinspection HtmlUnknownTarget */
		printf(
			'<div class="wrap %1$s-settings-page">%2$s<form action="%3$s" method="post">',
			sanitize_html_class( self::BASENAME ),
			sprintf( '<h2>%s</h2>', esc_html( get_admin_page_title() ) ),
			esc_url( admin_url( 'options.php' ) )
		);
		settings_fields( self::BASENAME );
		do_settings_sections( self::BASENAME );
		submit_button();
		echo '</form></div>';
	}

	/**
	 * Displays excluded post types settings field.
	 */
	public function excluded_post_types_settings_field(): void {
		$post_types = get_post_types( array( 'public' => true ), 'objects' );
		$current    = array_filter( (array) get_option( self::OPTION_EXCLUDED ) );
		/** @var \WP_Post_Type $post_type */
		foreach ( $post_types as $post_type ) {
			$input_attributes = array_filter(
				array(
					'type'    => 'checkbox',
					'id'      => ( $id = sprintf( 'excluded-post-types-%s', $post_type->name ) ),
					'name'    => sprintf( '%s[%s]', self::OPTION_EXCLUDED, $post_type->name ),
					'value'   => $post_type->name,
					'checked' => in_array( $post_type->name, $current ) ? 'checked' : ''
				)
			);
			array_walk( $input_attributes, function ( &$value, $key ) {
				$value = sprintf( '%1$s="%2$s"', $key, esc_attr( $value ) );
			} );
			/** @noinspection HtmlUnknownAttribute */
			printf(
				'<p><label for="%1$s"><input %2$s/> %3$s</label></p>',
				esc_attr( $id ),
				join( ' ', $input_attributes ),
				$post_type->label
			);
		}
		printf(
			'<p class="description">%s</p>',
			__( 'If checked, the posts of that type will be excluded from the suggestions in search form', 'ts-search-suggest' )
		);
	}

	/**
	 * Displays suggest delay settings field.
	 */
	public function suggest_delay_settings_field(): void {
		$delay = absint( get_option( self::OPTION_DELAY, self::DEFAULT_DELAY ) );
		printf(
			'<input type="number" id="suggest-delay" name="%3$s" value="%1$s" class="small-text" min="0"/> <span class="description">%2$s</span>',
			esc_attr( $delay ),
			__( 'Delay in milliseconds before fetching suggestions', 'ts-search-suggest' ),
			esc_attr( self::OPTION_DELAY )
		);
	}

	/**
	 * Injects .min in resource path if SCRIPT_DEBUG is not defined.
	 *
	 * @param string $path
	 *
	 * @return string
	 */
	protected function maybe_minify_resource( string $path = '' ): string {
		return defined( 'SCRIPT_DEBUG' ) && SCRIPT_DEBUG ? $path
			: preg_replace( '/\.(css|js)/i', '.min.$1', $path );
	}
}
