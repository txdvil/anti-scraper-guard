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
			// Hanya bot TRAINING (mengambil konten untuk melatih model). Bot search AI ada di ai_search_list.
			'ai_list'                  => implode( "\n", self::default_ai_training() ),
			'ai_search_list'           => implode( "\n", self::default_ai_search() ),
			'ai_track'                 => 1,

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

	/** Bot AI yang mengambil konten untuk training model. Aman diblokir. */
	public static function default_ai_training() {
		return array(
			'GPTBot', 'ClaudeBot', 'anthropic-ai', 'CCBot', 'Google-Extended', 'Applebot-Extended',
			'Bytespider', 'meta-externalagent', 'cohere-ai', 'cohere-training-data-crawler', 'Diffbot',
			'omgili', 'ImagesiftBot', 'Amazonbot', 'Timpibot',
		);
	}

	/**
	 * Bot AI untuk search / jawaban (yang membuat situs dikutip sebagai sumber).
	 * Tidak pernah diblokir oleh opsi "Blokir bot AI".
	 */
	public static function default_ai_search() {
		return array(
			'OAI-SearchBot', 'ChatGPT-User', 'Claude-SearchBot', 'Claude-User', 'PerplexityBot',
			'Perplexity-User', 'DuckAssistBot', 'MistralAI-User',
		);
	}

	/**
	 * Migrasi 1.0 -> 1.1: daftar ai_list lama mencampur bot training dan bot search.
	 * Keluarkan bot search dari daftar blokir supaya situs tetap bisa dikutip AI.
	 */
	public static function maybe_upgrade() {
		if ( version_compare( (string) get_option( 'asg_db_ver', '1.0.0' ), '1.1.0', '>=' ) ) {
			return;
		}
		$saved = get_option( self::KEY );
		if ( is_array( $saved ) ) {
			$search = array_map( 'strtolower', self::default_ai_search() );
			if ( isset( $saved['ai_list'] ) ) {
				$lines = array_filter( array_map( 'trim', preg_split( '/\r\n|\r|\n/', (string) $saved['ai_list'] ) ) );
				$lines = array_values( array_filter( $lines, function ( $b ) use ( $search ) {
					return ! in_array( strtolower( $b ), $search, true );
				} ) );
				foreach ( self::default_ai_training() as $b ) {
					if ( ! in_array( strtolower( $b ), array_map( 'strtolower', $lines ), true ) ) {
						$lines[] = $b;
					}
				}
				$saved['ai_list'] = implode( "\n", $lines );
			}
			if ( ! isset( $saved['ai_search_list'] ) ) {
				$saved['ai_search_list'] = implode( "\n", self::default_ai_search() );
			}
			if ( ! isset( $saved['ai_track'] ) ) {
				$saved['ai_track'] = 1;
			}
			update_option( self::KEY, $saved );
			self::flush();
		}
		update_option( 'asg_db_ver', '1.1.0', true );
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
