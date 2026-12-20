<?php
/**
 * Plugin Name:       University CRM (Request information)
 * Description:       Sends "Request information" and other chosen forms to the admissions CRM (Slate, Salesforce, HubSpot or any endpoint) with field mapping, the program the visitor was looking at and the campaign (UTM) they came from. Failed sends are logged and the form answer is still kept in WordPress.
 * Version:           0.1.0
 * Requires at least: 6.5
 * Requires PHP:      8.1
 * Requires Plugins:  uni-core, uni-forms
 * Author:            Grepic Corporation
 * License:           GPL-2.0-or-later
 * Text Domain:       uni-crm
 * University Group:  Engagement
 *
 * @package Grepic\Uni
 */

defined( 'ABSPATH' ) || exit;

require_once __DIR__ . '/includes/Crm.php';

use Grepic\Uni\Crm\Crm;
use Grepic\UniCore\Registry;

add_action(
	'uni_core_init',
	static function ( Registry $r ) {
		$r->extend(
			'uni_form',
			array(
				'crm' => array(
					'type'  => 'checkbox',
					'label' => __( 'Send answers to the CRM', 'uni-crm' ),
					'help'  => __( 'Settings → CRM sets where they go.', 'uni-crm' ),
				),
			)
		);
	},
	20
);

/** Settings: endpoint, format, mapping, auth header. */
function uni_crm_settings(): array {
	return wp_parse_args(
		(array) get_option( 'uni_crm', array() ),
		array(
			'endpoint' => '',
			'format'   => 'json',
			'header'   => '',
			'mapping'  => "first_name = first\nlast_name = last\nemail = email\nprogram = program",
		)
	);
}

/**
 * Sends one submission. Returns true when the CRM answered 2xx.
 *
 * @param array<string,mixed> $values Answers.
 */
function uni_crm_send( int $form_id, array $values, array $tracking = array(), string $program = '' ): bool {
	$s = uni_crm_settings();
	if ( ! $s['endpoint'] || 0 !== strpos( $s['endpoint'], 'https://' ) ) {
		return false;
	}
	$payload = Crm::payload(
		$values,
		Crm::mapping( $s['mapping'] ),
		$tracking,
		array(
			'form'    => get_the_title( $form_id ),
			'program' => $program,
			'page'    => wp_get_referer() ? (string) wp_get_referer() : '',
		)
	);
	$headers = array();
	if ( $s['header'] && preg_match( '/^([A-Za-z0-9-]{1,60}):\s*(.{1,500})$/', $s['header'], $m ) ) {
		$headers[ $m[1] ] = $m[2];
	}
	$json = 'json' === $s['format'];
	if ( $json ) {
		$headers['Content-Type'] = 'application/json';
	}
	$res  = wp_remote_post(
		$s['endpoint'],
		array(
			'timeout' => 8,
			'headers' => $headers,
			'body'    => $json ? wp_json_encode( $payload ) : $payload,
		)
	);
	$code = is_wp_error( $res ) ? 0 : (int) wp_remote_retrieve_response_code( $res );
	$ok   = $code >= 200 && $code < 300;
	if ( ! $ok ) {
		$log   = (array) get_option( 'uni_crm_log', array() );
		$log[] = array(
			'time' => current_time( 'mysql' ),
			'form' => $form_id,
			'code' => $code,
			'err'  => is_wp_error( $res ) ? $res->get_error_message() : '',
		);
		update_option( 'uni_crm_log', array_slice( $log, -20 ), false );
	}
	return $ok;
}

