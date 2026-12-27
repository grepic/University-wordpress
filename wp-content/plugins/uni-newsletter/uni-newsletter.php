<?php
/**
 * Plugin Name:       University Newsletter
 * Description:       Email updates sign-up with topic lists, double opt-in, one-click unsubscribe, consent record, CSV export and an optional webhook to GovDelivery, Mailchimp or any mailing tool.
 * Version:           0.1.0
 * Requires at least: 6.5
 * Requires PHP:      8.1
 * Requires Plugins:  uni-core
 * Author:            Grepic Corporation
 * License:           GPL-2.0-or-later
 * Text Domain:       uni-newsletter
 * University Group:         Engagement
 *
 * @package Grepic\Uni
 */

defined( 'ABSPATH' ) || exit;

require_once __DIR__ . '/includes/Newsletter.php';

use Grepic\Uni\Newsletter\Newsletter;

register_activation_hook( __FILE__, 'uni_newsletter_install' );

function uni_newsletter_table(): string {
	global $wpdb;
	return $wpdb->prefix . 'uni_subscribers';
}

function uni_newsletter_install(): void {
	global $wpdb;
	require_once ABSPATH . 'wp-admin/includes/upgrade.php';
	dbDelta(
		'CREATE TABLE ' . uni_newsletter_table() . " (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			email varchar(190) NOT NULL,
			lists varchar(500) NOT NULL DEFAULT '',
			status varchar(20) NOT NULL DEFAULT 'pending',
			created datetime NOT NULL,
			confirmed datetime NULL,
			PRIMARY KEY  (id),
			UNIQUE KEY email (email)
		) " . $wpdb->get_charset_collate() . ';'
	);
	update_option( 'uni_newsletter_db', '1' );
}

add_action(
	'plugins_loaded',
	static function () {
		if ( ! get_option( 'uni_newsletter_db' ) ) {
			uni_newsletter_install();
		}
	}
);

function uni_newsletter_settings(): array {
	return wp_parse_args(
		(array) get_option( 'uni_newsletter', array() ),
		array(
			'lists'   => "news | News and announcements\nevents | Events\nmeetings | Meeting agendas\nalerts | Emergency alerts",
			'webhook' => '',
			'notify'  => "uni_news = news\nuni_event = events\nuni_meeting = meetings\nuni_alert = alerts",
			'send'    => '',
		)
	);
}

function uni_newsletter_secret(): string {
	return wp_salt( 'auth' ) . 'uni-newsletter';
}

function uni_newsletter_link( string $action, string $email ): string {
	return add_query_arg(
		array(
			'uni_nl' => $action,
			'e'      => rawurlencode( $email ),
			't'      => Newsletter::token( $action, $email, uni_newsletter_secret() ),
		),
		home_url( '/' )
	);
}

function uni_newsletter_webhook( string $event, string $email, array $lists ): void {
	$url = uni_newsletter_settings()['webhook'];
	if ( $url && wp_http_validate_url( $url ) ) {
		wp_remote_post(
			$url,
			array(
				'timeout'  => 5,
				'blocking' => false,
				'headers'  => array( 'Content-Type' => 'application/json' ),
				'body'     => wp_json_encode(
					array(
						'event' => $event,
						'email' => $email,
						'lists' => $lists,
					)
				),
			)
		);
	}
}

/**
 * Starts a subscription: stores it as pending and emails the confirm link.
 *
 * @return string '' on success, or an error code.
 */
