<?php
/**
 * Connection to the Weekly Articles service: settings, connect/disconnect and subscription checks.
 *
 * @package WeeklyArticles
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Talks to weekly-articles.com and keeps the connection state.
 *
 * Two keys are involved:
 * - The API key (wa_...) the site owner pastes once. It identifies their account.
 * - A per-site secret the service issues on connect. The plugin stores it and the service
 *   uses it to authenticate when it publishes an approved article.
 */
class Weekly_Articles_Service {

	const OPT     = 'weekly_articles_settings';
	const LICENSE = 'weekly_articles_license';
	const CRON    = 'weekly_articles_daily_check';
	// Short-lived cache of the account's article list for the admin screen.
	const ARTICLES = 'weekly_articles_list';
	// If the service is unreachable, a valid check from the last 72 hours is trusted.
	// One-off connection test after the plugin is turned on again.
	const RETEST = 'weekly_articles_retest';

	/**
	 * Article languages the service writes in, by code, with their names in that language.
	 *
	 * @return array<string,string>
	 */
	public static function languages() {
		return array(
			'he' => 'עברית',
			'en' => 'English',
			'ru' => 'Русский',
			'ar' => 'العربية',
		);
	}

	/**
	 * Returns the stored settings.
	 *
	 * @return array
	 */
	public static function opts() {
		$o = get_option( self::OPT, array() );
		return is_array( $o ) ? $o : array();
	}

	/**
	 * Saves settings (never autoloaded).
	 *
	 * @param array $o Settings.
	 */
	public static function save_opts( $o ) {
		update_option( self::OPT, $o, false );
	}

	/**
	 * Whether the site holds a connection to an account.
	 *
	 * @return bool
	 */
	public static function connected() {
		$o = self::opts();
		return ! empty( $o['api_key'] ) && ! empty( $o['secret'] );
	}

	/**
	 * Last known subscription state.
	 *
	 * @return array
	 */
	public static function license() {
		$l = get_option( self::LICENSE, array() );
		return is_array( $l ) ? $l : array();
	}

	/**
	 * Activation: schedule the daily subscription check.
	 */
	public static function activate() {
		if ( ! wp_next_scheduled( self::CRON ) ) {
			wp_schedule_event( time() + HOUR_IN_SECONDS, 'daily', self::CRON );
		}
		if ( ! self::connected() ) {
			set_transient( 'weekly_articles_activation_redirect', 1, 60 );
		} else {
			// Turned on again: the service stopped publishing here when it was turned off, so test the
			// connection again (shortly, in the background), which also tells the service it is back.
			wp_schedule_single_event( time() + 10, self::RETEST );
		}
	}

	/**
	 * Deactivation: stop the scheduled check.
	 */
	public static function deactivate() {
		wp_clear_scheduled_hook( self::CRON );
		wp_clear_scheduled_hook( self::RETEST );
		// Tell the service, so approved articles go to the client by email instead of failing here.
		self::send_event( 'warning', 'plugin_deactivated', 'The plugin was deactivated on this site.', array(), true );
	}

	/**
	 * Background connection test after the plugin is turned on again.
	 */
	public static function retest_quietly() {
		if ( self::connected() ) {
			list( $ok ) = self::retest();
			Weekly_Articles_Log::add( $ok ? 'info' : 'warning', $ok ? 'reactivated' : 'reactivated_unreachable', $ok ? 'Plugin turned on again; connection works.' : 'Plugin turned on again, but weekly-articles.com could not reach this site.' );
		}
	}

