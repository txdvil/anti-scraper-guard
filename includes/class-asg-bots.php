<?php
defined( 'ABSPATH' ) || exit;

class ASG_Bots {

	/** UA mesin pencari => akhiran hostname reverse-DNS yang sah. */
	private static $search_engines = array(
		'googlebot'            => array( '.googlebot.com', '.google.com', '.googleusercontent.com' ),
		'google-inspectiontool' => array( '.googlebot.com', '.google.com' ),
		'googleother'          => array( '.googlebot.com', '.google.com' ),
		'mediapartners-google' => array( '.googlebot.com', '.google.com' ),
		'adsbot-google'        => array( '.googlebot.com', '.google.com' ),
		'bingbot'              => array( '.search.msn.com' ),
		'msnbot'               => array( '.search.msn.com' ),
		'yandex'               => array( '.yandex.ru', '.yandex.net', '.yandex.com' ),
		'applebot'             => array( '.applebot.apple.com' ),
		'baiduspider'          => array( '.baidu.com', '.baidu.jp' ),
	);

	public static function init() {
		add_action( 'init', array( __CLASS__, 'check' ), 1 );
		if ( ASG_Options::get( 'ai_robots' ) ) {
			add_filter( 'robots_txt', array( __CLASS__, 'robots' ), 20, 2 );
		}
	}

	public static function ip() {
		$ip = isset( $_SERVER['REMOTE_ADDR'] ) ? $_SERVER['REMOTE_ADDR'] : ''; // phpcs:ignore
		if ( ASG_Options::get( 'trust_cf' ) && ! empty( $_SERVER['HTTP_CF_CONNECTING_IP'] ) ) {
			$ip = $_SERVER['HTTP_CF_CONNECTING_IP']; // phpcs:ignore
		}
		$ip = trim( (string) $ip );
		return filter_var( $ip, FILTER_VALIDATE_IP ) ? $ip : '0.0.0.0';
	}

	public static function match_any( $ua, array $needles ) {
		foreach ( $needles as $needle ) {
			if ( '' !== $needle && false !== stripos( $ua, $needle ) ) {
				return $needle;
			}
		}
		return false;
	}

	public static function check() {
		if ( 'cli' === PHP_SAPI || ( is_admin() && ! wp_doing_ajax() ) || wp_doing_cron() || ( defined( 'WP_CLI' ) && WP_CLI ) ) {
			return;
		}
		if ( is_user_logged_in() ) {
			return;
		}

		$ip = self::ip();
		$ua = isset( $_SERVER['HTTP_USER_AGENT'] ) ? trim( wp_unslash( $_SERVER['HTTP_USER_AGENT'] ) ) : ''; // phpcs:ignore

		// Request dari server sendiri (loopback WP-Cron, Site Health) selalu lolos.
		$server_ip = isset( $_SERVER['SERVER_ADDR'] ) ? $_SERVER['SERVER_ADDR'] : ''; // phpcs:ignore
		if ( in_array( $ip, array( '127.0.0.1', '::1', $server_ip ), true ) ) {
			return;
		}
		$host = wp_parse_url( home_url(), PHP_URL_HOST );
		if ( $host && '' !== $ua && false !== stripos( $ua, $host ) && 0 === stripos( $ua, 'WordPress/' ) ) {
			return;
		}

		if ( '' !== $ua && self::match_any( $ua, ASG_Options::lines( 'bot_ua_whitelist' ) ) ) {
			return;
		}

		if ( '' === $ua ) {
			if ( ASG_Options::get( 'bot_block_empty_ua' ) ) {
				self::block( 'User-agent kosong', $ip, $ua );
			}
		} else {
			$se = self::claimed_search_engine( $ua );
			if ( $se ) {
				if ( ASG_Options::get( 'fake_se_block' ) && ! self::verify_search_engine( $ip, $se ) ) {
					self::block( 'Mesin pencari palsu (' . $se . ')', $ip, $ua );
				}
				return; // Mesin pencari asli tidak pernah dibatasi.
			}

			if ( ASG_Options::get( 'bot_block' ) ) {
				$hit = self::match_any( $ua, ASG_Options::lines( 'bot_ua_list' ) );
				if ( $hit ) {
					self::block( 'Bot scraper (' . $hit . ')', $ip, $ua );
				}
			}

			// Bot search AI (OAI-SearchBot, Claude-SearchBot, PerplexityBot, dll.) tidak diblokir
			// supaya artikel tetap bisa dikutip sebagai sumber di ChatGPT, Claude, Perplexity.
			if ( ASG_Options::get( 'ai_block_ua' ) && ! self::match_any( $ua, ASG_Options::lines( 'ai_search_list' ) ) ) {
				$hit = self::match_any( $ua, ASG_Options::lines( 'ai_list' ) );
				if ( $hit ) {
					self::block( 'Bot AI (' . $hit . ')', $ip, $ua );
				}
			}
		}

		if ( ASG_Options::get( 'rate_limit' ) ) {
			self::rate_limit( $ip, $ua );
		}
	}

