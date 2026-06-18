<?php
declare(strict_types=1);

namespace SeoAgent;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

use SeoAgent\Adapters;
use SeoAgent\History;
use SeoAgent\History_Store;
use SeoAgent\Hreflang;
use SeoAgent\Jobs_Store;
use SeoAgent\Links;
use SeoAgent\Menus;
use SeoAgent\Optimizer_Detector;
use SeoAgent\Redirects;
use SeoAgent\Schema;
use SeoAgent\Template_Detector;

final class REST_Controller {

	private const LIST_POSTS_MAX_LIMIT = 50;
	private const HISTORY_MAX_LIMIT    = 100;
	private const ROLLBACK_MAX_IDS     = 50;

	public static function init(): void {
		add_action( 'rest_api_init', array( self::class, 'register_routes' ) );
	}

	public static function register_routes(): void {
		register_rest_route(
			'seoagent/v1',
			'/chat',
			array(
				'methods'             => 'POST',
				'callback'            => array( self::class, 'proxy_chat' ),
				'permission_callback' => array( self::class, 'permit_admin' ),
				'args'                => array(
					'message'    => array(
						'type'     => 'string',
						'required' => true,
					),
					'session_id' => array(
						'type'     => 'string',
						'required' => true,
					),
				),
			)
		);

		register_rest_route(
			'seoagent/v1',
			'/detect-seo-plugin',
			array(
				'methods'             => 'GET',
				'callback'            => static function (): \WP_REST_Response {
					return new \WP_REST_Response( self::handle_detect_seo_plugin() );
				},
				'permission_callback' => array( self::class, 'permit_admin_or_jwt' ),
			)
		);

		register_rest_route(
			'seoagent/v1',
			'/posts',
			array(
				'methods'             => 'GET',
				'callback'            => static function ( \WP_REST_Request $req ): \WP_REST_Response {
					return new \WP_REST_Response( self::handle_list_posts( $req->get_query_params() ) );
				},
				'permission_callback' => array( self::class, 'permit_admin_or_jwt' ),
			)
		);

		register_rest_route(
			'seoagent/v1',
			'/post/(?P<id>\d+)/summary',
			array(
				'methods'             => 'GET',
				'callback'            => static function ( \WP_REST_Request $req ): \WP_REST_Response {
					$payload = self::handle_get_post_summary( (int) $req['id'] );
					if ( $payload === null ) {
						return new \WP_REST_Response( array( 'error' => 'post not found' ), 404 );
					}
					return new \WP_REST_Response( $payload );
				},
				'permission_callback' => array( self::class, 'permit_admin_or_jwt' ),
			)
		);

		register_rest_route(
			'seoagent/v1',
			'/post/(?P<id>\d+)/brief',
			array(
				array(
					'methods'             => 'POST',
					'callback'            => static function ( \WP_REST_Request $req ): \WP_REST_Response {
						$res = self::handle_set_post_brief( (int) $req['id'], $req->get_json_params() ?? array() );
						return new \WP_REST_Response( $res, isset( $res['error'] ) ? 400 : 200 );
					},
					'permission_callback' => array( self::class, 'permit_admin_or_jwt' ),
				),
				array(
					'methods'             => 'DELETE',
					'callback'            => static function ( \WP_REST_Request $req ): \WP_REST_Response {
						$res = self::handle_clear_post_brief( (int) $req['id'] );
						return new \WP_REST_Response( $res, isset( $res['error'] ) ? 400 : 200 );
					},
					'permission_callback' => array( self::class, 'permit_admin_or_jwt' ),
				),
			)
		);

		register_rest_route(
			'seoagent/v1',
			'/categories',
			array(
				'methods'             => 'GET',
				'callback'            => static fn(): \WP_REST_Response =>
					new \WP_REST_Response( self::handle_get_taxonomy_terms( 'category' ) ),
				'permission_callback' => array( self::class, 'permit_admin_or_jwt' ),
			)
		);
		register_rest_route(
			'seoagent/v1',
			'/tags',
			array(
				'methods'             => 'GET',
				'callback'            => static fn(): \WP_REST_Response =>
					new \WP_REST_Response( self::handle_get_taxonomy_terms( 'post_tag' ) ),
				'permission_callback' => array( self::class, 'permit_admin_or_jwt' ),
			)
		);

		register_rest_route(
			'seoagent/v1',
			'/template-info',
			array(
				'methods'             => 'GET',
				'callback'            => static function ( \WP_REST_Request $req ): \WP_REST_Response {
					$payload = self::handle_template_info( $req );
					$status  = isset( $payload['error'] ) ? 400 : 200;
					return new \WP_REST_Response( $payload, $status );
				},
				'permission_callback' => array( self::class, 'permit_admin_or_jwt' ),
			)
		);

		register_rest_route(
			'seoagent/v1',
			'/speed-optimizers',
			array(
				'methods'             => 'GET',
				'callback'            => static fn(): \WP_REST_Response =>
					new \WP_REST_Response( Optimizer_Detector::detect() ),
				'permission_callback' => array( self::class, 'permit_admin_or_jwt' ),
			)
		);

		register_rest_route(
			'seoagent/v1',
			'/post/(?P<id>\d+)/seo-fields',
			array(
				'methods'             => 'POST',
				'callback'            => static function ( \WP_REST_Request $req ): \WP_REST_Response {
					return new \WP_REST_Response(
						self::handle_update_seo_fields(
							(int) $req['id'],
							$req->get_json_params() ?? array()
						)
					);
				},
				'permission_callback' => array( self::class, 'permit_admin_or_jwt' ),
			)
		);

		register_rest_route(
			'seoagent/v1',
			'/history',
			array(
				'methods'             => 'GET',
				'callback'            => static function ( \WP_REST_Request $req ): \WP_REST_Response {
					$params = $req->get_query_params();
					if ( empty( $params['post_id'] ) && empty( $params['job_id'] ) ) {
						return new \WP_REST_Response( array( 'error' => 'post_id or job_id required' ), 400 );
					}
					return new \WP_REST_Response( self::handle_get_history( $params ) );
				},
				'permission_callback' => array( self::class, 'permit_admin_or_jwt' ),
			)
		);

		register_rest_route(
			'seoagent/v1',
			'/history/recent',
			array(
				'methods'             => 'GET',
				'callback'            => static function ( \WP_REST_Request $req ): \WP_REST_Response {
					return new \WP_REST_Response( self::handle_recent_rewrites( $req->get_query_params() ) );
				},
				'permission_callback' => array( self::class, 'permit_admin_or_jwt' ),
			)
		);

		register_rest_route(
			'seoagent/v1',
			'/rollback',
			array(
				'methods'             => 'POST',
				'callback'            => static function ( \WP_REST_Request $req ): \WP_REST_Response {
					return new \WP_REST_Response( self::handle_rollback( $req->get_json_params() ?? array() ) );
				},
				'permission_callback' => array( self::class, 'permit_admin_or_jwt' ),
			)
		);

		register_rest_route(
			'seoagent/v1',
			'/jobs',
			array(
				'methods'             => 'POST',
				'callback'            => static function ( \WP_REST_Request $req ): \WP_REST_Response {
					$params = $req->get_json_params() ?? array();
					return new \WP_REST_Response( self::handle_create_job( $params ) );
				},
				'permission_callback' => array( self::class, 'permit_admin_or_jwt' ),
			)
		);

		register_rest_route(
			'seoagent/v1',
			'/jobs',
			array(
				'methods'             => 'GET',
				'callback'            => static function ( \WP_REST_Request $req ): \WP_REST_Response {
					return new \WP_REST_Response( self::handle_list_jobs( $req->get_query_params() ) );
				},
				'permission_callback' => array( self::class, 'permit_admin_or_jwt' ),
			)
		);

		register_rest_route(
			'seoagent/v1',
			'/jobs/(?P<id>[a-zA-Z0-9-]+)',
			array(
				'methods'             => 'GET',
				'callback'            => static function ( \WP_REST_Request $req ): \WP_REST_Response {
					$job = self::handle_get_job( (string) $req['id'] );
					if ( $job === null ) {
						return new \WP_REST_Response( array( 'error' => 'not found' ), 404 );
					}
					return new \WP_REST_Response( $job );
				},
				'permission_callback' => array( self::class, 'permit_admin_or_jwt' ),
			)
		);

		register_rest_route(
			'seoagent/v1',
			'/jobs/(?P<id>[a-zA-Z0-9-]+)/progress',
			array(
				'methods'             => 'POST',
				'callback'            => static function ( \WP_REST_Request $req ): \WP_REST_Response {
					$params = $req->get_json_params() ?? array();
					return new \WP_REST_Response( self::handle_update_job_progress( (string) $req['id'], $params ) );
				},
				'permission_callback' => array( self::class, 'permit_admin_or_jwt' ),
			)
		);

		register_rest_route(
			'seoagent/v1',
			'/jobs/(?P<id>[a-zA-Z0-9-]+)/done',
			array(
				'methods'             => 'POST',
				'callback'            => static function ( \WP_REST_Request $req ): \WP_REST_Response {
					$params = $req->get_json_params() ?? array();
					return new \WP_REST_Response( self::handle_mark_job_done( (string) $req['id'], $params ) );
				},
				'permission_callback' => array( self::class, 'permit_admin_or_jwt' ),
			)
		);

		register_rest_route(
			'seoagent/v1',
			'/jobs/(?P<id>[a-zA-Z0-9-]+)/cancel',
			array(
				'methods'             => 'POST',
				'callback'            => static function ( \WP_REST_Request $req ): \WP_REST_Response {
					return new \WP_REST_Response( self::handle_cancel_job( (string) $req['id'] ) );
				},
				'permission_callback' => array( self::class, 'permit_admin_or_jwt' ),
			)
		);

		register_rest_route(
			'seoagent/v1',
			'/jobs/sweep-interrupted',
			array(
				'methods'             => 'POST',
				'callback'            => static function ( \WP_REST_Request $req ): \WP_REST_Response {
					$params = $req->get_json_params() ?? array();
					return new \WP_REST_Response( self::handle_sweep_interrupted( $params ) );
				},
				'permission_callback' => array( self::class, 'permit_admin_or_jwt' ),
			)
		);

		register_rest_route(
			'seoagent/v1',
			'/redirects/audit',
			array(
				'methods'             => 'GET',
				'callback'            => static function ( \WP_REST_Request $req ): \WP_REST_Response {
					return new \WP_REST_Response( self::handle_audit_redirects( $req->get_params() ?? array() ) );
				},
				'permission_callback' => array( self::class, 'permit_admin_or_jwt' ),
			)
		);

		register_rest_route(
			'seoagent/v1',
			'/redirects/apply-collapse',
			array(
				'methods'             => 'POST',
				'callback'            => static function ( \WP_REST_Request $req ): \WP_REST_Response {
					return new \WP_REST_Response( self::handle_apply_redirect_collapse( $req->get_json_params() ?? array() ) );
				},
				'permission_callback' => array( self::class, 'permit_admin_or_jwt' ),
			)
		);

		register_rest_route(
			'seoagent/v1',
			'/menu/audit',
			array(
				'methods'             => 'GET',
				'callback'            => static function ( \WP_REST_Request $req ): \WP_REST_Response {
					return new \WP_REST_Response( self::handle_audit_menu( $req->get_params() ?? array() ) );
				},
				'permission_callback' => array( self::class, 'permit_admin_or_jwt' ),
			)
		);

		register_rest_route(
			'seoagent/v1',
			'/menu/apply-repair',
			array(
				'methods'             => 'POST',
				'callback'            => static function ( \WP_REST_Request $req ): \WP_REST_Response {
					return new \WP_REST_Response( self::handle_apply_menu_repair( $req->get_json_params() ?? array() ) );
				},
				'permission_callback' => array( self::class, 'permit_admin_or_jwt' ),
			)
		);

		register_rest_route(
			'seoagent/v1',
			'/links/audit',
			array(
				'methods'             => 'GET',
				'callback'            => static function ( \WP_REST_Request $req ): \WP_REST_Response {
					return new \WP_REST_Response( self::handle_links_audit( $req->get_params() ?? array() ) );
				},
				'permission_callback' => array( self::class, 'permit_admin_or_jwt' ),
			)
		);

		register_rest_route(
			'seoagent/v1',
			'/hreflang/audit',
			array(
				'methods'             => 'GET',
				'callback'            => static function ( \WP_REST_Request $req ): \WP_REST_Response {
					return new \WP_REST_Response( self::handle_hreflang_audit( $req->get_params() ?? array() ) );
				},
				'permission_callback' => array( self::class, 'permit_admin_or_jwt' ),
			)
		);

		register_rest_route(
			'seoagent/v1',
			'/hreflang/apply',
			array(
				'methods'             => 'POST',
				'callback'            => array( self::class, 'handle_hreflang_apply' ),
				'permission_callback' => array( self::class, 'permit_admin_or_jwt' ),
			)
		);

		register_rest_route(
			'seoagent/v1',
			'/schema/coverage',
			array(
				'methods'             => 'GET',
				'callback'            => static function ( \WP_REST_Request $req ): \WP_REST_Response {
					return new \WP_REST_Response( self::handle_schema_coverage( $req->get_params() ?? array() ) );
				},
				'permission_callback' => array( self::class, 'permit_admin_or_jwt' ),
			)
		);

		register_rest_route(
			'seoagent/v1',
			'/schema/post-input/(?P<id>\d+)',
			array(
				'methods'             => 'GET',
				'callback'            => static function ( \WP_REST_Request $req ): \WP_REST_Response {
					return new \WP_REST_Response( self::handle_schema_post_input( (int) $req['id'] ) );
				},
				'permission_callback' => array( self::class, 'permit_admin_or_jwt' ),
			)
		);

		register_rest_route(
			'seoagent/v1',
			'/schema/apply',
			array(
				'methods'             => 'POST',
				'callback'            => static function ( \WP_REST_Request $req ): \WP_REST_Response {
					return new \WP_REST_Response( self::handle_schema_apply( $req->get_json_params() ?? array() ) );
				},
				'permission_callback' => array( self::class, 'permit_admin_or_jwt' ),
			)
		);

		register_rest_route(
			'seoagent/v1',
			'/schema/defects',
			array(
				'methods'             => 'POST',
				'callback'            => static function ( \WP_REST_Request $req ): \WP_REST_Response {
					return new \WP_REST_Response( self::handle_schema_defects( $req->get_json_params() ?? array() ) );
				},
				'permission_callback' => array( self::class, 'permit_admin_or_jwt' ),
			)
		);

		register_rest_route(
			'seoagent/v1',
			'/schema/repair',
			array(
				'methods'             => 'POST',
				'callback'            => static function ( \WP_REST_Request $req ): \WP_REST_Response {
					return new \WP_REST_Response( self::handle_schema_repair( $req->get_json_params() ?? array() ) );
				},
				'permission_callback' => array( self::class, 'permit_admin_or_jwt' ),
			)
		);

		register_rest_route(
			'seoagent/v1',
			'/links/apply-repair',
			array(
				'methods'             => 'POST',
				'callback'            => static function ( \WP_REST_Request $req ): \WP_REST_Response {
					return new \WP_REST_Response( self::handle_links_apply_repair( $req->get_json_params() ?? array() ) );
				},
				'permission_callback' => array( self::class, 'permit_admin_or_jwt' ),
			)
		);

		// Audit upload proxy — accepts multipart CSV, size-guards, forwards to backend.
		register_rest_route(
			'seoagent/v1',
			'/audit/upload',
			array(
				'methods'             => 'POST',
				'callback'            => array( self::class, 'handle_audit_upload' ),
				'permission_callback' => array( self::class, 'permit_admin_or_jwt' ),
			)
		);

		// Media alt-text routes — audit empty alt, fetch a downscaled image, write alt.
		register_rest_route(
			'seoagent/v1',
			'/media/alt-audit',
			array(
				'methods'             => 'GET',
				'callback'            => array( self::class, 'handle_media_alt_audit' ),
				'permission_callback' => array( self::class, 'permit_admin_or_jwt' ),
			)
		);
		register_rest_route(
			'seoagent/v1',
			'/media/image',
			array(
				'methods'             => 'GET',
				'callback'            => array( self::class, 'handle_media_image' ),
				'permission_callback' => array( self::class, 'permit_admin_or_jwt' ),
				'args'                => array(
					'id' => array(
						'type'     => 'integer',
						'required' => true,
					),
				),
			)
		);
		register_rest_route(
			'seoagent/v1',
			'/media/alt',
			array(
				'methods'             => 'POST',
				'callback'            => array( self::class, 'handle_media_set_alt' ),
				'permission_callback' => array( self::class, 'permit_admin_or_jwt' ),
			)
		);

		// Apply config-plane speed fixes — writes front-end directives (head links,
		// script defer/dequeue, flags) and records reversible history rows.
		register_rest_route(
			'seoagent/v1',
			'/speed/apply',
			array(
				'methods'             => 'POST',
				'callback'            => array( self::class, 'handle_speed_apply' ),
				'permission_callback' => array( self::class, 'permit_admin_or_jwt' ),
			)
		);

		// Apply content-plane image speed fixes — rewrites <img> tags in
		// post_content with per-image reversible history (plan-28).
		register_rest_route(
			'seoagent/v1',
			'/speed/apply-content',
			array(
				'methods'             => 'POST',
				'callback'            => array( self::class, 'handle_speed_apply_content' ),
				'permission_callback' => array( self::class, 'permit_admin_or_jwt' ),
			)
		);

		// GSC proxy routes — forward to backend /gsc/* with the user JWT.
		register_rest_route(
			'seoagent/v1',
			'/gsc/connect-url',
			array(
				'methods'             => 'GET',
				'callback'            => static fn() => new \WP_REST_Response( array( 'url' => Backend_Client::gsc_connect_url() ) ),
				'permission_callback' => array( self::class, 'permit_admin_or_jwt' ),
			)
		);
		register_rest_route(
			'seoagent/v1',
			'/gsc/status',
			array(
				'methods'             => 'GET',
				'callback'            => static fn() => new \WP_REST_Response( Backend_Client::get_gsc_status() ?? array( 'error' => 'backend_unreachable' ) ),
				'permission_callback' => array( self::class, 'permit_admin_or_jwt' ),
			)
		);
		register_rest_route(
			'seoagent/v1',
			'/gsc/select-property',
			array(
				'methods'             => 'POST',
				'callback'            => static fn( \WP_REST_Request $r ) => new \WP_REST_Response( Backend_Client::gsc_select_property( $r->get_json_params() ?? array() ) ?? array( 'error' => 'backend_unreachable' ) ),
				'permission_callback' => array( self::class, 'permit_admin_or_jwt' ),
			)
		);
		register_rest_route(
			'seoagent/v1',
			'/gsc/disconnect',
			array(
				'methods'             => 'POST',
				'callback'            => static fn() => new \WP_REST_Response( Backend_Client::gsc_disconnect() ?? array( 'error' => 'backend_unreachable' ) ),
				'permission_callback' => array( self::class, 'permit_admin_or_jwt' ),
			)
		);

		// Style presets — named reusable style hints, managed from chat (plan-27).
		register_rest_route(
			'seoagent/v1',
			'/style-presets',
			array(
				array(
					'methods'             => 'GET',
					'callback'            => array( self::class, 'handle_get_style_presets' ),
					'permission_callback' => array( self::class, 'permit_admin_or_jwt' ),
				),
				array(
					'methods'             => 'POST',
					'callback'            => array( self::class, 'handle_save_style_preset' ),
					'permission_callback' => array( self::class, 'permit_admin_or_jwt' ),
				),
			)
		);
		// Body-based delete: preset names are arbitrary UTF-8, unfit for URL paths.
		register_rest_route(
			'seoagent/v1',
			'/style-presets/delete',
			array(
				'methods'             => 'POST',
				'callback'            => array( self::class, 'handle_delete_style_preset' ),
				'permission_callback' => array( self::class, 'permit_admin_or_jwt' ),
			)
		);

		// Prompt library — named reusable task prompts, managed from chat (plan-30).
		register_rest_route(
			'seoagent/v1',
			'/prompt-library',
			array(
				array(
					'methods'             => 'GET',
					'callback'            => array( self::class, 'handle_get_prompt_library' ),
					'permission_callback' => array( self::class, 'permit_admin_or_jwt' ),
				),
				array(
					'methods'             => 'POST',
					'callback'            => array( self::class, 'handle_save_prompt' ),
					'permission_callback' => array( self::class, 'permit_admin_or_jwt' ),
				),
			)
		);
		register_rest_route(
			'seoagent/v1',
			'/prompt-library/delete',
			array(
				'methods'             => 'POST',
				'callback'            => array( self::class, 'handle_delete_prompt' ),
				'permission_callback' => array( self::class, 'permit_admin_or_jwt' ),
			)
		);

		// Self-diagnose for the Settings page. Browser-only (admin cookie).
		register_rest_route(
			'seoagent/v1',
			'/diagnose',
			array(
				'methods'             => 'POST',
				'callback'            => static function (): \WP_REST_Response {
					return new \WP_REST_Response( self::handle_diagnose() );
				},
				'permission_callback' => array( self::class, 'permit_admin' ),
			)
		);
	}

