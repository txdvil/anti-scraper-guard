<?php
/**
 * Pencatat kunjungan bot AI (search & training) yang LOLOS ke situs.
 *
 * Gunanya untuk memastikan OAI-SearchBot, Claude-SearchBot, PerplexityBot, dll.
 * benar-benar bisa mengakses artikel (syarat agar situs dikutip di AI search).
 * Request yang diblokir tetap masuk Log Blokir biasa.
 */

defined( 'ABSPATH' ) || exit;

class ASG_AiLog {

	const KEY    = 'asg_ai_hits';
	const DAYS   = 30;
	const RECENT = 50;

	public static function init() {
		// Prioritas 2: setelah ASG_Bots::check (prioritas 1), jadi request yang diblokir sudah berhenti.
		add_action( 'init', array( __CLASS__, 'track' ), 2 );
	}

	/** @return array{0:string,1:string}|null [nama bot, 'search'|'training'] */
	public static function classify( $ua ) {
		if ( '' === $ua ) {
			return null;
		}
		$hit = ASG_Bots::match_any( $ua, ASG_Options::lines( 'ai_search_list' ) );
		if ( $hit ) {
			return array( $hit, 'search' );
		}
		$hit = ASG_Bots::match_any( $ua, ASG_Options::lines( 'ai_list' ) );
		if ( $hit ) {
			return array( $hit, 'training' );
		}
		return null;
	}

	public static function track() {
		if ( ! ASG_Options::get( 'ai_track' ) ) {
			return;
		}
		if ( 'cli' === PHP_SAPI || is_admin() || wp_doing_cron() || is_user_logged_in() ) {
			return;
		}
		$ua  = isset( $_SERVER['HTTP_USER_AGENT'] ) ? trim( wp_unslash( $_SERVER['HTTP_USER_AGENT'] ) ) : ''; // phpcs:ignore
		$bot = self::classify( $ua );
		if ( ! $bot ) {
			return;
		}

		$data = self::all();
		$day  = wp_date( 'Y-m-d' );
		$name = $bot[0];

		if ( ! isset( $data['days'][ $day ][ $name ] ) ) {
			$data['days'][ $day ][ $name ] = 0;
		}
		$data['days'][ $day ][ $name ]++;
		$data['types'][ $name ] = $bot[1];

		// Simpan maksimal 30 hari.
		krsort( $data['days'] );
		$data['days'] = array_slice( $data['days'], 0, self::DAYS, true );

		// Daftar kunjungan terakhir, maksimal 1 entri per bot per menit.
		$throttle = 'asg_ait_' . md5( $name );
		if ( ! get_transient( $throttle ) ) {
			set_transient( $throttle, 1, MINUTE_IN_SECONDS );
			array_unshift( $data['recent'], array(
				't'  => time(),
				'b'  => $name,
				'k'  => $bot[1],
				'ip' => ASG_Bots::ip(),
				'u'  => substr( isset( $_SERVER['REQUEST_URI'] ) ? wp_unslash( $_SERVER['REQUEST_URI'] ) : '', 0, 180 ), // phpcs:ignore
			) );
			$data['recent'] = array_slice( $data['recent'], 0, self::RECENT );
		}

		update_option( self::KEY, $data, false );
	}

	public static function all() {
		$d = get_option( self::KEY, array() );
		$d = is_array( $d ) ? $d : array();
		return array_merge( array( 'days' => array(), 'types' => array(), 'recent' => array() ), $d );
	}

	/** Total per bot dalam N hari terakhir. */
	public static function totals( $days = 30 ) {
		$data = self::all();
		$from = wp_date( 'Y-m-d', time() - ( $days - 1 ) * DAY_IN_SECONDS );
		$out  = array();
		foreach ( $data['days'] as $day => $bots ) {
			if ( $day < $from ) {
				continue;
			}
			foreach ( $bots as $b => $n ) {
				$out[ $b ] = ( isset( $out[ $b ] ) ? $out[ $b ] : 0 ) + (int) $n;
			}
		}
		arsort( $out );
		return array( $out, $data['types'] );
	}

	public static function clear() {
		update_option( self::KEY, array(), false );
	}

