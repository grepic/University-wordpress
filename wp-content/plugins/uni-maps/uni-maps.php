<?php
/**
 * Plugin Name:       University Maps & GIS
 * Description:       Locations with an accessible Leaflet/OpenStreetMap map (with a text list fallback) for any content type with coordinates, plus a titled embed for existing ArcGIS/GIS apps.
 * Version:           0.1.0
 * Requires at least: 6.5
 * Requires PHP:      8.1
 * Requires Plugins:  uni-core
 * Author:            Grepic Corporation
 * License:           GPL-2.0-or-later
 * Text Domain:       uni-maps
 * University Group:         Engagement
 *
 * @package Grepic\Uni
 */

defined( 'ABSPATH' ) || exit;

add_action(
	'uni_core_init',
	static function ( \Grepic\UniCore\Registry $r ) {
		$r->content_type(
			'uni_location',
			array(
				'label'    => __( 'Locations', 'uni-maps' ),
				'singular' => __( 'Location', 'uni-maps' ),
				'slug'     => 'locations',
				'icon'     => 'dashicons-location',
				'fields'   => array(
					'address' => array(
						'type'  => 'textarea',
						'label' => __( 'Address', 'uni-maps' ),
					),
					'lat'     => array(
						'type'     => 'number',
						'label'    => __( 'Latitude', 'uni-maps' ),
						'required' => true,
						'hidden'   => true,
					),
					'lng'     => array(
						'type'     => 'number',
						'label'    => __( 'Longitude', 'uni-maps' ),
						'required' => true,
						'hidden'   => true,
					),
					'phone'   => array(
						'type'  => 'tel',
						'label' => __( 'Phone', 'uni-maps' ),
					),
					'hours'   => array(
						'type'  => 'textarea',
						'label' => __( 'Hours', 'uni-maps' ),
					),
				),
			)
		);
		$r->taxonomy(
			'uni_location_type',
			array( 'uni_location' ),
			array(
				'label' => __( 'Location types', 'uni-maps' ),
				'slug'  => 'location-type',
				'terms' => array( 'Parks', 'Facilities', 'Libraries', 'Public safety', 'Schools' ),
			)
		);
	}
);

/** Every content type with a map pin (lat/lng fields): places, facilities, businesses, sites… */
function uni_maps_all_types(): array {
	$out = array();
	foreach ( \Grepic\UniCore\Registry::instance()->types() as $name => $t ) {
		if ( isset( $t['fields']['lat'], $t['fields']['lng'] ) && post_type_exists( $name ) ) {
			$out[] = $name;
		}
	}
	return $out;
}

/**
 * [uni_map type="parks" post_type="uni_location" height="420"]; post_type="all" shows every place with a pin.
 * Interactive Leaflet/OpenStreetMap map with a plain list of the same places
 * underneath, so keyboard and screen reader users get the same information.
 * Works for any content type with lat/lng fields (locations, listings, sites).
 */
