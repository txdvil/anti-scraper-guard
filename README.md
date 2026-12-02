# Anti Scraper Guard

Plugin WordPress untuk mempersulit pencurian artikel lewat RSS, REST API, bot scraper, bot AI, dan copy-paste. Plus IndexNow dan watermark gambar otomatis.

## Instal

Unduh `anti-scraper-guard.zip` dari [Releases](https://github.com/txdvil/anti-scraper-guard/releases/latest), lalu **Plugins → Add New → Upload Plugin**. Pengaturan ada di **Settings → Anti Scraper**.

## Update

Situs memeriksa rilis terbaru di repo ini setiap 6 jam, atau langsung lewat tautan **Cek update** di halaman Plugin. Pembaruan otomatis bisa diaktifkan seperti plugin biasa.

## Membuat rilis baru

1. Naikkan versi di header `Version:` **dan** konstanta `ASG_VERSION` di `anti-scraper-guard.php` (keduanya harus sama).
2. Push ke `main`. GitHub Actions otomatis membuat tag `vX.Y.Z` dan rilis berisi `anti-scraper-guard.zip`.

Fitur lengkap ada di `readme.txt`.
