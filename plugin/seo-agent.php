<?php
/**
 * Plugin Name:       GetSEOAgent — AI Bulk SEO Chat
 * Plugin URI:        https://getseoagent.app
 * Description:       Bulk SEO rewrites through chat. Sample-and-extrapolate UX over RankMath/Yoast/AIOSEO/SEOPress.
 * Version:           1.4.1
 * Requires at least: 6.4
 * Requires PHP:      8.1
 * Author:            SEO-FRIENDLY
 * Author URI:        https://www.seo-friendly.org
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       getseoagent
 * Domain Path:       /languages
 */

declare(strict_types=1);

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// Bump on any schema change; plugins_loaded compares against the stored
// `seoagent_db_version` option and re-runs dbDelta when they differ.
define( 'SEO_AGENT_VERSION', '1.4.1' );
define( 'SEO_AGENT_FILE', __FILE__ );
define( 'SEO_AGENT_DIR', plugin_dir_path( __FILE__ ) );
define( 'SEO_AGENT_URL', plugin_dir_url( __FILE__ ) );

require_once SEO_AGENT_DIR . 'includes/class-options.php';
require_once SEO_AGENT_DIR . 'includes/class-site-brief.php';
require_once SEO_AGENT_DIR . 'includes/class-style-presets.php';
require_once SEO_AGENT_DIR . 'includes/class-onboarding.php';
require_once SEO_AGENT_DIR . 'includes/class-prompt-library.php';
require_once SEO_AGENT_DIR . 'includes/class-post-brief.php';
require_once SEO_AGENT_DIR . 'includes/class-alt-settings.php';
require_once SEO_AGENT_DIR . 'includes/class-media-alt.php';
require_once SEO_AGENT_DIR . 'includes/class-settings.php';
require_once SEO_AGENT_DIR . 'includes/class-license.php';
require_once SEO_AGENT_DIR . 'includes/class-jwt-verifier.php';
require_once SEO_AGENT_DIR . 'includes/class-admin-page.php';
require_once SEO_AGENT_DIR . 'includes/class-subscription-page.php';
require_once SEO_AGENT_DIR . 'includes/class-rest-controller.php';
require_once SEO_AGENT_DIR . 'includes/class-history-store.php';
require_once SEO_AGENT_DIR . 'includes/history/interface-history-reverter.php';
require_once SEO_AGENT_DIR . 'includes/history/class-post-reverter.php';
require_once SEO_AGENT_DIR . 'includes/history/class-attachment-alt-reverter.php';
require_once SEO_AGENT_DIR . 'includes/history/class-speed-directive-reverter.php';
require_once SEO_AGENT_DIR . 'includes/history/class-hreflang-fix-reverter.php';
require_once SEO_AGENT_DIR . 'includes/history/class-image-fixes-reverter.php';
require_once SEO_AGENT_DIR . 'includes/history/class-history-reverter-registry.php';
require_once SEO_AGENT_DIR . 'includes/class-jobs-store.php';
require_once SEO_AGENT_DIR . 'includes/class-backend-client.php';
require_once SEO_AGENT_DIR . 'includes/class-template-detector.php';
require_once SEO_AGENT_DIR . 'includes/class-url-status-checker.php';
require_once SEO_AGENT_DIR . 'includes/redirects/interface-redirect-source.php';
require_once SEO_AGENT_DIR . 'includes/redirects/class-redirect-rule.php';
require_once SEO_AGENT_DIR . 'includes/redirects/class-redirection-source.php';
require_once SEO_AGENT_DIR . 'includes/redirects/class-rank-math-redirect-source.php';
require_once SEO_AGENT_DIR . 'includes/redirects/class-aioseo-redirect-source.php';
require_once SEO_AGENT_DIR . 'includes/redirects/class-htaccess-redirect-source.php';
require_once SEO_AGENT_DIR . 'includes/redirects/class-redirect-source-factory.php';
require_once SEO_AGENT_DIR . 'includes/redirects/class-redirect-graph.php';
require_once SEO_AGENT_DIR . 'includes/redirects/class-redirect-graph-builder.php';
require_once SEO_AGENT_DIR . 'includes/redirects/interface-redirect-sink.php';
require_once SEO_AGENT_DIR . 'includes/redirects/class-redirection-sink.php';
require_once SEO_AGENT_DIR . 'includes/redirects/class-rank-math-sink.php';
require_once SEO_AGENT_DIR . 'includes/redirects/class-aioseo-sink.php';
require_once SEO_AGENT_DIR . 'includes/redirects/class-redirect-sink-factory.php';
require_once SEO_AGENT_DIR . 'includes/redirects/class-redirect-chain-preview.php';
require_once SEO_AGENT_DIR . 'includes/redirects/class-redirect-audit.php';
require_once SEO_AGENT_DIR . 'includes/redirects/class-redirect-auditor.php';
require_once SEO_AGENT_DIR . 'includes/redirects/class-redirect-collapse-applier.php';
require_once SEO_AGENT_DIR . 'includes/redirects/class-redirect-collapse-reverter.php';
require_once SEO_AGENT_DIR . 'includes/menus/class-menu-item-issue.php';
require_once SEO_AGENT_DIR . 'includes/menus/class-menu-audit.php';
require_once SEO_AGENT_DIR . 'includes/menus/interface-menu-item-sink.php';
require_once SEO_AGENT_DIR . 'includes/menus/class-nav-menu-item-sink.php';
require_once SEO_AGENT_DIR . 'includes/menus/class-menu-auditor.php';
require_once SEO_AGENT_DIR . 'includes/menus/class-menu-repair-applier.php';
require_once SEO_AGENT_DIR . 'includes/menus/class-menu-repair-reverter.php';
require_once SEO_AGENT_DIR . 'includes/links/interface-link-sink.php';
require_once SEO_AGENT_DIR . 'includes/links/class-link-issue.php';
require_once SEO_AGENT_DIR . 'includes/links/class-link-audit.php';
require_once SEO_AGENT_DIR . 'includes/links/class-link-extractor.php';
require_once SEO_AGENT_DIR . 'includes/links/class-link-classifier.php';
require_once SEO_AGENT_DIR . 'includes/links/class-link-auditor.php';
require_once SEO_AGENT_DIR . 'includes/links/class-post-content-sink.php';
require_once SEO_AGENT_DIR . 'includes/links/class-link-repair-applier.php';
require_once SEO_AGENT_DIR . 'includes/links/class-link-repair-reverter.php';
require_once SEO_AGENT_DIR . 'includes/hreflang/class-hreflang-tag.php';
require_once SEO_AGENT_DIR . 'includes/hreflang/class-hreflang-cluster.php';
require_once SEO_AGENT_DIR . 'includes/hreflang/class-hreflang-issue.php';
require_once SEO_AGENT_DIR . 'includes/hreflang/class-hreflang-audit.php';
require_once SEO_AGENT_DIR . 'includes/hreflang/class-bcp47-validator.php';
require_once SEO_AGENT_DIR . 'includes/hreflang/class-head-fetcher.php';
require_once SEO_AGENT_DIR . 'includes/hreflang/class-hreflang-extractor.php';
require_once SEO_AGENT_DIR . 'includes/hreflang/class-hreflang-classifier.php';
require_once SEO_AGENT_DIR . 'includes/hreflang/class-hreflang-auditor.php';
require_once SEO_AGENT_DIR . 'includes/hreflang/class-hreflang-fix-store.php';
require_once SEO_AGENT_DIR . 'includes/hreflang/class-hreflang-repair-planner.php';
require_once SEO_AGENT_DIR . 'includes/hreflang/class-hreflang-fixes-writer.php';
require_once SEO_AGENT_DIR . 'includes/hreflang/class-hreflang-directives.php';
require_once SEO_AGENT_DIR . 'includes/schema/class-schema-coverage-dto.php';
require_once SEO_AGENT_DIR . 'includes/schema/class-schema-coverage-scanner.php';
require_once SEO_AGENT_DIR . 'includes/schema/class-schema-writer.php';
require_once SEO_AGENT_DIR . 'includes/schema/class-schema-reverter.php';
require_once SEO_AGENT_DIR . 'includes/schema/class-schema-required-fields.php';
require_once SEO_AGENT_DIR . 'includes/schema/class-wp-post-facts.php';
require_once SEO_AGENT_DIR . 'includes/schema/class-schema-repair-planner.php';
require_once SEO_AGENT_DIR . 'includes/schema/class-schema-auditor.php';
require_once SEO_AGENT_DIR . 'includes/speed/class-speed-directive-store.php';
require_once SEO_AGENT_DIR . 'includes/speed/class-speed-fixes-writer.php';
require_once SEO_AGENT_DIR . 'includes/speed/class-speed-directives.php';
require_once SEO_AGENT_DIR . 'includes/speed/class-image-fixes-writer.php';
require_once SEO_AGENT_DIR . 'includes/class-optimizer-detector.php';
require_once SEO_AGENT_DIR . 'includes/class-multi-seo-notice.php';
require_once SEO_AGENT_DIR . 'includes/adapters/interface-seo-fields-adapter.php';
require_once SEO_AGENT_DIR . 'includes/adapters/interface-seo-schema-adapter.php';

