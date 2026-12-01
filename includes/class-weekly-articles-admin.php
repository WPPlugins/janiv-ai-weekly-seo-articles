<?php
/**
 * Admin screen: connect with an API key, subscription status, recent articles and settings.
 *
 * @package WeeklyArticles
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The "Weekly Articles" admin page and its form handlers.
 */
class Weekly_Articles_Admin {

	const SLUG = 'weekly-articles';
	const CAP  = 'manage_options';

	/**
	 * Hooks.
	 */
	public static function init() {
		add_action( 'admin_menu', array( __CLASS__, 'menu' ) );
		add_action( 'admin_init', array( __CLASS__, 'activation_redirect' ) );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'assets' ) );
		add_action( 'admin_notices', array( __CLASS__, 'notices' ) );
		add_filter( 'plugin_action_links_' . plugin_basename( WEEKLY_ARTICLES_FILE ), array( __CLASS__, 'action_links' ) );
		foreach ( array( 'connect', 'disconnect', 'check', 'retest', 'save', 'refresh' ) as $action ) {
			add_action( 'admin_post_weekly_articles_' . $action, array( __CLASS__, 'handle_' . $action ) );
		}
	}

	/**
	 * Page URL.
	 *
	 * @param array $args Extra query args.
	 * @return string
	 */
	public static function url( $args = array() ) {
		return add_query_arg( array_merge( array( 'page' => self::SLUG ), $args ), admin_url( 'admin.php' ) );
	}

	/**
	 * Top-level menu with the brand icon.
	 */
	public static function menu() {
		$icon = 'data:image/svg+xml;base64,' . base64_encode( // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- menu icon data URI.
			'<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 20 20"><path fill="#a7aaad" fill-rule="evenodd" d="M4 2h9l3 3v13H4zM6 7h8v1.5H6zm0 3h8v1.5H6zm0 3h5v1.5H6z"/></svg>'
		);
		add_menu_page(
			__( 'Weekly Articles', 'janiv-ai-weekly-seo-articles' ),
			__( 'Weekly Articles', 'janiv-ai-weekly-seo-articles' ),
			self::CAP,
			self::SLUG,
			array( __CLASS__, 'page' ),
			$icon,
			26
		);
	}

	/**
	 * Settings link on the Plugins screen.
	 *
	 * @param array $links Links.
	 * @return array
	 */
	public static function action_links( $links ) {
		$label = Weekly_Articles_Service::connected() ? __( 'Settings', 'janiv-ai-weekly-seo-articles' ) : __( 'Connect', 'janiv-ai-weekly-seo-articles' );
		array_unshift( $links, '<a href="' . esc_url( self::url() ) . '">' . esc_html( $label ) . '</a>' );
		return $links;
	}

	/**
	 * After a single activation, open the connect screen.
	 */
	public static function activation_redirect() {
		if ( ! get_transient( 'weekly_articles_activation_redirect' ) ) {
			return;
		}
		delete_transient( 'weekly_articles_activation_redirect' );
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only check of the core bulk-activation flag.
		if ( wp_doing_ajax() || is_network_admin() || isset( $_GET['activate-multi'] ) || ! current_user_can( self::CAP ) ) {
			return;
		}
		wp_safe_redirect( self::url() );
		exit;
	}

	/**
	 * Styles and script, only on our page.
	 *
	 * @param string $hook Current admin page.
	 */
	public static function assets( $hook ) {
		if ( 'toplevel_page_' . self::SLUG !== $hook && ( '' === Weekly_Articles_Results::$hook || Weekly_Articles_Results::$hook !== $hook ) ) {
			return;
		}
		// Version + file time, so browsers never keep an old stylesheet after an update.
		$ver = static function ( $rel ) {
			$t = filemtime( WEEKLY_ARTICLES_DIR . $rel );
			return WEEKLY_ARTICLES_VERSION . ( $t ? '.' . $t : '' );
		};
		wp_enqueue_style( 'weekly-articles-admin', WEEKLY_ARTICLES_URL . 'assets/css/admin.css', array(), $ver( 'assets/css/admin.css' ) );
		wp_enqueue_script( 'weekly-articles-admin', WEEKLY_ARTICLES_URL . 'assets/js/admin.js', array(), $ver( 'assets/js/admin.js' ), true );
		wp_localize_script(
			'weekly-articles-admin',
			'weeklyArticlesL10n',
			array(
				'confirmDisconnect' => __( 'Disconnect this site from Weekly Articles? Approved articles will no longer be published here.', 'janiv-ai-weekly-seo-articles' ),
				'show'              => __( 'Show', 'janiv-ai-weekly-seo-articles' ),
				'hide'              => __( 'Hide', 'janiv-ai-weekly-seo-articles' ),
				'working'           => __( 'Working…', 'janiv-ai-weekly-seo-articles' ),
				'copied'            => __( 'Copied', 'janiv-ai-weekly-seo-articles' ),
			)
		);
	}

	/**
	 * Short notices elsewhere in the admin (Plugins screen and Dashboard only).
	 */
	public static function notices() {
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		if ( ! $screen || ! in_array( $screen->id, array( 'plugins', 'dashboard' ), true ) || ! current_user_can( self::CAP ) ) {
			return;
		}
		$l = Weekly_Articles_Service::license();
		if ( ! Weekly_Articles_Service::connected() ) {
			printf(
				'<div class="notice notice-info is-dismissible"><p><strong>%1$s</strong> %2$s <a href="%3$s">%4$s</a></p></div>',
				esc_html__( 'Weekly Articles:', 'janiv-ai-weekly-seo-articles' ),
				esc_html__( 'one step left, connect your site with your API key.', 'janiv-ai-weekly-seo-articles' ),
				esc_url( self::url() ),
				esc_html__( 'Connect now', 'janiv-ai-weekly-seo-articles' )
			);
		} elseif ( isset( $l['valid'] ) && ! $l['valid'] ) {
			printf(
				'<div class="notice notice-warning is-dismissible"><p><strong>%1$s</strong> %2$s <a href="%3$s">%4$s</a></p></div>',
				esc_html__( 'Weekly Articles:', 'janiv-ai-weekly-seo-articles' ),
				esc_html( $l['message'] ? $l['message'] : __( 'your subscription is not active, so new articles won’t be published.', 'janiv-ai-weekly-seo-articles' ) ),
				esc_url( self::url() ),
				esc_html__( 'Details', 'janiv-ai-weekly-seo-articles' )
			);
		}
	}

	/* ------------------------------------------------------------- handlers */

	/**
	 * Common checks for every form, then sends back to the page with a message.
	 *
	 * @param string $action Action name.
	 */
	private static function guard( $action ) {
		if ( ! current_user_can( self::CAP ) ) {
			wp_die( esc_html__( 'You are not allowed to do this.', 'janiv-ai-weekly-seo-articles' ), 403 );
		}
		check_admin_referer( 'weekly_articles_' . $action );
	}

	/**
	 * Stores a message for the next page view and redirects.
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

	/** Connect with an API key. */
	public static function handle_connect() {
		self::guard( 'connect' );
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- verified in guard().
		$key              = isset( $_POST['api_key'] ) ? sanitize_text_field( wp_unslash( $_POST['api_key'] ) ) : '';
		list( $ok, $msg ) = Weekly_Articles_Service::connect( $key, get_current_user_id() );
		self::done( $ok ? 'success' : 'error', $msg );
	}

	/** Disconnect. */
	public static function handle_disconnect() {
		self::guard( 'disconnect' );
		Weekly_Articles_Service::disconnect();
		self::done( 'warning', __( 'The site was disconnected. Articles won’t be published until you connect again.', 'janiv-ai-weekly-seo-articles' ) );
	}

	/** Check the subscription now. */
	public static function handle_check() {
		self::guard( 'check' );
		$l = Weekly_Articles_Service::refresh_license();
		if ( null === $l ) {
			self::done( 'error', __( 'Could not reach weekly-articles.com. Please try again in a minute.', 'janiv-ai-weekly-seo-articles' ) );
		}
		if ( ! empty( $l['valid'] ) ) {
			self::done( 'success', __( 'Your subscription is active.', 'janiv-ai-weekly-seo-articles' ) );
		}
		self::done( 'warning', $l['message'] ? $l['message'] : __( 'Your subscription is not active.', 'janiv-ai-weekly-seo-articles' ) );
	}

	/** Reload the article list from the service. */
	public static function handle_refresh() {
		self::guard( 'refresh' );
		if ( null === Weekly_Articles_Service::articles( true ) ) {
			self::done( 'error', __( 'Could not reach weekly-articles.com. Please try again in a minute.', 'janiv-ai-weekly-seo-articles' ) );
		}
		self::done( 'success', __( 'The article list is up to date.', 'janiv-ai-weekly-seo-articles' ) );
	}

	/** Re-test that the service can reach this site. */
	public static function handle_retest() {
		self::guard( 'retest' );
		list( $ok, $msg ) = Weekly_Articles_Service::retest();
		self::done( $ok ? 'success' : 'error', $msg );
	}

	/** Save publishing settings. */
	public static function handle_save() {
		self::guard( 'save' );
		$o             = Weekly_Articles_Service::opts();
		// phpcs:disable WordPress.Security.NonceVerification.Missing -- verified in guard().
		$o['category'] = isset( $_POST['category'] ) ? absint( $_POST['category'] ) : 0;
		$o['as_draft'] = empty( $_POST['as_draft'] ) ? 0 : 1;
		$uid           = isset( $_POST['author'] ) ? absint( $_POST['author'] ) : 0;
		// phpcs:enable WordPress.Security.NonceVerification.Missing
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- verified in guard().
		$lang = isset( $_POST['language'] ) ? sanitize_key( wp_unslash( $_POST['language'] ) ) : '';
		if ( $uid && user_can( $uid, 'publish_posts' ) ) {
			$o['author_id'] = $uid;
		}
		Weekly_Articles_Service::save_opts( $o );
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- verified in guard().
		$ui = isset( $_POST['ui_lang'] ) ? sanitize_key( wp_unslash( $_POST['ui_lang'] ) ) : '';
		if ( in_array( $ui, array( 'he', 'en' ), true ) ) {
			update_user_meta( get_current_user_id(), 'weekly_articles_ui_lang', $ui );
		} else {
			delete_user_meta( get_current_user_id(), 'weekly_articles_ui_lang' );
		}
		$l = Weekly_Articles_Service::license();
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- verified in guard().
		$auto = isset( $_POST['auto_publish'] ) ? absint( $_POST['auto_publish'] ) : -1;
		if ( $auto >= 0 && ( ! isset( $l['auto_publish'] ) || (int) $l['auto_publish'] !== $auto ) ) {
			list( $ok, $msg ) = Weekly_Articles_Service::set_auto_publish( $auto );
			if ( ! $ok ) {
				self::done( 'error', $msg );
			}
			$l = Weekly_Articles_Service::license();
		}
		if ( '' !== $lang && ( empty( $l['language'] ) || $l['language'] !== $lang ) ) {
			list( $ok, $msg ) = Weekly_Articles_Service::set_language( $lang );
			if ( ! $ok ) {
				self::done( 'error', $msg );
			}
		}
		self::done( 'success', __( 'Settings saved.', 'janiv-ai-weekly-seo-articles' ) );
	}

	/**
	 * The language of the plugin screen chosen by the current user: '' (same as WordPress), 'he' or 'en'.
	 *
	 * @return string
	 */
	public static function ui_language() {
		$v = get_user_meta( get_current_user_id(), 'weekly_articles_ui_lang', true );
		return in_array( $v, array( 'he', 'en' ), true ) ? $v : '';
	}

	/* ----------------------------------------------------------------- view */

	/**
	 * A form that posts to one of our handlers.
	 *
	 * @param string $action Action.
	 * @param string $inner  Inner HTML (already escaped).
	 * @param string $attrs  Extra attributes (already escaped).
	 * @return string
	 */
	public static function form( $action, $inner, $attrs = '' ) {
		return '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" ' . $attrs . '>'
			. '<input type="hidden" name="action" value="weekly_articles_' . esc_attr( $action ) . '">'
			. wp_nonce_field( 'weekly_articles_' . $action, '_wpnonce', true, false )
			. $inner . '</form>';
	}

	/**
	 * A language's own name, from its code.
	 *
	 * @param string $code Language code.
	 * @return string
	 */
	private static function language_name( $code ) {
		$all = Weekly_Articles_Service::languages();
		return isset( $all[ $code ] ) ? $all[ $code ] : $all['he'];
	}

	/**
	 * Formats a timestamp in the site's timezone.
	 *
	 * @param int $ts Unix time.
	 * @return string
	 */
	private static function when( $ts ) {
		return $ts ? wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), (int) $ts ) : '—';
	}

	/**
	 * Allowed tags for translated sentences that contain a link.
	 *
	 * @return array
	 */
	public static function allowed_link() {
		return array(
			'a' => array(
				'href'   => array(),
				'target' => array(),
				'rel'    => array(),
			),
		);
	}

	/**
	 * The page.
	 */
	public static function page() {
		if ( ! current_user_can( self::CAP ) ) {
			return;
		}
		$msg = get_transient( 'weekly_articles_msg_' . get_current_user_id() );
		delete_transient( 'weekly_articles_msg_' . get_current_user_id() );

		$ui  = self::ui_language();
		$dir = 'he' === $ui ? ' dir="rtl" lang="he"' : ( 'en' === $ui ? ' dir="ltr" lang="en"' : '' );
		echo '<div class="wrap wka"' . $dir . '><h1 class="screen-reader-text">' // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- fixed attribute strings.
			. esc_html__( 'Weekly Articles', 'janiv-ai-weekly-seo-articles' ) . '</h1>';
		self::header();
		if ( is_array( $msg ) && ! empty( $msg['text'] ) ) {
			$type = in_array( $msg['type'], array( 'success', 'error', 'warning' ), true ) ? $msg['type'] : 'success';
			echo '<div class="wka-alert wka-alert--' . esc_attr( $type ) . '" role="status">' . esc_html( $msg['text'] ) . '</div>';
		}
		if ( Weekly_Articles_Service::connected() ) {
			self::view_connected();
		} else {
			self::view_connect();
		}
		echo '<p class="wka-foot">' . wp_kses(
			sprintf(
				/* translators: %s: support email address link. */
				esc_html__( 'Need help? Write to %s', 'janiv-ai-weekly-seo-articles' ),
				'<a href="mailto:info@weekly-articles.com">info@weekly-articles.com</a>'
			),
			self::allowed_link()
		) . '</p></div>';
	}

	/**
	 * Brand bar with the connection state.
	 */
	public static function header() {
		$connected = Weekly_Articles_Service::connected();
		$l         = Weekly_Articles_Service::license();
		if ( ! $connected ) {
			$pill = array( 'muted', __( 'Not connected', 'janiv-ai-weekly-seo-articles' ) );
		} elseif ( ! empty( $l['valid'] ) ) {
			$pill = array( 'ok', __( 'Active', 'janiv-ai-weekly-seo-articles' ) );
		} else {
			$pill = array( 'warn', __( 'Not active', 'janiv-ai-weekly-seo-articles' ) );
		}
		echo '<header class="wka-bar"><a class="wka-brand" href="https://www.weekly-articles.com/" target="_blank" rel="noopener">'
			. '<span class="wka-mark" aria-hidden="true"><svg viewBox="0 0 20 20"><path fill="currentColor" fill-rule="evenodd" d="M4 2h9l3 3v13H4zM6 7h8v1.5H6zm0 3h8v1.5H6zm0 3h5v1.5H6z"/></svg></span>'
			. '<span>' . esc_html__( 'Weekly Articles', 'janiv-ai-weekly-seo-articles' ) . '</span></a>'
			. '<span class="wka-pill wka-pill--' . esc_attr( $pill[0] ) . '">' . esc_html( $pill[1] ) . '</span></header>';
	}

	/**
	 * Not connected yet: paste the API key.
	 */
	private static function view_connect() {
		$o = Weekly_Articles_Service::opts();
		// The "open my WordPress" link on the connection page passes the key after "#", which never reaches
		// the server or logs; admin.js moves it into the field. Nothing happens until the user submits.
		$prefill = isset( $o['api_key'] ) ? $o['api_key'] : '';

		$field = '<label class="wka-label" for="wka-key">' . esc_html__( 'Your API key', 'janiv-ai-weekly-seo-articles' ) . '</label>'
			. '<div class="wka-keyrow"><input id="wka-key" class="wka-input" name="api_key" type="password" dir="ltr" autocomplete="off" spellcheck="false" required placeholder="wa_xxxxxxxxxxxxxxxx" value="' . esc_attr( $prefill ) . '">'
			. '<button type="button" class="wka-btn wka-btn--ghost wka-toggle" data-target="wka-key">' . esc_html__( 'Show', 'janiv-ai-weekly-seo-articles' ) . '</button></div>'
			. '<button type="submit" class="wka-btn wka-btn--acc wka-btn--wide">' . esc_html__( 'Connect my site', 'janiv-ai-weekly-seo-articles' ) . '</button>';

		echo '<div class="wka-grid">';
		echo '<section class="wka-card wka-hero">'
			. '<h2 class="wka-h1">' . esc_html__( 'Connect your site', 'janiv-ai-weekly-seo-articles' ) . '</h2>'
			. '<p class="wka-muted">' . esc_html__( 'Paste the API key from your Weekly Articles connection page. That’s it: no passwords, no technical setup.', 'janiv-ai-weekly-seo-articles' ) . '</p>'
			. self::form( 'connect', $field, 'class="wka-form" data-guard="1"' ) // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built from escaped parts.
			. '</section>';

		echo '<aside class="wka-card"><h3 class="wka-h3">' . esc_html__( 'Where is my key?', 'janiv-ai-weekly-seo-articles' ) . '</h3><ol class="wka-steps">'
			. '<li>' . esc_html__( 'Open the welcome email from Weekly Articles and click “Connect your site”.', 'janiv-ai-weekly-seo-articles' ) . '</li>'
			. '<li>' . esc_html__( 'Copy the API key (it starts with wa_).', 'janiv-ai-weekly-seo-articles' ) . '</li>'
			. '<li>' . esc_html__( 'Paste it here and click “Connect my site”.', 'janiv-ai-weekly-seo-articles' ) . '</li></ol>'
			. '<p class="wka-small">' . wp_kses(
				sprintf(
					/* translators: %s: link to the service website. */
					esc_html__( 'No account yet? Get a free sample article at %s', 'janiv-ai-weekly-seo-articles' ),
					'<a href="https://www.weekly-articles.com/" target="_blank" rel="noopener">weekly-articles.com</a>'
				),
				self::allowed_link()
			) . '</p></aside>';
		echo '</div>';
		// Connecting failed before? Show what happened, with the download for support.
		if ( Weekly_Articles_Log::entries() ) {
			Weekly_Articles_Log::card();
		}
	}

	/**
	 * Connected: status, recent articles, settings.
	 */
	private static function view_connected() {
		$o     = Weekly_Articles_Service::opts();
		$l     = Weekly_Articles_Service::license();
		$valid = ! empty( $l['valid'] );

		echo '<div class="wka-grid"><div class="wka-col wka-col--main">';

		// Status.
		echo '<section class="wka-card wka-hero">';
		if ( empty( $o['verified'] ) ) {
			echo '<div class="wka-alert wka-alert--warning">' . esc_html__( 'Your key is saved, but weekly-articles.com could not reach this site yet. A security plugin or firewall may be blocking the WordPress REST API.', 'janiv-ai-weekly-seo-articles' ) . '</div>';
		}
		echo '<h2 class="wka-h1">' . ( $valid ? esc_html__( 'Your site is connected', 'janiv-ai-weekly-seo-articles' ) : esc_html__( 'Subscription not active', 'janiv-ai-weekly-seo-articles' ) ) . '</h2>';
		echo '<p class="wka-muted">' . ( $valid
			? esc_html__( 'Every article you approve by email is published here automatically, with a featured image and SEO fields.', 'janiv-ai-weekly-seo-articles' )
			: esc_html( $l['message'] ? $l['message'] : __( 'New articles won’t be published until the subscription is active again.', 'janiv-ai-weekly-seo-articles' ) ) ) . '</p>';

		$seo   = Weekly_Articles_Rest::seo_plugin();
		$facts = array(
			__( 'Business', 'janiv-ai-weekly-seo-articles' )      => ! empty( $l['business_name'] ) ? $l['business_name'] : '—',
			__( 'Last check', 'janiv-ai-weekly-seo-articles' )    => self::when( isset( $l['checked_at'] ) ? $l['checked_at'] : 0 ),
			__( 'Last article', 'janiv-ai-weekly-seo-articles' )  => self::when( isset( $o['last_publish'] ) ? $o['last_publish'] : 0 ),
			__( 'Article language', 'janiv-ai-weekly-seo-articles' ) => self::language_name( isset( $l['language'] ) ? $l['language'] : '' ),
			__( 'SEO plugin', 'janiv-ai-weekly-seo-articles' )    => 'yoast' === $seo ? 'Yoast SEO' : ( 'rankmath' === $seo ? 'Rank Math' : __( 'None detected', 'janiv-ai-weekly-seo-articles' ) ),
		);
		echo '<dl class="wka-facts">';
		foreach ( $facts as $k => $v ) {
			echo '<div><dt>' . esc_html( $k ) . '</dt><dd>' . esc_html( $v ) . '</dd></div>';
		}
		echo '</dl><div class="wka-row">';
		echo self::form( 'check', '<button class="wka-btn wka-btn--ink" type="submit">' . esc_html__( 'Check subscription', 'janiv-ai-weekly-seo-articles' ) . '</button>', 'data-guard="1"' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built from escaped parts.
		echo self::form( 'retest', '<button class="wka-btn wka-btn--ghost" type="submit">' . esc_html__( 'Test connection', 'janiv-ai-weekly-seo-articles' ) . '</button>', 'data-guard="1"' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built from escaped parts.
		echo '</div></section>';
		self::articles_card();
		Weekly_Articles_Log::card();
		self::disconnect_card();
		echo '</div><div class="wka-col wka-col--side">';

		// Settings.
		$cats = wp_dropdown_categories(
			array(
				'name'              => 'category',
				'id'                => 'wka-cat',
				'class'             => 'wka-input',
				'selected'          => isset( $o['category'] ) ? (int) $o['category'] : 0,
				'show_option_none'  => __( 'Site default', 'janiv-ai-weekly-seo-articles' ),
				'option_none_value' => 0,
				'hide_empty'        => 0,
				'hierarchical'      => 1,
				'echo'              => 0,
			)
		);
		$users = wp_dropdown_users(
			array(
				'name'       => 'author',
				'id'         => 'wka-author',
				'class'      => 'wka-input',
				'selected'   => Weekly_Articles_Rest::author_id(),
				'capability' => array( 'publish_posts' ),
				'echo'       => 0,
			)
		);
		$current = ! empty( $l['language'] ) ? $l['language'] : 'he';
		$langs   = '<select name="language" id="wka-lang" class="wka-input">';
		foreach ( Weekly_Articles_Service::languages() as $code => $name ) {
			$langs .= '<option value="' . esc_attr( $code ) . '" lang="' . esc_attr( $code ) . '"' . selected( $current, $code, false ) . '>' . esc_html( $name ) . '</option>';
		}
		$langs .= '</select>';
		$auto_now = isset( $l['auto_publish'] ) ? (int) $l['auto_publish'] : 0;
		$autos    = '';
		foreach ( Weekly_Articles_Service::auto_publish_choices() as $h ) {
			$label = 0 === $h
				? __( 'Off: every article waits for my approval', 'janiv-ai-weekly-seo-articles' )
				/* translators: %d: number of hours. */
				: sprintf( __( '%d hours after the article is sent to me', 'janiv-ai-weekly-seo-articles' ), $h );
			$autos .= '<option value="' . esc_attr( $h ) . '"' . selected( $auto_now, $h, false ) . '>' . esc_html( $label ) . '</option>';
		}
		$multi  = Weekly_Articles_Rest::multilingual_plugin();
		$inner  = '<label class="wka-label" for="wka-lang">' . esc_html__( 'Article language', 'janiv-ai-weekly-seo-articles' ) . '</label>' . $langs
			. '<p class="wka-hint">' . esc_html__( 'New articles are written in this language. You can change it any time.', 'janiv-ai-weekly-seo-articles' )
			. ( $multi ? ' ' . sprintf(
				/* translators: %s: Polylang or WPML. */
				esc_html__( '%s detected: each article is assigned to its language automatically.', 'janiv-ai-weekly-seo-articles' ),
				esc_html( $multi )
			) : '' ) . '</p>'
			. '<label class="wka-label" for="wka-cat">' . esc_html__( 'Category', 'janiv-ai-weekly-seo-articles' ) . '</label>' . $cats
			. '<label class="wka-label" for="wka-author">' . esc_html__( 'Published as', 'janiv-ai-weekly-seo-articles' ) . '</label>' . $users
			. '<label class="wka-label" for="wka-auto">' . esc_html__( 'Publish automatically', 'janiv-ai-weekly-seo-articles' ) . '</label>'
			. '<select name="auto_publish" id="wka-auto" class="wka-input">' . $autos . '</select>'
			. '<p class="wka-hint">' . esc_html__( 'If you don’t approve, ask for changes or skip within this time, the article is published by itself. Your first article always waits for your approval, and a revised article waits for it too.', 'janiv-ai-weekly-seo-articles' ) . '</p>'
			. '<label class="wka-switch"><input type="checkbox" name="as_draft" value="1"' . checked( ! empty( $o['as_draft'] ), true, false ) . '><span class="wka-switch__ui" aria-hidden="true"></span>'
			. '<span>' . esc_html__( 'Save as draft instead of publishing right away', 'janiv-ai-weekly-seo-articles' ) . '</span></label>'
			. '<label class="wka-label" for="wka-ui">' . esc_html__( 'Plugin language', 'janiv-ai-weekly-seo-articles' ) . '</label>'
			. '<select name="ui_lang" id="wka-ui" class="wka-input">'
			. '<option value=""' . selected( self::ui_language(), '', false ) . '>' . esc_html__( 'Same as WordPress', 'janiv-ai-weekly-seo-articles' ) . '</option>'
			. '<option value="he" lang="he"' . selected( self::ui_language(), 'he', false ) . '>עברית</option>'
			. '<option value="en" lang="en"' . selected( self::ui_language(), 'en', false ) . '>English</option></select>'
			. '<p class="wka-hint">' . esc_html__( 'The language of this screen only. Articles are written in the article language above.', 'janiv-ai-weekly-seo-articles' ) . '</p>'
			. '<button type="submit" class="wka-btn wka-btn--acc">' . esc_html__( 'Save settings', 'janiv-ai-weekly-seo-articles' ) . '</button>';
		echo '<section class="wka-card"><h3 class="wka-h3">' . esc_html__( 'Publishing settings', 'janiv-ai-weekly-seo-articles' ) . '</h3>';
		echo self::form( 'save', $inner, 'class="wka-form"' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built from escaped parts and core dropdowns.
		echo '</section>';

		echo '</div></div>';
	}

	/**
	 * How each article status is shown: label, chip style, and a short explanation.
	 *
	 * @return array<string,array{0:string,1:string,2:string}>
	 */
	private static function statuses() {
		return array(
			'pending'     => array( __( 'Waiting for your approval', 'janiv-ai-weekly-seo-articles' ), 'acc', __( 'Read it and approve, or ask for changes.', 'janiv-ai-weekly-seo-articles' ) ),
			'revising'    => array( __( 'Being revised', 'janiv-ai-weekly-seo-articles' ), 'warn', __( 'A new version will reach your inbox in a few minutes.', 'janiv-ai-weekly-seo-articles' ) ),
			'publishing'  => array( __( 'Publishing now', 'janiv-ai-weekly-seo-articles' ), 'warn', '' ),
			'published'   => array( __( 'Published', 'janiv-ai-weekly-seo-articles' ), 'ok', '' ),
			'approved'    => array( __( 'Approved', 'janiv-ai-weekly-seo-articles' ), 'ok', '' ),
			'failed'      => array( __( 'Publishing failed', 'janiv-ai-weekly-seo-articles' ), 'err', __( 'Check the connection, then approve again from the same link.', 'janiv-ai-weekly-seo-articles' ) ),
			'needs_human' => array( __( 'We’re checking it', 'janiv-ai-weekly-seo-articles' ), 'warn', __( 'Our team is looking into it and will get back to you.', 'janiv-ai-weekly-seo-articles' ) ),
			'skipped'     => array( __( 'Skipped', 'janiv-ai-weekly-seo-articles' ), 'muted', '' ),
			'expired'     => array( __( 'Replaced by a newer article', 'janiv-ai-weekly-seo-articles' ), 'muted', '' ),
		);
	}

	/**
	 * The account's articles: what is waiting for approval, what was published, and so on.
	 */
	private static function articles_card() {
		$data = Weekly_Articles_Service::articles();
		$all  = self::statuses();

		$refresh = self::form( 'refresh', '<button type="submit" class="wka-btn wka-btn--ghost wka-btn--sm">' . esc_html__( 'Refresh', 'janiv-ai-weekly-seo-articles' ) . '</button>', 'data-guard="1"' );
		echo '<section class="wka-card wka-articles"><div class="wka-cardhead"><h3 class="wka-h3">' . esc_html__( 'Your articles', 'janiv-ai-weekly-seo-articles' ) . '</h3>'
			. $refresh . '</div>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built from escaped parts.

		if ( null === $data ) {
			echo '<p class="wka-empty">' . esc_html__( 'The article list could not be loaded from weekly-articles.com right now. Try “Refresh” in a minute.', 'janiv-ai-weekly-seo-articles' ) . '</p></section>';
			return;
		}
		$list = $data['articles'];
		if ( ! $list ) {
			echo '<p class="wka-empty">' . esc_html__( 'No articles yet. Your next article will appear here as soon as it is sent to you for approval.', 'janiv-ai-weekly-seo-articles' ) . '</p></section>';
			return;
		}

		// Summary.
		$c       = $data['counts'];
		$summary = array(
			array( $c['pending'], __( 'Waiting for you', 'janiv-ai-weekly-seo-articles' ), 'acc' ),
			array( $c['published'], __( 'Published', 'janiv-ai-weekly-seo-articles' ), 'ok' ),
			array( $c['revising'], __( 'Being revised', 'janiv-ai-weekly-seo-articles' ), 'warn' ),
			array( $c['attention'], __( 'Need attention', 'janiv-ai-weekly-seo-articles' ), 'err' ),
			array( $c['skipped'], __( 'Skipped', 'janiv-ai-weekly-seo-articles' ), 'muted' ),
		);
		echo '<div class="wka-stats">';
		foreach ( $summary as $i => $row ) {
			if ( $i > 1 && ! $row[0] ) {
				continue;
			}
			echo '<div class="wka-stat wka-stat--' . esc_attr( $row[2] ) . '"><b>' . esc_html( number_format_i18n( $row[0] ) ) . '</b><span>' . esc_html( $row[1] ) . '</span></div>';
		}
		echo '</div>';

		// Posts on this site, by article id, to link to them directly.
		$ids   = wp_list_pluck( $list, 'id' );
		$local = array();
		$found = get_posts(
			array(
				'post_type'   => 'post',
				'post_status' => array( 'publish', 'draft', 'future', 'pending', 'private' ),
				'numberposts' => count( $ids ),
				// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- small admin list.
				'meta_query'  => array(
					array(
						'key'     => Weekly_Articles_Rest::META,
						'value'   => array_map( 'strval', $ids ),
						'compare' => 'IN',
					),
				),
			)
		);
		foreach ( $found as $p ) {
			$local[ (string) get_post_meta( $p->ID, Weekly_Articles_Rest::META, true ) ] = $p;
		}

		echo '<ul class="wka-arts">';
		foreach ( $list as $a ) {
			$st    = isset( $all[ $a['status'] ] ) ? $all[ $a['status'] ] : array( $a['status'], 'muted', '' );
			$post  = isset( $local[ (string) $a['id'] ] ) ? $local[ (string) $a['id'] ] : null;
			$title = '' !== $a['title'] ? $a['title'] : __( '(untitled)', 'janiv-ai-weekly-seo-articles' );
			$when  = $a['published_at'] ? $a['published_at'] : $a['created_at'];

			$action = '';
			if ( $a['review_url'] ) {
				$label  = 'failed' === $a['status'] ? __( 'Open and approve again', 'janiv-ai-weekly-seo-articles' ) : __( 'Review and approve', 'janiv-ai-weekly-seo-articles' );
				$action = '<a class="wka-btn wka-btn--acc wka-btn--sm" href="' . esc_url( $a['review_url'] ) . '" target="_blank" rel="noopener">' . esc_html( $label ) . '</a>';
			} elseif ( $post && 'publish' === $post->post_status ) {
				$action = '<a class="wka-btn wka-btn--ghost wka-btn--sm" href="' . esc_url( get_permalink( $post ) ) . '" target="_blank" rel="noopener">' . esc_html__( 'View post', 'janiv-ai-weekly-seo-articles' ) . '</a>';
			} elseif ( $post ) {
				$action = '<a class="wka-btn wka-btn--ghost wka-btn--sm" href="' . esc_url( get_edit_post_link( $post->ID ) ) . '">' . esc_html__( 'Edit draft', 'janiv-ai-weekly-seo-articles' ) . '</a>';
			} elseif ( $a['post_url'] ) {
				$action = '<a class="wka-btn wka-btn--ghost wka-btn--sm" href="' . esc_url( $a['post_url'] ) . '" target="_blank" rel="noopener">' . esc_html__( 'View post', 'janiv-ai-weekly-seo-articles' ) . '</a>';
			}

			$lang = isset( Weekly_Articles_Service::languages()[ $a['language'] ] ) ? $a['language'] : '';
			echo '<li class="wka-art wka-art--' . esc_attr( $st[1] ) . '"><div class="wka-art__main">'
				. '<span class="wka-tag wka-tag--' . esc_attr( $st[1] ) . '">' . esc_html( $st[0] ) . '</span>'
				. '<span class="wka-art__title"' . ( $lang ? ' lang="' . esc_attr( $lang ) . '" dir="auto"' : '' ) . '>' . esc_html( $title ) . '</span>'
				. '<span class="wka-meta">' . esc_html( self::when( $when ) )
				. ( $post && 'publish' !== $post->post_status ? ' · ' . esc_html__( 'Saved as a draft on this site', 'janiv-ai-weekly-seo-articles' ) : '' )
				. ( 'pending' === $a['status'] && ! empty( $a['auto_at'] ) ? ' · <b>' . esc_html(
					sprintf(
						/* translators: %s: date and time. */
						__( 'Publishes automatically on %s', 'janiv-ai-weekly-seo-articles' ),
						self::when( $a['auto_at'] )
					)
				) . '</b>' : ( $st[2] ? ' · ' . esc_html( $st[2] ) : '' ) ) . '</span>'
				. '</div>' . ( $action ? '<div class="wka-art__act">' . $action . '</div>' : '' ) . '</li>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- $action is built from escaped parts.
		}
		echo '</ul><p class="wka-small">' . esc_html(
			sprintf(
				/* translators: %s: time of the last update. */
				__( 'Updated %s.', 'janiv-ai-weekly-seo-articles' ),
				self::when( $data['fetched_at'] )
			)
		) . '</p></section>';
	}

	/**
	 * Disconnect card.
	 */
	private static function disconnect_card() {
		echo '<section class="wka-card wka-danger"><div><h3 class="wka-h3">' . esc_html__( 'Disconnect', 'janiv-ai-weekly-seo-articles' ) . '</h3>'
			. '<p class="wka-small">' . esc_html__( 'After disconnecting, approved articles won’t be published on this site.', 'janiv-ai-weekly-seo-articles' ) . '</p></div>';
		echo self::form( 'disconnect', '<button type="submit" class="wka-btn wka-btn--danger">' . esc_html__( 'Disconnect site', 'janiv-ai-weekly-seo-articles' ) . '</button>', 'data-confirm="1"' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built from escaped parts.
		echo '</section>';

	}
}