	public static function permit_admin(): bool {
		return current_user_can( 'manage_options' );
	}

	/**
	 * Single permission callback covering admin + service-JWT (backend→plugin).
	 * The shared-secret / write-secret legacy arms were removed in Task 3.6.
	 */
	public static function permit_admin_or_jwt( \WP_REST_Request $request ): bool {
		if ( current_user_can( 'manage_options' ) ) {
			return true;
		}
		if ( ! defined( 'SEO_AGENT_JWT_SECRET' ) ) {
			return false;
		}
		$auth = (string) $request->get_header( 'authorization' );
		if ( $auth === '' || ! preg_match( '/^bearer\s+(.+)$/i', $auth, $m ) ) {
			return false;
		}
		$verified = JwtVerifier::verify( $m[1], (string) SEO_AGENT_JWT_SECRET );
		return ! empty( $verified['ok'] );
	}

	/** @return array{name: string, multi_active: list<string>} */
	public static function handle_detect_seo_plugin(): array {
		$detected = Adapters\Adapter_Factory::detect();
		return array(
			'name'         => $detected[0] ?? 'none',
			'multi_active' => $detected,
		);
	}

	/**
	 * @return array<string, mixed>
	 */
	public static function handle_template_info( \WP_REST_Request $req ): array {
		$url = (string) $req->get_param( 'url' );
		if ( $url === '' ) {
			return array( 'error' => 'url required' );
		}
		return Template_Detector::detect( $url );
	}

	/**
	 * @param array<string, mixed> $params
	 * @param \Closure(array<string,mixed>): array{posts: list<object>, total: int}|null $query_fn
	 * @return array{posts: list<array<string,mixed>>, next_cursor: int|null, total: int}
	 */
	public static function handle_list_posts( array $params, ?\Closure $query_fn = null ): array {
		$limit         = max( 1, min( self::LIST_POSTS_MAX_LIMIT, (int) ( $params['limit'] ?? 20 ) ) );
		$cursor        = max( 0, (int) ( $params['cursor'] ?? 0 ) );
		$post_type_raw = $params['post_type'] ?? 'post';
		if ( is_array( $post_type_raw ) ) {
			$post_type = array_values( array_filter( array_map( static fn( $s ) => sanitize_key( (string) $s ), $post_type_raw ) ) );
		} elseif ( strpos( (string) $post_type_raw, ',' ) !== false ) {
			// Backend serializes array query params comma-joined (e.g. site_wide
			// content-fix sweep sends post_type=post,page); explode like `slugs`.
			$post_type = array_values( array_filter( array_map( static fn( $s ) => sanitize_key( (string) $s ), explode( ',', (string) $post_type_raw ) ) ) );
		} else {
			$post_type = sanitize_key( (string) $post_type_raw );
		}
		// Whitelist against publicly-queryable post types. Without this an
		// authenticated caller could request post_type=revision / oembed_cache
		// / etc. and exfiltrate non-public bodies through the listing.
		if ( function_exists( 'get_post_types' ) ) {
			$public_types = get_post_types( array( 'public' => true ), 'names' );
			if ( is_array( $post_type ) ) {
				$post_type = array_values( array_intersect( $post_type, $public_types ) );
				if ( empty( $post_type ) ) {
					$post_type = 'post';
				}
			} elseif ( ! in_array( $post_type, $public_types, true ) ) {
				$post_type = 'post';
			}
		}
		$args = array(
			'post_type'      => $post_type,
			'post_status'    => $params['status'] ?? 'publish',
			'posts_per_page' => $limit,
			'paged'          => intdiv( $cursor, $limit ) + 1,
			'orderby'        => 'modified',
			'order'          => 'DESC',
		);
		if ( ! empty( $params['category'] ) ) {
			$args['category_name'] = sanitize_title( (string) $params['category'] );
		}
		if ( ! empty( $params['tag'] ) ) {
			$args['tag'] = sanitize_title( (string) $params['tag'] );
		}
		if ( ! empty( $params['after'] ) ) {
			$args['date_query'][] = array( 'after' => (string) $params['after'] );
		}
		if ( ! empty( $params['before'] ) ) {
			$args['date_query'][] = array( 'before' => (string) $params['before'] );
		}
		if ( ! empty( $params['slugs'] ) ) {
			$raw  = $params['slugs'];
			$list = is_array( $raw ) ? $raw : explode( ',', (string) $raw );
			$list = array_values( array_filter( array_map( static fn( $s ) => sanitize_title( (string) $s ), $list ) ) );
			if ( ! empty( $list ) ) {
				$args['post_name__in'] = $list;
			}
		}

		$query_fn ??= static function ( array $args ): array {
			$q = new \WP_Query( $args );
			return array(
				'posts' => $q->posts,
				'total' => (int) $q->found_posts,
			);
		};

		$result = $query_fn( $args );
		$posts  = array_map(
			static fn( object $p ): array => array(
				'id'         => (int) $p->ID,
				'post_title' => (string) $p->post_title,
				'slug'       => (string) $p->post_name,
				'status'     => (string) $p->post_status,
				'modified'   => (string) $p->post_modified,
				'word_count' => self::word_count_unicode( wp_strip_all_tags( (string) ( $p->post_content ?? '' ) ) ),
			),
			$result['posts']
		);

		$next_cursor = ( $cursor + count( $posts ) < $result['total'] ) ? $cursor + count( $posts ) : null;

		return array(
			'posts'       => $posts,
			'next_cursor' => $next_cursor,
			'total'       => $result['total'],
		);
	}