	private static function claimed_search_engine( $ua ) {
		foreach ( array_keys( self::$search_engines ) as $name ) {
			if ( false !== stripos( $ua, $name ) ) {
				return $name;
			}
		}
		return false;
	}

	/** Verifikasi reverse DNS + forward DNS, hasil disimpan per IP. */
	private static function verify_search_engine( $ip, $se ) {
		$key    = 'asg_se_' . md5( $ip . $se );
		$cached = get_transient( $key );
		if ( 'y' === $cached ) {
			return true;
		}
		if ( 'n' === $cached ) {
			return false;
		}

		$ok       = false;
		$hostname = @gethostbyaddr( $ip ); // phpcs:ignore
		if ( $hostname && $hostname !== $ip ) {
			$hostname = strtolower( rtrim( $hostname, '.' ) );
			foreach ( self::$search_engines[ $se ] as $suffix ) {
				if ( substr( $hostname, -strlen( $suffix ) ) === $suffix ) {
					$ok = self::forward_matches( $hostname, $ip );
					break;
				}
			}
		}

		set_transient( $key, $ok ? 'y' : 'n', $ok ? DAY_IN_SECONDS : 30 * MINUTE_IN_SECONDS );
		return $ok;
	}

	private static function forward_matches( $hostname, $ip ) {
		if ( filter_var( $ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV6 ) ) {
			$records = @dns_get_record( $hostname, DNS_AAAA ); // phpcs:ignore
			if ( is_array( $records ) ) {
				foreach ( $records as $r ) {
					if ( isset( $r['ipv6'] ) && inet_pton( $r['ipv6'] ) === inet_pton( $ip ) ) {
						return true;
					}
				}
			}
			return false;
		}
		$ips = @gethostbynamel( $hostname ); // phpcs:ignore
		return is_array( $ips ) && in_array( $ip, $ips, true );
	}

	private static function rate_limit( $ip, $ua ) {
		$max = max( 10, (int) ASG_Options::get( 'rate_limit_max' ) );
		$key = 'asg_rl_' . md5( $ip ) . '_' . floor( time() / 60 );

		if ( wp_using_ext_object_cache() ) {
			wp_cache_add( $key, 0, 'asg', 120 );
			$count = (int) wp_cache_incr( $key, 1, 'asg' );
		} else {
			$count = (int) get_transient( $key ) + 1;
			set_transient( $key, $count, 120 );
		}

		if ( $count > $max ) {
			self::block( 'Terlalu banyak request (' . $count . '/menit)', $ip, $ua, 429 );
		}
	}

	private static function block( $reason, $ip, $ua, $code = 403 ) {
		ASG_Log::add( $reason, $ip, $ua );
		nocache_headers();
		status_header( $code );
		header( 'Content-Type: text/plain; charset=utf-8' );
		if ( 429 === $code ) {
			header( 'Retry-After: 60' );
			echo 'Terlalu banyak permintaan. Coba lagi sebentar lagi.';
		} else {
			echo 'Akses ditolak.';
		}
		exit;
	}

	public static function robots( $output, $public ) {
		if ( ! $public ) {
			return $output;
		}
		$add = "\n# Anti Scraper Guard: bot AI training (bot search AI tetap diizinkan)\n";
		foreach ( ASG_Options::lines( 'ai_list' ) as $bot ) {
			$add .= "User-agent: {$bot}\nDisallow: /\n\n";
		}
		return $output . $add;
	}
}
