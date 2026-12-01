<?php
/**
 * Error log: what went wrong (connection, publishing, the service being unreachable), kept on the site
 * and, for errors and warnings, reported to weekly-articles.com so support sees them too.
 *
 * @package WeeklyArticles
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Keeps the last 200 events in an option (not autoloaded) and offers them as a .txt file.
 */
class Weekly_Articles_Log {

	const OPT = 'weekly_articles_log';
	const MAX = 200;
	// Reports sent to the service per hour, so a broken site can't flood it.
	const REPORT_LIMIT = 30;

	/**
	 * Hooks: download and clear handlers.
	 */
	public static function init() {
		add_action( 'admin_post_weekly_articles_log_download', array( __CLASS__, 'handle_download' ) );
		add_action( 'admin_post_weekly_articles_log_clear', array( __CLASS__, 'handle_clear' ) );
	}

	/**
	 * Records an event.
	 *
	 * @param string $level   error|warning|info.
	 * @param string $code    Short machine code, e.g. publish_failed.
	 * @param string $message What happened, in English (it goes to support as well).
	 * @param array  $context Small extra details (no secrets).
	 * @param bool   $report  Send errors and warnings to the service.
	 */
	public static function add( $level, $code, $message, $context = array(), $report = true ) {
		$level = in_array( $level, array( 'error', 'warning', 'info' ), true ) ? $level : 'error';
		$entry = array(
			't'       => time(),
			'level'   => $level,
			'code'    => substr( sanitize_key( $code ), 0, 60 ),
			'message' => substr( wp_strip_all_tags( (string) $message ), 0, 500 ),
			'context' => self::clean_context( $context ),
		);
		$log = self::entries();
		array_unshift( $log, $entry );
		update_option( self::OPT, array_slice( $log, 0, self::MAX ), false );
		if ( $report && 'info' !== $level ) {
			self::report( $entry );
		}
	}

	/**
	 * Same message at most once an hour (for things that can repeat a lot, like rejected requests).
	 *
	 * @param string $level   Level.
	 * @param string $code    Code.
	 * @param string $message Message.
	 * @param array  $context Context.
	 * @param bool   $report  Report to the service.
	 */
	public static function once_an_hour( $level, $code, $message, $context = array(), $report = true ) {
		$key = 'weekly_articles_log_' . md5( $code );
		if ( get_transient( $key ) ) {
			return;
		}
		set_transient( $key, 1, HOUR_IN_SECONDS );
		self::add( $level, $code, $message, $context, $report );
	}

	/**
	 * The stored events, newest first.
	 *
	 * @return array
	 */
	public static function entries() {
		$log = get_option( self::OPT, array() );
		return is_array( $log ) ? $log : array();
	}

	/**
	 * Errors and warnings from the last days.
	 *
	 * @param int $days Days back.
	 * @return int
	 */
	public static function recent_problems( $days = 7 ) {
		$since = time() - $days * DAY_IN_SECONDS;
		$n     = 0;
		foreach ( self::entries() as $e ) {
			if ( (int) $e['t'] >= $since && 'info' !== $e['level'] ) {
				++$n;
			}
		}
		return $n;
	}

	/**
	 * Keeps the context small and free of anything that looks like a key.
	 *
	 * @param array $context Context.
	 * @return array
	 */
	private static function clean_context( $context ) {
		$out = array();
		foreach ( (array) $context as $k => $v ) {
			$k = sanitize_key( $k );
			if ( '' === $k || preg_match( '/key|secret|pass|token|auth/', $k ) ) {
				continue;
			}
			$out[ $k ] = is_scalar( $v ) ? substr( wp_strip_all_tags( (string) $v ), 0, 200 ) : '';
			if ( count( $out ) >= 8 ) {
				break;
			}
		}
		return $out;
	}

	/**
	 * Sends an error or warning to the service without waiting for the answer.
	 *
	 * @param array $entry Event.
	 */
	private static function report( $entry ) {
		$o = Weekly_Articles_Service::opts();
		if ( empty( $o['api_key'] ) || empty( $o['secret'] ) ) {
			return;
		}
		$hour  = 'weekly_articles_reports_' . gmdate( 'YmdH' );
		$count = (int) get_transient( $hour );
		if ( $count >= self::REPORT_LIMIT ) {
			return;
		}
		set_transient( $hour, $count + 1, HOUR_IN_SECONDS );
		Weekly_Articles_Service::send_event( $entry['level'], $entry['code'], $entry['message'], $entry['context'], false );
	}

	/**
	 * Facts about this site that help find the cause of a problem (no keys).
	 *
	 * @return array<string,string>
	 */
	public static function environment() {
		global $wp_version;
		$o = Weekly_Articles_Service::opts();
		$l = Weekly_Articles_Service::license();
		return array(
			'Site'             => home_url( '/' ),
			'REST API'         => rest_url( Weekly_Articles_Rest::NS . '/' ),
			'Plugin version'   => WEEKLY_ARTICLES_VERSION,
			'WordPress'        => (string) $wp_version,
			'PHP'              => PHP_VERSION,
			'Connected'        => Weekly_Articles_Service::connected() ? 'yes' : 'no',
			'Reachable'        => ! empty( $o['verified'] ) ? 'yes' : 'no',
			'Subscription'     => ! empty( $l['valid'] ) ? 'active' : ( isset( $l['status'] ) ? (string) $l['status'] : 'unknown' ),
			'Last publish'     => ! empty( $o['last_publish'] ) ? gmdate( 'Y-m-d H:i', (int) $o['last_publish'] ) . ' UTC' : '—',
			'SEO plugin'       => Weekly_Articles_Rest::seo_plugin() ? Weekly_Articles_Rest::seo_plugin() : '—',
			'Multilingual'     => Weekly_Articles_Rest::multilingual_plugin() ? Weekly_Articles_Rest::multilingual_plugin() : '—',
			'Permalinks'       => get_option( 'permalink_structure' ) ? 'pretty' : 'plain',
			'HTTPS'            => is_ssl() || 0 === strpos( home_url(), 'https://' ) ? 'yes' : 'no',
			'WP-Cron disabled' => defined( 'DISABLE_WP_CRON' ) && DISABLE_WP_CRON ? 'yes' : 'no',
		);
	}