	/**
	 * @param \Closure(int): ?object $loader
	 * @return array<string, mixed>|null
	 */
	public static function handle_get_post_summary( int $id, ?\Closure $loader = null, ?Adapters\Seo_Fields_Adapter $adapter = null ): ?array {
		$loader  ??= static fn( int $id ): ?object => get_post( $id ) ?: null;
		$adapter ??= Adapters\Adapter_Factory::make_primary( Adapters\Adapter_Factory::detect() );
		$post      = $loader( $id );
		if ( $post === null ) {
			return null;
		}

		return array(
			'id'              => (int) $post->ID,
			'post_title'      => (string) $post->post_title,
			'slug'            => (string) $post->post_name,
			'status'          => (string) $post->post_status,
			'modified'        => (string) $post->post_modified,
			'word_count'      => self::word_count_unicode( wp_strip_all_tags( (string) $post->post_content ) ),
			'content_preview' => self::content_preview( (string) $post->post_content, 500 ),
			'current_seo'     => array(
				'title'         => $adapter->get_seo_title( $id ),
				'description'   => $adapter->get_seo_description( $id ),
				'focus_keyword' => $adapter->get_focus_keyword( $id ),
				'og_title'      => $adapter->get_og_title( $id ),
			),
			'brief'           => Post_Brief::get( $id ),
		);
	}

	/** @return array<string,mixed> */
	public static function handle_set_post_brief( int $id, array $params, ?\Closure $loader = null ): array {
		$loader ??= static fn( int $id ): ?object => get_post( $id ) ?: null;
		if ( $loader( $id ) === null ) {
			return array( 'error' => 'post not found' );
		}
		$instructions = isset( $params['instructions'] ) ? (string) $params['instructions'] : '';
		$ok           = Post_Brief::set( $id, $instructions );
		if ( ! $ok ) {
			return array( 'error' => 'brief too long (max 1500 characters)' );
		}
		return array(
			'post_id'      => $id,
			'instructions' => Post_Brief::get( $id ),
			'saved'        => true,
		);
	}

	/** @return array<string,mixed> */
	public static function handle_clear_post_brief( int $id, ?\Closure $loader = null ): array {
		$loader ??= static fn( int $id ): ?object => get_post( $id ) ?: null;
		if ( $loader( $id ) === null ) {
			return array( 'error' => 'post not found' );
		}
		Post_Brief::clear( $id );
		return array(
			'post_id' => $id,
			'cleared' => true,
		);
	}

	private static function word_count_unicode( string $text ): int {
		$trimmed = trim( $text );
		if ( $trimmed === '' ) {
			return 0;
		}
		$parts = preg_split( '/\s+/u', $trimmed );
		return is_array( $parts ) ? count( $parts ) : 0;
	}

	/**
	 * Strip HTML, shortcodes, and scripts from post content; cap to N words.
	 * Returns up to N words joined with single spaces, no trailing whitespace.
	 */
	private static function content_preview( string $raw, int $max_words ): string {
		if ( function_exists( 'strip_shortcodes' ) ) {
			$raw = strip_shortcodes( $raw );
		}
		$stripped = wp_strip_all_tags( $raw, true );
		$stripped = trim( (string) preg_replace( '/\s+/u', ' ', $stripped ) );
		if ( $stripped === '' ) {
			return '';
		}

		$words  = preg_split( '/\s+/u', $stripped ) ?: array();
		$result = count( $words ) <= $max_words
			? implode( ' ', $words )
			: implode( ' ', array_slice( $words, 0, $max_words ) );

		// Character backstop: protects CJK / unsegmented languages where preg_split('/\s+/u')
		// returns a single "word" that bypasses the word cap.
		$max_chars = $max_words * 10;
		if ( function_exists( 'mb_substr' ) && mb_strlen( $result ) > $max_chars ) {
			$result = mb_substr( $result, 0, $max_chars );
		}
		return $result;
	}

	/**
	 * @param \Closure(string): list<object>|null $loader
	 * @return list<array{id:int, name:string, slug:string, count:int}>
	 */
	public static function handle_get_taxonomy_terms( string $taxonomy, ?\Closure $loader = null ): array {
		$loader ??= static function ( string $tax ): array {
			$terms = get_terms(
				array(
					'taxonomy'   => $tax,
					'hide_empty' => false,
				)
			);
			return is_array( $terms ) ? $terms : array();
		};
		return array_map(
			static fn( object $t ): array => array(
				'id'    => (int) $t->term_id,
				'name'  => (string) $t->name,
				'slug'  => (string) $t->slug,
				'count' => (int) $t->count,
			),
			$loader( $taxonomy )
		);
	}

	/**
	 * @param array<string, mixed> $params
	 * @return array{job_id: string, results: list<array<string,mixed>>}
	 */
	public static function handle_update_seo_fields(
		int $post_id,
		array $params,
		?Adapters\Seo_Fields_Adapter $adapter = null,
		?History_Store $store = null,
		?\Closure $uuid = null
	): array {
		$adapter ??= Adapters\Adapter_Factory::make_primary( Adapters\Adapter_Factory::detect() );
		$store   ??= new History_Store( $GLOBALS['wpdb'] );
		$uuid    ??= static fn(): string => wp_generate_uuid4();

		$job_id  = (string) ( $params['job_id'] ?? $uuid() );
		$fields  = is_array( $params['fields'] ?? null ) ? (array) $params['fields'] : array();
		$user_id = function_exists( 'get_current_user_id' ) ? ( get_current_user_id() ?: null ) : null;

		$results = array();
		foreach ( $fields as $field => $value ) {
			if ( ! is_string( $field ) || ! is_string( $value ) ) {
				continue; // schema rejects null already
			}
			if ( ! $adapter->supports( $field ) ) {
				$store->insert(
					array(
						'post_id'      => $post_id,
						'job_id'       => $job_id,
						'field'        => $field,
						'before_value' => null,
						'after_value'  => null,
						'status'       => 'skipped_failed',
						'reason'       => 'adapter does not support field',
						'user_id'      => $user_id,
					)
				);
				$results[] = array(
					'field'  => $field,
					'status' => 'skipped_failed',
					'before' => null,
					'after'  => null,
					'reason' => 'adapter does not support field',
				);
				continue;
			}

			$before = self::adapter_get( $adapter, $field, $post_id );
			// SEO fields are plain text (title / description / focus_keyword /
			// og_title); none of them render HTML through any adapter we ship.
			// sanitize_text_field strips tags + collapses whitespace; using
			// wp_kses_post here would leak <a>/<img> through to <title>.
			$after = sanitize_text_field( (string) $value );

			if ( $before === $after ) {
				$store->insert(
					array(
						'post_id'      => $post_id,
						'job_id'       => $job_id,
						'field'        => $field,
						'before_value' => $before,
						'after_value'  => $after,
						'status'       => 'skipped_unchanged',
						'reason'       => null,
						'user_id'      => $user_id,
					)
				);
				$results[] = array(
					'field'  => $field,
					'status' => 'skipped_unchanged',
					'before' => $before,
					'after'  => $after,
				);
				continue;
			}

			try {
				self::adapter_set( $adapter, $field, $post_id, $after );
				$store->insert(
					array(
						'post_id'      => $post_id,
						'job_id'       => $job_id,
						'field'        => $field,
						'before_value' => $before,
						'after_value'  => $after,
						'status'       => 'applied',
						'reason'       => null,
						'user_id'      => $user_id,
					)
				);
				$results[] = array(
					'field'  => $field,
					'status' => 'applied',
					'before' => $before,
					'after'  => $after,
				);
			} catch ( \Throwable $e ) {
				$store->insert(
					array(
						'post_id'      => $post_id,
						'job_id'       => $job_id,
						'field'        => $field,
						'before_value' => $before,
						'after_value'  => $after,
						'status'       => 'skipped_failed',
						'reason'       => $e->getMessage(),
						'user_id'      => $user_id,
					)
				);
				$results[] = array(
					'field'  => $field,
					'status' => 'skipped_failed',
					'before' => $before,
					'after'  => null,
					'reason' => $e->getMessage(),
				);
			}
		}

		return array(
			'job_id'  => $job_id,
			'results' => $results,
		);
	}

	/**
	 * @param array<string, mixed> $params
	 * @return array{rows: list<array<string,mixed>>, next_cursor: int|null, total: int}
	 */
	public static function handle_get_history( array $params, ?History_Store $store = null ): array {
		$store ??= new History_Store( $GLOBALS['wpdb'] );
		$limit   = max( 1, min( self::HISTORY_MAX_LIMIT, (int) ( $params['limit'] ?? 20 ) ) );
		$cursor  = max( 0, (int) ( $params['cursor'] ?? 0 ) );

		$post_id = isset( $params['post_id'] ) ? (int) $params['post_id'] : null;
		$job_id  = isset( $params['job_id'] ) ? (string) $params['job_id'] : null;

		if ( $post_id === null && ( $job_id === null || $job_id === '' ) ) {
			return array(
				'rows'        => array(),
				'next_cursor' => null,
				'total'       => 0,
			); // route handler turns this into 400
		}

		$raw = $post_id !== null
			? $store->find_by_post( $post_id, $limit, $cursor )
			: $store->find_by_job( (string) $job_id, $limit, $cursor );

		$rows = array_map(
			static fn( object $r ): array => array(
				'id'             => (int) $r->id,
				'post_id'        => (int) $r->post_id,
				'job_id'         => (string) $r->job_id,
				'field'          => (string) $r->field,
				'before_value'   => $r->before_value !== null ? (string) $r->before_value : null,
				'after_value'    => $r->after_value !== null ? (string) $r->after_value : null,
				'status'         => (string) $r->status,
				'reason'         => $r->reason !== null ? (string) $r->reason : null,
				'user_id'        => $r->user_id !== null ? (int) $r->user_id : null,
				'created_at'     => (string) $r->created_at,
				'rolled_back_at' => $r->rolled_back_at !== null ? (string) $r->rolled_back_at : null,
			),
			$raw
		);

		return array(
			'rows'        => $rows,
			'next_cursor' => count( $rows ) === $limit ? $cursor + $limit : null,
			'total'       => count( $rows ),
		);
	}

	/**
	 * @param array<string, mixed> $params
	 * @return array{posts: list<array{post_id:int, last_rewrite_at:string}>}
	 */
	public static function handle_recent_rewrites( array $params, ?History_Store $store = null ): array {
		$store = $store ?? new History_Store( $GLOBALS['wpdb'] );
		$limit = isset( $params['limit'] ) ? max( 1, min( 50, (int) $params['limit'] ) ) : 10;
		$rows  = $store->find_recent_rewrites( $limit );
		return array(
			'posts' => array_map(
				static fn( $r ) => array(
					'post_id'         => (int) $r->post_id,
					'last_rewrite_at' => (string) $r->created_at,
				),
				$rows
			),
		);
	}

