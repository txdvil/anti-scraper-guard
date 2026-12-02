<?php
defined( 'ABSPATH' ) || exit;

class ASG_Feed {

	public static function init() {
		if ( ASG_Options::get( 'feed_disable' ) ) {
			foreach ( array( 'do_feed', 'do_feed_rdf', 'do_feed_rss', 'do_feed_rss2', 'do_feed_atom', 'do_feed_rss2_comments', 'do_feed_atom_comments' ) as $hook ) {
				add_action( $hook, array( __CLASS__, 'disable' ), 1 );
			}
			remove_action( 'wp_head', 'feed_links', 2 );
			remove_action( 'wp_head', 'feed_links_extra', 3 );
			return;
		}

		if ( ASG_Options::get( 'feed_excerpt' ) ) {
			add_filter( 'pre_option_rss_use_excerpt', array( __CLASS__, 'one' ) );
		}

		if ( ASG_Options::get( 'feed_footer' ) ) {
			add_filter( 'the_content_feed', array( __CLASS__, 'footer' ), 20 );
			add_filter( 'the_excerpt_rss', array( __CLASS__, 'footer' ), 20 );
		}

		if ( (int) ASG_Options::get( 'feed_delay' ) > 0 ) {
			add_filter( 'posts_where', array( __CLASS__, 'delay' ), 10, 2 );
		}

		if ( (int) ASG_Options::get( 'feed_limit' ) > 0 ) {
			add_filter( 'option_posts_per_rss', array( __CLASS__, 'limit' ) );
		}
	}

	public static function one() {
		return 1;
	}

	public static function disable() {
		wp_safe_redirect( home_url( '/' ), 301 );
		exit;
	}

	public static function footer( $content ) {
		$tpl = (string) ASG_Options::get( 'feed_footer_text' );
		if ( '' === trim( $tpl ) ) {
			return $content;
		}
		// Feed RSS 0.92 tidak memakai CDATA, jadi HTML akan merusak XML.
		if ( 'rss' === get_query_var( 'feed' ) ) {
			return $content . ' ' . esc_html( ASG_Options::tpl( $tpl, null, 'text' ) );
		}
		return $content . '<p>' . ASG_Options::tpl( $tpl, null, 'html' ) . '</p>';
	}

	public static function delay( $where, $query ) {
		if ( $query instanceof WP_Query && $query->is_main_query() && $query->is_feed() ) {
			global $wpdb;
			$cutoff = gmdate( 'Y-m-d H:i:s', time() - ( (int) ASG_Options::get( 'feed_delay' ) * MINUTE_IN_SECONDS ) );
			$where .= $wpdb->prepare( " AND {$wpdb->posts}.post_date_gmt <= %s", $cutoff );
		}
		return $where;
	}

	public static function limit() {
		return (int) ASG_Options::get( 'feed_limit' );
	}
}