	/**
	 * The log as plain text (what the download button gives).
	 *
	 * @return string
	 */
	public static function as_text() {
		$lines = array( 'Weekly Articles plugin log', 'Created: ' . gmdate( 'Y-m-d H:i' ) . ' UTC', '' );
		foreach ( self::environment() as $k => $v ) {
			$lines[] = str_pad( $k . ':', 18 ) . $v;
		}
		$lines[] = '';
		$lines[] = '--- Events (newest first) ---';
		$entries = self::entries();
		if ( ! $entries ) {
			$lines[] = 'No events recorded.';
		}
		foreach ( $entries as $e ) {
			$ctx = '';
			foreach ( (array) $e['context'] as $k => $v ) {
				$ctx .= ' ' . $k . '=' . $v;
			}
			$lines[] = gmdate( 'Y-m-d H:i:s', (int) $e['t'] ) . ' UTC  ' . strtoupper( $e['level'] ) . '  ' . $e['code'] . '  ' . $e['message'] . ( '' !== $ctx ? '  [' . trim( $ctx ) . ']' : '' );
		}
		return implode( "\n", $lines ) . "\n";
	}

	/** Download the log as a .txt file. */
	public static function handle_download() {
		if ( ! current_user_can( Weekly_Articles_Admin::CAP ) ) {
			wp_die( esc_html__( 'You are not allowed to do this.', 'janiv-ai-weekly-seo-articles' ), 403 );
		}
		check_admin_referer( 'weekly_articles_log_download' );
		nocache_headers();
		header( 'Content-Type: text/plain; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename="weekly-articles-log-' . gmdate( 'Y-m-d' ) . '.txt"' );
		echo self::as_text(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- plain-text download, not HTML.
		exit;
	}

	/** Clear the log. */
	public static function handle_clear() {
		if ( ! current_user_can( Weekly_Articles_Admin::CAP ) ) {
			wp_die( esc_html__( 'You are not allowed to do this.', 'janiv-ai-weekly-seo-articles' ), 403 );
		}
		check_admin_referer( 'weekly_articles_log_clear' );
		delete_option( self::OPT );
		wp_safe_redirect( Weekly_Articles_Admin::url() );
		exit;
	}

	/**
	 * Card for the plugin screen: the latest events, download and clear.
	 */
	public static function card() {
		$entries = array_slice( self::entries(), 0, 15 );
		$labels  = array(
			'error'   => __( 'Error', 'janiv-ai-weekly-seo-articles' ),
			'warning' => __( 'Warning', 'janiv-ai-weekly-seo-articles' ),
			'info'    => __( 'Info', 'janiv-ai-weekly-seo-articles' ),
		);
		$tags    = array(
			'error'   => 'err',
			'warning' => 'warn',
			'info'    => 'ok',
		);
		echo '<section class="wka-card"><div class="wka-cardhead"><h3 class="wka-h3">' . esc_html__( 'Error log', 'janiv-ai-weekly-seo-articles' ) . '</h3>'
			. Weekly_Articles_Admin::form( 'log_download', '<button type="submit" class="wka-btn wka-btn--ghost wka-btn--sm">' . esc_html__( 'Download log (.txt)', 'janiv-ai-weekly-seo-articles' ) . '</button>' ) // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built from escaped parts.
			. '</div>';
		echo '<p class="wka-small">' . esc_html__( 'Problems with the connection or with publishing are recorded here, and errors are also sent to Weekly Articles support so we can help. If something does not work, download the log and send it to us.', 'janiv-ai-weekly-seo-articles' ) . '</p>';
		if ( ! $entries ) {
			echo '<p class="wka-empty">' . esc_html__( 'No problems recorded.', 'janiv-ai-weekly-seo-articles' ) . '</p></section>';
			return;
		}
		echo '<ul class="wka-log">';
		foreach ( $entries as $e ) {
			$lvl = isset( $tags[ $e['level'] ] ) ? $e['level'] : 'error';
			echo '<li><span class="wka-tag wka-tag--' . esc_attr( $tags[ $lvl ] ) . '">' . esc_html( $labels[ $lvl ] ) . '</span> '
				. '<span class="wka-small">' . esc_html( wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), (int) $e['t'] ) ) . '</span>'
				. '<div dir="ltr" class="wka-logmsg">' . esc_html( $e['message'] ) . '</div></li>';
		}
		echo '</ul>';
		echo Weekly_Articles_Admin::form( 'log_clear', '<button type="submit" class="wka-btn wka-btn--ghost wka-btn--sm">' . esc_html__( 'Clear log', 'janiv-ai-weekly-seo-articles' ) . '</button>' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built from escaped parts.
		echo '</section>';
	}
}