add_action(
	'uni_forms_submitted',
	static function ( $form_id, $values ) {
		if ( '1' !== Registry::get( (int) $form_id, 'crm' ) ) {
			return;
		}
		// phpcs:disable WordPress.Security.NonceVerification.Missing -- the form itself checked its nonce.
		$tracking = Crm::tracking( isset( $_POST['uni_utm'] ) ? wp_unslash( $_POST['uni_utm'] ) : array() ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Crm::tracking() whitelists keys and characters.
		$program  = isset( $_POST['uni_program'] ) ? sanitize_title( wp_unslash( $_POST['uni_program'] ) ) : '';
		// phpcs:enable
		uni_crm_send( (int) $form_id, (array) $values, $tracking, $program );
	},
	10,
	2
);

/** Keeps campaign values from the landing page and adds them, with the program, to forms sent to the CRM. */
add_action(
	'wp_footer',
	static function () {
		?>
<script>
(function(){try{var k=['utm_source','utm_medium','utm_campaign','utm_term','utm_content','gclid','fbclid'],q=new URLSearchParams(location.search),s=JSON.parse(sessionStorage.getItem('uniUtm')||'{}');k.forEach(function(n){if(q.get(n))s[n]=q.get(n).slice(0,200);});sessionStorage.setItem('uniUtm',JSON.stringify(s));var p=q.get('program')||'';document.querySelectorAll('form.uni-form').forEach(function(f){Object.keys(s).forEach(function(n){var i=document.createElement('input');i.type='hidden';i.name='uni_utm['+n+']';i.value=s[n];f.appendChild(i);});if(p){var i=document.createElement('input');i.type='hidden';i.name='uni_program';i.value=p;f.appendChild(i);}});}catch(e){}})();
</script>
		<?php
	},
	50
);

add_action(
	'admin_menu',
	static function () {
		add_options_page( __( 'CRM', 'uni-crm' ), __( 'CRM', 'uni-crm' ), 'manage_options', 'uni-crm', 'uni_crm_page' );
	}
);

add_action(
	'admin_init',
	static function () {
		register_setting(
			'uni_crm',
			'uni_crm',
			array(
				'sanitize_callback' => static fn( $in ) => array(
					'endpoint' => esc_url_raw( (string) ( $in['endpoint'] ?? '' ), array( 'https' ) ),
					'format'   => 'form' === ( $in['format'] ?? '' ) ? 'form' : 'json',
					'header'   => sanitize_text_field( (string) ( $in['header'] ?? '' ) ),
					'mapping'  => sanitize_textarea_field( (string) ( $in['mapping'] ?? '' ) ),
				),
			)
		);
	}
);

/** Settings → CRM. */
function uni_crm_page(): void {
	$s = uni_crm_settings();
	echo '<div class="wrap"><h1>' . esc_html__( 'CRM', 'uni-crm' ) . '</h1><form method="post" action="options.php">';
	settings_fields( 'uni_crm' );
	echo '<p><label for="uni-crm-endpoint"><strong>' . esc_html__( 'Endpoint (https)', 'uni-crm' ) . '</strong></label><br><input class="large-text" id="uni-crm-endpoint" name="uni_crm[endpoint]" value="' . esc_attr( $s['endpoint'] ) . '"><br><span class="description">' . esc_html__( 'Slate: the URL of a JSON source format. Salesforce: the Web-to-Lead address with format "form". HubSpot: the forms submission API.', 'uni-crm' ) . '</span></p>';
	echo '<p><label for="uni-crm-format"><strong>' . esc_html__( 'Format', 'uni-crm' ) . '</strong></label><br><select id="uni-crm-format" name="uni_crm[format]"><option value="json"' . selected( $s['format'], 'json', false ) . '>JSON</option><option value="form"' . selected( $s['format'], 'form', false ) . '>' . esc_html__( 'Form post', 'uni-crm' ) . '</option></select></p>';
	echo '<p><label for="uni-crm-header"><strong>' . esc_html__( 'Authorization header (optional)', 'uni-crm' ) . '</strong></label><br><input class="large-text" id="uni-crm-header" name="uni_crm[header]" value="' . esc_attr( $s['header'] ) . '" placeholder="Authorization: Basic …"></p>';
	echo '<p><label for="uni-crm-mapping"><strong>' . esc_html__( 'Field mapping, one per line: our_field = crm_field', 'uni-crm' ) . '</strong></label><br><textarea class="large-text code" rows="8" id="uni-crm-mapping" name="uni_crm[mapping]">' . esc_textarea( $s['mapping'] ) . '</textarea></p>';
	submit_button();
	echo '</form>';
	$log = array_reverse( (array) get_option( 'uni_crm_log', array() ) );
	if ( $log ) {
		echo '<h2>' . esc_html__( 'Recent failed sends', 'uni-crm' ) . '</h2><ul>';
		foreach ( $log as $l ) {
			echo '<li>' . esc_html( $l['time'] . ' · ' . get_the_title( (int) $l['form'] ) . ' · HTTP ' . $l['code'] . ' ' . $l['err'] ) . '</li>';
		}
		echo '</ul>';
	}
	echo '</div>';
}