	/**
	 * Sends one event to the service (op=log). Used by the error log and on deactivation.
	 *
	 * @param string $level   error|warning|info.
	 * @param string $code    Event code.
	 * @param string $message Message.
	 * @param array  $context Small details.
	 * @param bool   $wait    Wait for the answer (deactivation) or fire and forget.
	 */
	public static function send_event( $level, $code, $message, $context = array(), $wait = false ) {
		global $wp_version;
		$o = self::opts();
		if ( empty( $o['api_key'] ) || empty( $o['secret'] ) ) {
			return;
		}
		wp_remote_post(
			add_query_arg( 'op', 'log', WEEKLY_ARTICLES_API ),
			array(
				'timeout'  => $wait ? 5 : 2,
				'blocking' => $wait,
				'headers'  => array( 'Content-Type' => 'application/json' ),
				'body'     => wp_json_encode(
					array(
						'code'           => $o['api_key'],
						'secret'         => $o['secret'],
						'level'          => $level,
						'event'          => $code,
						'message'        => $message,
						'context'        => $context,
						'plugin_version' => WEEKLY_ARTICLES_VERSION,
						'wp_version'     => (string) $wp_version,
						'php_version'    => PHP_VERSION,
					)
				),
			)
		);
	}

	/**
	 * POSTs to the service.
	 *
	 * @param string $op      Operation.
	 * @param array  $body    Request body.
	 * @param int    $timeout Seconds.
	 * @return array Decoded response plus _code (HTTP status, 0 if unreachable) and _error.
	 */
	public static function api( $op, $body, $timeout = 20 ) {
		$r = wp_remote_post(
			add_query_arg( 'op', rawurlencode( $op ), WEEKLY_ARTICLES_API ),
			array(
				'timeout' => $timeout,
				'headers' => array( 'Content-Type' => 'application/json' ),
				'body'    => wp_json_encode( $body ),
			)
		);
		if ( is_wp_error( $r ) ) {
			// Not reported to the service: it could not be reached anyway.
			Weekly_Articles_Log::once_an_hour( 'warning', 'service_unreachable', 'Could not reach weekly-articles.com (' . $op . '): ' . $r->get_error_message(), array( 'op' => $op ), false );
			return array(
				'_error' => $r->get_error_message(),
				'_code'  => 0,
			);
		}
		$data = json_decode( wp_remote_retrieve_body( $r ), true );
		if ( ! is_array( $data ) ) {
			$data = array();
		}
		$data['_code'] = (int) wp_remote_retrieve_response_code( $r );
		if ( $data['_code'] >= 500 ) {
			Weekly_Articles_Log::once_an_hour( 'warning', 'service_error_' . $data['_code'], 'weekly-articles.com answered with an error (' . $op . ', HTTP ' . $data['_code'] . ').', array( 'op' => $op ), false );
		}
		return $data;
	}

	/**
	 * Cleans a pasted API key.
	 *
	 * @param string $key Raw input.
	 * @return string
	 */
	public static function clean_key( $key ) {
		return substr( preg_replace( '/[^a-z0-9_]/i', '', (string) $key ), 0, 64 );
	}

