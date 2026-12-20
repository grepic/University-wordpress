<?php
/**
 * Plugin Name:       University Alerts
 * Description:       Site-wide alert banner (information, warning, emergency) with automatic expiry; emergencies are announced to screen readers and cannot be dismissed.
 * Version:           0.1.0
 * Requires at least: 6.5
 * Requires PHP:      8.1
 * Requires Plugins:  uni-core
 * Author:            Grepic Corporation
 * License:           GPL-2.0-or-later
 * Text Domain:       uni-alerts
 * University Group:         Engagement
 *
 * @package Grepic\Uni
 */

defined( 'ABSPATH' ) || exit;

add_action(
	'uni_core_init',
	static function ( \Grepic\UniCore\Registry $r ) {
		$r->content_type(
			'uni_alert',
			array(
				'label'          => __( 'Alerts', 'uni-alerts' ),
				'singular'       => __( 'Alert', 'uni-alerts' ),
				'public'         => false,
				'archive'        => false,
				'icon'           => 'dashicons-warning',
				'menu_position'  => 4,
				'supports'       => array( 'title', 'editor', 'revisions' ),
				'display_fields' => false,
				'fields'         => array(
					'severity' => array(
						'type'     => 'select',
						'label'    => __( 'Severity', 'uni-alerts' ),
						'required' => true,
						'options'  => array(
							'info'      => __( 'Information', 'uni-alerts' ),
							'warning'   => __( 'Warning', 'uni-alerts' ),
							'emergency' => __( 'Emergency', 'uni-alerts' ),
						),
					),
					'expires'  => array(
						'type'  => 'datetime',
						'label' => __( 'Show until', 'uni-alerts' ),
						'help'  => __( 'The banner disappears automatically after this time.', 'uni-alerts' ),
					),
					'link'     => array(
						'type'  => 'url',
						'label' => __( 'More information link', 'uni-alerts' ),
					),
				),
			)
		);
	}
);

/** Currently active alerts, most severe first. */
function uni_alerts_active(): array {
	$now    = current_time( 'Y-m-d\TH:i' );
	$alerts = array_filter(
		get_posts(
			array(
				'post_type'   => 'uni_alert',
				'numberposts' => 10,
				'post_status' => 'publish',
			)
		),
		static function ( WP_Post $p ) use ( $now ) {
			$exp = \Grepic\UniCore\Registry::get( $p->ID, 'expires' );
			return '' === $exp || $exp > $now;
		}
	);
	$rank   = array(
		'emergency' => 0,
		'warning'   => 1,
		'info'      => 2,
	);
	usort( $alerts, static fn( $a, $b ) => ( $rank[ \Grepic\UniCore\Registry::get( $a->ID, 'severity' ) ] ?? 3 ) <=> ( $rank[ \Grepic\UniCore\Registry::get( $b->ID, 'severity' ) ] ?? 3 ) );
	return $alerts;
}

function uni_alerts_render(): string {
	$alerts = uni_alerts_active();
	if ( ! $alerts ) {
		return '';
	}
	$out = '<section class="uni-alerts" aria-label="' . esc_attr__( 'Alerts', 'uni-alerts' ) . '">';
	foreach ( $alerts as $p ) {
		$sev  = \Grepic\UniCore\Registry::get( $p->ID, 'severity' ) ?: 'info';
		$link = \Grepic\UniCore\Registry::get( $p->ID, 'link' );
		$key  = $p->ID . '-' . get_post_modified_time( 'U', true, $p );
		// Emergencies are announced immediately by screen readers and cannot be dismissed.
		$role = 'emergency' === $sev ? ' role="alert"' : '';
		$out .= sprintf(
			'<div class="uni-alert uni-alert--%1$s" data-uni-alert="%2$s"%3$s><div class="uni-alert__body"><strong>%4$s</strong> %5$s%6$s</div>%7$s</div>',
			esc_attr( $sev ),
			esc_attr( $key ),
			$role,
			esc_html( get_the_title( $p ) ),
			wp_kses_post( wp_strip_all_tags( $p->post_content ) ),
			$link ? ' <a href="' . esc_url( $link ) . '">' . esc_html__( 'More information', 'uni-alerts' ) . '</a>' : '',
			'emergency' === $sev ? '' : '<button type="button" class="uni-alert__close" aria-label="' . esc_attr( sprintf( /* translators: %s: alert title. */ __( 'Dismiss alert: %s', 'uni-alerts' ), get_the_title( $p ) ) ) . '">×</button>'
		);
	}
	return $out . '</section>';
}

add_action(
	'wp_body_open',
	static function () {
		echo uni_alerts_render(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in renderer.
	},
	5
);

add_action(
	'wp_enqueue_scripts',
	static function () {
		wp_register_style( 'uni-alerts', false, array(), '0.1.0' );
		wp_enqueue_style( 'uni-alerts' );
		wp_add_inline_style( 'uni-alerts', '.uni-alert{display:flex;gap:1rem;justify-content:space-between;align-items:flex-start;padding:.75rem 1rem;border-left:6px solid;font-size:1rem}.uni-alert--info{background:#eff6ff;border-color:#1d4ed8;color:#0b1f4d}.uni-alert--warning{background:#fffbeb;border-color:#b45309;color:#3b2203}.uni-alert--emergency{background:#991b1b;border-color:#450a0a;color:#fff}.uni-alert--emergency a{color:#fff}.uni-alert__close{background:none;border:0;font-size:1.5rem;line-height:1;cursor:pointer;color:inherit;min-width:44px;min-height:44px}' );
		wp_register_script( 'uni-alerts', '', array(), '0.1.0', true );
		wp_enqueue_script( 'uni-alerts' );
		wp_add_inline_script( 'uni-alerts', 'document.querySelectorAll("[data-uni-alert]").forEach(function(el){var k="uni-alert-"+el.dataset.uniAlert;try{if(localStorage.getItem(k)){el.hidden=true}}catch(e){}var b=el.querySelector(".uni-alert__close");if(b){b.addEventListener("click",function(){el.hidden=true;try{localStorage.setItem(k,"1")}catch(e){}})}});' );
	}
);
