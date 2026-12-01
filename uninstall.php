<?php
/**
 * Removes the plugin's data and tells the service the site is gone.
 *
 * @package WeeklyArticles
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

$weekly_articles_opts = get_option( 'weekly_articles_settings', array() );
if ( is_array( $weekly_articles_opts ) && ! empty( $weekly_articles_opts['api_key'] ) && ! empty( $weekly_articles_opts['secret'] ) ) {
	$weekly_articles_api = defined( 'WEEKLY_ARTICLES_API' ) ? WEEKLY_ARTICLES_API : 'https://api.weekly-articles.com/api/plugin';
	// First tell support the plugin was removed (while the site's secret is still valid), then disconnect.
	wp_remote_post(
		add_query_arg( 'op', 'log', $weekly_articles_api ),
		array(
			'timeout'  => 5,
			'headers'  => array( 'Content-Type' => 'application/json' ),
			'body'     => wp_json_encode(
				array(
					'code'    => $weekly_articles_opts['api_key'],
					'secret'  => $weekly_articles_opts['secret'],
					'level'   => 'warning',
					'event'   => 'plugin_uninstalled',
					'message' => 'The plugin was deleted from this site.',
				)
			),
		)
	);
	wp_remote_post(
		add_query_arg( 'op', 'disconnect', $weekly_articles_api ),
		array(
			'timeout'  => 8,
			'blocking' => false,
			'headers'  => array( 'Content-Type' => 'application/json' ),
			'body'     => wp_json_encode(
				array(
					'code'   => $weekly_articles_opts['api_key'],
					'secret' => $weekly_articles_opts['secret'],
				)
			),
		)
	);
}

delete_option( 'weekly_articles_settings' );
delete_option( 'weekly_articles_license' );
delete_option( 'weekly_articles_log' );
delete_transient( 'weekly_articles_list' );
delete_metadata( 'user', 0, 'weekly_articles_ui_lang', '', true );
delete_transient( 'weekly_articles_results' );
delete_post_meta_by_key( '_weekly_articles_visits' );
wp_clear_scheduled_hook( 'weekly_articles_daily_check' );
wp_clear_scheduled_hook( 'weekly_articles_retest' );
