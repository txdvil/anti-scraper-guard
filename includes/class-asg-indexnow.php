<?php
defined( 'ABSPATH' ) || exit;

/**
 * IndexNow: memberi tahu Bing, Yandex, Seznam, Naver, dll. begitu artikel terbit,
 * supaya mesin pencari mengindeks versi asli sebelum versi curian.
 */
class ASG_IndexNow {

	public static function init() {
		if ( ! ASG_Options::get( 'indexnow' ) || ! self::key() ) {
			return;
		}
		add_action( 'init', array( __CLASS__, 'serve_key' ), 0 );
		add_action( 'wp_after_insert_post', array( __CLASS__, 'ping' ), 20, 2 );
	}

	public static function key() {
		$key = (string) ASG_Options::get( 'indexnow_key' );
		return preg_match( '/^[a-zA-Z0-9-]{8,128}$/', $key ) ? $key : '';
	}

	public static function key_url() {
		return home_url( '/' . self::key() . '.txt' );
	}

	public static function serve_key() {
		$path = wp_parse_url( isset( $_SERVER['REQUEST_URI'] ) ? wp_unslash( $_SERVER['REQUEST_URI'] ) : '', PHP_URL_PATH ); // phpcs:ignore
		$want = wp_parse_url( self::key_url(), PHP_URL_PATH );
		if ( $path && $path === $want ) {
			status_header( 200 );
			header( 'Content-Type: text/plain; charset=utf-8' );
			echo esc_html( self::key() );
			exit;
		}
	}

	public static function ping( $post_id, $post ) {
		if ( wp_is_post_revision( $post_id ) || wp_is_post_autosave( $post_id ) ) {
			return;
		}
		if ( 'publish' !== $post->post_status || ! empty( $post->post_password ) || ! is_post_type_viewable( $post->post_type ) ) {
			return;
		}
		$lock = 'asg_in_' . $post_id;
		if ( get_transient( $lock ) ) {
			return;
		}
		set_transient( $lock, 1, 5 * MINUTE_IN_SECONDS );

		wp_remote_post( 'https://api.indexnow.org/indexnow', array(
			'blocking' => false,
			'timeout'  => 5,
			'headers'  => array( 'Content-Type' => 'application/json; charset=utf-8' ),
			'body'     => wp_json_encode( array(
				'host'        => wp_parse_url( home_url(), PHP_URL_HOST ),
				'key'         => self::key(),
				'keyLocation' => self::key_url(),
				'urlList'     => array( get_permalink( $post ) ),
			) ),
		) );
	}
}