foreach ( glob( SEO_AGENT_DIR . 'includes/adapters/interface-*.php' ) as $seoagent_file ) {
	require_once $seoagent_file;
}
foreach ( glob( SEO_AGENT_DIR . 'includes/adapters/class-*.php' ) as $seoagent_file ) {
	require_once $seoagent_file;
}

/**
 * Idempotent schema migrations. dbDelta diffs the live schema against the DDL
 * and adds missing columns/indexes — safe to call repeatedly on plugins_loaded
 * when the version option mismatches SEO_AGENT_VERSION.
 */
function seoagent_run_db_migrations(): void {
	global $wpdb;
	require_once ABSPATH . 'wp-admin/includes/upgrade.php';
	$charset_collate = $wpdb->get_charset_collate();

	// dbDelta is picky:
	//  • PRIMARY KEY must be on its own line, not inline-declared on the column.
	//  • Every INDEX/KEY must be named. Anonymous indexes parse-fail, leaving
	//    behind "Incorrect index name ''" rows in WordPress's debug log on
	//    every plugins_loaded upgrade tick.
	//  • Each KEY clause must be on its own line.
	$history_table = $wpdb->prefix . 'seoagent_history';
	$history_sql   = "CREATE TABLE {$history_table} (
        id              BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
        post_id         BIGINT UNSIGNED NOT NULL,
        target_type     VARCHAR(32)     NOT NULL DEFAULT 'post',
        target_key      VARCHAR(255)    NULL,
        job_id          VARCHAR(36)     NOT NULL,
        field           VARCHAR(64)     NOT NULL,
        before_value    LONGTEXT        NULL,
        after_value     LONGTEXT        NULL,
        status          VARCHAR(32)     NOT NULL,
        reason          TEXT            NULL,
        user_id         BIGINT UNSIGNED NULL,
        created_at      DATETIME        DEFAULT CURRENT_TIMESTAMP,
        rolled_back_at  DATETIME        NULL,
        PRIMARY KEY  (id),
        KEY idx_post_created (post_id, created_at),
        KEY idx_job (job_id),
        KEY idx_target (target_type, target_key, created_at)
    ) ENGINE=InnoDB {$charset_collate};";
	dbDelta( $history_sql );

	// Plan 4-B: + current_post_id, current_post_title — populated by job-runner
	// so polling consumers can render "current: <title>" without SSE.
	$jobs_table = $wpdb->prefix . 'seoagent_jobs';
	$jobs_sql   = "CREATE TABLE {$jobs_table} (
        id                   VARCHAR(36)  NOT NULL,
        user_id              BIGINT       NOT NULL DEFAULT 0,
        tool_name            VARCHAR(64)  NOT NULL,
        status               VARCHAR(32)  NOT NULL,
        total                INT          NOT NULL,
        done                 INT          NOT NULL DEFAULT 0,
        failed_count         INT          NOT NULL DEFAULT 0,
        style_hints          TEXT         NULL,
        params_json          LONGTEXT     NULL,
        started_at           DATETIME     NOT NULL,
        finished_at          DATETIME     NULL,
        cancel_requested_at  DATETIME     NULL,
        last_progress_at     DATETIME     NULL,
        current_post_id      BIGINT UNSIGNED NULL,
        current_post_title   VARCHAR(255) NULL,
        PRIMARY KEY  (id),
        KEY idx_user_status (user_id, status),
        KEY idx_started (started_at)
    ) ENGINE=InnoDB {$charset_collate};";
	dbDelta( $jobs_sql );
}

