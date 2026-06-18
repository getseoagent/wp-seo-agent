<?php
declare(strict_types=1);

namespace SeoAgent;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Canonical names for every wp_options entry this plugin writes.
 *
 * Centralising them prevents `uninstall.php` from drifting away from the
 * classes that own each value. `Settings`, `License`, and the activation-
 * hook db_version stamp all reference these constants; uninstall.php
 * iterates the `ALL` list.
 */
final class Options {

	public const API_KEY              = 'seo_agent_api_key';        // encrypted (Settings, Anthropic)
	public const PSI_API_KEY          = 'seo_agent_psi_api_key';    // encrypted (Settings, Google PSI)
	public const LICENSE_KEY          = 'seo_agent_license_key';    // encrypted (License)
	public const JWT                  = 'seo_agent_jwt';            // encrypted (License)
	public const JWT_EXP              = 'seo_agent_jwt_exp';        // unix seconds (License)
	public const DB_VERSION           = 'seoagent_db_version';      // schema-tracker (seo-agent.php)
	public const SITE_BRIEF           = 'seoagent_site_brief';      // JSON site-level context (Site_Brief)
	public const STYLE_PRESETS        = 'seoagent_style_presets';   // JSON named style-hint presets (Style_Presets)
	public const ONBOARDING_DISMISSED = 'seoagent_onboarding_dismissed'; // '1' once the user dismisses the first-run checklist
	public const PROMPT_LIBRARY       = 'seoagent_prompt_library'; // JSON named task prompts (Prompt_Library)
	public const HEAD_DIRECTIVES      = 'seoagent_head_directives'; // JSON front-end speed directives (Speed_Directive_Store)
	public const HREFLANG_FIXES       = 'seoagent_hreflang_fixes';  // JSON per-post added hreflang links (Hreflang_Fix_Store)
	public const ALT_SETTINGS         = 'seoagent_alt_settings';   // JSON alt-text settings (Alt_Settings)

	/** Every option key this plugin writes. uninstall.php iterates this list. */
	public const ALL = array(
		self::API_KEY,
		self::PSI_API_KEY,
		self::LICENSE_KEY,
		self::JWT,
		self::JWT_EXP,
		self::DB_VERSION,
		self::SITE_BRIEF,
		self::STYLE_PRESETS,
		self::PROMPT_LIBRARY,
		self::HEAD_DIRECTIVES,
		self::HREFLANG_FIXES,
		self::ALT_SETTINGS,
		self::ONBOARDING_DISMISSED,
	);

	/** Custom DB tables (without the wpdb prefix). uninstall.php iterates this list. */
	public const TABLE_SUFFIXES = array(
		'seoagent_history',
		'seoagent_jobs',
	);
}
