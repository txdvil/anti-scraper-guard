<?php
/**
 * Update otomatis dari GitHub Releases (repo publik).
 *
 * Setiap rilis di GitHub (tag "v1.2.3") dengan lampiran anti-scraper-guard.zip
 * muncul sebagai pembaruan biasa di Dasbor > Pembaruan / halaman Plugin.
 */

defined( 'ABSPATH' ) || exit;

class ASG_Updater {

	const REPO  = 'txdvil/anti-scraper-guard';
	const SLUG  = 'anti-scraper-guard';
	const CACHE = 'asg_gh_latest';
	const ERR   = 'asg_gh_error';

	public static function init() {
		add_filter( 'pre_set_site_transient_update_plugins', array( __CLASS__, 'inject' ) );
		add_filter( 'plugins_api', array( __CLASS__, 'info' ), 10, 3 );
		add_filter( 'upgrader_source_selection', array( __CLASS__, 'fix_folder' ), 10, 4 );
		add_action( 'upgrader_process_complete', array( __CLASS__, 'after_upgrade' ), 10, 2 );

		if ( is_admin() ) {
			add_action( 'admin_post_asg_check_update', array( __CLASS__, 'handle_check' ) );
			add_filter( 'plugin_action_links_' . self::basename(), array( __CLASS__, 'links' ), 20 );
			add_action( 'admin_notices', array( __CLASS__, 'notice' ) );
		}
	}

	public static function basename() {
		return plugin_basename( ASG_FILE );
	}

	/**
	 * Info rilis terbaru dari GitHub, di-cache 6 jam.
	 *
	 * @return array|null { version, package, url, notes, published }
	 */
	public static function latest( $force = false ) {
		if ( ! $force ) {
			$c = get_site_transient( self::CACHE );
			if ( is_array( $c ) ) {
				return $c ? $c : null;
			}
		}
		$res = wp_remote_get(
			'https://api.github.com/repos/' . self::REPO . '/releases/latest',
			array(
				'timeout' => 15,
				'headers' => array(
					'Accept'     => 'application/vnd.github+json',
					'User-Agent' => 'anti-scraper-guard-updater/' . ASG_VERSION . '; ' . home_url(),
				),
			)
		);
		if ( is_wp_error( $res ) || 200 !== (int) wp_remote_retrieve_response_code( $res ) ) {
			set_site_transient( self::CACHE, array(), 30 * MINUTE_IN_SECONDS ); // Coba lagi nanti.
			update_site_option( self::ERR, is_wp_error( $res ) ? $res->get_error_message() : 'HTTP ' . wp_remote_retrieve_response_code( $res ) );
			return null;
		}
		delete_site_option( self::ERR );

		$j       = json_decode( wp_remote_retrieve_body( $res ), true );
		$package = '';
		foreach ( (array) ( isset( $j['assets'] ) ? $j['assets'] : array() ) as $a ) {
			if ( isset( $a['name'] ) && preg_match( '/\.zip$/i', $a['name'] ) ) {
				$package = $a['browser_download_url'];
				break;
			}
		}
		$info = array(
			'version'   => ltrim( (string) ( isset( $j['tag_name'] ) ? $j['tag_name'] : '' ), 'vV' ),
			'package'   => $package ? $package : (string) ( isset( $j['zipball_url'] ) ? $j['zipball_url'] : '' ),
			'url'       => (string) ( isset( $j['html_url'] ) ? $j['html_url'] : 'https://github.com/' . self::REPO ),
			'notes'     => (string) ( isset( $j['body'] ) ? $j['body'] : '' ),
			'published' => (string) ( isset( $j['published_at'] ) ? $j['published_at'] : '' ),
		);
		if ( '' === $info['version'] ) {
			$info = array();
		}
		set_site_transient( self::CACHE, $info, 6 * HOUR_IN_SECONDS );
		return $info ? $info : null;
	}

	/** Sisipkan pembaruan ke daftar update WordPress. */
	public static function inject( $t ) {
		if ( ! is_object( $t ) ) {
			return $t;
		}
		$info = self::latest();
		$base = self::basename();
		$item = (object) array(
			'id'          => 'github.com/' . self::REPO,
			'slug'        => self::SLUG,
			'plugin'      => $base,
			'new_version' => $info ? $info['version'] : ASG_VERSION,
			'url'         => 'https://github.com/' . self::REPO,
			'package'     => $info ? $info['package'] : '',
		);
		if ( $info && $info['package'] && version_compare( $info['version'], ASG_VERSION, '>' ) ) {
			$t->response[ $base ] = $item;
		} else {
			unset( $t->response[ $base ] );
			$t->no_update[ $base ] = $item; // Juga mengaktifkan tombol "Aktifkan pembaruan otomatis".
		}
		return $t;
	}

