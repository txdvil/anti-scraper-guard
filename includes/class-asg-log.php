<?php
defined( 'ABSPATH' ) || exit;

class ASG_Log {

	const KEY = 'asg_log';
	const MAX = 100;

	public static function add( $reason, $ip, $ua ) {
		if ( ! ASG_Options::get( 'log_enabled' ) ) {
			return;
		}
		// Satu entri per IP + alasan per menit, supaya banjir bot tidak membebani database.
		$throttle = 'asg_lt_' . md5( $ip . '|' . $reason );
		if ( get_transient( $throttle ) ) {
			return;
		}
		set_transient( $throttle, 1, MINUTE_IN_SECONDS );

		$log = get_option( self::KEY, array() );
		if ( ! is_array( $log ) ) {
			$log = array();
		}
		array_unshift( $log, array(
			't'  => time(),
			'ip' => $ip,
			'ua' => substr( (string) $ua, 0, 180 ),
			'u'  => substr( isset( $_SERVER['REQUEST_URI'] ) ? wp_unslash( $_SERVER['REQUEST_URI'] ) : '', 0, 180 ), // phpcs:ignore
			'r'  => $reason,
		) );
		update_option( self::KEY, array_slice( $log, 0, self::MAX ), false );
	}

	public static function all() {
		$log = get_option( self::KEY, array() );
		return is_array( $log ) ? $log : array();
	}

	public static function clear() {
		update_option( self::KEY, array(), false );
	}
}