	/**
	 * Tes apakah bot search AI bisa membuka situs dari luar (melewati Cloudflare/Nginx/.htaccess).
	 * Plugin sendiri selalu meloloskan request dari IP server, jadi tes ini khusus
	 * menangkap blokir di tingkat server/CDN.
	 *
	 * @return array[] { ua, url, code, note }
	 */
	public static function access_test() {
		$urls = array( home_url( '/' ) );
		$post = get_posts( array( 'numberposts' => 1, 'post_status' => 'publish', 'fields' => 'ids' ) );
		if ( $post ) {
			$urls[] = get_permalink( $post[0] );
		}
		$urls[] = home_url( '/robots.txt' );

		$agents = array(
			'OAI-SearchBot'    => 'Mozilla/5.0 AppleWebKit/537.36 (KHTML, like Gecko); compatible; OAI-SearchBot/1.0; +https://openai.com/searchbot',
			'ChatGPT-User'     => 'Mozilla/5.0 AppleWebKit/537.36 (KHTML, like Gecko); compatible; ChatGPT-User/1.0; +https://openai.com/bot',
			'Claude-SearchBot' => 'Mozilla/5.0 AppleWebKit/537.36 (KHTML, like Gecko; compatible; Claude-SearchBot/1.0; +Claude-SearchBot@anthropic.com)',
			'Claude-User'      => 'Mozilla/5.0 AppleWebKit/537.36 (KHTML, like Gecko; compatible; Claude-User/1.0; +Claude-User@anthropic.com)',
			'PerplexityBot'    => 'Mozilla/5.0 AppleWebKit/537.36 (KHTML, like Gecko; compatible; PerplexityBot/1.0; +https://perplexity.ai/perplexitybot)',
		);

		$rows = array();
		foreach ( $agents as $name => $ua ) {
			foreach ( $urls as $url ) {
				$res  = wp_remote_get( add_query_arg( 'asg_test', wp_rand(), $url ), array(
					'timeout'     => 15,
					'redirection' => 3,
					'user-agent'  => $ua,
					'sslverify'   => false,
				) );
				$code = is_wp_error( $res ) ? 0 : (int) wp_remote_retrieve_response_code( $res );
				$note = is_wp_error( $res ) ? $res->get_error_message() : '';
				if ( ! $note && 200 === $code ) {
					$body = (string) wp_remote_retrieve_body( $res );
					if ( false !== stripos( $body, 'cf-challenge' ) || false !== stripos( $body, 'challenge-platform' ) ) {
						$note = 'Halaman tantangan Cloudflare';
					} elseif ( false === strpos( $url, 'robots.txt' ) && false !== stripos( $body, 'noindex' ) && preg_match( '/<meta[^>]+robots[^>]+noindex/i', $body ) ) {
						$note = 'Ada meta noindex';
					}
				}
				$rows[] = array( 'ua' => $name, 'url' => $url, 'code' => $code, 'note' => $note );
			}
		}
		return $rows;
	}

	/** Cek robots.txt: apakah bot search AI dilarang. */
	public static function robots_check() {
		$res = wp_remote_get( home_url( '/robots.txt' ), array( 'timeout' => 10, 'sslverify' => false ) );
		if ( is_wp_error( $res ) ) {
			return array();
		}
		$txt     = (string) wp_remote_retrieve_body( $res );
		$problem = array();
		$groups  = preg_split( '/\n(?=\s*user-agent\s*:)/i', "\n" . $txt );
		foreach ( $groups as $g ) {
			if ( ! preg_match_all( '/^\s*user-agent\s*:\s*(.+)$/im', $g, $m ) ) {
				continue;
			}
			$blocked = (bool) preg_match( '/^\s*disallow\s*:\s*\/\s*$/im', $g );
			if ( ! $blocked ) {
				continue;
			}
			foreach ( $m[1] as $agent ) {
				$agent = trim( $agent );
				if ( '*' === $agent || ASG_Bots::match_any( $agent, ASG_Options::lines( 'ai_search_list' ) ) || in_array( strtolower( $agent ), array_map( 'strtolower', ASG_Options::lines( 'ai_search_list' ) ), true ) ) {
					$problem[] = $agent;
				}
			}
		}
		// Sitemap yang URL-nya rusak (misalnya "http:/domain").
		if ( preg_match_all( '/^\s*sitemap\s*:\s*(\S+)/im', $txt, $sm ) ) {
			foreach ( $sm[1] as $u ) {
				if ( ! preg_match( '#^https?://[^/]+#i', $u ) ) {
					$problem[] = 'Sitemap rusak: ' . $u;
				} elseif ( 0 === stripos( $u, 'http://' ) && 0 === stripos( home_url(), 'https://' ) ) {
					$problem[] = 'Sitemap masih http: ' . $u;
				}
			}
		}
		return array_unique( $problem );
	}
}