	/**
	 * Connects the site with an API key.
	 *
	 * @param string $api_key   The account's API key.
	 * @param int    $author_id User who connects (default author for articles).
	 * @return array{0:bool,1:string} Success and a message for the user.
	 */
	public static function connect( $api_key, $author_id ) {
		$api_key = self::clean_key( $api_key );
		if ( strlen( $api_key ) < 12 || 0 !== strpos( $api_key, 'wa_' ) ) {
			return array( false, __( 'This doesn’t look like a Weekly Articles API key. It starts with wa_ — copy it again from your connection page.', 'janiv-ai-weekly-seo-articles' ) );
		}
		$reg = self::api(
			'register',
			array(
				'code'           => $api_key,
				'site'           => home_url( '/' ),
				'endpoint'       => rest_url( Weekly_Articles_Rest::NS . '/' ),
				'plugin_version' => WEEKLY_ARTICLES_VERSION,
			)
		);
		if ( empty( $reg['ok'] ) || empty( $reg['secret'] ) ) {
			Weekly_Articles_Log::add( 'error', 'connect_failed', 'Connecting with the API key failed (HTTP ' . $reg['_code'] . '): ' . ( ! empty( $reg['message'] ) ? $reg['message'] : 'no message' ), array(), false );
			if ( 0 === $reg['_code'] ) {
				return array( false, __( 'Could not reach weekly-articles.com. Please try again in a minute.', 'janiv-ai-weekly-seo-articles' ) );
			}
			return array( false, ! empty( $reg['message'] ) ? sanitize_text_field( $reg['message'] ) : __( 'The API key was not accepted. Copy it again from your connection page.', 'janiv-ai-weekly-seo-articles' ) );
		}

		$o                 = self::opts();
		$o['api_key']      = $api_key;
		$o['secret']       = sanitize_text_field( $reg['secret'] );
		$o['author_id']    = (int) $author_id;
		$o['connected_at'] = time();
		self::save_opts( $o );
		self::store_license( $reg );

		// The service now calls this site back to make sure it can publish here.
		$ver = self::api(
			'verify',
			array(
				'code'   => $api_key,
				'secret' => $o['secret'],
			),
			45
		);
		if ( empty( $ver['ok'] ) ) {
			$o['verified'] = 0;
			self::save_opts( $o );
			Weekly_Articles_Log::add( 'error', 'site_unreachable', 'The key was accepted, but weekly-articles.com could not reach this site’s REST API: ' . ( ! empty( $ver['message'] ) ? $ver['message'] : 'HTTP ' . $ver['_code'] ), array( 'rest' => rest_url( Weekly_Articles_Rest::NS . '/' ) ) );
			return array( false, __( 'Your key is saved, but weekly-articles.com could not reach this site’s REST API. A security plugin or firewall may be blocking it. Allow /wp-json/weekly-articles/ and click “Test connection”, or reply to our email and we’ll help.', 'janiv-ai-weekly-seo-articles' ) );
		}
		$o['verified'] = 1;
		self::save_opts( $o );
		self::store_license( $ver );
		Weekly_Articles_Log::add( 'info', 'connected', 'Site connected to weekly-articles.com.' );
		if ( ! empty( $ver['first_time'] ) ) {
			return array( true, __( 'Your site is connected! Your first article is being written now and will reach your inbox within a few minutes.', 'janiv-ai-weekly-seo-articles' ) );
		}
		return array( true, __( 'Your site is connected! Articles you approve will be published here automatically.', 'janiv-ai-weekly-seo-articles' ) );
	}

	/**
	 * Re-runs the reachability test for a saved key.
	 *
	 * @return array{0:bool,1:string}
	 */
	public static function retest() {
		$o = self::opts();
		if ( empty( $o['api_key'] ) || empty( $o['secret'] ) ) {
			return array( false, __( 'The site is not connected.', 'janiv-ai-weekly-seo-articles' ) );
		}
		$ver = self::api(
			'verify',
			array(
				'code'   => $o['api_key'],
				'secret' => $o['secret'],
			),
			45
		);
		$o['verified'] = empty( $ver['ok'] ) ? 0 : 1;
		self::save_opts( $o );
		if ( empty( $ver['ok'] ) ) {
			Weekly_Articles_Log::add( 'error', 'site_unreachable', 'Connection test failed: weekly-articles.com could not reach this site’s REST API (' . ( ! empty( $ver['message'] ) ? $ver['message'] : 'HTTP ' . $ver['_code'] ) . ').', array( 'rest' => rest_url( Weekly_Articles_Rest::NS . '/' ) ) );
			return array( false, __( 'weekly-articles.com still can’t reach this site’s REST API. Check your security plugin or firewall.', 'janiv-ai-weekly-seo-articles' ) );
		}
		self::store_license( $ver );
		return array( true, __( 'Connection works. Articles you approve will be published here.', 'janiv-ai-weekly-seo-articles' ) );
	}