	/**
	 * Reverse one or more recorded writes. Audit is immutable: originals are
	 * never overwritten, the reversal itself is a NEW row (status=applied,
	 * reason='rollback of #N'), and the original row is stamped with
	 * `rolled_back_at` as a forensic marker. Reversals are themselves
	 * rollback-able by the same mechanism.
	 *
	 * @param array<string, mixed> $params
	 * @return array{job_id: string, results: list<array<string,mixed>>, error?: string}
	 */
	public static function handle_rollback(
		array $params,
		?Adapters\Seo_Fields_Adapter $adapter = null,
		?History_Store $store = null,
		?\Closure $uuid = null,
		?\Closure $now = null,
		?History\History_Reverter_Registry $registry = null
	): array {
		$adapter  ??= Adapters\Adapter_Factory::make_primary( Adapters\Adapter_Factory::detect() );
		$store    ??= new History_Store( $GLOBALS['wpdb'] );
		$uuid     ??= static fn(): string => wp_generate_uuid4();
		$now      ??= static fn(): string => current_time( 'mysql' );
		$registry ??= ( static function () use ( $adapter ): History\History_Reverter_Registry {
			$r = new History\History_Reverter_Registry();
			$r->register( new History\Post_Reverter( $adapter ) );

			global $wpdb;
			if ( is_object( $wpdb ) ) {
				$r->register(
					new Redirects\Redirect_Collapse_Reverter(
						new Redirects\Redirect_Sink_Factory( $wpdb )
					)
				);
			}

			$r->register( new Menus\Menu_Repair_Reverter( Menus\Nav_Menu_Item_Sink::wire_with_wordpress() ) );

			$r->register(
				new Links\Link_Repair_Reverter(
					new Links\Post_Content_Sink(
						get_post:      static fn ( int $id ): ?object => get_post( $id ),
						update_post:   static fn ( array $args ): int => (int) wp_update_post( $args, false ),
						esc_url:       static fn ( string $u ): string => esc_url_raw( $u ),
						site_url:      static fn (): string => site_url(),
						normalize_url: static fn ( string $u ): string => \SeoAgent\Redirects\Redirect_Rule::normalize_url( $u ),
					)
				)
			);

			$r->register(
				new Schema\Schema_Reverter(
					adapter_resolver: static fn ( string $name ): ?Adapters\Seo_Schema_Adapter => Adapters\Adapter_Factory::by_name_schema( $name ),
				)
			);

			$r->register( new History\Attachment_Alt_Reverter() );

			$r->register( new History\Speed_Directive_Reverter() );

			$r->register( new History\Hreflang_Fix_Reverter() );

			$r->register(
				new History\Image_Fixes_Reverter(
					get_post:    static fn( int $id ): ?object => get_post( $id ) ?: null,
					update_post: static fn( array $args ): int => (int) wp_update_post( $args ),
				)
			);

			return $r;
		} )();

		$job_id_in = isset( $params['job_id'] ) && is_string( $params['job_id'] ) && $params['job_id'] !== ''
			? (string) $params['job_id']
			: null;
		$raw_ids   = is_array( $params['history_ids'] ?? null ) ? (array) $params['history_ids'] : array();

		// Require exactly one of {history_ids, job_id}. Mirror Plan 3a's tool-return shape:
		// a 200 response with an `error` key + empty results so callers can branch on isset().
		if ( $job_id_in === null && count( $raw_ids ) === 0 ) {
			return array(
				'error'   => 'rollback requires history_ids or job_id',
				'job_id'  => '',
				'results' => array(),
			);
		}
		if ( $job_id_in !== null && count( $raw_ids ) > 0 ) {
			return array(
				'error'   => 'rollback accepts only one of history_ids or job_id',
				'job_id'  => '',
				'results' => array(),
			);
		}

		// job-id mode: resolve to the still-in-effect history rows for that job.
		if ( $job_id_in !== null ) {
			$rows    = $store->find_by_job_not_rolled_back( $job_id_in );
			$raw_ids = array_map( static fn( object $r ): int => (int) $r->id, $rows );

			// No eligible rows for this job_id. Fail loudly instead of returning an
			// empty 200 — a truncated/wrong job_id must NOT read as a successful
			// no-op rollback to the caller (the chat agent).
			if ( count( $raw_ids ) === 0 ) {
				return array(
					'error'   => "no rollback-eligible history for job_id '{$job_id_in}' — already rolled back, or no such job (job_id must be the full id, not a truncated prefix)",
					'job_id'  => '',
					'results' => array(),
				);
			}
		}

		$ids     = array_slice( $raw_ids, 0, self::ROLLBACK_MAX_IDS );
		$job_id  = $uuid();
		$user_id = function_exists( 'get_current_user_id' ) ? ( get_current_user_id() ?: null ) : null;

		// Wrap the batch in a wpdb transaction for crash safety. Per-row failures are
		// still recorded as status='failed' (Plan 3a semantics); the transaction only
		// protects against a fatal exception or DB outage mid-loop.
		$wpdb   = $GLOBALS['wpdb'] ?? null;
		$can_tx = is_object( $wpdb ) && method_exists( $wpdb, 'query' );
		if ( $can_tx ) {
			// Transaction control statements have no user input — safe to issue
			// raw. No caching applicable for SQL transaction commands.
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
			$wpdb->query( 'START TRANSACTION' );
		}

		$results = array();
		try {
			foreach ( $ids as $raw_id ) {
				$id  = (int) $raw_id;
				$row = $store->get( $id );
				if ( $row === null ) {
					$results[] = array(
						'history_id' => $id,
						'status'     => 'not_found',
					);
					continue;
				}
				if ( ! empty( $row->rolled_back_at ) ) {
					$results[] = array(
						'history_id' => $id,
						'status'     => 'skipped',
						'reason'     => 'already rolled back',
					);
					continue;
				}
				$target_type = (string) ( $row->target_type ?? 'post' );
				$reverter    = $registry->for( $target_type );
				if ( $reverter === null ) {
					$results[] = array(
						'history_id' => $id,
						'status'     => 'skipped',
						'reason'     => "no reverter registered for target_type '{$target_type}'",
					);
					continue;
				}

				$outcome = $reverter->revert( $row );
				switch ( $outcome['status'] ) {
					case 'rolled_back':
						$store->insert(
							array(
								'post_id'      => (int) ( $row->post_id ?? 0 ),
								'target_type'  => $target_type,
								'target_key'   => $row->target_key ?? null,
								'job_id'       => $job_id,
								'field'        => (string) ( $row->field ?? '' ),
								'before_value' => $outcome['before_now'] ?? null,
								'after_value'  => $row->before_value ?? null,
								'status'       => 'applied',
								'reason'       => 'rollback of #' . $id,
								'user_id'      => $user_id,
							)
						);
						$store->mark_rolled_back( $id, $now() );
						$results[] = array(
							'history_id' => $id,
							'status'     => 'rolled_back',
						);
						break;

					case 'skipped':
						$results[] = array(
							'history_id' => $id,
							'status'     => 'skipped',
							'reason'     => $outcome['reason'] ?? '',
						);
						break;

					case 'failed':
						$results[] = array(
							'history_id' => $id,
							'status'     => 'failed',
							'reason'     => $outcome['reason'] ?? '',
						);
						break;
				}
			}
			if ( $can_tx ) {
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
				$wpdb->query( 'COMMIT' );
			}
		} catch ( \Throwable $e ) {
			if ( $can_tx ) {
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
				$wpdb->query( 'ROLLBACK' );
			}
			throw $e;
		}

		return array(
			'job_id'  => $job_id,
			'results' => $results,
		);
	}

	/**
	 * @param array<string, mixed> $params
	 * @return array<string, mixed>
	 */
	public static function handle_create_job( array $params, ?Jobs_Store $store = null ): array {
		$store ??= new Jobs_Store( $GLOBALS['wpdb'] );
		$job     = $store->create(
			array(
				'id'          => (string) ( $params['id'] ?? '' ),
				'user_id'     => (int) ( $params['user_id'] ?? 0 ),
				'tool_name'   => (string) ( $params['tool_name'] ?? '' ),
				'total'       => (int) ( $params['total'] ?? 0 ),
				'style_hints' => $params['style_hints'] ?? null,
				'params_json' => $params['params_json'] ?? null,
			)
		);
		return (array) $job;
	}

	/**
	 * Returns the job row, or null if not found. If a job is `running` but
	 * has been silent for >60s and started >10min ago, surface its status as
	 * `interrupted` (heuristic — the row in DB is unchanged).
	 *
	 * @return array<string, mixed>|null
	 */
	public static function handle_get_job( string $id, ?Jobs_Store $store = null ): ?array {
		$store ??= new Jobs_Store( $GLOBALS['wpdb'] );
		$job     = $store->get( $id );
		if ( $job === null ) {
			return null;
		}
		if ( ( $job->status ?? null ) === 'running' ) {
			$started      = isset( $job->started_at ) ? (int) strtotime( (string) $job->started_at ) : 0;
			$lastProgress = ! empty( $job->last_progress_at ) ? (int) strtotime( (string) $job->last_progress_at ) : 0;
			$silentFor    = time() - max( $lastProgress, $started );
			if ( $started > 0 && ( time() - $started ) > 600 && $silentFor > 60 ) {
				$arr           = (array) $job;
				$arr['status'] = 'interrupted';
				return $arr;
			}
		}
		return (array) $job;
	}

	/**
	 * @param array<string, mixed> $params
	 * @return array{ok: bool}
	 */
	public static function handle_update_job_progress( string $id, array $params, ?Jobs_Store $store = null ): array {
		$store ??= new Jobs_Store( $GLOBALS['wpdb'] );
		$store->update_progress(
			$id,
			(int) ( $params['done'] ?? 0 ),
			(int) ( $params['failed_count'] ?? 0 ),
			isset( $params['current_post_id'] ) ? (int) $params['current_post_id'] : null,
			isset( $params['current_post_title'] ) ? (string) $params['current_post_title'] : null,
		);
		return array( 'ok' => true );
	}

	/**
	 * @param array<string, mixed> $params
	 * @return array{ok: bool}
	 */
	public static function handle_mark_job_done( string $id, array $params, ?Jobs_Store $store = null ): array {
		$store ??= new Jobs_Store( $GLOBALS['wpdb'] );
		$store->mark_done( $id, (string) ( $params['status'] ?? 'completed' ) );
		return array( 'ok' => true );
	}

	/** @return array{status: string} */
	public static function handle_cancel_job( string $id, ?Jobs_Store $store = null ): array {
		$store ??= new Jobs_Store( $GLOBALS['wpdb'] );
		$store->request_cancel( $id );
		return array( 'status' => 'cancel_requested' );
	}

	/**
	 * Backend startup calls this to mark stale 'running' rows from a dead
	 * previous process as 'interrupted'. Idempotent.
	 *
	 * @param array<string, mixed> $params
	 * @return array{interrupted: int}
	 */
	public static function handle_sweep_interrupted( array $params, ?Jobs_Store $store = null ): array {
		$store ??= new Jobs_Store( $GLOBALS['wpdb'] );
		$minutes = isset( $params['minutes'] ) ? (int) $params['minutes'] : 5;
		$count   = $store->sweep_interrupted( $minutes );
		return array( 'interrupted' => $count );
	}

	/**
	 * Filtered list of jobs. Backward-compatible with the Plan 3c
	 * "find running for user" shortcut: when params include both `user_id`
	 * and `status=running`, use find_running_for_user (single-row optimization).
	 * Otherwise apply the Plan 4-B status/since/limit filter via list_jobs.
	 *
	 * Response shape: { jobs: Array<row> }. Backend wp-client must read .jobs.
	 *
	 * @param array<string, mixed> $params
	 * @return array{jobs: list<array<string, mixed>>}
	 */
	public static function handle_list_jobs( array $params, ?Jobs_Store $store = null ): array {
		$store ??= new Jobs_Store( $GLOBALS['wpdb'] );

		$hasUserId     = isset( $params['user_id'] );
		$statusRunning = ( $params['status'] ?? null ) === 'running';
		if ( $hasUserId && $statusRunning ) {
			$job = $store->find_running_for_user( (int) $params['user_id'] );
			return array( 'jobs' => $job === null ? array() : array( (array) $job ) );
		}

		$rows = $store->list_jobs(
			array(
				'status' => isset( $params['status'] ) ? (string) $params['status'] : null,
				'since'  => isset( $params['since'] ) ? (string) $params['since'] : null,
				'limit'  => isset( $params['limit'] ) ? (int) $params['limit'] : 10,
			)
		);
		return array( 'jobs' => array_map( static fn( $r ) => (array) $r, $rows ) );
	}

	private static function adapter_get( Adapters\Seo_Fields_Adapter $adapter, string $field, int $post_id ): ?string {
		return match ( $field ) {
			'title'         => $adapter->get_seo_title( $post_id ),
			'description'   => $adapter->get_seo_description( $post_id ),
			'focus_keyword' => $adapter->get_focus_keyword( $post_id ),
			'og_title'      => $adapter->get_og_title( $post_id ),
			default         => null,
		};
	}

	private static function adapter_set( Adapters\Seo_Fields_Adapter $adapter, string $field, int $post_id, string $value ): void {
		match ( $field ) {
			'title'         => $adapter->set_seo_title( $post_id, $value ),
			'description'   => $adapter->set_seo_description( $post_id, $value ),
			'focus_keyword' => $adapter->set_focus_keyword( $post_id, $value ),
			'og_title'      => $adapter->set_og_title( $post_id, $value ),
			default         => null,
		};
	}

	/**
	 * Builds the JSON-able payload forwarded to the backend /chat endpoint.
	 * Adds the Site Brief server-side (browser never sends it) and only when set.
	 *
	 * @return array<string,mixed>
	 */
	public static function build_chat_payload( string $message, string $session_id ): array {
		$payload = array(
			'message'    => $message,
			'session_id' => $session_id,
		);
		$brief   = Site_Brief::get();
		if ( $brief !== array() ) {
			$payload['site_brief'] = $brief;
		}
		$preset_names = Style_Presets::names();
		if ( array() !== $preset_names ) {
			$payload['style_preset_names'] = $preset_names;
		}
		$payload['alt_settings'] = \SeoAgent\Alt_Settings::get();
		return $payload;
	}

