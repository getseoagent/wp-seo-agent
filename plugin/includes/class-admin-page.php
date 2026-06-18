<?php
declare(strict_types=1);

namespace SeoAgent;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Admin_Page {

	public const SLUG = 'getseoagent';

	public static function init(): void {
		add_action( 'admin_menu', array( self::class, 'register_menu' ) );
		add_action( 'admin_enqueue_scripts', array( self::class, 'enqueue_assets' ) );
		add_action( 'admin_post_seo_agent_save_api_key', array( self::class, 'handle_save_api_key' ) );
		add_action( 'admin_post_seoagent_save_site_brief', array( self::class, 'handle_save_site_brief' ) );
		add_action( 'admin_post_seoagent_save_alt_settings', array( self::class, 'handle_save_alt_settings' ) );
		add_action( 'admin_post_seoagent_dismiss_onboarding', array( self::class, 'handle_dismiss_onboarding' ) );
	}

	public static function register_menu(): void {
		add_menu_page(
			__( 'GetSEOAgent — AI Bulk SEO Chat', 'getseoagent' ),
			__( 'SEO Agent', 'getseoagent' ),
			'manage_options',
			self::SLUG,
			array( self::class, 'render' ),
			'dashicons-format-chat',
			58
		);
	}

	public static function enqueue_assets( string $hook ): void {
		if ( $hook !== 'toplevel_page_' . self::SLUG ) {
			return;
		}

		// Diagnose-button JS is independent of the Vite bundle; enqueue it
		// before the manifest reads so a missing/broken manifest doesn't
		// break the support-diagnostic affordance.
		wp_enqueue_script(
			'seoagent-diagnose',
			SEO_AGENT_URL . 'assets/admin/diagnose.js',
			array(),
			SEO_AGENT_VERSION,
			true
		);
		wp_localize_script(
			'seoagent-diagnose',
			'seoAgentDiagnose',
			array(
				'diagnoseUrl'   => esc_url_raw( rest_url( 'seoagent/v1/diagnose' ) ),
				'diagnoseNonce' => wp_create_nonce( 'wp_rest' ),
				'runningMsg'    => __( 'Running diagnose…', 'getseoagent' ),
				'failMsg'       => __( 'Diagnose failed:', 'getseoagent' ),
				'copyMsg'       => __( 'Copy report for support', 'getseoagent' ),
				'copiedMsg'     => __( 'Copied!', 'getseoagent' ),
			)
		);

		// build-wporg-zip.sh promotes Vite's manifest.json out of the hidden
		// .vite/ directory so the shipping ZIP has no dot-prefixed dirs;
		// dev builds (Vite's normal output) still write to .vite/manifest.json.
		// Check both — production-ZIP wins if both exist.
		$manifest_path = SEO_AGENT_DIR . 'assets/dist/manifest.json';
		if ( ! file_exists( $manifest_path ) ) {
			$manifest_path = SEO_AGENT_DIR . 'assets/dist/.vite/manifest.json';
		}
		if ( ! file_exists( $manifest_path ) ) {
			return;
		}
		// Local Vite-build manifest read; not a remote URL fetch.
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
		$manifest = json_decode( (string) file_get_contents( $manifest_path ), true );
		if ( ! is_array( $manifest ) || ! isset( $manifest['index.html'] ) ) {
			return;
		}
		$entry = $manifest['index.html'];

		if ( isset( $entry['file'] ) ) {
			wp_enqueue_script(
				'seo-agent-app',
				SEO_AGENT_URL . 'assets/dist/' . $entry['file'],
				array( 'wp-i18n' ),
				SEO_AGENT_VERSION,
				true
			);
			// Bind translations to the script handle. WP looks up
			// languages/seo-agent-{locale}-{md5-of-script-path}.json — but
			// we ship locale-only files (seo-agent-{locale}.json) and let WP's
			// fallback machinery find them via the Domain Path: /languages
			// header. This is the standard pattern for plugin-app translations.
			wp_set_script_translations( 'seo-agent-app', 'getseoagent', SEO_AGENT_DIR . 'languages' );

			wp_add_inline_script(
				'seo-agent-app',
				'window.SEO_AGENT = ' . wp_json_encode(
					array(
						'restUrl' => esc_url_raw( rest_url( 'seoagent/v1' ) ),
						'nonce'   => wp_create_nonce( 'wp_rest' ),
						'hasKey'  => Settings::get_api_key() !== null,
					)
				) . ';',
				'before'
			);
		}
		foreach ( $entry['css'] ?? array() as $css ) {
			wp_enqueue_style(
				'seo-agent-app-' . md5( $css ),
				SEO_AGENT_URL . 'assets/dist/' . $css,
				array(),
				SEO_AGENT_VERSION
			);
		}
	}

