<?php
defined( 'ABSPATH' ) || exit;

class ASG_Admin {

	const SLUG = 'anti-scraper-guard';

	private static $checkboxes = array(
		'feed_excerpt', 'feed_footer', 'feed_disable', 'rest_block', 'rest_hide_links', 'bot_block',
		'bot_block_empty_ua', 'fake_se_block', 'ai_robots', 'ai_block_ua', 'rate_limit', 'trust_cf',
		'copy_source', 'no_rightclick', 'no_select', 'content_attribution', 'indexnow', 'watermark', 'log_enabled', 'ai_track',
	);

	private static $ints = array(
		'feed_delay'        => array( 0, 1440 ),
		'feed_limit'        => array( 0, 100 ),
		'rate_limit_max'    => array( 10, 1000 ),
		'copy_min'          => array( 0, 5000 ),
		'watermark_opacity' => array( 5, 100 ),
		'watermark_size'    => array( 5, 80 ),
		'watermark_min'     => array( 0, 5000 ),
	);

	private static $texts     = array( 'feed_footer_text', 'copy_text', 'content_attribution_text', 'watermark_text' );
	private static $textareas = array( 'rest_whitelist', 'bot_ua_list', 'bot_ua_whitelist', 'ai_list', 'ai_search_list' );

	public static function init() {
		add_action( 'admin_menu', array( __CLASS__, 'menu' ) );
		add_action( 'admin_init', array( __CLASS__, 'register' ) );
		add_action( 'admin_post_asg_clear_log', array( __CLASS__, 'clear_log' ) );
		add_action( 'admin_post_asg_clear_ailog', array( __CLASS__, 'clear_ailog' ) );
		add_action( 'admin_post_asg_ai_test', array( __CLASS__, 'ai_test' ) );
		add_filter( 'plugin_action_links_' . plugin_basename( ASG_FILE ), array( __CLASS__, 'links' ) );
	}

	public static function links( $links ) {
		array_unshift( $links, '<a href="' . esc_url( admin_url( 'options-general.php?page=' . self::SLUG ) ) . '">Pengaturan</a>' );
		return $links;
	}

	public static function menu() {
		add_options_page( 'Anti Scraper Guard', 'Anti Scraper', 'manage_options', self::SLUG, array( __CLASS__, 'render' ) );
	}

	public static function register() {
		register_setting( 'asg_group', ASG_Options::KEY, array( 'sanitize_callback' => array( __CLASS__, 'sanitize' ) ) );
	}

	public static function sanitize( $in ) {
		$in  = is_array( $in ) ? $in : array();
		$old = ASG_Options::all();
		$out = ASG_Options::defaults();

		foreach ( self::$checkboxes as $k ) {
			$out[ $k ] = empty( $in[ $k ] ) ? 0 : 1;
		}
		foreach ( self::$ints as $k => $range ) {
			$v         = isset( $in[ $k ] ) ? (int) $in[ $k ] : $out[ $k ];
			$out[ $k ] = min( $range[1], max( $range[0], $v ) );
		}
		foreach ( self::$texts as $k ) {
			$out[ $k ] = isset( $in[ $k ] ) ? sanitize_text_field( wp_unslash( $in[ $k ] ) ) : $out[ $k ];
		}
		foreach ( self::$textareas as $k ) {
			$out[ $k ] = isset( $in[ $k ] ) ? sanitize_textarea_field( wp_unslash( $in[ $k ] ) ) : $out[ $k ];
		}
		$out['watermark_pos'] = ( isset( $in['watermark_pos'] ) && in_array( $in['watermark_pos'], array( 'br', 'bl', 'tr', 'tl', 'c' ), true ) ) ? $in['watermark_pos'] : 'br';

		$key = isset( $in['indexnow_key'] ) ? sanitize_text_field( wp_unslash( $in['indexnow_key'] ) ) : $old['indexnow_key'];
		if ( ! preg_match( '/^[a-zA-Z0-9-]{8,128}$/', $key ) ) {
			$key = $old['indexnow_key'];
		}
		if ( $out['indexnow'] && ! preg_match( '/^[a-zA-Z0-9-]{8,128}$/', (string) $key ) ) {
			$key = md5( wp_generate_password( 32, true, true ) );
		}
		$out['indexnow_key'] = (string) $key;

		return $out;
	}