function uni_newsletter_subscribe( string $email, array $wanted ): string {
	global $wpdb;
	$email = strtolower( trim( $email ) );
	if ( ! is_email( $email ) ) {
		return 'email';
	}
	$lists = Newsletter::pick( $wanted, Newsletter::lists( uni_newsletter_settings()['lists'] ) );
	if ( ! $lists ) {
		return 'lists';
	}
	$table = uni_newsletter_table();
	// phpcs:disable WordPress.DB.DirectDatabaseQuery
	$row = $wpdb->get_row( $wpdb->prepare( 'SELECT id, status FROM %i WHERE email = %s', $table, $email ) );
	if ( $row ) {
		$wpdb->update( $table, array( 'lists' => implode( ',', $lists ) ), array( 'id' => $row->id ) );
	} else {
		$wpdb->insert(
			$table,
			array(
				'email'   => $email,
				'lists'   => implode( ',', $lists ),
				'status'  => 'pending',
				'created' => current_time( 'mysql', true ),
			)
		);
	}
	// phpcs:enable
	if ( ! $row || 'confirmed' !== $row->status ) {
		wp_mail(
			$email,
			/* translators: %s: site name. */
			sprintf( __( 'Confirm your email updates from %s', 'uni-newsletter' ), get_bloginfo( 'name' ) ),
			__( 'Please confirm that you want email updates. If you did not ask for them, ignore this message.', 'uni-newsletter' ) . "\n\n" . uni_newsletter_link( 'confirm', $email )
		);
	}
	return '';
}

/** Confirm and unsubscribe links. */
add_action(
	'template_redirect',
	static function () {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- signed token is the check.
		$action = sanitize_key( wp_unslash( $_GET['uni_nl'] ?? '' ) );
		if ( ! in_array( $action, array( 'confirm', 'unsubscribe' ), true ) ) {
			return;
		}
		$email = strtolower( sanitize_email( rawurldecode( wp_unslash( $_GET['e'] ?? '' ) ) ) );
		$token = sanitize_text_field( wp_unslash( $_GET['t'] ?? '' ) );
		// phpcs:enable
		if ( ! Newsletter::verify( $action, $email, $token, uni_newsletter_secret() ) ) {
			wp_die( esc_html__( 'This link is not valid.', 'uni-newsletter' ), '', array( 'response' => 400 ) );
		}
		global $wpdb;
		$table = uni_newsletter_table();
		// phpcs:disable WordPress.DB.DirectDatabaseQuery
		$row = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE email = %s', $table, $email ) );
		if ( $row && 'confirm' === $action ) {
			$wpdb->update(
				$table,
				array(
					'status'    => 'confirmed',
					'confirmed' => current_time( 'mysql', true ),
				),
				array( 'id' => $row->id )
			);
			uni_newsletter_webhook( 'subscribed', $email, explode( ',', $row->lists ) );
			$msg = __( 'Thank you. Your email updates are on.', 'uni-newsletter' );
		} else {
			if ( $row ) {
				$wpdb->update( $table, array( 'status' => 'unsubscribed' ), array( 'id' => $row->id ) );
				uni_newsletter_webhook( 'unsubscribed', $email, array() );
			}
			$msg = __( 'You will not get email updates from us any more.', 'uni-newsletter' );
		}
		// phpcs:enable
		wp_die( esc_html( $msg ), esc_html__( 'Email updates', 'uni-newsletter' ), array( 'response' => 200 ) );
	}
);

/** Unsubscribe link for outgoing newsletters (use in templates or mail tools). */
function uni_newsletter_unsubscribe_url( string $email ): string {
	return uni_newsletter_link( 'unsubscribe', $email );
}

