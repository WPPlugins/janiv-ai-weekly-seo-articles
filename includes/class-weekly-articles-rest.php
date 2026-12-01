<?php
/**
 * REST endpoints the Weekly Articles service calls to publish approved articles.
 *
 * @package WeeklyArticles
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Routes: GET /ping (connection test) and POST /publish. Both require the per-site secret.
 */
class Weekly_Articles_Rest {

	const NS   = 'weekly-articles/v1';
	const META   = '_weekly_articles_id';
	const SCHEMA = '_weekly_articles_schema';

	/**
	 * Hooks.
	 */
	public static function init() {
		add_action( 'rest_api_init', array( __CLASS__, 'routes' ) );
		add_action( 'wp_head', array( __CLASS__, 'print_schema' ) );
	}

	/**
	 * Takes the JSON-LD blocks out of the article HTML. They are kept as validated data and printed in
	 * the page head, so the post content itself goes through the normal content filters.
	 *
	 * @param string $html Article HTML.
	 * @return array{0:string,1:array} Clean HTML and the decoded schema objects.
	 */
	public static function split_schema( $html ) {
		$schema = array();
		$html   = preg_replace_callback(
			'#<script[^>]*type=["\']application/ld\+json["\'][^>]*>(.*?)</script>#is',
			function ( $m ) use ( &$schema ) {
				$data = json_decode( trim( $m[1] ), true );
				if ( is_array( $data ) && isset( $data['@type'] ) ) {
					$schema[] = $data;
				}
				return '';
			},
			(string) $html
		);
		return array( trim( $html ), array_slice( $schema, 0, 3 ) );
	}

	/**
	 * Prints the stored FAQ structured data on the article's page.
	 */
	public static function print_schema() {
		if ( ! is_singular( 'post' ) ) {
			return;
		}
		$items = get_post_meta( get_queried_object_id(), self::SCHEMA, true );
		if ( ! is_array( $items ) ) {
			return;
		}
		foreach ( $items as $data ) {
			if ( is_array( $data ) ) {
				// JSON is encoded with <, >, & and quotes escaped, so it can't break out of the script tag.
				echo '<script type="application/ld+json">' . wp_json_encode( $data, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE ) . "</script>\n"; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- JSON-encoded with hex escaping.
			}
		}
	}

	/**
	 * Registers the routes.
	 */
	public static function routes() {
		register_rest_route(
			self::NS,
			'/ping',
			array(
				'methods'             => 'GET',
				'callback'            => array( __CLASS__, 'ping' ),
				'permission_callback' => array( __CLASS__, 'auth' ),
			)
		);
		register_rest_route(
			self::NS,
			'/publish',
			array(
				'methods'             => 'POST',
				'callback'            => array( __CLASS__, 'publish' ),
				'permission_callback' => array( __CLASS__, 'auth' ),
			)
		);
	}

	/**
	 * Checks the per-site secret, sent as X-WA-Key or as a Bearer token
	 * (some hosts strip the Authorization header, so both are accepted).
	 *
	 * @param WP_REST_Request $req Request.
	 * @return true|WP_Error
	 */
	public static function auth( WP_REST_Request $req ) {
		$o = Weekly_Articles_Service::opts();
		if ( empty( $o['secret'] ) ) {
			Weekly_Articles_Log::once_an_hour( 'warning', 'request_not_connected', 'weekly-articles.com tried to publish here, but this site is not connected. Paste the API key again.', array( 'route' => $req->get_route() ), false );
			return new WP_Error( 'weekly_articles_not_connected', 'Site is not connected', array( 'status' => 401 ) );
		}
		$key = (string) $req->get_header( 'x_wa_key' );
		if ( '' === $key ) {
			$auth = (string) $req->get_header( 'authorization' );
			if ( 0 === stripos( $auth, 'bearer ' ) ) {
				$key = trim( substr( $auth, 7 ) );
			}
		}
		if ( '' === $key || ! hash_equals( (string) $o['secret'], $key ) ) {
			// Local only: anyone on the internet can hit this route with a wrong key.
			Weekly_Articles_Log::once_an_hour( 'warning', 'request_bad_key', 'A request with a missing or wrong key was rejected' . ( '' === $key ? ' (no key: the host may strip the X-WA-Key header).' : '.' ), array( 'route' => $req->get_route() ), false );
			return new WP_Error( 'weekly_articles_bad_key', 'Invalid key', array( 'status' => 401 ) );
		}
		return true;
	}