	public static function render(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Insufficient permissions.', 'getseoagent' ) );
		}
		$key_set     = Settings::get_api_key() !== null;
		$action      = esc_url( admin_url( 'admin-post.php' ) );
		$nonce       = wp_create_nonce( 'seo_agent_save_api_key' );
		$placeholder = $key_set ? __( '••••••• (set)', 'getseoagent' ) : 'sk-ant-...';
		?>
		<div class="wrap">
			<?php
			if ( '1' !== (string) get_option( Options::ONBOARDING_DISMISSED, '' ) ) {
				$onb_dismiss = wp_nonce_url(
					admin_url( 'admin-post.php?action=seoagent_dismiss_onboarding' ),
					'seo_agent_dismiss_onboarding'
				);
				echo Onboarding::render_panel( self::onboarding_status(), $onb_dismiss ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- panel HTML is internally escaped
			}
			?>
			<h1><?php echo esc_html__( 'GetSEOAgent — AI Bulk SEO Chat', 'getseoagent' ); ?></h1>

			<h2><?php echo esc_html__( 'Settings', 'getseoagent' ); ?></h2>
			<form method="post" action="<?php echo esc_url( $action ); ?>">
				<input type="hidden" name="action" value="seo_agent_save_api_key">
				<input type="hidden" name="_wpnonce" value="<?php echo esc_attr( $nonce ); ?>">
				<p>
					<label for="seo_agent_api_key"><?php echo esc_html__( 'Anthropic API key', 'getseoagent' ); ?></label><br>
					<input type="password" id="seo_agent_api_key" name="api_key"
							value="" placeholder="<?php echo esc_attr( $placeholder ); ?>"
							class="regular-text">
				</p>
				<p><button type="submit" class="button button-primary"><?php echo esc_html__( 'Save', 'getseoagent' ); ?></button></p>
			</form>

			<h2 id="seoagent-site-brief"><?php echo esc_html__( 'Site Brief', 'getseoagent' ); ?></h2>
			<p style="color:#646970;font-size:13px;">
				<?php echo esc_html__( 'Site-level context the agent applies to every rewrite — niche, audience, voice, and words to prefer or avoid. All fields optional.', 'getseoagent' ); ?>
			</p>
			<?php if ( isset( $_GET['brief_toobig'] ) ) : // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- display-only flag from our own post-save redirect, no state change ?>
				<div class="notice notice-error"><p><?php echo esc_html__( 'Site Brief not saved — it exceeds the size limit. Shorten your terms or notes and try again.', 'getseoagent' ); ?></p></div>
			<?php elseif ( isset( $_GET['brief_saved'] ) ) : // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- display-only flag from our own post-save redirect, no state change ?>
				<div class="notice notice-success is-dismissible"><p><?php echo esc_html__( 'Site Brief saved.', 'getseoagent' ); ?></p></div>
			<?php endif; ?>
			<?php
			$brief       = Site_Brief::get();
			$brief_nonce = wp_create_nonce( 'seoagent_save_site_brief' );
			$lines       = static fn( string $k ) => isset( $brief[ $k ] ) && is_array( $brief[ $k ] ) ? implode( "\n", $brief[ $k ] ) : '';
			$short       = static fn( string $k ) => isset( $brief[ $k ] ) && is_string( $brief[ $k ] ) ? $brief[ $k ] : '';
			?>
			<form method="post" action="<?php echo esc_url( $action ); ?>">
				<input type="hidden" name="action" value="seoagent_save_site_brief">
				<input type="hidden" name="_wpnonce" value="<?php echo esc_attr( $brief_nonce ); ?>">
				<table class="form-table"><tbody>
					<tr><th><label for="sb_niche"><?php echo esc_html__( 'Niche', 'getseoagent' ); ?></label></th>
						<td><input type="text" id="sb_niche" name="niche" class="regular-text" value="<?php echo esc_attr( $short( 'niche' ) ); ?>"></td></tr>
					<tr><th><label for="sb_audience"><?php echo esc_html__( 'Audience', 'getseoagent' ); ?></label></th>
						<td><input type="text" id="sb_audience" name="audience" class="regular-text" value="<?php echo esc_attr( $short( 'audience' ) ); ?>"></td></tr>
					<tr><th><label for="sb_tone"><?php echo esc_html__( 'Tone / voice', 'getseoagent' ); ?></label></th>
						<td><input type="text" id="sb_tone" name="tone" class="regular-text" value="<?php echo esc_attr( $short( 'tone' ) ); ?>"></td></tr>
					<tr><th><label for="sb_language"><?php echo esc_html__( 'Content language', 'getseoagent' ); ?></label></th>
						<td><input type="text" id="sb_language" name="language" class="regular-text" value="<?php echo esc_attr( $short( 'language' ) ); ?>"></td></tr>
					<tr><th><label for="sb_preferred"><?php echo esc_html__( 'Preferred terms (one per line)', 'getseoagent' ); ?></label></th>
						<td><textarea id="sb_preferred" name="preferred_terms" rows="4" class="large-text"><?php echo esc_textarea( $lines( 'preferred_terms' ) ); ?></textarea></td></tr>
					<tr><th><label for="sb_banned"><?php echo esc_html__( 'Banned phrases (one per line)', 'getseoagent' ); ?></label></th>
						<td><textarea id="sb_banned" name="banned_phrases" rows="4" class="large-text"><?php echo esc_textarea( $lines( 'banned_phrases' ) ); ?></textarea></td></tr>
					<tr><th><label for="sb_notes"><?php echo esc_html__( 'Notes', 'getseoagent' ); ?></label></th>
						<td><textarea id="sb_notes" name="notes" rows="4" class="large-text"><?php echo esc_textarea( $short( 'notes' ) ); ?></textarea></td></tr>
				</tbody></table>
				<p><button type="submit" class="button button-primary"><?php echo esc_html__( 'Save Site Brief', 'getseoagent' ); ?></button></p>
			</form>

			<h2><?php echo esc_html__( 'Alt-text generation', 'getseoagent' ); ?></h2>
			<p style="color:#646970;font-size:13px;">
				<?php echo esc_html__( 'Defaults the agent uses when generating alt text for Media Library images. Overridable per request in chat.', 'getseoagent' ); ?>
			</p>
			<?php if ( isset( $_GET['alt_saved'] ) ) : // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- display-only flag from our own post-save redirect, no state change ?>
				<div class="notice notice-success is-dismissible"><p><?php echo esc_html__( 'Alt-text settings saved.', 'getseoagent' ); ?></p></div>
			<?php endif; ?>
			<?php $alt = \SeoAgent\Alt_Settings::get(); ?>
			<form method="post" action="<?php echo esc_url( $action ); ?>">
				<input type="hidden" name="action" value="seoagent_save_alt_settings">
				<?php wp_nonce_field( 'seoagent_save_alt_settings' ); ?>
				<table class="form-table"><tbody>
					<tr><th><label for="alt_max_length"><?php echo esc_html__( 'Max alt length (characters)', 'getseoagent' ); ?></label></th>
						<td><input type="number" min="20" max="300" id="alt_max_length" name="max_length" class="small-text" value="<?php echo esc_attr( (string) $alt['max_length'] ); ?>"></td></tr>
					<tr><th><label for="alt_language"><?php echo esc_html__( 'Language (blank = from Site Brief / site locale)', 'getseoagent' ); ?></label></th>
						<td><input type="text" id="alt_language" name="language" class="regular-text" value="<?php echo esc_attr( $alt['language'] ?? '' ); ?>"></td></tr>
					<tr><th><label for="alt_style"><?php echo esc_html__( 'Style / tone (optional)', 'getseoagent' ); ?></label></th>
						<td><input type="text" id="alt_style" name="style" class="regular-text" value="<?php echo esc_attr( $alt['style'] ?? '' ); ?>"></td></tr>
				</tbody></table>
				<p><button type="submit" class="button button-primary"><?php echo esc_html__( 'Save Alt-text Settings', 'getseoagent' ); ?></button></p>
			</form>

			<h2><?php echo esc_html__( 'Diagnose', 'getseoagent' ); ?></h2>
			<p style="color:#646970;font-size:13px;">
				<?php echo esc_html__( 'Run a one-click connectivity check before opening a support ticket. Output is safe to share — no secrets included.', 'getseoagent' ); ?>
			</p>
			<p>
				<button type="button" class="button" id="seoagent-diagnose-btn">
					<?php echo esc_html__( 'Run diagnose', 'getseoagent' ); ?>
				</button>
				<button type="button" class="button" id="seoagent-diagnose-copy" style="display:none;margin-left:8px;">
					<?php echo esc_html__( 'Copy report for support', 'getseoagent' ); ?>
				</button>
			</p>
			<pre id="seoagent-diagnose-out" style="display:none;background:#f4f5f7;border:1px solid #c3c4c7;border-radius:4px;padding:12px;font-size:12px;max-height:400px;overflow:auto;"></pre>

			<h2><?php echo esc_html__( 'Chat', 'getseoagent' ); ?></h2>
			<div id="seo-agent-root"><?php echo esc_html__( 'Loading…', 'getseoagent' ); ?></div>
		</div>
		<?php
	}