	/**
	 * Streaming SSE proxy. Bypasses WP_REST_Response on purpose: REST infra
	 * buffers responses, which would defeat token-by-token delivery. Any
	 * non-streaming endpoint must use the standard `return new WP_REST_Response`
	 * form instead of duplicating this exit-based path.
	 */
	public static function proxy_chat( \WP_REST_Request $request ): never {
		$message    = (string) $request->get_param( 'message' );
		$session_id = (string) $request->get_param( 'session_id' );
		if ( $message === '' ) {
			wp_send_json_error( array( 'error' => 'message required' ), 400 );
		}
		if ( $session_id === '' ) {
			wp_send_json_error( array( 'error' => 'session_id required' ), 400 );
		}

		$api_key = Settings::get_api_key();
		if ( $api_key === null ) {
			wp_send_json_error( array( 'error' => 'api key not set' ), 400 );
		}

		// PSI key is optional — only required if the user invokes the speed-audit feature.
		$psi_key = Settings::get_psi_key();

		// Allow this script to run as long as the underlying SSE stream is alive.
		// Bulk runs can exceed PHP's default max_execution_time of 60s.
		// phpcs:ignore Squiz.PHP.DiscouragedFunctions.Discouraged
		set_time_limit( 0 );

		// phpcs:ignore Squiz.PHP.DiscouragedFunctions.Discouraged
		@ini_set( 'output_buffering', '0' );
		// phpcs:ignore Squiz.PHP.DiscouragedFunctions.Discouraged
		@ini_set( 'zlib.output_compression', '0' );
		while ( ob_get_level() > 0 ) {
			ob_end_clean();
		}
		header( 'Content-Type: text/event-stream' );
		header( 'Cache-Control: no-cache' );
		header( 'X-Accel-Buffering: no' );

		$url     = Backend_Client::backend_url() . '/chat';
		$payload = wp_json_encode( self::build_chat_payload( $message, $session_id ) );

		try {
			$jwt = Backend_Client::get_jwt();
		} catch ( \Throwable $e ) {
			// Log full detail server-side so an operator can diagnose; surface a
			// generic message to the browser so we don't leak the backend URL,
			// connection-refused hostnames, or other internals.
			// phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log
			error_log( '[seo-agent] proxy_chat: get_jwt() failed: ' . $e->getMessage() );
			echo "event: error\ndata: " . wp_json_encode(
				array(
					'type'    => 'error',
					'message' => 'Could not authenticate with the SEO Agent backend. Check site logs for details.',
				)
			) . "\n\n";
			exit;
		}

		ignore_user_abort( false );

		// SSE streaming requires the cURL transport — only it exposes
		// CURLOPT_WRITEFUNCTION via the http_api_curl filter. The Streams
		// transport buffers the full response body before returning, which
		// would defeat token-by-token delivery.
		if ( ! function_exists( 'curl_init' ) ) {
			// phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log
			error_log( '[seo-agent] proxy_chat: cURL extension is not loaded; SSE streaming requires it.' );
			echo "event: error\ndata: " . wp_json_encode(
				array(
					'type'    => 'error',
					'message' => 'Server is missing the PHP cURL extension required for SSE streaming.',
				)
			) . "\n\n";
			exit;
		}

		// Stream upstream SSE bytes to the browser through the WordPress HTTP
		// API. wp_remote_post() drives the request via WP_Http_Curl; the
		// http_api_curl filter (the path explicitly endorsed by the wp.org
		// reviewer team — https://developer.wordpress.org/reference/hooks/http_api_curl/)
		// lets us attach CURLOPT_WRITEFUNCTION to the same handle WP is
		// already managing, restoring chunk-by-chunk delivery without writing
		// our own curl_* calls.
		add_filter( 'http_api_curl', array( self::class, 'configure_sse_handle' ), 10, 3 );

		// X-PSI-Key is forwarded only when the user has configured a PageSpeed
		// Insights key in Settings; the backend's speed-audit tool needs it.
		// Without it, the chat path works unchanged — Speed Audit just stays
		// unavailable to that user.
		$headers = array(
			'Content-Type'    => 'application/json',
			'Authorization'   => 'Bearer ' . $jwt,
			'X-Anthropic-Key' => $api_key,
		);
		if ( $psi_key !== null && $psi_key !== '' ) {
			$headers['X-PSI-Key'] = $psi_key;
		}

		$response = wp_remote_post(
			$url,
			array(
				'method'  => 'POST',
				'timeout' => 0, // no PHP-side timeout; the filter also forces CURLOPT_TIMEOUT=0.
				'headers' => $headers,
				'body'    => $payload,
			)
		);

		remove_filter( 'http_api_curl', array( self::class, 'configure_sse_handle' ), 10 );

		if ( is_wp_error( $response ) ) {
			// WP_Error covers DNS / TLS / CURLE_ABORTED_BY_CALLBACK (raised by
			// our progress callback when the browser disconnects). The
			// message can leak internal hostnames ("Could not resolve host:
			// backend.internal:7117"); log the full detail and surface a
			// generic SSE error event instead.
			// phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log
			error_log( '[seo-agent] proxy_chat: wp_remote_post failed: ' . $response->get_error_message() );
			echo "event: error\ndata: " . wp_json_encode(
				array(
					'type'    => 'error',
					'message' => 'Upstream connection to the SEO Agent backend failed. Check site logs for details.',
				)
			) . "\n\n";
		}
		exit;
	}

	/**
	 * Equality test against the chat-proxy endpoint URL. Used by the
	 * http_api_curl filter callback to gate which WP HTTP requests get
	 * SSE-streaming setopts attached: only our /chat round-trip, never an
	 * unrelated wp_remote_get/post elsewhere in the request lifecycle.
	 */
	public static function is_chat_proxy_url( string $url ): bool {
		return $url === Backend_Client::backend_url() . '/chat';
	}

	/**
	 * http_api_curl filter callback — installs SSE-streaming options on the
	 * cURL handle WP_Http_Curl::request() created, but only for our chat
	 * proxy URL. For every other wp_remote_* call (license check, JWT mint,
	 * health probe, third-party plugin's HTTP) we leave the handle untouched.
	 *
	 * The wp.org plugin review team's response to "we need raw curl for
	 * streaming" was: "you can use setopt with the http_api_curl hook"
	 * (https://developer.wordpress.org/reference/hooks/http_api_curl/). This
	 * method is exactly that path. The curl_setopt() calls below operate on
	 * the WP-managed handle through the documented hook surface; they are
	 * not stand-alone cURL traffic, so the curl_curl_setopt phpcs sniff is
	 * suppressed here on purpose.
	 *
	 * @param \CurlHandle|resource $handle The cURL handle wp_remote_* is about to exec.
	 * @param array<string, mixed> $r      The parsed wp_remote_* args (unused).
	 * @param string               $url    The request URL.
	 */
	public static function configure_sse_handle( $handle, $r, $url ): void {
		if ( ! self::is_chat_proxy_url( (string) $url ) ) {
			return;
		}
		// phpcs:disable WordPress.WP.AlternativeFunctions.curl_curl_setopt
		curl_setopt( $handle, CURLOPT_WRITEFUNCTION, array( self::class, 'sse_write_callback' ) );
		curl_setopt( $handle, CURLOPT_PROGRESSFUNCTION, array( self::class, 'sse_progress_callback' ) );
		curl_setopt( $handle, CURLOPT_NOPROGRESS, false );
		curl_setopt( $handle, CURLOPT_TIMEOUT, 0 );
		curl_setopt( $handle, CURLOPT_RETURNTRANSFER, false );
		// phpcs:enable WordPress.WP.AlternativeFunctions.curl_curl_setopt
	}

	/**
	 * CURLOPT_WRITEFUNCTION callback. cURL aborts the transfer when the
	 * return value differs from strlen($chunk), which is the contract we
	 * use to bail out cleanly when the browser has disconnected.
	 *
	 * @param \CurlHandle|resource|null $ch    The cURL handle (unused).
	 * @param string                    $chunk The bytes cURL just received.
	 */
	public static function sse_write_callback( $ch, string $chunk ): int {
		if ( self::is_connection_aborted() ) {
			return 0;
		}
		self::emit_sse_chunk( $chunk );
		return strlen( $chunk );
	}

	/**
	 * CURLOPT_PROGRESSFUNCTION callback. Returning non-zero aborts the
	 * transfer; we use it to break out of an in-flight stream when the
	 * browser disconnects partway through a long-running bulk job.
	 *
	 * The five-arg signature is fixed by cURL — it always passes
	 * (handle, dl_total, dl_now, ul_total, ul_now). We only need
	 * connection_aborted() state, but the parameters must stay declared so
	 * the callback matches what libcurl invokes.
	 *
	 * @param \CurlHandle|resource|null $ch
	 *
	 * phpcs:disable Generic.CodeAnalysis.UnusedFunctionParameter
	 */
	public static function sse_progress_callback( $ch = null, int $dl_total = 0, int $dl_now = 0, int $ul_total = 0, int $ul_now = 0 ): int {
		return self::is_connection_aborted() ? 1 : 0;
	}
	// phpcs:enable Generic.CodeAnalysis.UnusedFunctionParameter

	/**
	 * Indirection over PHP's native connection_aborted() so the SSE callbacks
	 * are unit-testable. The native function reads the SAPI connection state,
	 * which a test process can't fake; assigning a callable to
	 * $connection_aborted_override lets a test simulate a disconnected
	 * browser without touching production behaviour (override stays null in
	 * the live request path).
	 *
	 * @var (callable():bool)|null
	 * @internal
	 */
	public static $connection_aborted_override = null;

	private static function is_connection_aborted(): bool {
		if ( is_callable( self::$connection_aborted_override ) ) {
			return (bool) call_user_func( self::$connection_aborted_override );
		}
		return connection_aborted() !== 0;
	}

	/**
	 * Emit a raw SSE event-stream chunk straight to the client.
	 *
	 * The bytes come from an authenticated upstream (Anthropic via our Node
	 * backend) and are already framed as `text/event-stream` — escaping or
	 * filtering them would corrupt the SSE framing (`event:` / `data:` /
	 * blank-line separators) and break the chat UI. This helper exists so
	 * the intent is explicit: this is NOT HTML output, no escaping applies.
	 */
	public static function emit_sse_chunk( string $chunk ): void {
		// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		echo $chunk;
		// phpcs:ignore Generic.PHP.NoSilencedErrors.Discouraged
		@ob_flush();
		// phpcs:ignore Generic.PHP.NoSilencedErrors.Discouraged
		@flush();
	}

	/**
	 * Audit redirects across all detected sources.
	 *
	 * @param array<string, mixed> $params
	 * @return array<string, mixed>
	 */
	public static function handle_audit_redirects( array $params, ?object $auditor = null ): array {
		if ( $auditor === null ) {
			$detected = Redirects\Redirect_Source_Factory::detect();
			$sources  = Redirects\Redirect_Source_Factory::make_all( $detected );
			$checker  = URL_Status_Checker::wire_with_wordpress();
			$builder  = new Redirects\Redirect_Graph_Builder( $sources );
			$auditor  = new Redirects\Redirect_Auditor(
				graph_builder:  static fn (): Redirects\Redirect_Graph => $builder->build(),
				status_checker: $checker,
				active_sources: $detected,
			);
		}

		try {
			$audit = $auditor->run();
		} catch ( \Throwable $e ) {
			return array(
				'ok'      => false,
				'error'   => 'audit_failed',
				'message' => $e->getMessage(),
			);
		}

		return array(
			'ok'                      => true,
			'summary'                 => array(
				'total_rules'         => $audit->total_rules,
				'active_sources'      => $audit->active_sources,
				'chain_count'         => $audit->chain_count,
				'cycle_count'         => $audit->cycle_count,
				'dead_target_count'   => $audit->dead_target_count,
				'apply_blocked_count' => $audit->apply_blocked_count,
				'conflict_count'      => $audit->conflict_count,
				'warnings'            => $audit->warnings,
			),
			'samples'                 => array_map(
				static fn ( Redirects\Redirect_Chain_Preview $s ): array => array(
					'chain_head'      => $s->chain_head,
					'hops'            => $s->hops,
					'terminal'        => $s->terminal,
					'terminal_status' => $s->terminal_status,
					'head_rule'       => array(
						'plugin_source' => $s->head_plugin_source,
						'raw_row_id'    => $s->head_raw_row_id,
						'source_url'    => $s->head_source_url,
						'target_url'    => $s->head_target_url_before,
						'status_code'   => $s->head_status_code,
					),
					'after_target'    => $s->after_target,
					'apply_blocked'   => $s->apply_blocked,
				),
				$audit->samples,
			),
			'chains'                  => $audit->chains,
			'chains_more_count'       => $audit->chains_more_count,
			'cycles'                  => $audit->cycles,
			'cycles_more_count'       => $audit->cycles_more_count,
			'dead_targets'            => $audit->dead_targets,
			'dead_targets_more_count' => $audit->dead_targets_more_count,
			'conflicts'               => $audit->conflicts,
		);
	}

	/**
	 * Apply chain-collapse fixes for the supplied chain_heads.
	 *
	 * @param array<string, mixed> $params
	 * @return array<string, mixed>
	 */
	public static function handle_apply_redirect_collapse( array $params, ?object $applier = null ): array {
		$heads = isset( $params['chain_heads'] ) && is_array( $params['chain_heads'] )
			? array_values( array_filter( $params['chain_heads'], 'is_string' ) )
			: array();

		if ( count( $heads ) === 0 ) {
			return array(
				'ok'    => false,
				'error' => 'no_chains_specified',
			);
		}

		if ( count( $heads ) > Redirects\Redirect_Collapse_Applier::MAX_CHAINS_PER_APPLY ) {
			return array(
				'ok'    => false,
				'error' => 'too_many_chains',
				'max'   => Redirects\Redirect_Collapse_Applier::MAX_CHAINS_PER_APPLY,
			);
		}

		$dry_run = ! empty( $params['dry_run'] );

		if ( $applier === null ) {
			global $wpdb;
			$detected = Redirects\Redirect_Source_Factory::detect();
			$sources  = Redirects\Redirect_Source_Factory::make_all( $detected );
			$builder  = new Redirects\Redirect_Graph_Builder( $sources );
			$applier  = new Redirects\Redirect_Collapse_Applier(
				graph_builder: static fn (): Redirects\Redirect_Graph => $builder->build(),
				sink_factory:  new Redirects\Redirect_Sink_Factory( $wpdb ),
				history_store: new History_Store( $wpdb ),
				job_id:        wp_generate_uuid4(),
				user_id:       function_exists( 'get_current_user_id' ) ? (int) get_current_user_id() : 0,
			);
		}

		try {
			return $applier->apply( $heads, $dry_run );
		} catch ( \InvalidArgumentException $e ) {
			return array(
				'ok'    => false,
				'error' => 'too_many_chains',
				'max'   => Redirects\Redirect_Collapse_Applier::MAX_CHAINS_PER_APPLY,
			);
		} catch ( \Throwable $e ) {
			return array(
				'ok'      => false,
				'error'   => 'apply_prep_failed',
				'message' => $e->getMessage(),
			);
		}
	}

