=== Anti Scraper Guard ===
Requires at least: 5.8
Tested up to: 6.9
Requires PHP: 7.4
Stable tag: 1.1.0
License: GPLv2 or later

Mempersulit pencurian artikel lewat RSS, REST API, bot scraper, bot AI, dan copy-paste.

== Fitur ==

1. RSS: excerpt saja, tautan sumber otomatis, tunda feed, batasi jumlah item, atau matikan feed.
2. REST API: tutup /wp-json/wp/v2/* untuk pengunjung yang tidak login (whitelist tersedia).
3. Bot scraper: blokir user-agent scraper dan request tanpa user-agent. Whitelist untuk monitoring uptime.
4. Mesin pencari palsu: bot yang mengaku Googlebot/Bingbot diverifikasi lewat reverse DNS.
5. Bot AI: bot training (GPTBot, ClaudeBot, CCBot, dll.) bisa dilarang/diblokir, sedangkan bot search AI (OAI-SearchBot, ChatGPT-User, Claude-SearchBot, Claude-User, PerplexityBot) selalu diizinkan supaya situs tetap dikutip di AI search. Ada pencatat kunjungan bot AI dan tombol tes akses.
6. Rate limit per IP (mendukung Cloudflare CF-Connecting-IP).
7. Copy-paste: tautan sumber otomatis saat teks disalin; opsi matikan klik kanan/seleksi.
8. Baris atribusi di akhir artikel.
9. IndexNow: kirim URL ke Bing/Yandex dkk. saat artikel terbit.
10. Watermark teks otomatis untuk gambar baru (JPEG/PNG/WebP). File berisi "nowm" dilewati.
11. Log request yang diblokir.
12. Generator aturan Nginx, .htaccess, dan Cloudflare WAF.

== Catatan ==

* Admin/editor yang login tidak pernah diblokir atau dibatasi.
* Halaman yang di-cache (LiteSpeed Cache, WP Rocket, dll.) tidak melewati PHP. Pakai aturan server/Cloudflare dari halaman pengaturan untuk perlindungan penuh.
* Font watermark: plugin memakai DejaVu/Liberation Sans dari server jika ada. Untuk font sendiri, taruh file assets/watermark.ttf.

== Pengaturan ==

Settings > Anti Scraper

== Changelog ==

= 1.1.0 =
* Daftar bot AI dipisah: bot training (boleh diblokir) dan bot search AI (selalu diizinkan).
* Tambah Claude-SearchBot, Claude-User, Perplexity-User, DuckAssistBot, MistralAI-User ke daftar bot search.
* Migrasi otomatis: OAI-SearchBot, ChatGPT-User, PerplexityBot dikeluarkan dari daftar blokir lama.
* Baru: catatan kunjungan bot AI 30 hari (bot mana yang benar-benar masuk).
* Baru: tombol "Tes akses bot search AI" untuk mendeteksi blokir di Cloudflare/Nginx/.htaccess, plus cek robots.txt (termasuk baris sitemap yang rusak).
* Saran Cloudflare diperbarui: jangan nyalakan "Block AI bots" secara menyeluruh.

= 1.0.0 =
* Rilis pertama.
