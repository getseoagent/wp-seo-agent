<?php
declare(strict_types=1);

namespace SeoAgent;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Onboarding checklist (v1): pure logic + panel HTML for the first-run
 * activation checklist shown atop the admin page. WP-free by design — all
 * status is injected as a $status array so it unit-tests without WP/DB. The
 * admin page wires the real signals and the dismiss check.
 *
 * $status shape: [ api_key_set: bool, seo_plugin_label: string,
 *                  brief_filled: bool, has_change: bool ]
 */
final class Onboarding {

	/** Map an Adapter_Factory::detect() slug to a friendly label. */
	public static function plugin_label( string $slug ): string {
		switch ( $slug ) {
			case 'rank-math':
				return 'RankMath';
			case 'yoast':
				return 'Yoast SEO';
			case 'aioseo':
				return 'All in One SEO';
			case 'seopress':
				return 'SEOPress';
			default:
				return 'none — built-in formatting';
		}
	}

	/**
	 * @param array<string,mixed> $status
	 * @return list<array{key:string,label:string,done:bool,cta_label:string,cta_href:string,info:string}>
	 */
	public static function steps( array $status ): array {
		$api   = ! empty( $status['api_key_set'] );
		$brief = ! empty( $status['brief_filled'] );
		$chg   = ! empty( $status['has_change'] );
		$label = isset( $status['seo_plugin_label'] ) ? (string) $status['seo_plugin_label'] : '';

		return array(
			array(
				'key'       => 'api_key',
				'label'     => __( 'Connect your Anthropic API key', 'getseoagent' ),
				'done'      => $api,
				'cta_label' => __( 'Add key', 'getseoagent' ),
				'cta_href'  => '#seo_agent_api_key',
				'info'      => '',
			),
			array(
				'key'       => 'seo_plugin',
				'label'     => __( 'SEO plugin detected', 'getseoagent' ),
				'done'      => true,
				'cta_label' => '',
				'cta_href'  => '',
				'info'      => $label,
			),
			array(
				'key'       => 'site_brief',
				'label'     => __( 'Fill your Site Brief', 'getseoagent' ),
				'done'      => $brief,
				'cta_label' => __( 'Open', 'getseoagent' ),
				'cta_href'  => '#seoagent-site-brief',
				'info'      => '',
			),
			array(
				'key'       => 'first_change',
				'label'     => __( 'Apply your first SEO change', 'getseoagent' ),
				'done'      => $chg,
				'cta_label' => __( 'Open chat', 'getseoagent' ),
				'cta_href'  => '#seo-agent-root',
				'info'      => '',
			),
		);
	}

	/** @param array<string,mixed> $status */
	public static function done_count( array $status ): int {
		$n = 0;
		foreach ( self::steps( $status ) as $s ) {
			if ( $s['done'] ) {
				++$n;
			}
		}
		return $n;
	}

	/** @param array<string,mixed> $status */
	public static function is_complete( array $status ): bool {
		return self::done_count( $status ) === count( self::steps( $status ) );
	}

	/**
	 * Escaped panel HTML, or '' when complete. Pure function of $status +
	 * $dismiss_url. The dismissed check is the caller's job.
	 *
	 * @param array<string,mixed> $status
	 */
	public static function render_panel( array $status, string $dismiss_url ): string {
		if ( self::is_complete( $status ) ) {
			return '';
		}
		$steps = self::steps( $status );
		$count = self::done_count( $status );
		$total = count( $steps );

		ob_start();
		?>
		<div class="seoagent-onboarding" style="border:1px solid #c3c4c7;border-left:4px solid #2271b1;background:#fff;border-radius:4px;padding:16px 20px;margin:16px 0;max-width:640px;">
			<div style="display:flex;justify-content:space-between;align-items:baseline;">
				<strong style="font-size:14px;"><?php echo esc_html__( 'Getting started', 'getseoagent' ); ?></strong>
				<span style="color:#646970;font-size:13px;"><?php echo esc_html( sprintf( '%d / %d', $count, $total ) ); ?></span>
			</div>
			<ul style="list-style:none;margin:12px 0 0;padding:0;">
				<?php foreach ( $steps as $s ) : ?>
					<li style="margin:6px 0;">
						<span aria-hidden="true" style="font-weight:bold;color:<?php echo esc_attr( $s['done'] ? '#00a32a' : '#c3c4c7' ); ?>"><?php echo esc_html( $s['done'] ? '✓' : '○' ); ?></span>
						<span style="<?php echo esc_attr( $s['done'] ? 'color:#646970;' : '' ); ?>"><?php echo esc_html( (string) $s['label'] ); ?></span>
						<?php if ( '' !== (string) $s['info'] ) : ?>
							<span style="color:#646970;font-size:12px;">— <?php echo esc_html( (string) $s['info'] ); ?></span>
						<?php endif; ?>
						<?php if ( ! $s['done'] && '' !== (string) $s['cta_label'] && '' !== (string) $s['cta_href'] ) : ?>
							<a class="button button-small" href="<?php echo esc_url( (string) $s['cta_href'] ); ?>"><?php echo esc_html( (string) $s['cta_label'] ); ?></a>
						<?php endif; ?>
					</li>
				<?php endforeach; ?>
			</ul>
			<p style="margin:10px 0 0;"><a href="<?php echo esc_url( $dismiss_url ); ?>" style="color:#646970;font-size:12px;"><?php echo esc_html__( 'Dismiss', 'getseoagent' ); ?></a></p>
		</div>
		<?php
		return (string) ob_get_clean();
	}
}
