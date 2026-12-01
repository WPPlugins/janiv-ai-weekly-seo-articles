<?php
/**
 * Plugin Name:       Janiv AI – Weekly SEO Articles
 * Description:       Connects your site to the Weekly Articles service: every article you approve is published here automatically, with a featured image and SEO fields. No application password needed.
 * Version:           1.1.1
 * Requires at least: 5.8
 * Requires PHP:      7.4
 * Author:            Weekly Articles
 * Author URI:        https://www.weekly-articles.com/
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       janiv-ai-weekly-seo-articles
 * Domain Path:       /languages
 *
 * @package JanivAiWeeklySeoArticles
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'WEEKLY_ARTICLES_VERSION', '1.1.1' );
define( 'WEEKLY_ARTICLES_FILE', __FILE__ );
define( 'WEEKLY_ARTICLES_DIR', plugin_dir_path( __FILE__ ) );
define( 'WEEKLY_ARTICLES_URL', plugin_dir_url( __FILE__ ) );

// The service endpoint. Can be overridden in wp-config.php for testing.
if ( ! defined( 'WEEKLY_ARTICLES_API' ) ) {
	define( 'WEEKLY_ARTICLES_API', 'https://api.weekly-articles.com/api/plugin' );
}

require_once WEEKLY_ARTICLES_DIR . 'includes/class-weekly-articles-service.php';
require_once WEEKLY_ARTICLES_DIR . 'includes/class-weekly-articles-rest.php';
require_once WEEKLY_ARTICLES_DIR . 'includes/class-weekly-articles-admin.php';
require_once WEEKLY_ARTICLES_DIR . 'includes/class-weekly-articles-results.php';
require_once WEEKLY_ARTICLES_DIR . 'includes/class-weekly-articles-log.php';

/**
 * Loads the bundled translations (Hebrew ships with the plugin).
 */
function weekly_articles_load_textdomain() {
	// The plugin screen can be shown in a language other than the user's WordPress language (setting in the plugin).
	$ui = is_admin() ? Weekly_Articles_Admin::ui_language() : '';
	if ( 'en' === $ui ) {
		// English is the source language: skip every translation of this plugin, including language packs.
		unload_textdomain( 'janiv-ai-weekly-seo-articles' );
		add_filter(
			'override_load_textdomain',
			static function ( $override, $domain ) {
				return 'janiv-ai-weekly-seo-articles' === $domain ? true : $override;
			},
			10,
			2
		);
		return;
	}
	if ( 'he' === $ui ) {
		load_textdomain( 'janiv-ai-weekly-seo-articles', WEEKLY_ARTICLES_DIR . 'languages/janiv-ai-weekly-seo-articles-he_IL.mo', 'he_IL' );
		return;
	}
	// phpcs:ignore PluginCheck.CodeAnalysis.DiscouragedFunctions.load_plugin_textdomainFound -- the Hebrew translation is bundled so it works before translate.wordpress.org has it.
	load_plugin_textdomain( 'janiv-ai-weekly-seo-articles', false, dirname( plugin_basename( __FILE__ ) ) . '/languages' );
}
add_action( 'init', 'weekly_articles_load_textdomain' );

Weekly_Articles_Rest::init();
Weekly_Articles_Admin::init();
Weekly_Articles_Results::init();
Weekly_Articles_Log::init();
add_action( Weekly_Articles_Service::CRON, array( 'Weekly_Articles_Service', 'refresh_license' ) );
add_action( Weekly_Articles_Service::RETEST, array( 'Weekly_Articles_Service', 'retest_quietly' ) );

register_activation_hook( __FILE__, array( 'Weekly_Articles_Service', 'activate' ) );
register_deactivation_hook( __FILE__, array( 'Weekly_Articles_Service', 'deactivate' ) );
