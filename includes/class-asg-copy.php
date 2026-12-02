<?php
defined( 'ABSPATH' ) || exit;

class ASG_Copy {

	public static function init() {
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'enqueue' ) );
		if ( ASG_Options::get( 'content_attribution' ) ) {
			add_filter( 'the_content', array( __CLASS__, 'attribution' ), 20 );
		}
	}

	public static function enqueue() {
		if ( is_user_logged_in() ) {
			return; // Editor/admin tetap bebas copy.
		}
		$source = (bool) ASG_Options::get( 'copy_source' );
		$right  = (bool) ASG_Options::get( 'no_rightclick' );
		$select = (bool) ASG_Options::get( 'no_select' );
		if ( ! $source && ! $right && ! $select ) {
			return;
		}

		$tpl  = (string) ASG_Options::get( 'copy_text' );
		$post = is_singular() ? get_queried_object() : null;

		wp_enqueue_script( 'asg-copy', ASG_URL . 'assets/copy.js', array(), ASG_VERSION, true );
		wp_localize_script( 'asg-copy', 'asgCopy', array(
			'source'     => $source ? 1 : 0,
			'min'        => max( 0, (int) ASG_Options::get( 'copy_min' ) ),
			'noRight'    => $right ? 1 : 0,
			'noSelect'   => $select ? 1 : 0,
			'singular'   => $post ? 1 : 0,
			'sourceText' => $post ? ASG_Options::tpl( $tpl, $post, 'text' ) : '',
			'sourceHtml' => $post ? ASG_Options::tpl( $tpl, $post, 'html' ) : '',
			'tpl'        => $tpl,
			'site'       => html_entity_decode( get_bloginfo( 'name' ), ENT_QUOTES, 'UTF-8' ),
		) );
	}

	public static function attribution( $content ) {
		if ( ! is_singular( 'post' ) || ! in_the_loop() || ! is_main_query() ) {
			return $content;
		}
		$tpl = (string) ASG_Options::get( 'content_attribution_text' );
		if ( '' === trim( $tpl ) ) {
			return $content;
		}
		return $content . '<p class="asg-attribution">' . ASG_Options::tpl( $tpl, get_the_ID(), 'html' ) . '</p>';
	}
}
