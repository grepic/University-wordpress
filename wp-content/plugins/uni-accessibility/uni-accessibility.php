<?php
/**
 * Plugin Name:       University Accessibility
 * Description:       WCAG 2.1 AA / ADA Title II baseline: checks content on save (alt text, headings, link text, tables, iframes, new-window links, PDFs), a whole-site scan report with a weekly rescan, visible focus, skip link, reduced motion and an accessibility statement page.
 * Version:           0.1.0
 * Requires at least: 6.5
 * Requires PHP:      8.1
 * Requires Plugins:  uni-core
 * Author:            Grepic Corporation
 * License:           GPL-2.0-or-later
 * Text Domain:       uni-accessibility
 * University Group:         Platform
 * University Required:      yes
 *
 * @package Grepic\Uni
 */

defined( 'ABSPATH' ) || exit;

require_once __DIR__ . '/includes/Checker.php';

use Grepic\Uni\Accessibility\Checker;

/** Run the content checker on save and store issues for the editor and the list screen. */
add_action(
	'save_post',
	static function ( int $post_id, WP_Post $post ) {
		if ( wp_is_post_revision( $post_id ) || ! is_post_type_viewable( $post->post_type ) ) {
			return;
		}
		$issues = Checker::check( (string) $post->post_content );
		if ( $issues ) {
			update_post_meta( $post_id, '_uni_a11y_issues', $issues );
		} else {
			delete_post_meta( $post_id, '_uni_a11y_issues' );
		}
	},
	20,
	2
);

add_action(
	'add_meta_boxes',
	static function ( $post_type ) {
		if ( is_post_type_viewable( $post_type ) ) {
			add_meta_box( 'uni-a11y', __( 'Accessibility check', 'uni-accessibility' ), 'uni_a11y_metabox', $post_type, 'side', 'high' );
		}
	}
);

function uni_a11y_metabox( WP_Post $post ): void {
	$issues = get_post_meta( $post->ID, '_uni_a11y_issues', true );
	if ( ! $issues ) {
		echo '<p>' . esc_html__( 'No problems found in the content at the last save.', 'uni-accessibility' ) . '</p>';
		return;
	}
	echo '<p>' . esc_html__( 'Fix these before publishing (WCAG 2.1 AA):', 'uni-accessibility' ) . '</p><ul style="list-style:disc;padding-left:1.2em">';
	foreach ( $issues as $issue ) {
		echo '<li>' . esc_html( Checker::message( $issue['code'] ) ) . ( $issue['context'] ? ' <code>' . esc_html( $issue['context'] ) . '</code>' : '' ) . '</li>';
	}
	echo '</ul>';
}

foreach ( array( 'post', 'page' ) as $uni_a11y_type ) {
	add_filter( "manage_{$uni_a11y_type}_posts_columns", 'uni_a11y_column' );
	add_action( "manage_{$uni_a11y_type}_posts_custom_column", 'uni_a11y_column_value', 10, 2 );
}
add_action(
	'init',
	static function () {
		foreach ( \Grepic\UniCore\Registry::instance()->types() as $name => $t ) {
			add_filter( "manage_{$name}_posts_columns", 'uni_a11y_column' );
			add_action( "manage_{$name}_posts_custom_column", 'uni_a11y_column_value', 10, 2 );
		}
	},
	30
);

function uni_a11y_column( array $cols ): array {
	$cols['uni_a11y'] = __( 'Accessibility', 'uni-accessibility' );
	return $cols;
}

function uni_a11y_column_value( string $col, int $id ): void {
	if ( 'uni_a11y' !== $col ) {
		return;
	}
	$issues = get_post_meta( $id, '_uni_a11y_issues', true );
	/* translators: %d: number of issues. */
	echo $issues ? '<strong>' . esc_html( sprintf( _n( '%d issue', '%d issues', count( $issues ), 'uni-accessibility' ), count( $issues ) ) ) . '</strong>' : esc_html__( 'OK', 'uni-accessibility' );
}

/** Skip link for classic themes (block themes get one from core). */
add_action(
	'wp_body_open',
	static function () {
		if ( ! wp_is_block_theme() ) {
			echo '<a class="skip-link screen-reader-text" href="#main">' . esc_html__( 'Skip to main content', 'uni-accessibility' ) . '</a>';
		}
	},
	1
);

/** Visible focus outline and reduced motion, even if the theme forgets. */
add_action(
	'wp_head',
	static function () {
		echo '<style id="uni-a11y-base">:focus-visible{outline:3px solid #1d4ed8;outline-offset:2px}.screen-reader-text:not(:focus){clip:rect(1px,1px,1px,1px);clip-path:inset(50%);height:1px;width:1px;margin:-1px;overflow:hidden;position:absolute;word-wrap:normal!important}@media (prefers-reduced-motion:reduce){*,*::before,*::after{animation-duration:.01ms!important;animation-iteration-count:1!important;scroll-behavior:auto!important;transition-duration:.01ms!important}}</style>';
	},
	1
);