	/**
	 * Connection test.
	 *
	 * @return array
	 */
	public static function ping() {
		$author = self::author_id();
		return array(
			'ok'         => true,
			'version'    => WEEKLY_ARTICLES_VERSION,
			'site'       => home_url( '/' ),
			'author_ok'  => $author > 0,
			'seo_plugin' => self::seo_plugin(),
		);
	}

	/**
	 * Which SEO plugin is active.
	 *
	 * @return string
	 */
	public static function seo_plugin() {
		if ( defined( 'WPSEO_VERSION' ) ) {
			return 'yoast';
		}
		if ( defined( 'RANK_MATH_VERSION' ) ) {
			return 'rankmath';
		}
		return '';
	}

	/**
	 * Which multilingual plugin is active, if any.
	 *
	 * @return string
	 */
	public static function multilingual_plugin() {
		if ( function_exists( 'pll_set_post_language' ) ) {
			return 'Polylang';
		}
		if ( defined( 'ICL_SITEPRESS_VERSION' ) ) {
			return 'WPML';
		}
		return '';
	}

	/**
	 * Assigns the post to its language in Polylang or WPML, when that language exists on the site.
	 *
	 * @param int    $pid  Post ID.
	 * @param string $lang Language code (he, en, ru, ar).
	 */
	private static function set_post_language( $pid, $lang ) {
		if ( function_exists( 'pll_set_post_language' ) && function_exists( 'pll_languages_list' ) ) {
			$slugs = (array) pll_languages_list( array( 'fields' => 'slug' ) );
			if ( in_array( $lang, $slugs, true ) ) {
				pll_set_post_language( $pid, $lang );
			}
			return;
		}
		if ( defined( 'ICL_SITEPRESS_VERSION' ) ) {
			$active = apply_filters( 'wpml_active_languages', null, array( 'skip_missing' => 0 ) ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WPML's own hook.
			if ( is_array( $active ) && isset( $active[ $lang ] ) ) {
				$details = array(
					'element_id'    => $pid,
					'element_type'  => 'post_post',
					'trid'          => false,
					'language_code' => $lang,
				);
				do_action( 'wpml_set_element_language_details', $details ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WPML's own hook.
			}
		}
	}

	/**
	 * The user articles are published as.
	 *
	 * @return int
	 */
	public static function author_id() {
		$o  = Weekly_Articles_Service::opts();
		$id = isset( $o['author_id'] ) ? (int) $o['author_id'] : 0;
		if ( $id && user_can( $id, 'publish_posts' ) ) {
			return $id;
		}
		$admins = get_users(
			array(
				'role'   => 'administrator',
				'number' => 1,
				'fields' => 'ID',
			)
		);
		return $admins ? (int) $admins[0] : 0;
	}

	/**
	 * Publishes an approved article.
	 *
	 * @param WP_REST_Request $req Request.
	 * @return array|WP_Error
	 */
	public static function publish( WP_REST_Request $req ) {
		$p = $req->get_json_params();
		if ( ! is_array( $p ) || empty( $p['title'] ) || empty( $p['content'] ) ) {
			Weekly_Articles_Log::add( 'error', 'publish_bad_request', 'A publish request arrived without a title or content.' );
			return new WP_Error( 'weekly_articles_bad_request', 'title and content are required', array( 'status' => 400 ) );
		}
		$article_id = isset( $p['article_id'] ) ? sanitize_text_field( (string) $p['article_id'] ) : '';

		// The same article is never published twice.
		if ( '' !== $article_id ) {
			$existing = get_posts(
				array(
					'post_type'   => 'post',
					'post_status' => 'any',
					// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key, WordPress.DB.SlowDBQuery.slow_db_query_meta_value -- one lookup per publish.
					'meta_key'    => self::META,
					// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value
					'meta_value'  => $article_id,
					'numberposts' => 1,
					'fields'      => 'ids',
				)
			);
			if ( $existing ) {
				$pid = (int) $existing[0];
				return array(
					'id'       => $pid,
					'link'     => get_permalink( $pid ),
					'existing' => true,
				);
			}
		}

		$author = self::author_id();
		if ( ! $author ) {
			Weekly_Articles_Log::add( 'error', 'publish_no_author', 'Article not published: no user with permission to publish posts. Choose an author in the plugin settings.' );
			return new WP_Error( 'weekly_articles_no_author', 'No user with publish rights', array( 'status' => 500 ) );
		}
		$o    = Weekly_Articles_Service::opts();
		$cats = array();
		// Only categories that exist on this site.
		foreach ( array( isset( $p['category'] ) ? absint( $p['category'] ) : 0, isset( $o['category'] ) ? absint( $o['category'] ) : 0 ) as $cat ) {
			if ( $cat && term_exists( $cat, 'category' ) ) {
				$cats[] = $cat;
				break;
			}
		}
		$status = empty( $o['as_draft'] ) ? 'publish' : 'draft';
		$title  = sanitize_text_field( (string) $p['title'] );

		list( $html, $schema ) = self::split_schema( (string) $p['content'] );

		$post = array(
			'post_title'   => $title,
			'post_content' => wp_kses_post( $html ),
			'post_excerpt' => isset( $p['excerpt'] ) ? sanitize_text_field( (string) $p['excerpt'] ) : '',
			'post_status'  => $status,
			'post_type'    => 'post',
			'post_author'  => $author,
		);
		if ( ! empty( $p['slug'] ) ) {
			$post['post_name'] = sanitize_title( (string) $p['slug'] );
		}
		if ( $cats ) {
			$post['post_category'] = $cats;
		}
		$pid = wp_insert_post( wp_slash( $post ), true );
		if ( is_wp_error( $pid ) ) {
			Weekly_Articles_Log::add( 'error', 'publish_insert_failed', 'WordPress could not create the post: ' . $pid->get_error_message(), array( 'title' => $title ) );
			return new WP_Error( 'weekly_articles_insert_failed', $pid->get_error_message(), array( 'status' => 500 ) );
		}
		if ( '' !== $article_id ) {
			update_post_meta( $pid, self::META, $article_id );
		}
		if ( $schema ) {
			update_post_meta( $pid, self::SCHEMA, $schema );
		}

		// SEO fields for Yoast SEO and Rank Math (stored either way; harmless without them).
		$meta  = isset( $p['meta_description'] ) ? sanitize_text_field( (string) $p['meta_description'] ) : $post['post_excerpt'];
		$stit  = isset( $p['seo_title'] ) ? sanitize_text_field( (string) $p['seo_title'] ) : $title;
		$focus = isset( $p['keyword'] ) ? sanitize_text_field( (string) $p['keyword'] ) : '';
		if ( '' !== $meta ) {
			update_post_meta( $pid, '_yoast_wpseo_metadesc', $meta );
			update_post_meta( $pid, 'rank_math_description', $meta );
		}
		if ( '' !== $stit ) {
			update_post_meta( $pid, '_yoast_wpseo_title', $stit );
			update_post_meta( $pid, 'rank_math_title', $stit );
		}
		if ( '' !== $focus ) {
			update_post_meta( $pid, '_yoast_wpseo_focuskw', $focus );
			update_post_meta( $pid, 'rank_math_focus_keyword', $focus );
		}

		// Article language for multilingual sites.
		$lang = isset( $p['language'] ) ? sanitize_key( (string) $p['language'] ) : '';
		if ( array_key_exists( $lang, Weekly_Articles_Service::languages() ) ) {
			update_post_meta( $pid, '_weekly_articles_language', $lang );
			self::set_post_language( $pid, $lang );
		}

		// Featured image. A failure here does not fail the publish.
		$image_warning = '';
		if ( ! empty( $p['image_url'] ) && wp_http_validate_url( $p['image_url'] ) ) {
			require_once ABSPATH . 'wp-admin/includes/media.php';
			require_once ABSPATH . 'wp-admin/includes/file.php';
			require_once ABSPATH . 'wp-admin/includes/image.php';
			$att = media_sideload_image( esc_url_raw( $p['image_url'] ), $pid, $stit, 'id' );
			if ( is_wp_error( $att ) ) {
				$image_warning = $att->get_error_message();
				Weekly_Articles_Log::add( 'warning', 'image_failed', 'The article was published without its featured image: ' . $image_warning, array( 'post' => $pid ) );
			} else {
				set_post_thumbnail( $pid, (int) $att );
				// Alt text that describes the image and contains the focus keyphrase (an SEO plugin check).
				$alt = $stit;
				if ( '' !== $focus && false === ( function_exists( 'mb_stripos' ) ? mb_stripos( $stit, $focus ) : stripos( $stit, $focus ) ) ) {
					$alt = $focus . ': ' . $stit;
				}
				update_post_meta( (int) $att, '_wp_attachment_image_alt', $alt );
			}
		}

		Weekly_Articles_Log::add( 'info', 'published', 'Published: ' . $title, array( 'post' => $pid, 'status' => $status ) );
		$o['last_publish'] = time();
		Weekly_Articles_Service::save_opts( $o );
		// The article list in the admin screen is now out of date.
		delete_transient( Weekly_Articles_Service::ARTICLES );

		return array(
			'id'            => (int) $pid,
			'link'          => get_permalink( $pid ),
			'status'        => $status,
			'image_warning' => $image_warning,
		);
	}
}
