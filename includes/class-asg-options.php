<?php
defined( 'ABSPATH' ) || exit;

class ASG_Options {

	const KEY = 'asg_options';

	private static $cache = null;

	public static function defaults() {
		return array(
			// RSS.
			'feed_excerpt'             => 1,
			'feed_footer'              => 1,
			'feed_footer_text'         => 'Artikel "{judul}" pertama kali terbit di {situs}.',
			'feed_delay'               => 0,
			'feed_limit'               => 0,
			'feed_disable'             => 0,

			// REST API.
			'rest_block'               => 1,
			'rest_whitelist'           => '',
			'rest_hide_links'          => 1,

			// Bot scraper.
			'bot_block'                => 1,
			'bot_block_empty_ua'       => 1,
			'bot_ua_list'              => implode( "\n", array(
				'python-requests', 'python-urllib', 'Scrapy', 'aiohttp', 'httpx', 'Go-http-client',
				'HTTrack', 'Wget', 'curl/', 'libwww-perl', 'okhttp', 'Java/', 'node-fetch', 'axios/',
				'HeadlessChrome', 'PhantomJS', 'Apache-HttpClient', 'colly', 'Nutch',
			) ),
			'bot_ua_whitelist'         => implode( "\n", array( 'UptimeRobot', 'BetterUptime', 'Jetpack', 'Site24x7', 'Pingdom' ) ),
			'fake_se_block'            => 1,

			// Bot AI.
			'ai_robots'                => 0,
			'ai_block_ua'              => 0,
			'ai_list'                  => implode( "\n", array(
				'GPTBot', 'ChatGPT-User', 'OAI-SearchBot', 'CCBot', 'ClaudeBot', 'anthropic-ai',
				'Google-Extended', 'Applebot-Extended', 'Bytespider', 'PerplexityBot', 'Amazonbot',
				'meta-externalagent', 'cohere-ai', 'Diffbot', 'omgili', 'ImagesiftBot',
			) ),

			// Rate limit.
			'rate_limit'               => 0,
			'rate_limit_max'           => 60,
			'trust_cf'                 => 0,

			// Copy-paste.
			'copy_source'              => 1,
			'copy_min'                 => 40,
			'copy_text'                => 'Sumber: {judul} - {url}',
			'no_rightclick'            => 0,
			'no_select'                => 0,

			// Atribusi di artikel.
			'content_attribution'      => 0,
			'content_attribution_text' => 'Artikel ini pertama kali terbit di {situs}.',

			// IndexNow.
			'indexnow'                 => 0,
			'indexnow_key'             => '',

			// Watermark.
			'watermark'                => 0,
			'watermark_text'           => '',
			'watermark_pos'            => 'br',
			'watermark_opacity'        => 60,
			'watermark_size'           => 22,
			'watermark_min'            => 400,

			// Log.
			'log_enabled'              => 1,
		);
	}

	public static function all() {
		if ( null === self::$cache ) {
			$saved       = get_option( self::KEY, array() );
			self::$cache = array_merge( self::defaults(), is_array( $saved ) ? $saved : array() );
		}
		return self::$cache;
	}

	public static function get( $key ) {
		$all = self::all();
		return isset( $all[ $key ] ) ? $all[ $key ] : null;
	}

	public static function flush() {
		self::$cache = null;
	}

	/** Ubah teks multi-baris jadi array tanpa baris kosong. */
	public static function lines( $key ) {
		$raw = (string) self::get( $key );
		return array_values( array_filter( array_map( 'trim', preg_split( '/\r\n|\r|\n/', $raw ) ) ) );
	}

	/**
	 * Isi template {judul}, {situs}, {url}.
	 *
	 * @param string           $tpl  Template.
	 * @param int|WP_Post|null $post Post.
	 * @param string           $mode 'html' atau 'text'.
	 */
	public static function tpl( $tpl, $post = null, $mode = 'html' ) {
		$post  = get_post( $post );
		$url   = $post ? get_permalink( $post ) : home_url( '/' );
		$title = $post ? get_the_title( $post ) : get_bloginfo( 'name' );
		$site  = get_bloginfo( 'name' );
		$home  = home_url( '/' );

		if ( 'html' === $mode ) {
			$map = array(
				'{judul}' => '<a href="' . esc_url( $url ) . '">' . esc_html( wp_strip_all_tags( $title ) ) . '</a>',
				'{situs}' => '<a href="' . esc_url( $home ) . '">' . esc_html( $site ) . '</a>',
				'{url}'   => '<a href="' . esc_url( $url ) . '">' . esc_html( $url ) . '</a>',
			);
			return strtr( esc_html( $tpl ), $map );
		}

		$map = array(
			'{judul}' => html_entity_decode( wp_strip_all_tags( $title ), ENT_QUOTES, 'UTF-8' ),
			'{situs}' => html_entity_decode( $site, ENT_QUOTES, 'UTF-8' ),
			'{url}'   => $url,
		);
		return strtr( $tpl, $map );
	}
}

add_action( 'update_option_' . ASG_Options::KEY, array( 'ASG_Options', 'flush' ) );
add_action( 'add_option_' . ASG_Options::KEY, array( 'ASG_Options', 'flush' ) );