	/**
	 * Changes the language articles are written in (an account setting on the service).
	 *
	 * @param string $language Language code.
	 * @return array{0:bool,1:string}
	 */
	public static function set_language( $language ) {
		$o = self::opts();
		if ( ! array_key_exists( $language, self::languages() ) ) {
			return array( false, __( 'Unknown language.', 'janiv-ai-weekly-seo-articles' ) );
		}
		if ( empty( $o['api_key'] ) || empty( $o['secret'] ) ) {
			return array( false, __( 'The site is not connected.', 'janiv-ai-weekly-seo-articles' ) );
		}
		$d = self::api(
			'set_language',
			array(
				'code'     => $o['api_key'],
				'secret'   => $o['secret'],
				'language' => $language,
			),
			15
		);
		if ( empty( $d['ok'] ) ) {
			Weekly_Articles_Log::add( 'warning', 'set_language_failed', 'Saving the article language failed (HTTP ' . $d['_code'] . ').', array( 'language' => $language ) );
			return array( false, __( 'The article language could not be updated on weekly-articles.com. Please try again in a minute.', 'janiv-ai-weekly-seo-articles' ) );
		}
		self::store_license( $d );
		return array( true, '' );
	}

	/**
	 * Hours after the approval email when an article goes live by itself (0 = always wait for approval).
	 *
	 * @return int[]
	 */
	public static function auto_publish_choices() {
		return array( 0, 6, 12, 24, 48 );
	}

	/**
	 * Changes the auto-publish window (an account setting on the service).
	 *
	 * @param int $hours 0, 6, 12, 24 or 48.
	 * @return array{0:bool,1:string}
	 */
	public static function set_auto_publish( $hours ) {
		$o     = self::opts();
		$hours = (int) $hours;
		if ( ! in_array( $hours, self::auto_publish_choices(), true ) ) {
			return array( false, __( 'Unknown option.', 'janiv-ai-weekly-seo-articles' ) );
		}
		if ( empty( $o['api_key'] ) || empty( $o['secret'] ) ) {
			return array( false, __( 'The site is not connected.', 'janiv-ai-weekly-seo-articles' ) );
		}
		$d = self::api(
			'set_auto_publish',
			array(
				'code'   => $o['api_key'],
				'secret' => $o['secret'],
				'hours'  => $hours,
			),
			15
		);
		if ( empty( $d['ok'] ) ) {
			Weekly_Articles_Log::add( 'warning', 'set_auto_publish_failed', 'Saving the auto-publish setting failed (HTTP ' . $d['_code'] . ').', array( 'hours' => $hours ) );
			return array( false, __( 'The auto-publish setting could not be saved on weekly-articles.com. Please try again in a minute.', 'janiv-ai-weekly-seo-articles' ) );
		}
		self::store_license( $d );
		delete_transient( self::ARTICLES );
		return array( true, '' );
	}

	/**
	 * Disconnects the site (also on the service side).
	 */
	public static function disconnect() {
		$o = self::opts();
		if ( ! empty( $o['api_key'] ) && ! empty( $o['secret'] ) ) {
			self::api(
				'disconnect',
				array(
					'code'   => $o['api_key'],
					'secret' => $o['secret'],
				),
				10
			);
		}
		unset( $o['secret'], $o['connected_at'], $o['verified'] );
		self::save_opts( $o );
		delete_option( self::LICENSE );
		delete_transient( self::ARTICLES );
	}

	/**
	 * Stores a subscription state from a service response.
	 *
	 * @param array $d Response.
	 * @return array
	 */
	private static function store_license( $d ) {
		$l = array(
			'valid'         => ! empty( $d['valid'] ),
			'status'        => isset( $d['status'] ) ? sanitize_key( $d['status'] ) : '',
			'business_name' => isset( $d['business_name'] ) ? sanitize_text_field( $d['business_name'] ) : '',
			'language'      => isset( $d['language'] ) && array_key_exists( $d['language'], self::languages() ) ? $d['language'] : '',
			'auto_publish'  => isset( $d['auto_publish_hours'] ) && in_array( (int) $d['auto_publish_hours'], self::auto_publish_choices(), true ) ? (int) $d['auto_publish_hours'] : 0,
			'message'       => isset( $d['license_message'] ) ? sanitize_text_field( $d['license_message'] ) : '',
			'checked_at'    => time(),
		);
		update_option( self::LICENSE, $l, false );
		return $l;
	}