	/** Isi jendela "Lihat detail versi". */
	public static function info( $res, $action, $args ) {
		if ( 'plugin_information' !== $action || ! isset( $args->slug ) || self::SLUG !== $args->slug ) {
			return $res;
		}
		$info = self::latest();
		return (object) array(
			'name'          => 'Anti Scraper Guard',
			'slug'          => self::SLUG,
			'version'       => $info ? $info['version'] : ASG_VERSION,
			'author'        => 'txdvil',
			'homepage'      => 'https://github.com/' . self::REPO,
			'download_link' => $info ? $info['package'] : '',
			'last_updated'  => $info ? $info['published'] : '',
			'sections'      => array(
				'changelog' => $info && $info['notes'] ? wpautop( esc_html( $info['notes'] ) ) : 'Lihat <a href="https://github.com/' . self::REPO . '/releases">GitHub Releases</a>.',
			),
		);
	}

	/** Zip dari zipball GitHub bernama "txdvil-anti-scraper-guard-abc123": ganti jadi "anti-scraper-guard". */
	public static function fix_folder( $source, $remote_source, $upgrader, $extra = array() ) {
		global $wp_filesystem;
		if ( ! isset( $extra['plugin'] ) || self::basename() !== $extra['plugin'] ) {
			return $source;
		}
		$want = trailingslashit( $remote_source ) . self::SLUG . '/';
		if ( untrailingslashit( $source ) === untrailingslashit( $want ) ) {
			return $source;
		}
		if ( $wp_filesystem && $wp_filesystem->move( $source, $want, true ) ) {
			return $want;
		}
		return $source;
	}

	/** Bersihkan cache setelah plugin diperbarui. */
	public static function after_upgrade( $upgrader, $opts ) {
		if ( isset( $opts['type'], $opts['plugins'] ) && 'plugin' === $opts['type'] && in_array( self::basename(), (array) $opts['plugins'], true ) ) {
			delete_site_transient( self::CACHE );
		}
	}

	/* ---------- Tombol "Cek update" ---------- */

	public static function check_now() {
		self::latest( true );
		delete_site_transient( 'update_plugins' );
		wp_update_plugins();
		$info = self::latest();
		if ( ! $info ) {
			return array( 'error', '' );
		}
		if ( version_compare( $info['version'], ASG_VERSION, '>' ) ) {
			return array( 'update', $info['version'] );
		}
		return array( 'ok', ASG_VERSION );
	}

	public static function check_url() {
		return wp_nonce_url( admin_url( 'admin-post.php?action=asg_check_update' ), 'asg_check_update' );
	}

	public static function handle_check() {
		if ( ! current_user_can( 'update_plugins' ) ) {
			wp_die( 'Tidak diizinkan.' );
		}
		check_admin_referer( 'asg_check_update' );
		$r    = self::check_now();
		$back = wp_get_referer() ? wp_get_referer() : admin_url( 'plugins.php' );
		wp_safe_redirect( add_query_arg( array( 'asg_upd' => $r[0], 'asg_ver' => rawurlencode( $r[1] ) ), remove_query_arg( array( 'asg_upd', 'asg_ver' ), $back ) ) );
		exit;
	}

	public static function links( $links ) {
		if ( current_user_can( 'update_plugins' ) ) {
			$links[] = '<a href="' . esc_url( self::check_url() ) . '">Cek update</a>';
		}
		return $links;
	}

	public static function notice() {
		if ( empty( $_GET['asg_upd'] ) || ! current_user_can( 'update_plugins' ) ) { // phpcs:ignore
			return;
		}
		$s = sanitize_key( $_GET['asg_upd'] ); // phpcs:ignore
		$v = sanitize_text_field( wp_unslash( isset( $_GET['asg_ver'] ) ? $_GET['asg_ver'] : '' ) ); // phpcs:ignore
		if ( 'update' === $s ) {
			$url = wp_nonce_url( self_admin_url( 'update.php?action=upgrade-plugin&plugin=' . rawurlencode( self::basename() ) ), 'upgrade-plugin_' . self::basename() );
			echo '<div class="notice notice-warning"><p><strong>Anti Scraper Guard ' . esc_html( $v ) . '</strong> tersedia (terpasang ' . esc_html( ASG_VERSION ) . '). <a class="button button-primary" href="' . esc_url( $url ) . '">Perbarui sekarang</a></p></div>';
		} elseif ( 'ok' === $s ) {
			echo '<div class="notice notice-success is-dismissible"><p>Anti Scraper Guard sudah versi terbaru (' . esc_html( ASG_VERSION ) . ').</p></div>';
		} else {
			$err = get_site_option( self::ERR );
			echo '<div class="notice notice-error"><p>Gagal cek update Anti Scraper Guard: tidak bisa menghubungi GitHub' . ( $err ? ' (' . esc_html( $err ) . ')' : '' ) . '.</p></div>';
		}
	}
}