	/** @return array<string,mixed> */
	private static function onboarding_status(): array {
		global $wpdb;
		// Read-only existence probe; same direct-read pattern used elsewhere here.
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.DirectDatabaseQuery
		$has_change = null !== $wpdb->get_var( "SELECT id FROM {$wpdb->prefix}seoagent_history LIMIT 1" );
		$detected   = Adapters\Adapter_Factory::detect();
		return array(
			'api_key_set'      => Settings::get_api_key() !== null,
			'seo_plugin_label' => Onboarding::plugin_label( $detected[0] ?? 'none' ),
			'brief_filled'     => ! Site_Brief::is_empty(),
			'has_change'       => $has_change,
		);
	}

	public static function handle_dismiss_onboarding(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Insufficient permissions.', 'getseoagent' ) );
		}
		check_admin_referer( 'seo_agent_dismiss_onboarding' );
		update_option( Options::ONBOARDING_DISMISSED, '1' );
		wp_safe_redirect( admin_url( 'admin.php?page=' . self::SLUG ) );
		exit;
	}

	public static function handle_save_api_key(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Insufficient permissions.', 'getseoagent' ) );
		}
		check_admin_referer( 'seo_agent_save_api_key' );
		$raw = isset( $_POST['api_key'] ) ? sanitize_text_field( wp_unslash( (string) $_POST['api_key'] ) ) : '';
		if ( $raw !== '' ) {
			Settings::set_api_key( $raw );
		}
		wp_safe_redirect( admin_url( 'admin.php?page=' . self::SLUG ) );
		exit;
	}

	public static function handle_save_site_brief(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Insufficient permissions.', 'getseoagent' ) );
		}
		check_admin_referer( 'seoagent_save_site_brief' );
		$fields = array( 'niche', 'audience', 'tone', 'language', 'preferred_terms', 'banned_phrases', 'notes' );
		$input  = array();
		foreach ( $fields as $f ) {
			if ( isset( $_POST[ $f ] ) ) {
				$input[ $f ] = wp_unslash( (string) $_POST[ $f ] ); // Site_Brief::save sanitizes.
			}
		}
		$ok  = Site_Brief::save( $input );
		$arg = $ok ? 'brief_saved' : 'brief_toobig';
		wp_safe_redirect( admin_url( 'admin.php?page=' . self::SLUG . '&' . $arg . '=1' ) );
		exit;
	}

	public static function handle_save_alt_settings(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Insufficient permissions.', 'getseoagent' ) );
		}
		check_admin_referer( 'seoagent_save_alt_settings' );
		$input = array();
		foreach ( array( 'max_length', 'language', 'style' ) as $f ) {
			if ( isset( $_POST[ $f ] ) ) {
				$input[ $f ] = wp_unslash( (string) $_POST[ $f ] ); // Alt_Settings::save sanitizes.
			}
		}
		\SeoAgent\Alt_Settings::save( $input );
		wp_safe_redirect( admin_url( 'admin.php?page=' . self::SLUG . '&alt_saved=1' ) );
		exit;
	}
}
