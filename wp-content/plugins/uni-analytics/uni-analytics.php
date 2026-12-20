<?php
/**
 * Plugin Name:       University Analytics
 * Description:       Google Analytics 4 with a consent banner and Consent Mode v2; tracks outbound referrals (bookings, donations), file downloads and contact clicks automatically. Logged-in staff are not tracked.
 * Version:           0.1.0
 * Requires at least: 6.5
 * Requires PHP:      8.1
 * Requires Plugins:  uni-core
 * Author:            Grepic Corporation
 * License:           GPL-2.0-or-later
 * Text Domain:       uni-analytics
 * University Group:         Platform
 *
 * @package Grepic\Uni
 */

defined( 'ABSPATH' ) || exit;

add_action(
	'admin_init',
	static function () {
		register_setting(
			'uni_analytics',
			'uni_analytics_ga4',
			array( 'sanitize_callback' => static fn( $v ) => preg_match( '/^G-[A-Z0-9]{4,12}$/', strtoupper( trim( (string) $v ) ) ) ? strtoupper( trim( (string) $v ) ) : '' )
		);
		register_setting( 'uni_analytics', 'uni_analytics_consent', array( 'sanitize_callback' => static fn( $v ) => in_array( $v, array( 'banner', 'none' ), true ) ? $v : 'banner' ) );
	}
);

add_action(
	'admin_menu',
	static function () {
		add_submenu_page(
			'uni-site',
			__( 'Analytics', 'uni-analytics' ),
			__( 'Analytics', 'uni-analytics' ),
			'manage_options',
			'uni-analytics',
			static function () {
				echo '<div class="wrap"><h1>' . esc_html__( 'Analytics', 'uni-analytics' ) . '</h1><form method="post" action="options.php">';
				settings_fields( 'uni_analytics' );
				printf( '<p><label for="uni-ga4">%s</label><br><input id="uni-ga4" name="uni_analytics_ga4" value="%s" placeholder="G-XXXXXXX"></p>', esc_html__( 'GA4 measurement ID', 'uni-analytics' ), esc_attr( (string) get_option( 'uni_analytics_ga4', '' ) ) );
				$c = get_option( 'uni_analytics_consent', 'banner' );
				printf( '<fieldset><legend>%s</legend><label><input type="radio" name="uni_analytics_consent" value="banner" %s> %s</label><br><label><input type="radio" name="uni_analytics_consent" value="none" %s> %s</label></fieldset>', esc_html__( 'Consent', 'uni-analytics' ), checked( $c, 'banner', false ), esc_html__( 'Ask visitors first (consent banner, Google Consent Mode)', 'uni-analytics' ), checked( $c, 'none', false ), esc_html__( 'No banner (only where the law allows)', 'uni-analytics' ) );
				submit_button();
				echo '</form></div>';
			}
		);
	}
);

/**
 * GA4 with Consent Mode v2 (denied by default) and automatic events:
 * outbound links (e.g. booking referrals, donations), file downloads, mailto/tel.
 */
add_action(
	'wp_head',
	static function () {
		$id = (string) get_option( 'uni_analytics_ga4', '' );
		if ( '' === $id || is_user_logged_in() ) {
			return;
		}
		$banner = 'banner' === get_option( 'uni_analytics_consent', 'banner' );
		?>
<script>
window.dataLayer=window.dataLayer||[];function gtag(){dataLayer.push(arguments);}
gtag('consent','default',{ad_storage:'denied',ad_user_data:'denied',ad_personalization:'denied',analytics_storage:<?php echo $banner ? "'denied'" : "'granted'"; ?>});
(function(){var m=document.cookie.match(/(?:^|; )uni_consent=(granted|denied)/);if(m&&m[1]==='granted'){gtag('consent','update',{analytics_storage:'granted'});}})();
gtag('js',new Date());gtag('config',<?php echo wp_json_encode( $id ); ?>,{anonymize_ip:true});
</script>
<?php // phpcs:ignore WordPress.WP.EnqueuedResources.NonEnqueuedScript -- must load right after the consent defaults above. ?>
<script async src="https://www.googletagmanager.com/gtag/js?id=<?php echo rawurlencode( $id ); ?>"></script>
		<?php
	},
	1
);

add_action(
	'wp_footer',
	static function () {
		if ( '' === (string) get_option( 'uni_analytics_ga4', '' ) || is_user_logged_in() ) {
			return;
		}
		if ( 'banner' === get_option( 'uni_analytics_consent', 'banner' ) ) {
			printf(
				'<div class="uni-consent" role="region" aria-label="%1$s" hidden><p>%2$s</p><button type="button" data-consent="granted">%3$s</button> <button type="button" data-consent="denied">%4$s</button></div>',
				esc_attr__( 'Cookie consent', 'uni-analytics' ),
				esc_html__( 'We use analytics cookies to understand how the site is used and improve it. No advertising cookies.', 'uni-analytics' ),
				esc_html__( 'Accept analytics', 'uni-analytics' ),
				esc_html__( 'Decline', 'uni-analytics' )
			);
		}
		?>
<style>.uni-consent{position:fixed;bottom:0;left:0;right:0;background:#111827;color:#fff;padding:1rem;z-index:9999;display:flex;gap:1rem;align-items:center;flex-wrap:wrap}.uni-consent button{min-height:44px;padding:.5rem 1rem}</style>
<script>
(function(){
var c=document.querySelector('.uni-consent');
if(c&&!/(?:^|; )uni_consent=/.test(document.cookie)){c.hidden=false;}
document.addEventListener('click',function(e){
var b=e.target.closest&&e.target.closest('[data-consent]');
if(b){var v=b.getAttribute('data-consent');document.cookie='uni_consent='+v+';path=/;max-age=15552000;SameSite=Lax';if(v==='granted'){gtag('consent','update',{analytics_storage:'granted'});}c.hidden=true;return;}
var a=e.target.closest&&e.target.closest('a[href]');if(!a)return;
var h=a.href;
if(/^(mailto|tel):/.test(h)){gtag('event','contact_click',{link_url:h});return;}
var u;try{u=new URL(h);}catch(x){return;}
if(/\.(pdf|docx?|xlsx?|pptx?|csv|zip)$/i.test(u.pathname)){gtag('event','file_download',{link_url:h,file_extension:u.pathname.split('.').pop()});}
else if(u.host!==location.host){gtag('event','outbound_click',{link_url:h,link_domain:u.host,link_text:(a.textContent||'').trim().slice(0,100)});}
});
})();
</script>
		<?php
	},
	50
);
