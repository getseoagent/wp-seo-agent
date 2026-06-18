<?php
declare(strict_types=1);

namespace SeoAgent\Speed;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Emits stored speed directives on the front end. Reads only; an empty option emits nothing.
 */
final class Speed_Directives {

	public function __construct( private Speed_Directive_Store $store ) {}

	/** Wire WordPress hooks. Called once from the main plugin file (front end only). */
	public static function register( ?Speed_Directive_Store $store = null ): void {
		$self = new self( $store ?? new Speed_Directive_Store() );
		add_action( 'wp_head', array( $self, 'emit_head' ), 1 );
		add_filter( 'script_loader_tag', array( $self, 'filter_script_tag' ), 10, 2 );
		add_action( 'wp_enqueue_scripts', array( $self, 'apply_dequeues' ), 100 );
		add_action( 'init', array( $self, 'apply_flags' ) );
	}

	/** Current request's template scope, via WP conditional tags. */
	private function current_scope(): string {
		if ( is_front_page() ) {
			return 'front_page';
		}
		if ( is_home() ) {
			return 'home';
		}
		if ( is_page() ) {
			return 'page';
		}
		if ( is_singular() ) {
			return 'single';
		}
		if ( is_category() ) {
			return 'category';
		}
		if ( is_tag() ) {
			return 'tag';
		}
		if ( is_author() ) {
			return 'author';
		}
		if ( is_date() ) {
			return 'date';
		}
		if ( is_search() ) {
			return 'search';
		}
		if ( is_404() ) {
			return '404';
		}
		if ( is_archive() ) {
			return 'post_type_archive';
		}
		return 'unknown';
	}

	public function emit_head(): void {
		$scope      = $this->current_scope();
		$preconnect = $this->list( 'global/preconnect' );
		$dns        = $this->list( 'global/dns_prefetch' );
		$preload    = array_merge( $this->preloads( 'global/preload' ), $this->preloads( "{$scope}/preload" ) );

		foreach ( array_unique( $preconnect ) as $href ) {
			echo '<link rel="preconnect" href="' . esc_url( (string) $href ) . '" crossorigin>' . "\n";
		}
		foreach ( array_unique( $dns ) as $href ) {
			echo '<link rel="dns-prefetch" href="' . esc_url( (string) $href ) . '">' . "\n";
		}
		$seen = array();
		foreach ( $preload as $p ) {
			$url = is_array( $p ) ? (string) ( $p['url'] ?? '' ) : '';
			if ( $url === '' || isset( $seen[ $url ] ) ) {
				continue;
			}
			$seen[ $url ] = true;
			$as           = (string) ( $p['as'] ?? 'image' );
			echo '<link rel="preload" as="' . esc_attr( $as ) . '" href="' . esc_url( $url ) . '">' . "\n";
		}
	}

	/**
	 * @param string $tag    The full script tag markup.
	 * @param string $handle The script's registered handle.
	 */
	public function filter_script_tag( string $tag, string $handle ): string {
		if ( in_array( $handle, $this->list( 'global/script_defer' ), true ) && strpos( $tag, ' defer' ) === false ) {
			return str_replace( '<script ', '<script defer ', $tag );
		}
		return $tag;
	}

	public function apply_dequeues(): void {
		foreach ( $this->list( 'global/script_dequeue' ) as $handle ) {
			wp_dequeue_script( (string) $handle );
		}
	}

	public function apply_flags(): void {
		$flags = $this->store->get( 'global/flags' );
		$flags = is_array( $flags ) ? $flags : array();

		if ( ! empty( $flags['disable_emoji'] ) ) {
			remove_action( 'wp_head', 'print_emoji_detection_script', 7 );
			remove_action( 'wp_print_styles', 'print_emoji_styles' );
			remove_action( 'admin_print_scripts', 'print_emoji_detection_script' );
			remove_action( 'admin_print_styles', 'print_emoji_styles' );
		}
		if ( ! empty( $flags['disable_dashicons_frontend'] ) && ! is_admin() && ! is_user_logged_in() ) {
			add_action(
				'wp_enqueue_scripts',
				static function () {
					wp_dequeue_style( 'dashicons' );
				},
				100
			);
			// Also dequeue immediately for test/direct-call ergonomics; the hook is the effective path in production.
			wp_dequeue_style( 'dashicons' );
		}
		if ( ! empty( $flags['disable_jquery_migrate'] ) ) {
			add_action(
				'wp_default_scripts',
				static function ( $scripts ) {
					if ( isset( $scripts->registered['jquery'] ) ) {
						$deps                                = $scripts->registered['jquery']->deps ?? array();
						$scripts->registered['jquery']->deps = array_values( array_diff( $deps, array( 'jquery-migrate' ) ) );
					}
				}
			);
		}
	}

	/** @return array<int,mixed> */
	private function list( string $path ): array {
		$v = $this->store->get( $path );
		return is_array( $v ) ? $v : array();
	}

	/** @return array<int,array<string,mixed>> */
	private function preloads( string $path ): array {
		$v = $this->store->get( $path );
		return is_array( $v ) ? $v : array();
	}
}