	public static function clear_log() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( 'Tidak diizinkan.' );
		}
		check_admin_referer( 'asg_clear_log' );
		ASG_Log::clear();
		wp_safe_redirect( admin_url( 'options-general.php?page=' . self::SLUG . '&log=cleared#asg-log' ) );
		exit;
	}

	public static function clear_ailog() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( 'Tidak diizinkan.' );
		}
		check_admin_referer( 'asg_clear_ailog' );
		ASG_AiLog::clear();
		wp_safe_redirect( admin_url( 'options-general.php?page=' . self::SLUG . '#asg-ai' ) );
		exit;
	}

	public static function ai_test() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( 'Tidak diizinkan.' );
		}
		check_admin_referer( 'asg_ai_test' );
		set_transient( 'asg_ai_test_result', array(
			't'      => time(),
			'rows'   => ASG_AiLog::access_test(),
			'robots' => ASG_AiLog::robots_check(),
		), HOUR_IN_SECONDS );
		wp_safe_redirect( admin_url( 'options-general.php?page=' . self::SLUG . '#asg-ai' ) );
		exit;
	}

	/* ---------- Helper field ---------- */

	private static function name( $k ) {
		return ASG_Options::KEY . '[' . $k . ']';
	}

	private static function checkbox( $k, $label, $desc = '' ) {
		printf(
			'<label><input type="checkbox" name="%s" value="1" %s> %s</label>%s',
			esc_attr( self::name( $k ) ),
			checked( 1, (int) ASG_Options::get( $k ), false ),
			esc_html( $label ),
			$desc ? '<p class="description">' . wp_kses_post( $desc ) . '</p>' : ''
		);
	}

	private static function number( $k, $suffix = '', $desc = '' ) {
		$r = self::$ints[ $k ];
		printf(
			'<input type="number" class="small-text" name="%s" value="%d" min="%d" max="%d"> %s%s',
			esc_attr( self::name( $k ) ),
			(int) ASG_Options::get( $k ),
			(int) $r[0],
			(int) $r[1],
			esc_html( $suffix ),
			$desc ? '<p class="description">' . wp_kses_post( $desc ) . '</p>' : ''
		);
	}

	private static function text( $k, $desc = '', $placeholder = '' ) {
		printf(
			'<input type="text" class="large-text" name="%s" value="%s" placeholder="%s">%s',
			esc_attr( self::name( $k ) ),
			esc_attr( ASG_Options::get( $k ) ),
			esc_attr( $placeholder ),
			$desc ? '<p class="description">' . wp_kses_post( $desc ) . '</p>' : ''
		);
	}

	private static function textarea( $k, $desc = '', $rows = 6 ) {
		printf(
			'<textarea class="large-text code" rows="%d" name="%s">%s</textarea>%s',
			(int) $rows,
			esc_attr( self::name( $k ) ),
			esc_textarea( ASG_Options::get( $k ) ),
			$desc ? '<p class="description">' . wp_kses_post( $desc ) . '</p>' : ''
		);
	}

	private static function row( $label, $cb ) {
		echo '<tr><th scope="row">' . esc_html( $label ) . '</th><td>';
		call_user_func( $cb );
		echo '</td></tr>';
	}

	/* ---------- Halaman ---------- */

	public static function render() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$tpl_help = 'Bisa pakai <code>{judul}</code>, <code>{situs}</code>, <code>{url}</code>.';
		?>
		<div class="wrap">
			<h1>Anti Scraper Guard</h1>
			<p>Tidak ada cara untuk 100% mencegah penyalinan. Plugin ini mempersulit scraper dan memastikan salinan tetap mengarah ke situs Anda.</p>

			<form method="post" action="options.php">
				<?php settings_fields( 'asg_group' ); ?>

				<h2 class="title">1. RSS Feed</h2>
				<table class="form-table" role="presentation">
					<?php
					self::row( 'Isi feed', function () {
						self::checkbox( 'feed_excerpt', 'Tampilkan ringkasan (excerpt) saja, bukan artikel penuh' );
					} );
					self::row( 'Tautan sumber', function () use ( $tpl_help ) {
						self::checkbox( 'feed_footer', 'Tambahkan tautan sumber di setiap item feed' );
						echo '<br><br>';
						self::text( 'feed_footer_text', $tpl_help );
					} );
					self::row( 'Tunda feed', function () {
						self::number( 'feed_delay', 'menit', 'Artikel baru masuk feed setelah sekian menit, supaya Google mengindeks versi asli lebih dulu. 0 = tidak ditunda. Saran: 10–30.' );
					} );
					self::row( 'Jumlah item', function () {
						self::number( 'feed_limit', 'artikel', '0 = ikuti pengaturan WordPress.' );
					} );
					self::row( 'Matikan feed', function () {
						self::checkbox( 'feed_disable', 'Matikan semua RSS feed (dialihkan ke beranda)', 'Jangan aktifkan kalau situs didaftarkan ke Google News, aggregator, atau layanan yang membaca RSS.' );
					} );
					?>
				</table>

				<h2 class="title">2. REST API</h2>
				<table class="form-table" role="presentation">
					<?php
					self::row( 'Tutup /wp/v2/', function () {
						self::checkbox( 'rest_block', 'Tolak akses /wp-json/wp/v2/* untuk pengunjung yang tidak login', 'Menutup jalur favorit scraper (posts, pages, media, users, custom post type). Editor Gutenberg dan admin tetap normal. Endpoint plugin lain tidak tersentuh.' );
					} );
					self::row( 'Pengecualian', function () {
						self::textarea( 'rest_whitelist', 'Satu route per baris, contoh <code>wp/v2/categories</code>. Isi kalau tema/plugin Anda memakai REST di halaman publik (misalnya tombol "load more").', 3 );
					} );
					self::row( 'Sembunyikan tautan', function () {
						self::checkbox( 'rest_hide_links', 'Hapus tautan REST API dari &lt;head&gt; dan header HTTP' );
					} );
					?>
				</table>

				<h2 class="title">3. Bot Scraper</h2>
				<table class="form-table" role="presentation">
					<?php
					self::row( 'Blokir bot', function () {
						self::checkbox( 'bot_block', 'Blokir user-agent scraper di bawah ini (403)' );
						echo '<br>';
						self::checkbox( 'bot_block_empty_ua', 'Blokir request tanpa user-agent' );
					} );
					self::row( 'Daftar user-agent', function () {
						self::textarea( 'bot_ua_list', 'Satu per baris, tidak peka huruf besar/kecil, cocok sebagian.' );
					} );
					self::row( 'Whitelist', function () {
						self::textarea( 'bot_ua_whitelist', '<strong>Penting:</strong> masukkan user-agent monitoring uptime Anda di sini. Kalau skrip monitoring memakai <code>curl</code>, ubah user-agent-nya (misalnya <code>curl -A "MonitorSaya"</code>) lalu tulis <code>MonitorSaya</code> di sini.', 4 );
					} );
					self::row( 'Mesin pencari palsu', function () {
						self::checkbox( 'fake_se_block', 'Blokir bot yang mengaku Googlebot/Bingbot/dll. tapi bukan dari Google/Bing asli', 'Diverifikasi lewat reverse DNS, hasilnya disimpan per IP. Mesin pencari asli tidak pernah diblokir atau dibatasi.' );
					} );
					?>
				</table>

				<h2 class="title">4. Bot AI</h2>
				<p>Bot AI ada dua jenis. <strong>Bot training</strong> mengambil artikel untuk melatih model dan tidak mengirim pengunjung. <strong>Bot search</strong> membaca artikel saat orang bertanya di ChatGPT, Claude, Perplexity, dan menampilkan situs Anda sebagai sumber yang bisa diklik. Plugin ini hanya memblokir bot training. Bot search selalu diizinkan.</p>
				<table class="form-table" role="presentation">
					<?php
					self::row( 'robots.txt', function () {
						self::checkbox( 'ai_robots', 'Tambahkan larangan bot AI training ke robots.txt', 'Hanya berlaku kalau tidak ada file <code>robots.txt</code> fisik di folder WordPress. Bot search AI tidak ikut dilarang.' );
					} );
					self::row( 'Blokir paksa', function () {
						self::checkbox( 'ai_block_ua', 'Blokir bot AI training di bawah ini (403)', 'Tidak memengaruhi kemunculan situs di ChatGPT Search, Claude, atau Perplexity, karena bot search ada di daftar terpisah.' );
					} );
					self::row( 'Bot AI training (diblokir)', function () {
						self::textarea( 'ai_list', 'Satu per baris. Jangan masukkan OAI-SearchBot, ChatGPT-User, Claude-SearchBot, Claude-User, atau PerplexityBot ke sini.' );
					} );
					self::row( 'Bot search AI (selalu diizinkan)', function () {
						self::textarea( 'ai_search_list', 'Bot ini tidak pernah diblokir oleh opsi bot AI. Kalau user-agent cocok dengan kedua daftar, daftar ini yang menang.', 5 );
					} );
					self::row( 'Catat kunjungan', function () {
						self::checkbox( 'ai_track', 'Catat kunjungan bot AI yang berhasil masuk (30 hari)', 'Hanya request yang melewati PHP. Halaman yang dilayani dari cache tidak tercatat, jadi angka sebenarnya bisa lebih besar.' );
					} );
					?>
				</table>

				<h2 class="title">5. Batas Request (Rate Limit)</h2>
				<table class="form-table" role="presentation">
					<?php
					self::row( 'Aktifkan', function () {
						self::checkbox( 'rate_limit', 'Batasi jumlah halaman per IP per menit (429)', 'Pengunjung yang login dan mesin pencari asli tidak dihitung. Tanpa Redis/Memcached, penghitung disimpan di database. Untuk situs ramai, lebih baik pakai rate limit di Cloudflare.' );
					} );
					self::row( 'Maksimal', function () {
						self::number( 'rate_limit_max', 'request per menit per IP' );
					} );
					self::row( 'Cloudflare', function () {
						self::checkbox( 'trust_cf', 'Situs berada di balik Cloudflare (pakai IP asli dari header CF-Connecting-IP)', 'Aktifkan <strong>hanya</strong> kalau semua trafik memang lewat Cloudflare. Kalau tidak, semua pengunjung bisa terlihat dari IP Cloudflare yang sama.' );
					} );
					?>
				</table>

				<h2 class="title">6. Copy-Paste</h2>
				<table class="form-table" role="presentation">
					<?php
					self::row( 'Tambah sumber', function () use ( $tpl_help ) {
						self::checkbox( 'copy_source', 'Tambahkan tautan sumber ke teks yang disalin pengunjung' );
						echo '<br><br>';
						self::text( 'copy_text', $tpl_help );
					} );
					self::row( 'Minimal karakter', function () {
						self::number( 'copy_min', 'karakter', 'Salinan pendek (misalnya nama atau kata kunci) tidak diubah.' );
					} );
					self::row( 'Proteksi keras', function () {
						self::checkbox( 'no_rightclick', 'Matikan klik kanan' );
						echo '<br>';
						self::checkbox( 'no_select', 'Matikan seleksi teks', 'Tidak menghentikan scraper sama sekali dan mengganggu pembaca. Tidak disarankan. Admin yang login tidak terpengaruh.' );
					} );
					self::row( 'Atribusi di artikel', function () use ( $tpl_help ) {
						self::checkbox( 'content_attribution', 'Tambahkan baris atribusi di akhir setiap artikel', 'Scraper yang mengambil HTML ikut menyalin baris ini beserta link-nya. ' . $tpl_help );
						echo '<br>';
						self::text( 'content_attribution_text' );
					} );
					?>
				</table>

				<h2 class="title">7. IndexNow</h2>
				<table class="form-table" role="presentation">
					<?php
					self::row( 'Aktifkan', function () {
						self::checkbox( 'indexnow', 'Kirim URL ke IndexNow (Bing, Yandex, Naver, dll.) saat artikel terbit/diperbarui', 'Matikan kalau Rank Math atau plugin lain sudah mengirim IndexNow, supaya tidak dobel.' );
						$key = ASG_IndexNow::key();
						if ( ASG_Options::get( 'indexnow' ) && $key ) {
							echo '<p class="description">File kunci: <a href="' . esc_url( ASG_IndexNow::key_url() ) . '" target="_blank" rel="noopener">' . esc_html( ASG_IndexNow::key_url() ) . '</a></p>';
						}
						echo '<input type="hidden" name="' . esc_attr( self::name( 'indexnow_key' ) ) . '" value="' . esc_attr( ASG_Options::get( 'indexnow_key' ) ) . '">';
					} );
					?>
				</table>

				<h2 class="title">8. Watermark Gambar</h2>
				<table class="form-table" role="presentation">
					<?php
					self::row( 'Aktifkan', function () {
						$gd = function_exists( 'imagecreatetruecolor' );
						self::checkbox( 'watermark', 'Beri watermark teks pada gambar yang baru diunggah', 'Hanya gambar baru (JPEG/PNG/WebP). Gambar lama tidak diubah. Gambar yang nama filenya mengandung <code>nowm</code> dilewati, misalnya <code>logo-nowm.png</code>.' . ( $gd ? '' : ' <strong style="color:#b32d2e">Ekstensi PHP GD tidak tersedia di server ini.</strong>' ) );
					} );
					self::row( 'Teks', function () {
						self::text( 'watermark_text', 'Kosongkan untuk memakai nama domain.', wp_parse_url( home_url(), PHP_URL_HOST ) );
					} );
					self::row( 'Posisi', function () {
						$pos  = ASG_Options::get( 'watermark_pos' );
						$opts = array( 'br' => 'Kanan bawah', 'bl' => 'Kiri bawah', 'tr' => 'Kanan atas', 'tl' => 'Kiri atas', 'c' => 'Tengah' );
						echo '<select name="' . esc_attr( self::name( 'watermark_pos' ) ) . '">';
						foreach ( $opts as $v => $l ) {
							echo '<option value="' . esc_attr( $v ) . '" ' . selected( $pos, $v, false ) . '>' . esc_html( $l ) . '</option>';
						}
						echo '</select>';
					} );
					self::row( 'Lebar teks', function () {
						self::number( 'watermark_size', '% dari lebar gambar' );
					} );
					self::row( 'Ketebalan', function () {
						self::number( 'watermark_opacity', '% (100 = tidak transparan)' );
					} );
					self::row( 'Lebar minimal', function () {
						self::number( 'watermark_min', 'px', 'Gambar yang lebih kecil (ikon, logo) dilewati.' );
					} );
					?>
				</table>

				<h2 class="title">9. Log</h2>
				<table class="form-table" role="presentation">
					<?php
					self::row( 'Catat', function () {
						self::checkbox( 'log_enabled', 'Catat request yang diblokir (100 terakhir)' );
					} );
					?>
				</table>

				<?php submit_button(); ?>
			</form>

			<hr>
			<?php self::render_ai(); ?>
			<hr>
			<?php self::render_snippets(); ?>
			<hr>
			<?php self::render_log(); ?>
		</div>
		<?php
	}

	private static function render_snippets() {
		$ua  = array_merge( ASG_Options::lines( 'bot_ua_list' ), ASG_Options::get( 'ai_block_ua' ) ? ASG_Options::lines( 'ai_list' ) : array() );
		$ua  = array_unique( $ua );
		$re  = implode( '|', array_map( function ( $s ) {
			return str_replace( array( '\\-', '\\/' ), array( '-', '/' ), preg_quote( $s, '/' ) );
		}, $ua ) );
		$wl  = ASG_Options::lines( 'bot_ua_whitelist' );
		$wre = implode( '|', array_map( function ( $s ) {
			return str_replace( array( '\\-', '\\/' ), array( '-', '/' ), preg_quote( $s, '/' ) );
		}, $wl ) );

		$nginx  = "# Taruh di dalam blok server { } situs (aaPanel: Website > Conf)\n";
		$nginx .= "set \$asg_block 0;\n";
		$nginx .= "if (\$http_user_agent ~* \"({$re})\") { set \$asg_block 1; }\n";
		if ( $wre ) {
			$nginx .= "if (\$http_user_agent ~* \"({$wre})\") { set \$asg_block 0; }\n";
		}
		$nginx .= "if (\$asg_block = 1) { return 403; }";

		$ht  = "# Taruh di bagian paling atas .htaccess (OpenLiteSpeed/LiteSpeed/Apache)\n";
		$ht .= "<IfModule mod_rewrite.c>\nRewriteEngine On\n";
		if ( $wre ) {
			$ht .= "RewriteCond %{HTTP_USER_AGENT} !(" . str_replace( ' ', '\\ ', $wre ) . ") [NC]\n";
		}
		$ht .= "RewriteCond %{HTTP_USER_AGENT} (" . str_replace( ' ', '\\ ', $re ) . ") [NC]\nRewriteRule .* - [F,L]\n</IfModule>";

		$cf_ua = implode( ' or ', array_map( function ( $s ) {
			return '(lower(http.user_agent) contains "' . strtolower( str_replace( '"', '', $s ) ) . '")';
		}, $ua ) );
		$cf_asn = '(ip.src.asnum in {16509 14618 8075 396982 24940 16276 14061 63949 20473 51167 45102 132203 37963} and not cf.client.bot)';
		?>
		<h2>Aturan Server &amp; Cloudflare (opsional, disarankan)</h2>
		<p>Plugin hanya berjalan kalau PHP dipanggil. Halaman yang sudah di-cache (LiteSpeed Cache, WP Rocket, dll.) dilayani tanpa PHP, jadi scraper bisa lolos. Aturan di bawah memblokir di tingkat server atau CDN sebelum cache. Aturan ini dibuat otomatis dari daftar user-agent di atas.</p>

		<h3>Nginx</h3>
		<textarea class="large-text code" rows="6" readonly onclick="this.select()"><?php echo esc_textarea( $nginx ); ?></textarea>

		<h3>.htaccess</h3>
		<textarea class="large-text code" rows="7" readonly onclick="this.select()"><?php echo esc_textarea( $ht ); ?></textarea>

		<h3>Cloudflare: blokir user-agent</h3>
		<p class="description">Security &gt; WAF &gt; Custom rules &gt; Create rule &gt; Edit expression. Action: <strong>Block</strong>.</p>
		<textarea class="large-text code" rows="4" readonly onclick="this.select()"><?php echo esc_textarea( $cf_ua ); ?></textarea>

		<h3>Cloudflare: tantang trafik dari data center</h3>
		<p class="description">Action: <strong>Managed Challenge</strong>. Scraper umumnya berjalan dari AWS, Google Cloud, Azure, Hetzner, OVH, DigitalOcean, Linode, Vultr, Contabo, Alibaba, Tencent. Bot terverifikasi (Googlebot, Bingbot) dikecualikan. Pengguna VPN sesekali akan melihat tantangan.</p>
		<textarea class="large-text code" rows="3" readonly onclick="this.select()"><?php echo esc_textarea( $cf_asn ); ?></textarea>
		<p class="description">Aktifkan juga: Security &gt; Bots &gt; <strong>Bot Fight Mode</strong>. <strong>Jangan</strong> nyalakan "Block AI bots" secara menyeluruh, karena ikut memblokir bot search AI. Kalau ingin memblokir bot training di Cloudflare, pakai AI Crawl Control dan blokir per crawler (GPTBot, ClaudeBot, CCBot, dll.), biarkan OAI-SearchBot, ChatGPT-User, Claude-SearchBot, Claude-User, dan PerplexityBot tetap Allow. Setelah mengubah aturan Cloudflare, jalankan "Tes akses bot search AI" di atas.</p>
		<?php
	}

	private static function render_ai() {
		list( $totals, $types ) = ASG_AiLog::totals( 30 );
		list( $week ) = ASG_AiLog::totals( 7 );
		$data   = ASG_AiLog::all();
		$test   = get_transient( 'asg_ai_test_result' );
		$search = array_filter( $types, function ( $t ) {
			return 'search' === $t;
		} );
		?>
		<h2 id="asg-ai">Bot AI: Kunjungan &amp; Tes Akses</h2>
		<p>Supaya artikel bisa dikutip di ChatGPT Search, Claude, dan Perplexity, bot search AI harus bisa membuka halaman Anda. Bagian ini menunjukkan apakah bot itu benar-benar datang dan tidak terblokir.</p>

		<h3>Tes akses bot search AI</h3>
		<p class="description">Server ini akan membuka beranda, artikel terbaru, dan robots.txt dengan user-agent bot search AI, melewati Cloudflare, Nginx, dan .htaccess. Kode <strong>200</strong> berarti aman. 403/429/503 berarti ada aturan yang memblokir. Catatan: tes berjalan dari IP server sendiri, jadi aturan Cloudflare berbasis ASN/data center bisa memberi hasil "tantangan" yang tidak dialami bot asli.</p>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
			<input type="hidden" name="action" value="asg_ai_test">
			<?php wp_nonce_field( 'asg_ai_test' ); ?>
			<?php submit_button( 'Tes akses bot search AI', 'secondary', 'submit', false ); ?>
		</form>
		<?php if ( is_array( $test ) ) : ?>
			<p><em>Hasil tes <?php echo esc_html( wp_date( 'Y-m-d H:i', (int) $test['t'] ) ); ?>:</em></p>
			<?php if ( ! empty( $test['robots'] ) ) : ?>
				<div class="notice notice-error inline"><p><strong>Masalah di robots.txt:</strong> <?php echo esc_html( implode( ', ', $test['robots'] ) ); ?></p></div>
			<?php else : ?>
				<div class="notice notice-success inline"><p>robots.txt tidak melarang bot search AI dan baris sitemap valid.</p></div>
			<?php endif; ?>
			<table class="widefat striped" style="max-width:900px">
				<thead><tr><th>Bot</th><th>URL</th><th>HTTP</th><th>Catatan</th></tr></thead>
				<tbody>
				<?php foreach ( $test['rows'] as $r ) : ?>
					<?php $ok = 200 === (int) $r['code'] && '' === $r['note']; ?>
					<tr>
						<td><?php echo esc_html( $r['ua'] ); ?></td>
						<td style="word-break:break-all"><small><?php echo esc_html( $r['url'] ); ?></small></td>
						<td><strong style="color:<?php echo $ok ? '#00a32a' : '#b32d2e'; ?>"><?php echo (int) $r['code'] ? (int) $r['code'] : 'gagal'; ?></strong></td>
						<td><?php echo esc_html( $r['note'] ); ?></td>
					</tr>
				<?php endforeach; ?>
				</tbody>
			</table>
		<?php endif; ?>

		<h3>Kunjungan bot AI (berhasil masuk)</h3>
		<?php if ( ! ASG_Options::get( 'ai_track' ) ) : ?>
			<p>Pencatatan mati. Nyalakan "Catat kunjungan" di bagian 4.</p>
		<?php elseif ( empty( $totals ) ) : ?>
			<p>Belum ada kunjungan bot AI yang tercatat. Wajar kalau plugin baru diperbarui, cek lagi beberapa hari ke depan.</p>
		<?php else : ?>
			<?php if ( empty( $search ) ) : ?>
				<div class="notice notice-warning inline"><p>Belum ada bot <strong>search</strong> AI yang tercatat masuk. Jalankan tes akses di atas.</p></div>
			<?php endif; ?>
			<table class="widefat striped" style="max-width:600px">
				<thead><tr><th>Bot</th><th>Jenis</th><th>7 hari</th><th>30 hari</th></tr></thead>
				<tbody>
				<?php foreach ( $totals as $bot => $n ) : ?>
					<tr>
						<td><?php echo esc_html( $bot ); ?></td>
						<td><?php echo 'search' === ( isset( $types[ $bot ] ) ? $types[ $bot ] : '' ) ? '<span style="color:#00a32a">Search (dikutip)</span>' : 'Training'; ?></td>
						<td><?php echo (int) ( isset( $week[ $bot ] ) ? $week[ $bot ] : 0 ); ?></td>
						<td><?php echo (int) $n; ?></td>
					</tr>
				<?php endforeach; ?>
				</tbody>
			</table>

			<?php if ( ! empty( $data['recent'] ) ) : ?>
				<details style="margin-top:10px"><summary>Kunjungan terakhir (<?php echo count( $data['recent'] ); ?>)</summary>
					<table class="widefat striped">
						<thead><tr><th>Waktu</th><th>Bot</th><th>IP</th><th>URL</th></tr></thead>
						<tbody>
						<?php foreach ( $data['recent'] as $e ) : ?>
							<tr>
								<td><?php echo esc_html( wp_date( 'Y-m-d H:i', (int) $e['t'] ) ); ?></td>
								<td><?php echo esc_html( $e['b'] ); ?></td>
								<td><code><?php echo esc_html( $e['ip'] ); ?></code></td>
								<td style="word-break:break-all"><?php echo esc_html( $e['u'] ); ?></td>
							</tr>
						<?php endforeach; ?>
						</tbody>
					</table>
				</details>
			<?php endif; ?>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" style="margin-top:10px">
				<input type="hidden" name="action" value="asg_clear_ailog">
				<?php wp_nonce_field( 'asg_clear_ailog' ); ?>
				<?php submit_button( 'Kosongkan data kunjungan', 'secondary', 'submit', false ); ?>
			</form>
		<?php endif; ?>
		<?php
	}

	private static function render_log() {
		$log = ASG_Log::all();
		?>
		<h2 id="asg-log">Log Blokir (<?php echo count( $log ); ?>)</h2>
		<?php if ( isset( $_GET['log'] ) ) : // phpcs:ignore ?>
			<div class="notice notice-success inline"><p>Log dikosongkan.</p></div>
		<?php endif; ?>
		<?php if ( empty( $log ) ) : ?>
			<p>Belum ada request yang diblokir.</p>
		<?php else : ?>
			<table class="widefat striped">
				<thead><tr><th>Waktu</th><th>IP</th><th>Alasan</th><th>URL</th><th>User-agent</th></tr></thead>
				<tbody>
				<?php foreach ( $log as $e ) : ?>
					<tr>
						<td><?php echo esc_html( wp_date( 'Y-m-d H:i', (int) $e['t'] ) ); ?></td>
						<td><code><?php echo esc_html( $e['ip'] ); ?></code></td>
						<td><?php echo esc_html( $e['r'] ); ?></td>
						<td><?php echo esc_html( $e['u'] ); ?></td>
						<td style="word-break:break-all"><small><?php echo esc_html( $e['ua'] ); ?></small></td>
					</tr>
				<?php endforeach; ?>
				</tbody>
			</table>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" style="margin-top:10px">
				<input type="hidden" name="action" value="asg_clear_log">
				<?php wp_nonce_field( 'asg_clear_log' ); ?>
				<?php submit_button( 'Kosongkan log', 'secondary', 'submit', false ); ?>
			</form>
		<?php endif; ?>
		<?php
	}
}