	/**
	 * Audit nav menus across all registered locations.
	 *
	 * @param array<string, mixed> $params
	 * @return array<string, mixed>
	 */
	public static function handle_audit_menu( array $params, ?object $auditor = null ): array {
		if ( $auditor === null ) {
			$detected = Redirects\Redirect_Source_Factory::detect();
			$sources  = Redirects\Redirect_Source_Factory::make_all( $detected );
			$builder  = new Redirects\Redirect_Graph_Builder( $sources );
			$checker  = URL_Status_Checker::wire_with_wordpress();
			$auditor  = Menus\Menu_Auditor::wire_with_wordpress( $checker, $builder );
		}

		try {
			$audit = $auditor->run();
		} catch ( \Throwable $e ) {
			return array(
				'ok'      => false,
				'error'   => 'audit_failed',
				'message' => $e->getMessage(),
			);
		}

		return array(
			'ok'                => true,
			'summary'           => array(
				'total_menus'       => $audit->total_menus,
				'total_items'       => $audit->total_items,
				'orphan_post_count' => $audit->orphan_post_count,
				'orphan_term_count' => $audit->orphan_term_count,
				'chain_url_count'   => $audit->chain_url_count,
				'broken_url_count'  => $audit->broken_url_count,
				'duplicate_count'   => $audit->duplicate_count,
				'warnings'          => $audit->warnings,
			),
			'samples'           => array_map(
				static fn ( Menus\Menu_Item_Issue $i ): array => array(
					'menu_item_id'     => $i->menu_item_id,
					'menu_id'          => $i->menu_id,
					'menu_name'        => $i->menu_name,
					'issue_type'       => $i->issue_type,
					'item_type'        => $i->item_type,
					'object_id'        => $i->object_id,
					'current_url'      => $i->current_url,
					'current_label'    => $i->current_label,
					'suggested_action' => $i->suggested_action,
					'suggested_url'    => $i->suggested_url,
					'reason'           => $i->reason,
					'status_code'      => $i->status_code,
				),
				$audit->samples,
			),
			'issues'            => $audit->issues,
			'issues_more_count' => $audit->issues_more_count,
		);
	}

	/**
	 * Apply menu repairs for the supplied actions.
	 *
	 * @param array<string, mixed> $params
	 * @return array<string, mixed>
	 */
	public static function handle_apply_menu_repair( array $params, ?object $applier = null ): array {
		$actions = isset( $params['actions'] ) && is_array( $params['actions'] )
			? array_values(
				array_filter(
					$params['actions'],
					static fn ( $a ): bool => is_array( $a ) && isset( $a['menu_item_id'], $a['action'] )
				)
			)
			: array();

		if ( count( $actions ) === 0 ) {
			return array(
				'ok'    => false,
				'error' => 'no_actions_specified',
			);
		}

		if ( count( $actions ) > Menus\Menu_Repair_Applier::MAX_ITEMS_PER_APPLY ) {
			return array(
				'ok'    => false,
				'error' => 'too_many_actions',
				'max'   => Menus\Menu_Repair_Applier::MAX_ITEMS_PER_APPLY,
			);
		}

		$dry_run = ! empty( $params['dry_run'] );

		if ( $applier === null ) {
			global $wpdb;
			$detected = Redirects\Redirect_Source_Factory::detect();
			$sources  = Redirects\Redirect_Source_Factory::make_all( $detected );
			$builder  = new Redirects\Redirect_Graph_Builder( $sources );
			$checker  = URL_Status_Checker::wire_with_wordpress();
			$auditor  = Menus\Menu_Auditor::wire_with_wordpress( $checker, $builder );
			$applier  = new Menus\Menu_Repair_Applier(
				auditor_run:   static fn (): array => $auditor->run()->issues,
				sink:          Menus\Nav_Menu_Item_Sink::wire_with_wordpress(),
				history_store: new History_Store( $wpdb ),
				job_id:        wp_generate_uuid4(),
				user_id:       function_exists( 'get_current_user_id' ) ? (int) get_current_user_id() : 0,
			);
		}

		try {
			return $applier->apply( $actions, $dry_run );
		} catch ( \InvalidArgumentException $e ) {
			return array(
				'ok'    => false,
				'error' => 'too_many_actions',
				'max'   => Menus\Menu_Repair_Applier::MAX_ITEMS_PER_APPLY,
			);
		} catch ( \Throwable $e ) {
			return array(
				'ok'      => false,
				'error'   => 'apply_prep_failed',
				'message' => $e->getMessage(),
			);
		}
	}

	/**
	 * Audit published posts + pages for broken or chained links.
	 *
	 * Read-only. Returns Link_Audit::to_array() — `summary` (counts) plus up
	 * to 5 `samples`. This is the backing route for the audit_broken_links
	 * chat tool.
	 *
	 * @param array<string, mixed> $params
	 * @return array<string, mixed>
	 */
	public static function handle_links_audit( array $params, ?object $auditor = null ): array {
		$post_types = isset( $params['post_types'] ) && is_array( $params['post_types'] )
			? array_values( array_filter( $params['post_types'], 'is_string' ) )
			: array();
		if ( $post_types === array() ) {
			$post_types = array( 'post', 'page' );
		}

		if ( $auditor === null ) {
			$detected = Redirects\Redirect_Source_Factory::detect();
			$sources  = Redirects\Redirect_Source_Factory::make_all( $detected );
			$builder  = new Redirects\Redirect_Graph_Builder( $sources );
			$auditor  = Links\Link_Auditor::wire_with_wordpress( $builder );
		}

		try {
			$audit = $auditor->audit( $post_types );
		} catch ( \Throwable $e ) {
			return array(
				'ok'      => false,
				'error'   => 'audit_failed',
				'message' => $e->getMessage(),
			);
		}

		return $audit->to_array();
	}

	/**
	 * GET /seoagent/v1/hreflang/audit — runs the hreflang audit.
	 *
	 * Read-only. Returns Hreflang_Audit::to_array() — `summary` (counts) plus
	 * up to 5 `samples`. This is the backing route for the audit_hreflang
	 * chat tool. Exceptions wrap into an `audit_failed` envelope.
	 *
	 * @param array<string, mixed> $params  REST request params.
	 * @param object|null          $auditor Optional injected auditor (tests); production builds one.
	 * @return array<string, mixed>
	 */
	/**
	 * Schema coverage report — read-only paginated walk over posts of a given
	 * type, returning per-post current schemas plus heuristic candidate types.
	 * Backing route for the audit_schema_coverage chat tool.
	 *
	 * @param array<string, mixed>                  $params
	 * @return array<string, mixed>
	 */
	public static function handle_schema_coverage( array $params, ?object $scanner = null ): array {
		$post_type = isset( $params['post_type'] ) ? (string) $params['post_type'] : 'post';
		$limit     = isset( $params['limit'] ) ? max( 1, min( 200, (int) $params['limit'] ) ) : 50;
		$cursor    = isset( $params['cursor'] ) && $params['cursor'] !== '' ? (string) $params['cursor'] : null;

		$cache_key = 'seoagent_schema_coverage_' . substr( hash( 'sha256', "{$post_type}|{$limit}|" . ( $cursor ?? '' ) ), 0, 24 );
		$cached    = get_transient( $cache_key );
		if ( is_array( $cached ) ) {
			return $cached;
		}

		if ( $scanner === null ) {
			$detected = Adapters\Adapter_Factory::detect();
			$adapter  = Adapters\Adapter_Factory::make_schema( Adapters\Adapter_Factory::effective_schema_provider( $detected ) );
			$scanner  = new Schema\Schema_Coverage_Scanner( adapter: $adapter );
		}

		try {
			$dto = $scanner->scan( post_type: $post_type, limit: $limit, cursor: $cursor );
		} catch ( \Throwable $e ) {
			return array(
				'ok'      => false,
				'error'   => 'scan_failed',
				'message' => $e->getMessage(),
			);
		}

		$payload = array(
			'posts'       => $dto->posts,
			'next_cursor' => $dto->next_cursor,
			'totals'      => $dto->totals,
		);
		set_transient( $cache_key, $payload, HOUR_IN_SECONDS );

		return $payload;
	}

	/**
	 * Returns the rich post-data bundle the schema generator needs:
	 * id, title, bodyHtml, permalink, featuredImage, publishedAt,
	 * modifiedAt, author.name, siteName, siteLogo.
	 *
	 * @return array<string,mixed>
	 */
	public static function handle_schema_post_input( int $post_id ): array {
		$post = get_post( $post_id );
		if ( ! $post instanceof \WP_Post ) {
			return array(
				'ok'    => false,
				'error' => 'post_not_found',
			);
		}

		$author_name = '';
		$author_id   = (int) $post->post_author;
		if ( $author_id > 0 ) {
			$author = get_userdata( $author_id );
			if ( $author ) {
				$author_name = (string) $author->display_name;
			}
		}

		$featured_image = '';
		$thumb_id       = (int) get_post_thumbnail_id( $post );
		if ( $thumb_id > 0 ) {
			$src = wp_get_attachment_image_src( $thumb_id, 'full' );
			if ( is_array( $src ) && isset( $src[0] ) ) {
				$featured_image = (string) $src[0];
			}
		}

		$site_logo = '';
		$logo_id   = (int) get_theme_mod( 'custom_logo' );
		if ( $logo_id > 0 ) {
			$src = wp_get_attachment_image_src( $logo_id, 'full' );
			if ( is_array( $src ) && isset( $src[0] ) ) {
				$site_logo = (string) $src[0];
			}
		}

		return array(
			'id'            => (int) $post->ID,
			'title'         => (string) $post->post_title,
			'bodyHtml'      => (string) $post->post_content,
			'permalink'     => (string) get_permalink( $post ),
			'featuredImage' => $featured_image,
			'publishedAt'   => (string) mysql2date( 'c', $post->post_date_gmt, false ),
			'modifiedAt'    => (string) mysql2date( 'c', $post->post_modified_gmt, false ),
			'author'        => array( 'name' => $author_name ),
			'siteName'      => (string) get_bloginfo( 'name' ),
			'siteLogo'      => $site_logo,
		);
	}

	/**
	 * Schema apply — provider-aware single-post JSON-LD write with History row.
	 * Backing route for the generate_apply_schema chat tool's per-post step.
	 *
	 * @param array<string, mixed> $params
	 * @return array<string, mixed>
	 */
	public static function handle_schema_apply( array $params, ?object $writer = null ): array {
		$post_id            = isset( $params['post_id'] ) ? (int) $params['post_id'] : 0;
		$type               = isset( $params['type'] ) ? (string) $params['type'] : '';
		$jsonld             = $params['jsonld'] ?? null;
		$overwrite_existing = ! empty( $params['overwrite_existing'] );
		$job_id             = isset( $params['job_id'] ) && is_string( $params['job_id'] ) && $params['job_id'] !== ''
			? $params['job_id']
			: wp_generate_uuid4();
		$user_id            = function_exists( 'get_current_user_id' ) ? (int) get_current_user_id() : 0;

		if ( $post_id <= 0 ) {
			return array(
				'ok'    => false,
				'error' => 'post_id required',
			);
		}
		if ( ! is_array( $jsonld ) ) {
			return array(
				'ok'    => false,
				'error' => 'jsonld must be an object',
			);
		}

		$detected = Adapters\Adapter_Factory::detect();
		$provider = Adapters\Adapter_Factory::effective_schema_provider( $detected );

		if ( $writer === null ) {
			global $wpdb;
			$store  = new History_Store( $wpdb );
			$writer = new Schema\Schema_Writer(
				adapter_resolver: static fn ( string $name ): ?Adapters\Seo_Schema_Adapter => Adapters\Adapter_Factory::by_name_schema( $name ),
				history_inserter: static fn ( array $row ): int => $store->insert( $row ),
				insert_id_getter: static function (): int {
					global $wpdb;
					return (int) $wpdb->insert_id;
				},
			);
		}

		try {
			$result = $writer->apply( $provider, $post_id, $type, $jsonld, $overwrite_existing, $job_id, $user_id );
		} catch ( \InvalidArgumentException $e ) {
			return array(
				'ok'    => false,
				'error' => $e->getMessage(),
			);
		}

		// Invalidate coverage transients on successful write (broad pattern flush).
		if ( $result['status'] === 'applied' ) {
			global $wpdb;
			if ( is_object( $wpdb ) ) {
				$wpdb->query( "DELETE FROM {$wpdb->options} WHERE option_name LIKE '_transient_seoagent_schema_coverage_%' OR option_name LIKE '_transient_timeout_seoagent_schema_coverage_%'" );
			}
		}

		return $result;
	}

	/**
	 * Schema defect audit — reports required-property defects on existing post schema.
	 *
	 * @param array<string,mixed> $params
	 * @return array<string,mixed>
	 */
	public static function handle_schema_defects( array $params, ?object $auditor = null ): array {
		$post_type = isset( $params['post_type'] ) ? (string) $params['post_type'] : 'post';
		$limit     = isset( $params['limit'] ) ? max( 1, min( 200, (int) $params['limit'] ) ) : 50;
		$cursor    = isset( $params['cursor'] ) && $params['cursor'] !== '' ? (string) $params['cursor'] : null;

		if ( $auditor === null ) {
			$detected = Adapters\Adapter_Factory::detect();
			$adapter  = Adapters\Adapter_Factory::make_schema( Adapters\Adapter_Factory::effective_schema_provider( $detected ) );
			$auditor  = new Schema\Schema_Auditor( query: null, adapter: $adapter );
		}

		try {
			return $auditor->audit( post_type: $post_type, limit: $limit, cursor: $cursor );
		} catch ( \Throwable $e ) {
			return array(
				'ok'      => false,
				'error'   => 'audit_failed',
				'message' => $e->getMessage(),
			);
		}
	}