/** Creates a draft accessibility statement on activation. */
register_activation_hook(
	__FILE__,
	static function () {
		if ( get_page_by_path( 'accessibility' ) ) {
			return;
		}
		$admin = get_option( 'admin_email' );
		wp_insert_post(
			array(
				'post_type'    => 'page',
				'post_status'  => 'draft',
				'post_title'   => 'Accessibility',
				'post_name'    => 'accessibility',
				'post_content' => "<!-- wp:paragraph --><p>We want everyone to be able to use this website. We aim to meet the Web Content Accessibility Guidelines (WCAG) 2.1 at level AA, as required for state and local governments under Title II of the Americans with Disabilities Act.</p><!-- /wp:paragraph -->\n<!-- wp:heading --><h2>Report a problem or ask for another format</h2><!-- /wp:heading -->\n<!-- wp:paragraph --><p>If something on this site is hard to use, or you need a document in another format, email <a href=\"mailto:$admin\">$admin</a>. We aim to reply within two business days.</p><!-- /wp:paragraph -->\n<!-- wp:heading --><h2>How we test</h2><!-- /wp:heading -->\n<!-- wp:paragraph --><p>We check new content automatically when it is saved, test page templates with a keyboard and screen readers, and review the site at least once a year. Last reviewed: [date].</p><!-- /wp:paragraph -->",
			)
		);
	}
);

/**
 * Whole-site scan: checks every published page and item again and keeps a summary.
 *
 * @return array{scanned:int,with_issues:int,issues:int,time:int}
 */
function uni_a11y_scan_all( int $max = 3000 ): array {
	$types = array_values( array_filter( get_post_types( array( 'public' => true ) ), 'is_post_type_viewable' ) );
	$ids   = get_posts(
		array(
			'post_type'   => $types,
			'post_status' => 'publish',
			'numberposts' => $max,
			'fields'      => 'ids',
		)
	);
	$sum   = array(
		'scanned'     => 0,
		'with_issues' => 0,
		'issues'      => 0,
		'time'        => time(),
	);
	foreach ( $ids as $id ) {
		$issues = Checker::check( (string) get_post_field( 'post_content', $id ) );
		++$sum['scanned'];
		if ( $issues ) {
			update_post_meta( $id, '_uni_a11y_issues', $issues );
			++$sum['with_issues'];
			$sum['issues'] += count( $issues );
		} else {
			delete_post_meta( $id, '_uni_a11y_issues' );
		}
	}
	update_option( 'uni_a11y_last_scan', $sum, false );
	return $sum;
}

add_action( 'uni_a11y_weekly_scan', 'uni_a11y_scan_all' );
add_action(
	'init',
	static function () {
		if ( ! wp_next_scheduled( 'uni_a11y_weekly_scan' ) ) {
			wp_schedule_event( time() + HOUR_IN_SECONDS, 'weekly', 'uni_a11y_weekly_scan' );
		}
	}
);

/** University Site → Accessibility report: what to fix, page by page, with a button to scan now. */
add_action(
	'admin_menu',
	static function () {
		add_submenu_page(
			'uni-site',
			__( 'Accessibility report', 'uni-accessibility' ),
			__( 'Accessibility report', 'uni-accessibility' ),
			'edit_others_posts',
			'uni-a11y-report',
			static function () {
				if ( isset( $_POST['uni_a11y_scan'] ) && check_admin_referer( 'uni_a11y_scan' ) ) {
					uni_a11y_scan_all();
				}
				$last = (array) get_option( 'uni_a11y_last_scan', array() );
				echo '<div class="wrap"><h1>' . esc_html__( 'Accessibility report', 'uni-accessibility' ) . '</h1>';
				if ( $last ) {
					/* translators: 1: date, 2: pages scanned, 3: pages with problems, 4: problems. */
					echo '<p>' . esc_html( sprintf( __( 'Last scan %1$s: %2$d pages checked, %3$d with problems, %4$d problems in all.', 'uni-accessibility' ), wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), (int) $last['time'] ), (int) $last['scanned'], (int) $last['with_issues'], (int) $last['issues'] ) ) . '</p>';
				}
				echo '<form method="post">';
				wp_nonce_field( 'uni_a11y_scan' );
				echo '<p><button class="button button-primary" name="uni_a11y_scan" value="1">' . esc_html__( 'Scan the whole site now', 'uni-accessibility' ) . '</button> ' . esc_html__( 'The site is also scanned every week.', 'uni-accessibility' ) . '</p></form>';
				$ids = get_posts(
					array(
						'post_type'   => 'any',
						'post_status' => 'publish',
						'numberposts' => 500,
						'fields'      => 'ids',
						'meta_key'    => '_uni_a11y_issues', // phpcs:ignore WordPress.DB.SlowDBQuery
					)
				);
				if ( ! $ids ) {
					echo '<p>' . esc_html__( 'No problems found.', 'uni-accessibility' ) . '</p></div>';
					return;
				}
				echo '<table class="widefat striped"><thead><tr><th scope="col">' . esc_html__( 'Page', 'uni-accessibility' ) . '</th><th scope="col">' . esc_html__( 'Problems', 'uni-accessibility' ) . '</th></tr></thead><tbody>';
				foreach ( $ids as $id ) {
					$list = array_map( static fn( $i ) => Checker::message( $i['code'] ), (array) get_post_meta( $id, '_uni_a11y_issues', true ) );
					echo '<tr><td><a href="' . esc_url( (string) get_edit_post_link( $id ) ) . '">' . esc_html( get_the_title( $id ) ) . '</a></td><td>' . esc_html( implode( '; ', array_unique( $list ) ) ) . '</td></tr>';
				}
				echo '</tbody></table></div>';
			}
		);
	},
	20
);