	/**
	 * Asks the service whether the subscription is active.
	 *
	 * @return array|null The subscription state, or null if the service is unreachable.
	 */
	public static function refresh_license() {
		$o = self::opts();
		if ( empty( $o['api_key'] ) || empty( $o['secret'] ) ) {
			return null;
		}
		$d = self::api(
			'status',
			array(
				'code'           => $o['api_key'],
				'secret'         => $o['secret'],
				'plugin_version' => WEEKLY_ARTICLES_VERSION,
			),
			15
		);
		if ( 0 === $d['_code'] || $d['_code'] >= 500 ) {
			return null;
		}
		if ( 401 === $d['_code'] ) {
			// The service no longer knows this site (disconnected there, or the key was used on another site).
			Weekly_Articles_Log::add( 'error', 'disconnected_by_service', 'weekly-articles.com no longer recognizes this site (disconnected, or the API key was connected on another site).', array(), false );
			unset( $o['secret'], $o['verified'] );
			self::save_opts( $o );
			return self::store_license(
				array(
					'valid'           => false,
					'status'          => 'disconnected',
					'license_message' => __( 'This site was disconnected from your account. Paste your API key again to reconnect.', 'janiv-ai-weekly-seo-articles' ),
				)
			);
		}
		return self::store_license( $d );
	}

	/**
	 * The account's recent articles and where each one stands (waiting for approval, published...).
	 * Cached for a few minutes so the admin screen stays fast.
	 *
	 * @param bool $fresh Skip the cache.
	 * @return array|null List data (articles, counts), or null if the service could not be reached.
	 */
	public static function articles( $fresh = false ) {
		$o = self::opts();
		if ( empty( $o['api_key'] ) || empty( $o['secret'] ) ) {
			return null;
		}
		$cached = get_transient( self::ARTICLES );
		if ( ! $fresh && is_array( $cached ) ) {
			return $cached;
		}
		$d = self::api(
			'articles',
			array(
				'code'   => $o['api_key'],
				'secret' => $o['secret'],
			),
			15
		);
		if ( empty( $d['ok'] ) || ! isset( $d['articles'] ) || ! is_array( $d['articles'] ) ) {
			return null;
		}
		$list = array();
		foreach ( array_slice( $d['articles'], 0, 50 ) as $a ) {
			if ( ! is_array( $a ) ) {
				continue;
			}
			$list[] = array(
				'id'           => isset( $a['id'] ) ? absint( $a['id'] ) : 0,
				'title'        => isset( $a['title'] ) ? sanitize_text_field( $a['title'] ) : '',
				'status'       => isset( $a['status'] ) ? sanitize_key( $a['status'] ) : '',
				'language'     => isset( $a['language'] ) ? sanitize_key( $a['language'] ) : '',
				'created_at'   => isset( $a['created_at'] ) ? strtotime( $a['created_at'] ) : 0,
				'published_at' => ! empty( $a['published_at'] ) ? strtotime( $a['published_at'] ) : 0,
				'auto_at'      => ! empty( $a['auto_publish_at'] ) ? strtotime( $a['auto_publish_at'] ) : 0,
				'post_url'     => ! empty( $a['post_url'] ) ? esc_url_raw( $a['post_url'] ) : '',
				'review_url'   => ! empty( $a['review_url'] ) && 0 === strpos( $a['review_url'], 'https://www.weekly-articles.com/' ) ? esc_url_raw( $a['review_url'] ) : '',
			);
		}
		$counts = array();
		foreach ( array( 'pending', 'revising', 'published', 'skipped', 'attention' ) as $k ) {
			$counts[ $k ] = isset( $d['counts'][ $k ] ) ? absint( $d['counts'][ $k ] ) : 0;
		}
		$out = array(
			'articles'   => $list,
			'counts'     => $counts,
			'fetched_at' => time(),
		);
		set_transient( self::ARTICLES, $out, 5 * MINUTE_IN_SECONDS );
		self::store_license( $d );
		return $out;
	}
}