	/**
	 * Schema repair — additive backfill of missing required Article fields on existing schema.
	 *
	 * @param array<string,mixed> $params
	 * @return array{applied: list<array{post_id:int,type:string,added_fields:list<string>,history_id:int}>, skipped: list<array{post_id?:int,type?:string,field?:string,reason:string,message?:string}>}
	 */
	public static function handle_schema_repair( array $params, ?object $writer = null, ?object $adapter = null ): array {
		$ids = isset( $params['post_ids'] ) && is_array( $params['post_ids'] )
			? array_slice( array_values( array_filter( array_map( 'intval', $params['post_ids'] ), static fn ( int $n ): bool => $n > 0 ) ), 0, 50 )
			: array();

		$applied = array();
		$skipped = array();
		if ( $ids === array() ) {
			return array(
				'applied' => $applied,
				'skipped' => $skipped,
			);
		}

		$detected = Adapters\Adapter_Factory::detect();
		$provider = Adapters\Adapter_Factory::effective_schema_provider( $detected );
		if ( $adapter === null ) {
			$adapter = Adapters\Adapter_Factory::make_schema( $provider );
		}

		if ( $writer === null ) {
			global $wpdb;
			$store  = new History_Store( $wpdb );
			$writer = new Schema\Schema_Writer(
				adapter_resolver: static fn ( string $name ): ?Adapters\Seo_Schema_Adapter => Adapters\Adapter_Factory::by_name_schema( $name ),
				history_inserter: static fn ( array $row ): int => $store->insert( $row ),
				insert_id_getter: static function (): int {
					global $wpdb;
					return (int) $wpdb->insert_id;
				},
			);
		}

		$user_id = function_exists( 'get_current_user_id' ) ? (int) get_current_user_id() : 0;
		$job_id  = wp_generate_uuid4();
		$planner = new Schema\Schema_Repair_Planner();

		foreach ( $ids as $post_id ) {
			try {
				$types = array_keys( $adapter->list_schemas( $post_id ) );
				if ( $types === array() ) {
					$skipped[] = array(
						'post_id' => $post_id,
						'reason'  => 'no_schema',
					);
					continue;
				}

				$facts_input = self::handle_schema_post_input( $post_id );
				if ( ! is_array( $facts_input ) || isset( $facts_input['error'] ) ) {
					$skipped[] = array(
						'post_id' => $post_id,
						'reason'  => 'post_not_found',
					);
					continue;
				}
				$facts = Schema\Wp_Post_Facts::from_post_input( $facts_input );

				foreach ( $types as $type ) {
					if ( $type !== 'Article' ) {
						$skipped[] = array(
							'post_id' => $post_id,
							'type'    => (string) $type,
							'reason'  => 'unsupported_type',
						);
						continue;
					}
					$body = $adapter->get_schema( $post_id, 'Article' ) ?? array();
					$plan = $planner->plan( $body, $facts );

					foreach ( $plan['skipped'] as $s ) {
						$skipped[] = array(
							'post_id' => $post_id,
							'type'    => 'Article',
							'field'   => $s['field'],
							'reason'  => $s['reason'],
						);
					}
					if ( $plan['patch'] === array() ) {
						if ( $plan['skipped'] === array() ) {
							$skipped[] = array(
								'post_id' => $post_id,
								'type'    => 'Article',
								'reason'  => 'already_valid',
							);
						}
						continue;
					}

					$merged = array_merge( $body, $plan['patch'] ); // additive: patch keys are all absent in $body
					// overwrite=true writes the full merged body (original + additive patch),
					// which is why $merged is passed rather than just the patch.
					$result = $writer->apply( $provider, $post_id, 'Article', $merged, true, $job_id, $user_id );
					if ( ( $result['status'] ?? '' ) === 'applied' ) {
						$applied[] = array(
							'post_id'      => $post_id,
							'type'         => 'Article',
							'added_fields' => $plan['added_fields'],
							'history_id'   => (int) ( $result['history_id'] ?? 0 ),
						);
					} else {
						$skipped[] = array(
							'post_id' => $post_id,
							'type'    => 'Article',
							'reason'  => (string) ( $result['reason'] ?? 'write_failed' ),
						);
					}
				}
			} catch ( \Throwable $e ) {
				$skipped[] = array(
					'post_id' => $post_id,
					'reason'  => 'exception',
					'message' => $e->getMessage(),
				);
				continue;
			}
		}

		// Invalidate coverage transients on successful write (broad pattern flush).
		if ( $applied !== array() ) {
			global $wpdb;
			if ( is_object( $wpdb ) ) {
				$wpdb->query( "DELETE FROM {$wpdb->options} WHERE option_name LIKE '_transient_seoagent_schema_coverage_%' OR option_name LIKE '_transient_timeout_seoagent_schema_coverage_%'" );
			}
		}

		return array(
			'applied' => $applied,
			'skipped' => $skipped,
		);
	}

	public static function handle_hreflang_audit( array $params, ?object $auditor = null ): array {
		$post_types = isset( $params['post_types'] ) && is_array( $params['post_types'] )
			? array_values( array_filter( $params['post_types'], 'is_string' ) )
			: array();
		if ( $post_types === array() ) {
			$post_types = array( 'post', 'page' );
		}

		if ( $auditor === null ) {
			$auditor = Hreflang\Hreflang_Auditor::wire_with_wordpress();
		}

		try {
			$audit = $auditor->audit( $post_types );
		} catch ( \Throwable $e ) {
			return array(
				'ok'      => false,
				'error'   => 'audit_failed',
				'message' => $e->getMessage(),
			);
		}

		return $audit->to_array();
	}

	/**
	 * POST /seoagent/v1/hreflang/apply — additively repair hreflang on the
	 * given pages (add missing return tags + x-default). Backing route for the
	 * apply_hreflang_repair chat tool. Caps the batch at 50 page URLs.
	 *
	 * Thin glue over the already-tested Hreflang_Fixes_Writer: it builds a
	 * production cluster provider (fetch <head> -> extract tags -> cluster)
	 * mirroring Hreflang_Auditor::fetch_cluster.
	 */
	public static function handle_hreflang_apply( \WP_REST_Request $request ): \WP_REST_Response {
		$body = json_decode( (string) $request->get_body(), true );
		$body = is_array( $body ) ? $body : array();
		$urls = isset( $body['page_urls'] ) && is_array( $body['page_urls'] )
			? array_values( array_filter( array_map( 'strval', $body['page_urls'] ) ) )
			: array();
		$urls = array_slice( $urls, 0, 50 );
		if ( $urls === array() ) {
			return new \WP_REST_Response(
				array(
					'applied' => array(),
					'skipped' => array(),
				),
				200
			);
		}

		$site_url      = static fn (): string => function_exists( 'site_url' ) ? site_url() : '';
		$normalize_url = static fn ( string $u ): string => \SeoAgent\Redirects\Redirect_Rule::normalize_url( $u );

		$fetcher   = Hreflang\Head_Fetcher::wire_with_wordpress();
		$extractor = new Hreflang\Hreflang_Extractor( site_url: $site_url, normalize_url: $normalize_url );

		$provider = static function ( array $page_urls ) use ( $fetcher, $extractor ): array {
			$clusters = array();
			foreach ( $page_urls as $u ) {
				$res        = $fetcher->fetch( (string) $u );
				$tags       = is_string( $res['head_html'] ) ? $extractor->extract( $res['head_html'] ) : array();
				$clusters[] = new Hreflang\Hreflang_Cluster(
					page_url:    (string) $u,
					http_status: (int) $res['status'],
					tags:        $tags,
				);
			}
			return $clusters;
		};

		$user_id = function_exists( 'get_current_user_id' ) ? (int) get_current_user_id() : 0;
		$writer  = new Hreflang\Hreflang_Fixes_Writer( new Hreflang\Hreflang_Fix_Store(), $provider );

		return new \WP_REST_Response( $writer->apply( $urls, $user_id, wp_generate_uuid4() ), 200 );
	}

	/**
	 * Auto-repoint internal chain-URL links to their terminal destinations.
	 *
	 * Only `chain_url` repair at `all` scope is supported — any other
	 * issue_type / scope is rejected with a 400-shaped error envelope.
	 * Backing route for the apply_link_repair chat tool.
	 *
	 * @param array<string, mixed> $params
	 * @return array<string, mixed>
	 */
	public static function handle_links_apply_repair( array $params, ?object $applier = null ): array {
		$issue_type = isset( $params['issue_type'] ) ? (string) $params['issue_type'] : '';
		$scope      = isset( $params['scope'] ) ? (string) $params['scope'] : '';

		if ( $issue_type !== 'chain_url' ) {
			return array(
				'ok'    => false,
				'error' => 'unsupported_issue_type',
			);
		}
		if ( $scope !== 'all' ) {
			return array(
				'ok'    => false,
				'error' => 'unsupported_scope',
			);
		}

		if ( $applier === null ) {
			global $wpdb;
			$detected = Redirects\Redirect_Source_Factory::detect();
			$sources  = Redirects\Redirect_Source_Factory::make_all( $detected );
			$builder  = new Redirects\Redirect_Graph_Builder( $sources );
			$auditor  = Links\Link_Auditor::wire_with_wordpress( $builder );
			$sink     = new Links\Post_Content_Sink(
				get_post:      static fn ( int $id ): ?object => get_post( $id ),
				update_post:   static fn ( array $args ): int => (int) wp_update_post( $args, false ),
				esc_url:       static fn ( string $u ): string => esc_url_raw( $u ),
				site_url:      static fn (): string => site_url(),
				normalize_url: static fn ( string $u ): string => \SeoAgent\Redirects\Redirect_Rule::normalize_url( $u ),
			);
			$applier  = new Links\Link_Repair_Applier(
				auditor_run:   static fn (): array => $auditor->audit( array( 'post', 'page' ) )->issues,
				sink:          $sink,
				get_post:      static fn ( int $id ): ?object => get_post( $id ),
				history_store: new History_Store( $wpdb ),
				job_id:        wp_generate_uuid4(),
				user_id:       function_exists( 'get_current_user_id' ) ? (int) get_current_user_id() : 0,
			);
		}

		try {
			return $applier->apply_all_chain_url();
		} catch ( \Throwable $e ) {
			return array(
				'ok'      => false,
				'error'   => 'apply_prep_failed',
				'message' => $e->getMessage(),
			);
		}
	}

	/**
	 * Self-diagnose for the Settings-page support button. Returns a JSON
	 * snapshot of every check that's commonly the root cause of a "doesn't
	 * work" support ticket: backend reachability, JWT mint round-trip, JWT
	 * cache state, wp-config constants, runtime versions.
	 *
	 * No secrets in the response — the JWT cache surface only reports
	 * presence + expiry, never the token itself.
	 *
	 * @return array<string, mixed>
	 */
	public static function handle_diagnose(): array {
		$now = time();
		$out = array(
			'plugin_version' => defined( 'SEO_AGENT_VERSION' ) ? SEO_AGENT_VERSION : 'unknown',
			'wp_version'     => function_exists( 'get_bloginfo' ) ? get_bloginfo( 'version' ) : 'unknown',
			'php_version'    => PHP_VERSION,
			'site_url'       => function_exists( 'home_url' ) ? home_url() : '',
			'backend_url'    => Backend_Client::backend_url(),
		);

		// 1) wp-config constants we care about.
		$out['wp_config']         = array(
			'SEO_AGENT_JWT_SECRET'  => self::diagnose_secret_constant( 'SEO_AGENT_JWT_SECRET', 32 ),
			'SEO_AGENT_BACKEND_URL' => defined( 'SEO_AGENT_BACKEND_URL' ) ? 'set' : 'using_default',
		);
		$out['anthropic_key_set'] = Settings::get_api_key() !== null;
		$out['license_key_set']   = License::get_license_key() !== null;

		// 2) JWT cache state (no secrets in the response).
		$cached_jwt       = License::get_cached_jwt();
		$out['jwt_cache'] = array(
			'present' => is_string( $cached_jwt ) && $cached_jwt !== '',
		);

		// 3) Live backend health probe.
		$health_started = microtime( true );
		$health_resp    = wp_remote_get( Backend_Client::backend_url() . '/health', array( 'timeout' => 5 ) );
		$health_elapsed = (int) ( ( microtime( true ) - $health_started ) * 1000 );
		if ( is_wp_error( $health_resp ) ) {
			$out['backend_health'] = array(
				'status'     => 'fail',
				'error'      => 'transport_error',
				'elapsed_ms' => $health_elapsed,
			);
		} else {
			$code                  = (int) wp_remote_retrieve_response_code( $health_resp );
			$out['backend_health'] = array(
				'status'     => $code === 200 ? 'ok' : 'fail',
				'http_code'  => $code,
				'elapsed_ms' => $health_elapsed,
			);
		}

		// 4) Live JWT mint probe — ONLY if /health succeeded. Avoids spamming
		//    /auth/token with a known-broken backend (rate-limit considerate).
		if ( ( $out['backend_health']['status'] ?? '' ) === 'ok' ) {
			// Force a fresh mint by clearing cache, so we exercise the actual
			// /auth/token round-trip even if there's a valid cached token.
			License::clear_cached_jwt();
			$mint_started = microtime( true );
			try {
				$jwt             = Backend_Client::get_jwt();
				$out['jwt_mint'] = array(
					'status'     => 'ok',
					'token_len'  => strlen( $jwt ),
					'elapsed_ms' => (int) ( ( microtime( true ) - $mint_started ) * 1000 ),
				);
			} catch ( \Throwable $e ) {
				$out['jwt_mint'] = array(
					'status'     => 'fail',
					'error'      => $e->getMessage(),
					'elapsed_ms' => (int) ( ( microtime( true ) - $mint_started ) * 1000 ),
				);
			}
		} else {
			$out['jwt_mint'] = array(
				'status' => 'skipped',
				'reason' => 'backend unreachable',
			);
		}

		$out['took_ms'] = (int) ( ( microtime( true ) - $now ) * 1000 ) ?: 0;
		return $out;
	}

	/**
	 * @return string  one of "set" / "missing" / "too_short"
	 */
	private static function diagnose_secret_constant( string $name, int $min_len ): string {
		if ( ! defined( $name ) ) {
			return 'missing';
		}
		$v = (string) constant( $name );
		if ( $v === '' ) {
			return 'missing';
		}
		if ( strlen( $v ) < $min_len ) {
			return 'too_short';
		}
		return 'set';
	}