register_activation_hook( __FILE__, 'seoagent_run_db_migrations' );

add_action(
	'plugins_loaded',
	static function (): void {
		// Idempotent migration check: if the stored db_version doesn't match the
		// plugin constant, run migrations and bump the option. dbDelta is a no-op
		// when the live schema already matches.
		if ( get_option( \SeoAgent\Options::DB_VERSION ) !== SEO_AGENT_VERSION ) {
			seoagent_run_db_migrations();
			update_option( \SeoAgent\Options::DB_VERSION, SEO_AGENT_VERSION, false );
		}

		\SeoAgent\Settings::init();
		\SeoAgent\Admin_Page::init();
		\SeoAgent\Subscription_Page::init();
		\SeoAgent\REST_Controller::init();

		// Front-end speed directives: emit stored head links, add script defer,
		// dequeue scripts/styles, and toggle core flags. Front end only.
		if ( ! is_admin() ) {
			\SeoAgent\Speed\Speed_Directives::register();
			\SeoAgent\Hreflang\Hreflang_Directives::register();
		}

		if ( is_admin() ) {
			add_action( 'admin_notices', array( \SeoAgent\Multi_Seo_Notice::class, 'maybe_print' ) );
		}
	}
);

// Schema render wiring: Fallback emits its own <script type="application/ld+json">
// via wp_head; Yoast appends our stored nodes to its @graph via the
// wpseo_schema_graph filter (the final plain-array graph — NOT
// wpseo_schema_graph_pieces, which expects Abstract_Schema_Piece objects and
// fatals on plain arrays). RankMath reads our post-meta writes natively at render
// time, so it needs no wiring. AIOSEO and SEOPress do not render our writes on the
// free tier (custom-graph / manual-schema render is Pro-only), so
// effective_schema_provider() routes them to the Fallback adapter here. Runs once
// `wp` fires so we know the active SEO plugin.
add_action(
	'wp',
	static function (): void {
		if ( is_admin() ) {
			return;
		}
		$detected = \SeoAgent\Adapters\Adapter_Factory::detect();
		$primary  = \SeoAgent\Adapters\Adapter_Factory::make_schema(
			\SeoAgent\Adapters\Adapter_Factory::effective_schema_provider( $detected )
		);

		if ( $primary instanceof \SeoAgent\Adapters\Fallback_Schema_Adapter ) {
			add_action(
				'wp_head',
				static function () use ( $primary ): void {
					$id = get_the_ID();
					if ( is_int( $id ) && $id > 0 ) {
						$primary->render_for_post( $id );
					}
				},
				10
			);
		}

		if ( $primary instanceof \SeoAgent\Adapters\Yoast_Schema_Adapter ) {
			add_filter(
				'wpseo_schema_graph',
				static function ( array $graph, $context ) use ( $primary ): array {
					$post_id = is_object( $context ) && isset( $context->id ) ? (int) $context->id : (int) get_the_ID();
					return $primary->filter_graph( $graph, $post_id );
				},
				10,
				2
			);
		}
	},
	5
);