/** Form post. */
add_action(
	'template_redirect',
	static function () {
		if ( 'POST' !== ( $_SERVER['REQUEST_METHOD'] ?? '' ) || empty( $_POST['uni_newsletter'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Missing
			return;
		}
		if ( ! wp_verify_nonce( sanitize_key( wp_unslash( $_POST['_uni_nl_nonce'] ?? '' ) ), 'uni_newsletter' ) ) {
			return;
		}
		$back = wp_get_referer() ?: home_url( '/' );
		if ( '' !== trim( (string) wp_unslash( $_POST['website'] ?? '' ) ) ) { // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
			wp_safe_redirect( add_query_arg( 'uni_nl_sent', '1', $back ) . '#uni-newsletter' );
			exit;
		}
		$ip  = 'uni_nl_' . md5( sanitize_text_field( (string) ( $_SERVER['REMOTE_ADDR'] ?? '' ) ) );
		$hit = (int) get_transient( $ip );
		set_transient( $ip, $hit + 1, HOUR_IN_SECONDS );
		$err = $hit >= 10 ? 'rate' : uni_newsletter_subscribe( sanitize_email( wp_unslash( $_POST['email'] ?? '' ) ), array_map( 'sanitize_key', (array) wp_unslash( $_POST['lists'] ?? array() ) ) );
		if ( empty( $_POST['consent'] ) ) {
			$err = 'consent';
		}
		wp_safe_redirect( add_query_arg( $err ? array( 'uni_nl_error' => $err ) : array( 'uni_nl_sent' => '1' ), $back ) . '#uni-newsletter' );
		exit;
	}
);

/** [uni_newsletter] sign-up form. */
add_shortcode(
	'uni_newsletter',
	static function () {
		$lists = Newsletter::lists( uni_newsletter_settings()['lists'] );
		// phpcs:disable WordPress.Security.NonceVerification.Recommended
		$sent = ! empty( $_GET['uni_nl_sent'] );
		$err  = sanitize_key( wp_unslash( $_GET['uni_nl_error'] ?? '' ) );
		// phpcs:enable
		$out = '<section class="uni-newsletter" id="uni-newsletter"><h2>' . esc_html__( 'Get email updates', 'uni-newsletter' ) . '</h2>';
		if ( $sent ) {
			return $out . '<p role="status">' . esc_html__( 'Almost done. Check your email and click the link to confirm.', 'uni-newsletter' ) . '</p></section>';
		}
		$msgs = array(
			'email'   => __( 'Enter an email address like name@example.com.', 'uni-newsletter' ),
			'lists'   => __( 'Choose at least one topic.', 'uni-newsletter' ),
			'consent' => __( 'Please agree so we can send you updates.', 'uni-newsletter' ),
			'rate'    => __( 'Too many sign-ups from your connection. Try again later.', 'uni-newsletter' ),
		);
		if ( isset( $msgs[ $err ] ) ) {
			$out .= '<p class="uni-error" role="alert">' . esc_html( $msgs[ $err ] ) . '</p>';
		}
		$out .= '<form method="post" action="#uni-newsletter">' . wp_nonce_field( 'uni_newsletter', '_uni_nl_nonce', true, false ) . '<input type="hidden" name="uni_newsletter" value="1">';
		$out .= '<p><label for="uni-nl-email">' . esc_html__( 'Email', 'uni-newsletter' ) . '</label><br><input id="uni-nl-email" type="email" name="email" autocomplete="email" required></p>';
		$out .= '<fieldset><legend>' . esc_html__( 'Topics', 'uni-newsletter' ) . '</legend>';
		foreach ( $lists as $key => $label ) {
			$out .= '<label><input type="checkbox" name="lists[]" value="' . esc_attr( $key ) . '" checked> ' . esc_html( $label ) . '</label><br>';
		}
		$out .= '</fieldset><p><label><input type="checkbox" name="consent" value="1"> ' . esc_html__( 'I agree to receive these emails. I can unsubscribe at any time.', 'uni-newsletter' ) . '</label></p>';
		$out .= '<p style="position:absolute;left:-9999px" aria-hidden="true"><label>Website <input type="text" name="website" tabindex="-1" autocomplete="off"></label></p>';
		return $out . '<p><button type="submit">' . esc_html__( 'Sign up', 'uni-newsletter' ) . '</button></p></form></section>';
	}
);

/** Admin: settings, counts and CSV export. */
add_action(
	'admin_init',
	static function () {
		register_setting(
			'uni_newsletter',
			'uni_newsletter',
			array(
				'sanitize_callback' => static fn( $in ) => array(
					'lists'   => sanitize_textarea_field( (string) ( $in['lists'] ?? '' ) ),
					'webhook' => esc_url_raw( (string) ( $in['webhook'] ?? '' ), array( 'https' ) ),
					'notify'  => sanitize_textarea_field( (string) ( $in['notify'] ?? '' ) ),
					'send'    => empty( $in['send'] ) ? '' : '1',
				),
			)
		);
	}
);

add_action(
	'admin_post_uni_newsletter_export',
	static function () {
		if ( ! current_user_can( 'manage_options' ) || ! check_admin_referer( 'uni_newsletter_export' ) ) {
			wp_die( '', 403 );
		}
		global $wpdb;
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT email, lists, confirmed FROM %i WHERE status = 'confirmed' ORDER BY email", uni_newsletter_table() ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		header( 'Content-Type: text/csv; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename="subscribers-' . gmdate( 'Y-m-d' ) . '.csv"' );
		$out = fopen( 'php://output', 'w' );
		fputcsv( $out, array( 'email', 'lists', 'confirmed_utc' ) );
		foreach ( $rows as $r ) {
			// Guard against spreadsheet formula injection.
			fputcsv( $out, array_map( static fn( $v ) => preg_match( '/^[=+\-@]/', (string) $v ) ? "'" . $v : $v, $r ) );
		}
		exit;
	}
);

add_action(
	'admin_menu',
	static function () {
		add_submenu_page(
			'uni-site',
			__( 'Email updates', 'uni-newsletter' ),
			__( 'Email updates', 'uni-newsletter' ),
			'manage_options',
			'uni-newsletter',
			static function () {
				global $wpdb;
				$s     = uni_newsletter_settings();
				$count = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM %i WHERE status = 'confirmed'", uni_newsletter_table() ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
				echo '<div class="wrap"><h1>' . esc_html__( 'Email updates', 'uni-newsletter' ) . '</h1>';
				/* translators: %d: number of subscribers. */
				echo '<p>' . esc_html( sprintf( _n( '%d confirmed subscriber.', '%d confirmed subscribers.', $count, 'uni-newsletter' ), $count ) ) . ' <a class="button" href="' . esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=uni_newsletter_export' ), 'uni_newsletter_export' ) ) . '">' . esc_html__( 'Download CSV', 'uni-newsletter' ) . '</a></p>';
				echo '<form method="post" action="options.php">';
				settings_fields( 'uni_newsletter' );
				echo '<p><label for="uni-nl-lists"><strong>' . esc_html__( 'Topics (one "key | Label" per line)', 'uni-newsletter' ) . '</strong></label><br><textarea class="large-text" rows="5" id="uni-nl-lists" name="uni_newsletter[lists]">' . esc_textarea( $s['lists'] ) . '</textarea></p>';
				echo '<p><label for="uni-nl-webhook"><strong>' . esc_html__( 'Webhook for your mailing tool (optional, https)', 'uni-newsletter' ) . '</strong></label><br><input class="large-text" id="uni-nl-webhook" name="uni_newsletter[webhook]" value="' . esc_attr( $s['webhook'] ) . '"><br><span class="description">' . esc_html__( 'Gets sign-ups, unsubscribes and every newly published item, so GovDelivery, Mailchimp or an SMS tool can send texts and emails.', 'uni-newsletter' ) . '</span></p>';
				echo '<p><label for="uni-nl-notify"><strong>' . esc_html__( 'Notify me: which content goes to which topic (one "content_type = topic" per line)', 'uni-newsletter' ) . '</strong></label><br><textarea class="large-text" rows="4" id="uni-nl-notify" name="uni_newsletter[notify]">' . esc_textarea( $s['notify'] ) . '</textarea></p>';
				echo '<p><label><input type="checkbox" name="uni_newsletter[send]" value="1" ' . checked( $s['send'], '1', false ) . '> ' . esc_html__( 'Email subscribers from this site when something is published (leave off if your mailing tool sends them)', 'uni-newsletter' ) . '</label></p>';
				submit_button();
				echo '</form></div>';
			}
		);
	}
);

/** Headless sign-up: POST /wp-json/uni/v1/subscribe {"email","lists":[],"consent":"1"}. */
add_action(
	'rest_api_init',
	static function () {
		register_rest_route(
			'uni/v1',
			'/subscribe',
			array(
				'methods'             => 'POST',
				'permission_callback' => '__return_true',
				'callback'            => static function ( WP_REST_Request $req ) {
					$key = 'uni_nl_' . md5( sanitize_text_field( (string) ( $_SERVER['REMOTE_ADDR'] ?? '' ) ) );
					$hit = (int) get_transient( $key );
					if ( $hit >= 10 ) {
						return new WP_REST_Response(
							array(
								'ok'     => false,
								'errors' => array( 'form' => 'too_many' ),
							),
							429
						);
					}
					set_transient( $key, $hit + 1, HOUR_IN_SECONDS );
					$p = (array) $req->get_json_params();
					if ( '' !== trim( (string) ( $p['website'] ?? '' ) ) ) {
						return new WP_REST_Response(
							array(
								'ok'     => true,
								'errors' => array(),
							),
							201
						);
					}
					if ( empty( $p['consent'] ) ) {
						return new WP_REST_Response(
							array(
								'ok'     => false,
								'errors' => array( 'consent' => 'consent_required' ),
							),
							422
						);
					}
					$err = uni_newsletter_subscribe( sanitize_email( (string) ( $p['email'] ?? '' ) ), array_map( 'sanitize_key', (array) ( $p['lists'] ?? array() ) ) );
					return $err
						? new WP_REST_Response(
							array(
								'ok'     => false,
								'errors' => array( $err => $err ),
							),
							422
						)
						: new WP_REST_Response(
							array(
								'ok'     => true,
								'errors' => array(),
							),
							201
						);
				},
			)
		);
	}
);

/**
 * "Notify me": the first time an item of a mapped type is published, tell the
 * mailing tool (webhook) and, if switched on, email confirmed subscribers of that topic.
 */
add_action(
	'transition_post_status',
	static function ( $new_status, $old_status, WP_Post $post ) {
		if ( 'publish' !== $new_status || 'publish' === $old_status || get_post_meta( $post->ID, '_uni_notified', true ) || ! apply_filters( 'uni_core_is_public', true, $post->ID ) ) {
			return;
		}
		$s      = uni_newsletter_settings();
		$topics = Newsletter::lists( $s['lists'] );
		$map    = Newsletter::notify_map( $s['notify'], $topics );
		if ( ! isset( $map[ $post->post_type ] ) ) {
			return;
		}
		update_post_meta( $post->ID, '_uni_notified', '1' );
		$topic = $map[ $post->post_type ];
		$url   = $s['webhook'];
		if ( $url && wp_http_validate_url( $url ) ) {
			wp_remote_post(
				$url,
				array(
					'timeout'  => 5,
					'blocking' => false,
					'headers'  => array( 'Content-Type' => 'application/json' ),
					'body'     => wp_json_encode(
						array(
							'event' => 'published',
							'topic' => $topic,
							'title' => get_the_title( $post ),
							'url'   => get_permalink( $post ),
							'text'  => wp_strip_all_tags( get_the_excerpt( $post ) ),
						)
					),
				)
			);
		}
		if ( '1' === $s['send'] ) {
			wp_schedule_single_event( time() + 60, 'uni_newsletter_send', array( $post->ID, $topic ) );
		}
	},
	10,
	3
);

add_action(
	'uni_newsletter_send',
	static function ( $post_id, $topic ) {
		global $wpdb;
		$post = get_post( (int) $post_id );
		if ( ! $post || 'publish' !== $post->post_status || ! apply_filters( 'uni_core_is_public', true, $post->ID ) ) {
			return;
		}
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT email, lists FROM %i WHERE status = 'confirmed'", uni_newsletter_table() ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$body = get_the_title( $post ) . "\n\n" . wp_strip_all_tags( get_the_excerpt( $post ) ) . "\n\n" . get_permalink( $post );
		foreach ( $rows as $r ) {
			if ( Newsletter::wants( (string) $r->lists, (string) $topic ) ) {
				wp_mail( $r->email, '[' . get_bloginfo( 'name' ) . '] ' . get_the_title( $post ), $body . "\n\n" . __( 'Unsubscribe:', 'uni-newsletter' ) . ' ' . uni_newsletter_link( 'unsubscribe', $r->email ) );
			}
		}
	},
	10,
	2
);