	// -------------------------------------------------------------------------
	// Audit upload proxy (Plan 22).
	// -------------------------------------------------------------------------

	private const AUDIT_MAX_BYTES = 10485760; // 10 MB

	/**
	 * Pure validation for an uploaded audit file. Returns a WP_Error to reject,
	 * or null when acceptable. Extracted so it is unit-testable without $_FILES.
	 */
	/** Permissive MIME allowlist — browsers send different types for .csv files. */
	private const AUDIT_ALLOWED_MIMES = array(
		'text/csv',
		'text/plain',
		'application/csv',
		'application/vnd.ms-excel',
		'application/octet-stream',
		'',
	);

	public static function audit_upload_guard( int $size, string $filename, string $mime = '' ): ?\WP_Error {
		if ( $size > self::AUDIT_MAX_BYTES ) {
			return new \WP_Error( 'file_too_large', __( 'CSV exceeds the 10 MB limit.', 'getseoagent' ), array( 'status' => 413 ) );
		}
		if ( ! preg_match( '/\.csv$/i', $filename ) ) {
			return new \WP_Error( 'not_csv', __( 'Please upload a .csv file.', 'getseoagent' ), array( 'status' => 400 ) );
		}
		if ( $mime !== '' && ! in_array( $mime, self::AUDIT_ALLOWED_MIMES, true ) ) {
			return new \WP_Error( 'bad_mime', __( 'Unrecognized file type. Please upload a CSV file.', 'getseoagent' ), array( 'status' => 400 ) );
		}
		return null;
	}

	public static function handle_audit_upload( \WP_REST_Request $request ): \WP_REST_Response {
		$session_id = (string) $request->get_param( 'session_id' );
		if ( $session_id === '' ) {
			return new \WP_REST_Response( array( 'error' => 'session_id required' ), 400 );
		}
		$files = $request->get_file_params();
		$file  = $files['file'] ?? null;
		if ( ! is_array( $file ) || ! isset( $file['tmp_name'], $file['size'], $file['name'] ) ) {
			return new \WP_REST_Response( array( 'error' => 'file required' ), 400 );
		}
		if ( isset( $file['error'] ) && (int) $file['error'] !== 0 ) {
			return new \WP_REST_Response( array( 'error' => 'upload_failed' ), 400 );
		}
		$guard = self::audit_upload_guard( (int) $file['size'], (string) $file['name'], (string) ( $file['type'] ?? '' ) );
		if ( $guard instanceof \WP_Error ) {
			$status = (int) ( $guard->get_error_data()['status'] ?? 400 );
			return new \WP_REST_Response(
				array(
					'error'   => $guard->get_error_code(),
					'message' => $guard->get_error_message(),
				),
				$status
			);
		}
		if ( ! is_uploaded_file( (string) $file['tmp_name'] ) ) {
			return new \WP_REST_Response( array( 'error' => 'invalid_upload' ), 400 );
		}
		$csv = (string) file_get_contents( $file['tmp_name'] ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- reading a just-uploaded temp file, not a remote/URL fetch
		$res = Backend_Client::upload_audit( $csv, $session_id );
		if ( $res['status'] === 0 ) {
			return new \WP_REST_Response( array( 'error' => 'backend_unreachable' ), 502 );
		}
		return new \WP_REST_Response( $res['data'] ?? array( 'error' => 'backend_error' ), $res['status'] );
	}

	/**
	 * GET /seoagent/v1/media/alt-audit — scan the Media Library for empty-alt images.
	 */
	public static function handle_media_alt_audit( \WP_REST_Request $request ): \WP_REST_Response {
		unset( $request );
		return new \WP_REST_Response( Media_Alt::audit(), 200 );
	}

	/**
	 * GET /seoagent/v1/media/image — return a downscaled copy of one image for vision.
	 */
	public static function handle_media_image( \WP_REST_Request $request ): \WP_REST_Response {
		$id  = (int) $request->get_param( 'id' );
		$img = Media_Alt::get_image( $id );
		return new \WP_REST_Response( $img, 200 );
	}

	/**
	 * POST /seoagent/v1/media/alt — write alt text + a reversible history row.
	 */
	public static function handle_media_set_alt( \WP_REST_Request $request ): \WP_REST_Response {
		$body = json_decode( (string) $request->get_body(), true );
		$body = is_array( $body ) ? $body : array();
		$id   = (int) ( $body['id'] ?? 0 );
		$alt  = (string) ( $body['alt'] ?? '' );
		$job  = (string) ( $body['job_id'] ?? '' );
		if ( $id <= 0 || $alt === '' ) {
			return new \WP_REST_Response( array( 'error' => 'id and alt required' ), 400 );
		}
		$user_id = function_exists( 'get_current_user_id' ) ? (int) get_current_user_id() : 0;
		return new \WP_REST_Response( Media_Alt::set_alt( $id, $alt, $job, $user_id ), 200 );
	}

	/**
	 * POST /speed/apply — apply config-plane speed fixes.
	 *
	 * Body: { fixes: SpeedFix[], template_scope?: string }. Empty fixes returns an
	 * empty result. Otherwise the writer merges directives into the store and records
	 * one reversible history row per changed directive.
	 */
	public static function handle_speed_apply( \WP_REST_Request $request ): \WP_REST_Response {
		$body  = json_decode( (string) $request->get_body(), true );
		$body  = is_array( $body ) ? $body : array();
		$fixes = isset( $body['fixes'] ) && is_array( $body['fixes'] ) ? $body['fixes'] : array();
		$scope = (string) ( $body['template_scope'] ?? 'global' );
		if ( $fixes === array() ) {
			return new \WP_REST_Response(
				array(
					'applied'     => array(),
					'history_ids' => array(),
					'skipped'     => array(),
				),
				200
			);
		}
		$user_id = function_exists( 'get_current_user_id' ) ? (int) get_current_user_id() : 0;
		$writer  = new \SeoAgent\Speed\Speed_Fixes_Writer( new \SeoAgent\Speed\Speed_Directive_Store() );
		return new \WP_REST_Response( $writer->apply( $fixes, $scope, $user_id, wp_generate_uuid4() ), 200 );
	}

	/**
	 * Valid fix IDs for the content-plane image speed endpoint (plan-28).
	 *
	 * @var string[]
	 */
	private const CONTENT_IMG_FIXES = array( 'img_dim', 'img_lazy', 'img_picture_webp' );

	/**
	 * POST /speed/apply-content — apply content-plane image speed fixes.
	 *
	 * Body: { url?: string, post_ids?: int[], fixes: string[], job_id?: string }.
	 * Exactly one of `url` / `post_ids` must be provided. `url` is resolved via
	 * `url_to_postid()`; 0 → 400 honest error. `post_ids` capped at 200.
	 * Response: { posts, history_ids, job_id } from Image_Fixes_Writer::apply_to_posts().
	 */
	public static function handle_speed_apply_content( \WP_REST_Request $request ): \WP_REST_Response {
		$url      = (string) ( $request->get_param( 'url' ) ?? '' );
		$post_ids = $request->get_param( 'post_ids' );
		$fixes    = $request->get_param( 'fixes' );
		$job_id   = (string) ( $request->get_param( 'job_id' ) ?? '' );

		$has_url = '' !== $url;
		$has_ids = is_array( $post_ids ) && array() !== $post_ids;

		// Require exactly one of url / post_ids.
		if ( $has_url === $has_ids ) {
			return new \WP_REST_Response( array( 'error' => 'pass exactly one of url or post_ids' ), 400 );
		}

		if ( ! is_array( $fixes ) || array() === $fixes ) {
			return new \WP_REST_Response( array( 'error' => 'fixes required' ), 400 );
		}

		$fixes = array_values( array_map( 'strval', $fixes ) );
		foreach ( $fixes as $f ) {
			if ( ! in_array( $f, self::CONTENT_IMG_FIXES, true ) ) {
				return new \WP_REST_Response( array( 'error' => 'unknown fix: ' . $f ), 400 );
			}
		}

		if ( $has_url ) {
			$resolved = url_to_postid( $url );
			if ( 0 === $resolved ) {
				return new \WP_REST_Response(
					array( 'error' => 'that URL is not a post/page — archives and storefronts have no editable post_content' ),
					400
				);
			}
			$ids = array( $resolved );
		} else {
			$ids = array_values( array_map( 'intval', (array) $post_ids ) );
			if ( count( $ids ) > 200 ) {
				return new \WP_REST_Response( array( 'error' => 'post_ids capped at 200 per request' ), 400 );
			}
		}

		if ( '' === $job_id ) {
			$job_id = function_exists( 'wp_generate_uuid4' ) ? wp_generate_uuid4() : uniqid( 'imgfix-', true );
		}

		$uploads = function_exists( 'wp_upload_dir' ) ? wp_upload_dir() : array(
			'baseurl' => '',
			'basedir' => '',
		);

		$writer = new Speed\Image_Fixes_Writer(
			get_post: static fn( int $id ): ?object => get_post( $id ) ?: null,
			update_post: static fn( array $args ): int => (int) wp_update_post( $args ),
			resolve_attachment_dims: static function ( string $src ): ?array {
				$id = attachment_url_to_postid( $src );
				if ( 0 === $id ) {
					// Resized variants don't resolve directly — retry with the
					// original file name (strip the -WxH suffix).
					$orig = preg_replace( '/-\d+x\d+(\.(?:jpe?g|png|gif|webp))$/i', '$1', $src );
					$id   = is_string( $orig ) && $orig !== $src ? attachment_url_to_postid( $orig ) : 0;
				}
				if ( 0 === $id ) {
					return null;
				}
				$meta = wp_get_attachment_image_src( $id, 'full' );
				return ( is_array( $meta ) && (int) $meta[1] > 0 && (int) $meta[2] > 0 )
					? array( (int) $meta[1], (int) $meta[2] )
					: null;
			},
			webp_sibling: static function ( string $src ) use ( $uploads ): ?string {
				if ( ! str_starts_with( $src, (string) $uploads['baseurl'] ) ) {
					return null; // external image — never claim a sibling.
				}
				$path = str_replace( (string) $uploads['baseurl'], (string) $uploads['basedir'], $src );
				// Two sibling conventions: extension-swap (repo convention,
				// matches Optimizer_Detector::sample_has_webp) and append.
				$swap = preg_replace( '/\.(jpe?g|png)$/i', '.webp', $path );
				if ( is_string( $swap ) && $swap !== $path && file_exists( $swap ) ) {
					return preg_replace( '/\.(jpe?g|png)$/i', '.webp', $src );
				}
				if ( file_exists( $path . '.webp' ) ) {
					return $src . '.webp';
				}
				return null;
			},
			webp_delivery_active: static fn(): bool => Optimizer_Detector::webp_delivery_active(),
			esc_url: static fn( string $u ): string => esc_url( $u ),
		);

		$result           = $writer->apply_to_posts( $ids, $fixes, function_exists( 'get_current_user_id' ) ? (int) get_current_user_id() : 0, $job_id );
		$result['job_id'] = $job_id;
		return new \WP_REST_Response( $result );
	}

	/**
	 * GET /seoagent/v1/style-presets — list all saved style presets.
	 */
	public static function handle_get_style_presets(): \WP_REST_Response {
		return new \WP_REST_Response( array( 'presets' => Style_Presets::get_all() ) );
	}

	/**
	 * POST /seoagent/v1/style-presets — save (create or overwrite) a named preset.
	 *
	 * Body: { name: string, hints: string }
	 */
	public static function handle_save_style_preset( \WP_REST_Request $request ): \WP_REST_Response {
		$result = Style_Presets::save_preset(
			(string) ( $request->get_param( 'name' ) ?? '' ),
			(string) ( $request->get_param( 'hints' ) ?? '' )
		);
		return new \WP_REST_Response( $result, isset( $result['error'] ) ? 400 : 200 );
	}

	/**
	 * POST /seoagent/v1/style-presets/delete — delete a named preset.
	 *
	 * Body: { name: string }. Uses POST + body to support arbitrary UTF-8 names.
	 */
	public static function handle_delete_style_preset( \WP_REST_Request $request ): \WP_REST_Response {
		$result = Style_Presets::delete_preset( (string) ( $request->get_param( 'name' ) ?? '' ) );
		return new \WP_REST_Response( $result, isset( $result['error'] ) ? 400 : 200 );
	}

	/**
	 * GET /seoagent/v1/prompt-library — list all saved task prompts.
	 */
	public static function handle_get_prompt_library(): \WP_REST_Response {
		return new \WP_REST_Response( array( 'prompts' => Prompt_Library::get_all() ) );
	}

	/**
	 * POST /seoagent/v1/prompt-library — save (create or overwrite) a named prompt.
	 *
	 * Body: { name: string, prompt: string }
	 */
	public static function handle_save_prompt( \WP_REST_Request $request ): \WP_REST_Response {
		$result = Prompt_Library::save_prompt(
			(string) ( $request->get_param( 'name' ) ?? '' ),
			(string) ( $request->get_param( 'prompt' ) ?? '' )
		);
		return new \WP_REST_Response( $result, isset( $result['error'] ) ? 400 : 200 );
	}

	/**
	 * POST /seoagent/v1/prompt-library/delete — delete a named prompt.
	 *
	 * Body: { name: string }. Uses POST + body to support arbitrary UTF-8 names.
	 */
	public static function handle_delete_prompt( \WP_REST_Request $request ): \WP_REST_Response {
		$result = Prompt_Library::delete_prompt( (string) ( $request->get_param( 'name' ) ?? '' ) );
		return new \WP_REST_Response( $result, isset( $result['error'] ) ? 400 : 200 );
	}
}
