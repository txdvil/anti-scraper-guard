<?php
defined( 'ABSPATH' ) || exit;

class ASG_Rest {

	public static function init() {
		if ( ASG_Options::get( 'rest_block' ) ) {
			add_filter( 'rest_pre_dispatch', array( __CLASS__, 'guard' ), 10, 3 );
		}
		if ( ASG_Options::get( 'rest_hide_links' ) ) {
			remove_action( 'wp_head', 'rest_output_link_wp_head', 10 );
			remove_action( 'template_redirect', 'rest_output_link_header', 11 );
			remove_action( 'xmlrpc_rsd_apis', 'rest_output_rsd' );
		}
	}

	/**
	 * Tolak semua endpoint /wp/v2/* (posts, pages, media, users, custom post type, dll.)
	 * untuk pengunjung yang tidak login. Endpoint plugin lain (Contact Form 7, WooCommerce, dll.) tidak tersentuh.
	 */
	public static function guard( $result, $server, $request ) {
		if ( null !== $result || is_user_logged_in() ) {
			return $result;
		}
		$route = '/' . ltrim( $request->get_route(), '/' );
		if ( 0 !== strpos( $route, '/wp/v2/' ) ) {
			return $result;
		}
		foreach ( ASG_Options::lines( 'rest_whitelist' ) as $allowed ) {
			if ( 0 === strpos( $route, '/' . ltrim( $allowed, '/' ) ) ) {
				return $result;
			}
		}
		/**
		 * Filter untuk mengizinkan route tertentu dari kode lain.
		 */
		if ( apply_filters( 'asg_rest_allow_route', false, $route, $request ) ) {
			return $result;
		}

		ASG_Log::add( 'REST API: ' . $route, ASG_Bots::ip(), isset( $_SERVER['HTTP_USER_AGENT'] ) ? wp_unslash( $_SERVER['HTTP_USER_AGENT'] ) : '' ); // phpcs:ignore
		return new WP_Error( 'rest_forbidden', 'Akses ditolak.', array( 'status' => 401 ) );
	}
}
