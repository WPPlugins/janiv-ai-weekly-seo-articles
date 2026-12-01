<?php
/**
 * Results page: Google Search Console numbers per article, and a privacy-friendly count of
 * visits to the articles by where they came from (search engines, AI assistants, social...).
 *
 * @package WeeklyArticles
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Results page and visit counting.
 */
class Weekly_Articles_Results {

	const SLUG    = 'weekly-articles-results';
	const VISITS  = '_weekly_articles_visits';
	const CACHE   = 'weekly_articles_results';
	const KEEP    = 120; // Days of visit counts kept per article.
	const SOURCES = array( 'search', 'ai', 'social', 'direct', 'other' );

	/**
	 * Hook suffix of the Results page (for loading assets).
	 *
	 * @var string
	 */
	public static $hook = '';

	/**
	 * Hooks.
	 */
	public static function init() {
		add_action( 'admin_menu', array( __CLASS__, 'menu' ), 20 );
		add_action( 'rest_api_init', array( __CLASS__, 'routes' ) );
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'counter' ) );
		foreach ( array( 'gsc_check', 'results_refresh', 'counting' ) as $action ) {
			add_action( 'admin_post_weekly_articles_' . $action, array( __CLASS__, 'handle_' . $action ) );
		}
	}

	/**
	 * Whether visit counting is on (the site owner turns it on).
	 *
	 * @return bool
	 */
	public static function counting_on() {
		$o = Weekly_Articles_Service::opts();
		return ! empty( $o['count_visits'] );
	}

	/**
	 * Sub-menu: "Connection & settings" (the main page) and "Results".
	 */
	public static function menu() {
		add_submenu_page(
			Weekly_Articles_Admin::SLUG,
			__( 'Connection and settings', 'janiv-ai-weekly-seo-articles' ),
			__( 'Connection and settings', 'janiv-ai-weekly-seo-articles' ),
			Weekly_Articles_Admin::CAP,
			Weekly_Articles_Admin::SLUG,
			array( 'Weekly_Articles_Admin', 'page' )
		);
		self::$hook = (string) add_submenu_page(
			Weekly_Articles_Admin::SLUG,
			__( 'Results', 'janiv-ai-weekly-seo-articles' ),
			__( 'Results', 'janiv-ai-weekly-seo-articles' ),
			Weekly_Articles_Admin::CAP,
			self::SLUG,
			array( __CLASS__, 'page' )
		);
	}

	/**
	 * URL of the Results page.
	 *
	 * @return string
	 */
	public static function url() {
		return add_query_arg( array( 'page' => self::SLUG ), admin_url( 'admin.php' ) );
	}

	/* -------------------------------------------------------------- counting */

	/**
	 * Adds a tiny script to single article pages that reports one visit and where it came from.
	 * Nothing about the visitor is stored: only a per-day count per source for the article.
	 */
	public static function counter() {
		if ( ! self::counting_on() || ! is_singular( 'post' ) ) {
			return;
		}
		$pid = (int) get_queried_object_id();
		if ( ! $pid || '' === (string) get_post_meta( $pid, Weekly_Articles_Rest::META, true ) ) {
			return;
		}
		wp_register_script( 'weekly-articles-count', false, array(), WEEKLY_ARTICLES_VERSION, array( 'in_footer' => true ) );
		wp_enqueue_script( 'weekly-articles-count' );
		$data = array(
			'url'  => esc_url_raw( rest_url( Weekly_Articles_Rest::NS . '/hit' ) ),
			'post' => $pid,
		);
		wp_add_inline_script(
			'weekly-articles-count',
			'(function(d){try{if(navigator.webdriver)return;var q=new URLSearchParams(location.search),b=JSON.stringify({p:d.post,r:document.referrer||"",u:q.get("utm_source")||""});'
			. 'if(navigator.sendBeacon){navigator.sendBeacon(d.url,new Blob([b],{type:"application/json"}));}else{fetch(d.url,{method:"POST",body:b,headers:{"Content-Type":"application/json"},keepalive:true});}}catch(e){}})('
			. wp_json_encode( $data ) . ');'
		);
	}

	/**
	 * Public endpoint for the counter.
	 */
	public static function routes() {
		register_rest_route(
			Weekly_Articles_Rest::NS,
			'/hit',
			array(
				'methods'             => 'POST',
				'callback'            => array( __CLASS__, 'hit' ),
				// Anonymous visitors are counted; the callback only accepts our own published articles.
				'permission_callback' => '__return_true',
			)
		);
	}

	/**
	 * Where a visit came from.
	 *
	 * @param string $referrer Referrer URL.
	 * @param string $utm      utm_source of the landing page.
	 * @return string One of self::SOURCES, or '' for visits from the site itself.
	 */
	public static function classify( $referrer, $utm ) {
		$ai  = '/(^|\.)(chatgpt\.com|openai\.com|perplexity\.ai|gemini\.google\.com|bard\.google\.com|copilot\.microsoft\.com|claude\.ai|you\.com|poe\.com|deepseek\.com|meta\.ai|grok\.com|x\.ai)$/';
		$utm = strtolower( (string) $utm );
		if ( '' !== $utm && preg_match( '/^(chatgpt\.com|chatgpt|openai|perplexity|gemini|copilot|claude)/', $utm ) ) {
			return 'ai';
		}
		$host = strtolower( (string) wp_parse_url( (string) $referrer, PHP_URL_HOST ) );
		$host = preg_replace( '/^www\./', '', $host );
		if ( '' === $host ) {
			return 'direct';
		}
		$own = preg_replace( '/^www\./', '', strtolower( (string) wp_parse_url( home_url(), PHP_URL_HOST ) ) );
		if ( $host === $own ) {
			return '';
		}
		if ( preg_match( $ai, $host ) ) {
			return 'ai';
		}
		if ( preg_match( '/(^|\.)(google\.[a-z.]+|bing\.com|duckduckgo\.com|yahoo\.com|yandex\.[a-z]+|ecosia\.org|baidu\.com|search\.brave\.com)$/', $host ) ) {
			return 'search';
		}
		if ( preg_match( '/(^|\.)(facebook\.com|fb\.com|instagram\.com|t\.co|twitter\.com|x\.com|linkedin\.com|lnkd\.in|whatsapp\.com|wa\.me|pinterest\.[a-z.]+|tiktok\.com|youtube\.com|reddit\.com|telegram\.org|t\.me)$/', $host ) ) {
			return 'social';
		}
		return 'other';
	}

	/**
	 * Counts one visit.
	 *
	 * @param WP_REST_Request $req Request.
	 * @return WP_REST_Response
	 */
	public static function hit( WP_REST_Request $req ) {
		$ok = new WP_REST_Response( null, 204 );
		if ( ! self::counting_on() ) {
			return $ok;
		}
		$body = json_decode( (string) $req->get_body(), true );
		$pid  = is_array( $body ) && isset( $body['p'] ) ? absint( $body['p'] ) : 0;
		if ( ! $pid || 'publish' !== get_post_status( $pid ) || 'post' !== get_post_type( $pid )
			|| '' === (string) get_post_meta( $pid, Weekly_Articles_Rest::META, true ) ) {
			return $ok;
		}
		$src = self::classify(
			isset( $body['r'] ) ? substr( (string) $body['r'], 0, 500 ) : '',
			isset( $body['u'] ) ? substr( (string) $body['u'], 0, 60 ) : ''
		);
		if ( '' === $src ) {
			return $ok;
		}
		// Rough flood guard: at most 300 counted visits per article per minute.
		$gate = 'weekly_articles_hit_' . $pid . '_' . gmdate( 'YmdHi' );
		$n    = (int) get_transient( $gate );
		if ( $n >= 300 ) {
			return $ok;
		}
		set_transient( $gate, $n + 1, 120 );

		$day = wp_date( 'Y-m-d' );
		$v   = get_post_meta( $pid, self::VISITS, true );
		$v   = is_array( $v ) ? $v : array();
		if ( ! isset( $v[ $day ] ) || ! is_array( $v[ $day ] ) ) {
			$v[ $day ] = array();
		}
		$v[ $day ][ $src ] = ( isset( $v[ $day ][ $src ] ) ? (int) $v[ $day ][ $src ] : 0 ) + 1;
		ksort( $v );
		if ( count( $v ) > self::KEEP ) {
			$v = array_slice( $v, -self::KEEP, null, true );
		}
		update_post_meta( $pid, self::VISITS, $v );
		return $ok;
	}

	/**
	 * Visit totals per source for one article over the last N days.
	 *
	 * @param int $pid  Post ID.
	 * @param int $days Days.
	 * @return array<string,int>
	 */
	public static function visits( $pid, $days = 30 ) {
		$out  = array_fill_keys( self::SOURCES, 0 );
		$from = wp_date( 'Y-m-d', time() - ( $days - 1 ) * DAY_IN_SECONDS );
		$v    = get_post_meta( $pid, self::VISITS, true );
		if ( is_array( $v ) ) {
			foreach ( $v as $day => $counts ) {
				if ( $day < $from || ! is_array( $counts ) ) {
					continue;
				}
				foreach ( self::SOURCES as $s ) {
					$out[ $s ] += isset( $counts[ $s ] ) ? (int) $counts[ $s ] : 0;
				}
			}
		}
		return $out;
	}

	/* -------------------------------------------------------------- handlers */

	/**
	 * Checks rights and the nonce.
	 *
	 * @param string $action Action.
	 */
	private static function guard( $action ) {
		if ( ! current_user_can( Weekly_Articles_Admin::CAP ) ) {
			wp_die( esc_html__( 'You are not allowed to do this.', 'janiv-ai-weekly-seo-articles' ), 403 );
		}
		check_admin_referer( 'weekly_articles_' . $action );
	}

	/**
	 * Back to the Results page with a message.
	 *
	 * @param string $type success|error|warning.
	 * @param string $text Message.
	 */
	private static function done( $type, $text ) {
		set_transient(
			'weekly_articles_msg_' . get_current_user_id(),
			array(
				'type' => $type,
				'text' => $text,
			),
			120
		);
		wp_safe_redirect( self::url() );
		exit;
	}

	/** "I added the user": ask the service to check Search Console access now. */
	public static function handle_gsc_check() {
		self::guard( 'gsc_check' );
		$o = Weekly_Articles_Service::opts();
		$d = Weekly_Articles_Service::api(
			'gsc_request',
			array(
				'code'   => isset( $o['api_key'] ) ? $o['api_key'] : '',
				'secret' => isset( $o['secret'] ) ? $o['secret'] : '',
			),
			20
		);
		delete_transient( self::CACHE );
		if ( empty( $d['ok'] ) ) {
			self::done( 'error', __( 'Could not reach weekly-articles.com. Please try again in a minute.', 'janiv-ai-weekly-seo-articles' ) );
		}
		self::done( 'success', __( 'Thanks! We are checking the access now. Results appear here within a few minutes.', 'janiv-ai-weekly-seo-articles' ) );
	}

	/** Reload the numbers from the service. */
	public static function handle_results_refresh() {
		self::guard( 'results_refresh' );
		delete_transient( self::CACHE );
		self::done( 'success', __( 'The results are up to date.', 'janiv-ai-weekly-seo-articles' ) );
	}

	/** Turn visit counting on or off. */
	public static function handle_counting() {
		self::guard( 'counting' );
		$o = Weekly_Articles_Service::opts();
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- verified in guard().
		$o['count_visits'] = empty( $_POST['on'] ) ? 0 : 1;
		Weekly_Articles_Service::save_opts( $o );
		self::done(
			'success',
			$o['count_visits'] ? __( 'Visit counting is on. Counts start from now.', 'janiv-ai-weekly-seo-articles' ) : __( 'Visit counting is off.', 'janiv-ai-weekly-seo-articles' )
		);
	}

	/* ------------------------------------------------------------------ view */

	/**
	 * Search Console data from the service (cached for an hour).
	 *
	 * @return array|null
	 */
	private static function results() {
		$c = get_transient( self::CACHE );
		if ( is_array( $c ) ) {
			return $c;
		}
		$o = Weekly_Articles_Service::opts();
		if ( empty( $o['api_key'] ) || empty( $o['secret'] ) ) {
			return null;
		}
		$d = Weekly_Articles_Service::api(
			'results',
			array(
				'code'   => $o['api_key'],
				'secret' => $o['secret'],
			),
			15
		);
		if ( empty( $d['ok'] ) ) {
			return null;
		}
		$status = isset( $d['gsc_status'] ) && in_array( $d['gsc_status'], array( 'none', 'waiting', 'ok', 'no_access' ), true ) ? $d['gsc_status'] : 'none';
		$num    = static function ( $a, $k ) {
			return is_array( $a ) && isset( $a[ $k ] ) && is_numeric( $a[ $k ] ) ? 0 + $a[ $k ] : null;
		};
		$list = array();
		foreach ( ( isset( $d['articles'] ) && is_array( $d['articles'] ) ? array_slice( $d['articles'], 0, 60 ) : array() ) as $a ) {
			if ( ! is_array( $a ) ) {
				continue;
			}
			$top = array();
			foreach ( ( isset( $a['top_queries'] ) && is_array( $a['top_queries'] ) ? array_slice( $a['top_queries'], 0, 5 ) : array() ) as $q ) {
				if ( is_array( $q ) && isset( $q['q'] ) ) {
					$top[] = array(
						'q'           => sanitize_text_field( (string) $q['q'] ),
						'impressions' => (int) $num( $q, 'impressions' ),
						'position'    => $num( $q, 'position' ),
					);
				}
			}
			$list[] = array(
				'id'             => isset( $a['id'] ) ? absint( $a['id'] ) : 0,
				'title'          => isset( $a['title'] ) ? sanitize_text_field( (string) $a['title'] ) : '',
				'keyword'        => isset( $a['keyword'] ) ? sanitize_text_field( (string) $a['keyword'] ) : '',
				'post_url'       => isset( $a['post_url'] ) ? esc_url_raw( (string) $a['post_url'] ) : '',
				'impressions'    => $num( $a, 'impressions' ),
				'clicks'         => $num( $a, 'clicks' ),
				'position'       => $num( $a, 'position' ),
				'prev_position'  => $num( $a, 'prev_position' ),
				'first_position' => $num( $a, 'first_position' ),
				'top'            => $top,
			);
		}
		$out = array(
			'email'      => isset( $d['gsc_email'] ) && is_email( $d['gsc_email'] ) ? sanitize_email( $d['gsc_email'] ) : '',
			'status'     => $status,
			'property'   => isset( $d['gsc_property'] ) ? sanitize_text_field( (string) $d['gsc_property'] ) : '',
			'checked_at' => ! empty( $d['gsc_checked_at'] ) ? strtotime( (string) $d['gsc_checked_at'] ) : 0,
			'period_end' => ! empty( $d['period_end'] ) ? sanitize_text_field( (string) $d['period_end'] ) : '',
			'site'       => array(
				'impressions' => $num( isset( $d['site'] ) ? $d['site'] : null, 'impressions' ),
				'clicks'      => $num( isset( $d['site'] ) ? $d['site'] : null, 'clicks' ),
				'position'    => $num( isset( $d['site'] ) ? $d['site'] : null, 'position' ),
			),
			'site_prev'  => array(
				'impressions' => $num( isset( $d['site_prev'] ) ? $d['site_prev'] : null, 'impressions' ),
				'clicks'      => $num( isset( $d['site_prev'] ) ? $d['site_prev'] : null, 'clicks' ),
				'position'    => $num( isset( $d['site_prev'] ) ? $d['site_prev'] : null, 'position' ),
			),
			'articles'   => $list,
			'fetched_at' => time(),
		);
		set_transient( self::CACHE, $out, 'waiting' === $status ? 2 * MINUTE_IN_SECONDS : HOUR_IN_SECONDS );
		return $out;
	}

	/**
	 * Formats a position (lower is better).
	 *
	 * @param float|null $p Position.
	 * @return string
	 */
	private static function pos( $p ) {
		return null === $p ? '—' : number_format_i18n( (float) $p, 1 );
	}

	/**
	 * Change badge: positive is good.
	 *
	 * @param float|null $delta Change.
	 * @param string     $text  Label.
	 * @return string HTML.
	 */
	private static function delta( $delta, $text ) {
		if ( null === $delta || abs( $delta ) < 0.05 ) {
			return '';
		}
		$cls = $delta > 0 ? 'ok' : 'err';
		return ' <span class="wka-delta wka-delta--' . esc_attr( $cls ) . '">' . ( $delta > 0 ? '▲' : '▼' ) . ' ' . esc_html( $text ) . '</span>';
	}

	/**
	 * The page.
	 */
	public static function page() {
		if ( ! current_user_can( Weekly_Articles_Admin::CAP ) ) {
			return;
		}
		$msg = get_transient( 'weekly_articles_msg_' . get_current_user_id() );
		delete_transient( 'weekly_articles_msg_' . get_current_user_id() );
		$ui  = Weekly_Articles_Admin::ui_language();
		$dir = 'he' === $ui ? ' dir="rtl" lang="he"' : ( 'en' === $ui ? ' dir="ltr" lang="en"' : '' );
		echo '<div class="wrap wka"' . $dir . '><h1 class="screen-reader-text">' . esc_html__( 'Results', 'janiv-ai-weekly-seo-articles' ) . '</h1>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- fixed attribute strings.
		Weekly_Articles_Admin::header();
		if ( is_array( $msg ) && ! empty( $msg['text'] ) ) {
			$type = in_array( $msg['type'], array( 'success', 'error', 'warning' ), true ) ? $msg['type'] : 'success';
			echo '<div class="wka-alert wka-alert--' . esc_attr( $type ) . '" role="status">' . esc_html( $msg['text'] ) . '</div>';
		}
		if ( ! Weekly_Articles_Service::connected() ) {
			echo '<section class="wka-card"><p class="wka-empty">' . esc_html__( 'Connect your site first. Results appear here once your articles are published.', 'janiv-ai-weekly-seo-articles' )
				. ' <a href="' . esc_url( Weekly_Articles_Admin::url() ) . '">' . esc_html__( 'Connect', 'janiv-ai-weekly-seo-articles' ) . '</a></p></section></div>';
			return;
		}
		$r = self::results();
		self::gsc_card( $r );
		self::visits_card();
		echo '</div>';
	}

	/**
	 * Search Console card.
	 *
	 * @param array|null $r Results.
	 */
	private static function gsc_card( $r ) {
		$refresh = Weekly_Articles_Admin::form( 'results_refresh', '<button type="submit" class="wka-btn wka-btn--ghost wka-btn--sm">' . esc_html__( 'Refresh', 'janiv-ai-weekly-seo-articles' ) . '</button>', 'data-guard="1"' );
		echo '<section class="wka-card"><div class="wka-cardhead"><h2 class="wka-h3">' . esc_html__( 'Google search results', 'janiv-ai-weekly-seo-articles' ) . '</h2>' . $refresh . '</div>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built from escaped parts.

		if ( null === $r ) {
			echo '<p class="wka-empty">' . esc_html__( 'The results could not be loaded from weekly-articles.com right now. Try “Refresh” in a minute.', 'janiv-ai-weekly-seo-articles' ) . '</p></section>';
			return;
		}

		if ( 'ok' !== $r['status'] ) {
			$host  = (string) wp_parse_url( home_url(), PHP_URL_HOST );
			$check = Weekly_Articles_Admin::form( 'gsc_check', '<button type="submit" class="wka-btn wka-btn--acc">' . esc_html__( 'I added it, check now', 'janiv-ai-weekly-seo-articles' ) . '</button>', 'data-guard="1"' );
			if ( 'waiting' === $r['status'] ) {
				echo '<div class="wka-alert wka-alert--warning">' . esc_html__( 'We are checking the access. This usually takes a few minutes.', 'janiv-ai-weekly-seo-articles' ) . '</div>';
			} elseif ( 'no_access' === $r['status'] ) {
				echo '<div class="wka-alert wka-alert--error">' . esc_html(
					sprintf(
						/* translators: %s: the site's domain. */
						__( 'We could not find access to a Search Console property for %s yet. Check that the user was added to the property of this site, then check again.', 'janiv-ai-weekly-seo-articles' ),
						$host
					)
				) . '</div>';
			}
			echo '<p class="wka-muted">' . esc_html__( 'See how every article does on Google: how often it appears, how many people click it and its average position. Connect once, read-only:', 'janiv-ai-weekly-seo-articles' ) . '</p>';
			echo '<ol class="wka-steps">'
				. '<li>' . wp_kses(
					sprintf(
						/* translators: %s: link to Google Search Console. */
						esc_html__( 'Open %s and choose the property of this site.', 'janiv-ai-weekly-seo-articles' ),
						'<a href="https://search.google.com/search-console/users" target="_blank" rel="noopener">Google Search Console</a>'
					),
					Weekly_Articles_Admin::allowed_link()
				) . '</li>'
				. '<li>' . esc_html__( 'Go to Settings → Users and permissions → Add user.', 'janiv-ai-weekly-seo-articles' ) . '</li>'
				. '<li>' . ( '' !== $r['email']
					? esc_html__( 'Add this email with “Restricted” permission:', 'janiv-ai-weekly-seo-articles' ) . ' <code dir="ltr" class="wka-code">' . esc_html( $r['email'] ) . '</code> <button type="button" class="wka-btn wka-btn--ghost wka-btn--sm wka-copy" data-copy="' . esc_attr( $r['email'] ) . '">' . esc_html__( 'Copy', 'janiv-ai-weekly-seo-articles' ) . '</button>'
					: esc_html__( 'Add the email shown on your connection page with “Restricted” permission.', 'janiv-ai-weekly-seo-articles' ) ) . '</li>'
				. '<li>' . esc_html__( 'Come back here and click the button.', 'janiv-ai-weekly-seo-articles' ) . '</li></ol>';
			echo '<p class="wka-small">' . esc_html__( 'Restricted permission is read-only: it lets us see search numbers and nothing else. You can remove it at any time.', 'janiv-ai-weekly-seo-articles' ) . '</p>';
			echo $check; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built from escaped parts.
			echo '<p class="wka-small">' . esc_html__( 'No Search Console yet? Ask whoever built your site, or reply to our email and we will help.', 'janiv-ai-weekly-seo-articles' )
				. ' <a href="' . esc_url( 'https://www.weekly-articles.com/guide#search-console' ) . '" target="_blank" rel="noopener">' . esc_html__( 'Step-by-step guide', 'janiv-ai-weekly-seo-articles' ) . '</a></p></section>';
			return;
		}

		$s = $r['site'];
		$p = $r['site_prev'];
		echo '<p class="wka-small" style="margin-top:0">' . esc_html(
			sprintf(
				/* translators: 1: date, 2: Search Console property. */
				__( 'Last 28 days up to %1$s · %2$s', 'janiv-ai-weekly-seo-articles' ),
				$r['period_end'] ? wp_date( get_option( 'date_format' ), strtotime( $r['period_end'] ) ) : '—',
				$r['property']
			)
		) . '</p>';
		echo '<div class="wka-stats">'
			. '<div class="wka-stat wka-stat--acc"><b>' . esc_html( null === $s['impressions'] ? '—' : number_format_i18n( $s['impressions'] ) ) . '</b><span>' . esc_html__( 'Appearances on Google', 'janiv-ai-weekly-seo-articles' )
			. self::delta( null !== $s['impressions'] && null !== $p['impressions'] ? $s['impressions'] - $p['impressions'] : null, null !== $p['impressions'] ? number_format_i18n( abs( $s['impressions'] - $p['impressions'] ) ) : '' ) . '</span></div>' // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- delta() escapes.
			. '<div class="wka-stat wka-stat--ok"><b>' . esc_html( null === $s['clicks'] ? '—' : number_format_i18n( $s['clicks'] ) ) . '</b><span>' . esc_html__( 'Clicks to the site', 'janiv-ai-weekly-seo-articles' )
			. self::delta( null !== $s['clicks'] && null !== $p['clicks'] ? $s['clicks'] - $p['clicks'] : null, null !== $p['clicks'] ? number_format_i18n( abs( $s['clicks'] - $p['clicks'] ) ) : '' ) . '</span></div>' // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- delta() escapes.
			. '<div class="wka-stat"><b>' . esc_html( self::pos( $s['position'] ) ) . '</b><span>' . esc_html__( 'Average position', 'janiv-ai-weekly-seo-articles' )
			. self::delta( null !== $s['position'] && null !== $p['position'] ? $p['position'] - $s['position'] : null, null !== $p['position'] ? number_format_i18n( abs( $p['position'] - $s['position'] ), 1 ) : '' ) . '</span></div>' // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- delta() escapes.
			. '</div>';

		if ( ! $r['articles'] ) {
			echo '<p class="wka-empty">' . esc_html__( 'No published articles yet.', 'janiv-ai-weekly-seo-articles' ) . '</p></section>';
			return;
		}
		echo '<div class="wka-tbl"><table class="wka-table"><thead><tr><th>' . esc_html__( 'Article', 'janiv-ai-weekly-seo-articles' ) . '</th><th>' . esc_html__( 'Appearances', 'janiv-ai-weekly-seo-articles' ) . '</th><th>'
			. esc_html__( 'Clicks', 'janiv-ai-weekly-seo-articles' ) . '</th><th>' . esc_html__( 'Position', 'janiv-ai-weekly-seo-articles' ) . '</th><th>' . esc_html__( 'Top searches', 'janiv-ai-weekly-seo-articles' ) . '</th></tr></thead><tbody>';
		foreach ( $r['articles'] as $a ) {
			$since = null !== $a['position'] && null !== $a['first_position'] ? $a['first_position'] - $a['position'] : null;
			$tops  = array();
			foreach ( $a['top'] as $q ) {
				$tops[] = esc_html( $q['q'] ) . ' <span class="wka-meta">(' . esc_html( self::pos( $q['position'] ) ) . ')</span>';
			}
			echo '<tr><td data-label="' . esc_attr__( 'Article', 'janiv-ai-weekly-seo-articles' ) . '">' . ( $a['post_url'] ? '<a href="' . esc_url( $a['post_url'] ) . '" target="_blank" rel="noopener">' . esc_html( $a['title'] ) . '</a>' : esc_html( $a['title'] ) )
				. ( $a['keyword'] ? '<div class="wka-meta">' . esc_html( $a['keyword'] ) . '</div>' : '' ) . '</td>'
				. '<td data-label="' . esc_attr__( 'Appearances', 'janiv-ai-weekly-seo-articles' ) . '">' . esc_html( null === $a['impressions'] ? '—' : number_format_i18n( $a['impressions'] ) ) . '</td>'
				. '<td data-label="' . esc_attr__( 'Clicks', 'janiv-ai-weekly-seo-articles' ) . '">' . esc_html( null === $a['clicks'] ? '—' : number_format_i18n( $a['clicks'] ) ) . '</td>'
				. '<td data-label="' . esc_attr__( 'Position', 'janiv-ai-weekly-seo-articles' ) . '">' . esc_html( self::pos( $a['position'] ) )
				. self::delta(
					$since,
					null !== $since ? sprintf(
						/* translators: %s: number of places. */
						__( '%s since first check', 'janiv-ai-weekly-seo-articles' ),
						number_format_i18n( abs( $since ), 1 )
					) : ''
				) . '</td>'
				. '<td data-label="' . esc_attr__( 'Top searches', 'janiv-ai-weekly-seo-articles' ) . '">' . ( $tops ? implode( '<br>', $tops ) : '<span class="wka-meta">—</span>' ) . '</td></tr>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built from escaped parts.
		}
		echo '</tbody></table></div><p class="wka-small">' . esc_html__( 'Google reports with a delay of about 3 days. A new article usually needs a few weeks to settle in the results.', 'janiv-ai-weekly-seo-articles' ) . '</p></section>';
	}

	/**
	 * Visits card.
	 */
	private static function visits_card() {
		$on     = self::counting_on();
		$toggle = Weekly_Articles_Admin::form(
			'counting',
			'<input type="hidden" name="on" value="' . ( $on ? '0' : '1' ) . '"><button type="submit" class="wka-btn ' . ( $on ? 'wka-btn--ghost' : 'wka-btn--acc' ) . ' wka-btn--sm">'
			. ( $on ? esc_html__( 'Turn off', 'janiv-ai-weekly-seo-articles' ) : esc_html__( 'Turn on visit counting', 'janiv-ai-weekly-seo-articles' ) ) . '</button>',
			'data-guard="1"'
		);
		echo '<section class="wka-card"><div class="wka-cardhead"><h2 class="wka-h3">' . esc_html__( 'Visits to the articles (last 30 days)', 'janiv-ai-weekly-seo-articles' ) . '</h2>' . $toggle . '</div>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built from escaped parts.
		if ( ! $on ) {
			echo '<p class="wka-muted">' . esc_html__( 'Counts visits to the articles by where they came from: Google and other search engines, AI assistants like ChatGPT, Perplexity and Gemini, social networks, or direct.', 'janiv-ai-weekly-seo-articles' ) . '</p>'
				. '<p class="wka-small">' . esc_html__( 'Privacy-friendly: no cookies and nothing about the visitor is stored or sent anywhere. Only daily totals per article are kept, on your site.', 'janiv-ai-weekly-seo-articles' ) . '</p></section>';
			return;
		}
		$posts = get_posts(
			array(
				'post_type'   => 'post',
				'post_status' => 'publish',
				'numberposts' => 50,
				// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- small admin list.
				'meta_key'    => Weekly_Articles_Rest::META,
			)
		);
		$tot   = array_fill_keys( self::SOURCES, 0 );
		$rows  = '';
		$quiet = 0;
		foreach ( $posts as $p ) {
			$v   = self::visits( $p->ID );
			$all = array_sum( $v );
			foreach ( $v as $k => $n ) {
				$tot[ $k ] += $n;
			}
			if ( ! $all ) {
				++$quiet;
				continue;
			}
			$rows .= '<tr><td data-label="' . esc_attr__( 'Article', 'janiv-ai-weekly-seo-articles' ) . '"><a href="' . esc_url( get_permalink( $p ) ) . '" target="_blank" rel="noopener">' . esc_html( get_the_title( $p ) ) . '</a></td>'
				. '<td data-label="' . esc_attr__( 'Visits', 'janiv-ai-weekly-seo-articles' ) . '"><b>' . esc_html( number_format_i18n( $all ) ) . '</b></td>'
				. '<td data-label="' . esc_attr__( 'Search engines', 'janiv-ai-weekly-seo-articles' ) . '">' . esc_html( number_format_i18n( $v['search'] ) ) . '</td>'
				. '<td data-label="' . esc_attr__( 'AI assistants', 'janiv-ai-weekly-seo-articles' ) . '">' . esc_html( number_format_i18n( $v['ai'] ) ) . '</td>'
				. '<td data-label="' . esc_attr__( 'Social', 'janiv-ai-weekly-seo-articles' ) . '">' . esc_html( number_format_i18n( $v['social'] ) ) . '</td>'
				. '<td data-label="' . esc_attr__( 'Direct and other', 'janiv-ai-weekly-seo-articles' ) . '">' . esc_html( number_format_i18n( $v['direct'] + $v['other'] ) ) . '</td></tr>';
		}
		echo '<div class="wka-stats">'
			. '<div class="wka-stat wka-stat--acc"><b>' . esc_html( number_format_i18n( array_sum( $tot ) ) ) . '</b><span>' . esc_html__( 'Visits', 'janiv-ai-weekly-seo-articles' ) . '</span></div>'
			. '<div class="wka-stat wka-stat--ok"><b>' . esc_html( number_format_i18n( $tot['search'] ) ) . '</b><span>' . esc_html__( 'From search engines', 'janiv-ai-weekly-seo-articles' ) . '</span></div>'
			. '<div class="wka-stat wka-stat--warn"><b>' . esc_html( number_format_i18n( $tot['ai'] ) ) . '</b><span>' . esc_html__( 'From AI assistants', 'janiv-ai-weekly-seo-articles' ) . '</span></div>'
			. '<div class="wka-stat"><b>' . esc_html( number_format_i18n( $tot['social'] ) ) . '</b><span>' . esc_html__( 'From social networks', 'janiv-ai-weekly-seo-articles' ) . '</span></div>'
			. '</div>';
		if ( ! $posts ) {
			echo '<p class="wka-empty">' . esc_html__( 'No published articles yet.', 'janiv-ai-weekly-seo-articles' ) . '</p></section>';
			return;
		}
		$quiet_note = $quiet ? '<p class="wka-small">' . esc_html(
			sprintf(
				/* translators: %s: number of articles. */
				_n( '%s more article had no visits in this period.', '%s more articles had no visits in this period.', $quiet, 'janiv-ai-weekly-seo-articles' ),
				number_format_i18n( $quiet )
			)
		) . '</p>' : '';
		if ( '' === $rows ) {
			echo '<p class="wka-empty">' . esc_html__( 'No visits counted yet.', 'janiv-ai-weekly-seo-articles' ) . '</p></section>';
			return;
		}
		echo '<div class="wka-tbl"><table class="wka-table"><thead><tr><th>' . esc_html__( 'Article', 'janiv-ai-weekly-seo-articles' ) . '</th><th>' . esc_html__( 'Visits', 'janiv-ai-weekly-seo-articles' ) . '</th><th>'
			. esc_html__( 'Search engines', 'janiv-ai-weekly-seo-articles' ) . '</th><th>' . esc_html__( 'AI assistants', 'janiv-ai-weekly-seo-articles' ) . '</th><th>' . esc_html__( 'Social', 'janiv-ai-weekly-seo-articles' ) . '</th><th>'
			. esc_html__( 'Direct and other', 'janiv-ai-weekly-seo-articles' ) . '</th></tr></thead><tbody>' . $rows . '</tbody></table></div>' . $quiet_note // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built from escaped parts.
			. '<p class="wka-small">' . esc_html__( 'Counted on your site from the moment counting was turned on. Pages served by some caching plugins are still counted, because the count is sent by the visitor’s browser.', 'janiv-ai-weekly-seo-articles' ) . '</p></section>';
	}
}