add_shortcode(
	'uni_map',
	static function ( $atts ) {
		$a     = shortcode_atts(
			array(
				'type'      => '',
				'post_type' => 'uni_location',
				'height'    => '420',
			),
			$atts,
			'uni_map'
		);
		$types = 'all' === $a['post_type'] ? uni_maps_all_types() : array_filter( array_map( 'sanitize_key', explode( ',', $a['post_type'] ) ) );
		$args  = array(
			'post_type'   => 1 === count( $types ) ? reset( $types ) : $types,
			'numberposts' => 500,
		);
		if ( $a['type'] && 'uni_location' === $args['post_type'] ) {
			$args['tax_query'] = array(
				array(
					'taxonomy' => 'uni_location_type',
					'field'    => 'slug',
					'terms'    => sanitize_title( $a['type'] ),
				),
			); // phpcs:ignore WordPress.DB.SlowDBQuery
		}
		$points = array();
		$list   = '';
		foreach ( get_posts( $args ) as $p ) {
			$lat = \Grepic\UniCore\Registry::get( $p->ID, 'lat' );
			$lng = \Grepic\UniCore\Registry::get( $p->ID, 'lng' );
			if ( ! is_numeric( $lat ) || ! is_numeric( $lng ) ) {
				continue;
			}
			$points[] = array(
				'lat'   => (float) $lat,
				'lng'   => (float) $lng,
				'title' => get_the_title( $p ),
				'url'   => get_permalink( $p ),
			);
			$list    .= sprintf( '<li><a href="%s">%s</a>%s</li>', esc_url( get_permalink( $p ) ), esc_html( get_the_title( $p ) ), \Grepic\UniCore\Registry::get( $p->ID, 'address' ) ? ' – ' . esc_html( \Grepic\UniCore\Registry::get( $p->ID, 'address' ) ) : '' );
		}
		if ( ! $points ) {
			return '';
		}
		$id = 'uni-map-' . wp_unique_id();
		wp_enqueue_style( 'leaflet', apply_filters( 'uni_maps_leaflet_css', 'https://unpkg.com/leaflet@1.9.4/dist/leaflet.css' ), array(), '1.9.4' );
		wp_enqueue_script( 'leaflet', apply_filters( 'uni_maps_leaflet_js', 'https://unpkg.com/leaflet@1.9.4/dist/leaflet.js' ), array(), '1.9.4', true );
		wp_add_inline_script(
			'leaflet',
			sprintf(
				'(function(){var el=document.getElementById(%1$s);if(!el||!window.L)return;var pts=%2$s;var m=L.map(el,{scrollWheelZoom:false});L.tileLayer(%3$s,{attribution:"&copy; OpenStreetMap contributors"}).addTo(m);var b=[];pts.forEach(function(p){var mk=L.marker([p.lat,p.lng],{title:p.title,alt:p.title}).addTo(m);var a=document.createElement("a");a.href=p.url;a.textContent=p.title;mk.bindPopup(a);b.push([p.lat,p.lng]);});m.fitBounds(b,{maxZoom:15,padding:[20,20]});})();',
				wp_json_encode( $id ),
				wp_json_encode( $points ),
				wp_json_encode( apply_filters( 'uni_maps_tiles', 'https://tile.openstreetmap.org/{z}/{x}/{y}.png' ) )
			)
		);
		return sprintf(
			'<figure class="uni-map"><div id="%1$s" style="height:%2$dpx" role="img" aria-label="%3$s"></div><figcaption><details><summary>%4$s</summary><ul>%5$s</ul></details></figcaption></figure>',
			esc_attr( $id ),
			(int) $a['height'],
			/* translators: %d: number of places. */
			esc_attr( sprintf( _n( 'Map showing %d place. The same places are listed below the map.', 'Map showing %d places. The same places are listed below the map.', count( $points ), 'uni-maps' ), count( $points ) ) ),
			esc_html__( 'List of places on this map', 'uni-maps' ),
			$list
		);
	}
);

/**
 * [uni_arcgis url="https://…/apps/webappviewer/index.html?id=…" title="Zoning map"]
 * Embeds an existing GIS app (Esri ArcGIS, etc.) with a required accessible title.
 */
add_shortcode(
	'uni_arcgis',
	static function ( $atts ) {
		$a = shortcode_atts(
			array(
				'url'    => '',
				'title'  => '',
				'height' => '600',
			),
			$atts,
			'uni_arcgis'
		);
		if ( ! wp_http_validate_url( $a['url'] ) || '' === trim( $a['title'] ) ) {
			return current_user_can( 'edit_posts' ) ? '<p>' . esc_html__( 'uni_arcgis needs a valid url and a title.', 'uni-maps' ) . '</p>' : '';
		}
		return sprintf( '<iframe src="%s" title="%s" style="width:100%%;height:%dpx;border:0" loading="lazy" allowfullscreen></iframe><p><a href="%1$s">%4$s</a></p>', esc_url( $a['url'] ), esc_attr( $a['title'] ), (int) $a['height'], esc_html__( 'Open the map in full screen', 'uni-maps' ) );
	}
);
