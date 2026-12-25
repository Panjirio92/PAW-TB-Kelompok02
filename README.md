# yuCopy — Yunus Fotokopi & ATK

Aplikasi web pemesanan cetak, fotokopi, scan, dan alat tulis untuk mitra UMKM **Yunus Fotokopi & ATK**.
Pelanggan memesan dan membayar online, staf memproses pesanan, pemilik melihat laporan.

Tugas Besar Pengembangan Aplikasi Website (PAW) · Laravel 12 · MySQL · Blade + Bootstrap 5 · jalan tanpa internet.

**Isi:** [Mulai cepat](#mulai-cepat) · [Akun demo](#akun-demo) · [Semua fitur](#semua-fitur) · [Peta 10 fitur wajib](#peta-10-fitur-wajib) · [Detail](#detail)

---

## Mulai cepat

Butuh PHP 8.2+, Composer, dan MySQL (Laragon/XAMPP).

1. Pasang dependensi dan buat file `.env`:

   ```bash
   composer install
   copy .env.example .env          # Linux/Mac: cp .env.example .env
   php artisan key:generate
   ```

2. **Buka file `.env` dan isi dua bagian ini** (keduanya sudah ada di file, tinggal diganti):

   - **Paling bawah, bagian `Pengaturan toko yuCopy`:** lokasi toko, nomor WA toko, jam buka, rekening, dan QRIS. Nilai bawaannya masih contoh; setiap baris ada penjelasan gunanya.
   - **Bagian `DB_`:** buat database `yunus_fotokopi_db` di HeidiSQL/phpMyAdmin, lalu isi `DB_USERNAME` dan `DB_PASSWORD`.

3. Isi database dan jalankan:

   ```bash
   php artisan migrate:fresh --seed
   php artisan storage:link
   php artisan serve
   ```

Buka <http://127.0.0.1:8000>. **Setiap kali mengubah `.env`, jalankan `php artisan config:clear`**, kalau tidak, nilai lama tetap dipakai.

Isi bagian `Pengaturan toko yuCopy` di `.env`. Mau mengganti data toko nanti (misalnya nomor WA berubah)? Cukup ubah nilainya di `.env`, tidak perlu mengubah kode:

| Variabel | Dipakai untuk | Cara mengisi |
|----------|---------------|--------------|
| `STORE_NAME`, `STORE_ADDRESS` | Kepala struk dan nota WA | Nama dan alamat toko |
| `STORE_LAT`, `STORE_LNG` | Menghitung ongkir dari jarak toko ke titik pembeli | Google Maps → klik kanan lokasi toko → klik angka koordinat (tersalin). Angka pertama `STORE_LAT`, kedua `STORE_LNG` |
| `STORE_WHATSAPP` | Nomor WA toko di struk | Diawali 62, tanpa 0/+/spasi. `0812-3456-7890` → `6281234567890` |
| `STORE_OPEN`, `STORE_CLOSE`, `STORE_CLOSED_DAYS` | Jam buka di footer, peringatan toko tutup, perkiraan jadi | Format 24 jam (`07:00`). Hari libur: 1 = Senin … 7 = Minggu, pisahkan koma |
| `STORE_BANK_NAME`, `STORE_BANK_ACCOUNT`, `STORE_BANK_HOLDER` | Info transfer di halaman bayar dan nota WA | Rekening asli toko |
| `STORE_QRIS_IMAGE` | Gambar QRIS di halaman bayar | Simpan gambar QRIS toko di `public/images/`, isi misalnya `images/qris-yunus.png`. Bawaannya gambar contoh bertuliskan CONTOH |

Nomor WA yang dipakai tombol **Kirim nota ke WA** bukan `STORE_WHATSAPP`: nota terkirim dari akun WhatsApp yang sedang login di perangkat staf, ke nomor pemesan.

## Akun demo

Password semua akun: `password`.

| Role | Email | Halaman awal |
|------|-------|--------------|
| Pemilik | pemilik@yunusfotokopi.test | `/admin/dashboard` |
| Staf | staf@yunusfotokopi.test | `/admin/dashboard` |
| Pelanggan | pelanggan@yunusfotokopi.test | `/produk` |

Coba ini saat demo:

- **Belanja tanpa akun:** pilih layanan Print, unggah PDF, lalu checkout dengan nama + nomor WA.
- **Verifikasi pembayaran:** login staf → Pesanan → `YC-20261130-001` → ikuti daftar periksa, centang "uang sudah saya lihat masuk", lalu Terima. Atau Tolak.
- **Batalkan pesanan yang sudah dibayar:** login staf → `YC-20261129-001` → Batalkan pesanan.
- **Kirim nota ke WA:** tombol hijau di kanan atas detail pesanan.
- **Hak akses:** login staf lalu buka `/admin/reports` → ditolak (403).
- **Lupa password:** email tidak benar-benar terkirim (`MAIL_MAILER=log`); tautan reset muncul langsung di layar.
- **Statistik & laporan:** sudah terisi riwayat penjualan 60 hari dari seeder.

Contoh invoice lain untuk Cek pesanan: `YC-20261129-002` (diantar, ada titik peta), `YC-20261128-002` (scan, hasil siap diunduh).

## Semua fitur

**Pelanggan & tamu**
- Katalog alat tulis dan daftar harga layanan cetak, dengan cari, filter, dan urutkan
- Pesan print: unggah PDF/Word/gambar, jumlah halaman terbaca otomatis, pilih halaman (`1-5, 8`), rangkap, bolak-balik; harga langsung terhitung, termasuk harga grosir
- Pesan fotokopi, scan, dan finishing (jilid, laminating)
- Checkout ambil di toko, atau diantar dengan menandai titik di peta + patokan gang; ongkir dihitung dari jarak
- Belanja tanpa akun cukup dengan nama + nomor WA
- Cek pesanan: status, perkiraan jadi, unduh hasil scan, pilih cara bayar (sekarang lewat QRIS/transfer + unggah bukti, atau tunai/QRIS di toko/ke kurir)
- Batalkan pesanan sendiri selama masih Menunggu dan belum dibayar
- Daftar akun, lupa password, ubah profil

**Staf**
- Daftar pesanan dengan cari, filter status/pembayaran, dan urutkan
- Majukan status satu langkah; isi perkiraan jadi saat mulai diproses
- Terima/tolak bukti bayar, catat pembayaran tunai, batalkan pembayaran yang salah dicatat
- Ubah isi pesanan kalau barang habis, koreksi jumlah jasa, unggah hasil scan
- Batalkan pesanan (alasan wajib); uang yang sudah dibayar dicatat sebagai pengembalian
- Cetak struk thermal 58/80 mm (hanya staf dan pemilik), kirim nota ke WhatsApp pemesan
- Dashboard operasional dan laporan harian (setoran per metode bayar dan per staf)

**Pemilik**
- Semua yang bisa dilakukan staf
- Kelola kategori, produk (dengan gambar), layanan cetak dan harga grosir, serta pengguna
- Laporan keuangan per periode + export CSV dan PDF
- Statistik: pendapatan harian, layanan dan barang terlaris, jam ramai

**Aturan yang dijaga sistem**
- Jasa cetak mulai Rp20.000 wajib dibayar dulu sebelum dikerjakan
- Pesanan baru bisa Selesai setelah lunas; kelebihan bayar dicatat sebagai pengembalian
- Stok dikurangi dalam `DB::transaction`; kalau stok kurang, seluruh pesanan batal
- Nama wajib huruf, rangkap minimal 1, file maksimal 10 MB
- Semua perubahan pesanan tercatat di riwayat (siapa, kapan, apa)

## Peta 10 fitur wajib

| # | Fitur | Letak kode |
|---|-------|------------|
| 1 | Login, logout, registrasi, sesi | `AuthController`, `routes/web.php` (grup `guest`/`auth`) |
| 2 | Multi-role + middleware | `Middleware/CheckRole.php`, alias di `bootstrap/app.php`, grup route di `routes/web.php` |
| 3 | CRUD data master | `CategoryController`, `ProductController`, `PrintServiceController`, `UserController` |
| 4 | Transaksi + status + upload + delivery | `CartCheckoutController@placeOrder`, `OrderController@updateStatus`, `Order::nextStatus()` |
| 5 | Perhitungan otomatis & stok | `CartCheckoutController@placeOrder` (`DB::transaction`, `lockForUpdate`, `decrement`) |
| 6 | Laporan + CSV + PDF | `ReportController` (`streamDownload` untuk CSV, dompdf untuk PDF), `views/admin/reports` |
| 7 | Cari, filter, urutkan | method `index()` di tiap controller + `HomeController@products` |
| 8 | Validasi + pesan error | `$request->validate([...], [pesan])` di tiap controller, `app/Rules/PersonName.php`, `@error` + `old()` di Blade |
| 9 | Dashboard ringkas | `DashboardController`, `views/admin/dashboard.blade.php`, `Product::scopeLowStock()` |
| 10 | Responsif | `public/css/yucopy.css` (media query, sidebar mobile), grid Bootstrap |

Pengujian otomatis: `php artisan test` menjalankan 55 test di `tests/Feature/YuCopyTest.php` (SQLite in-memory, database MySQL tidak tersentuh).

---

## Detail

### Hak akses per role

| Fitur | Pemilik | Staf | Pelanggan | Tamu |
|-------|:-------:|:----:|:---------:|:----:|
| Beranda, katalog, layanan, cek pesanan | ✓ | ✓ | ✓ | ✓ |
| Keranjang, unggah file, checkout | | | ✓ | ✓ (isi nama + WA) |
| Unggah bukti bayar, batalkan pesanan sendiri | | | ✓ (pesanan sendiri) | ✓ (setelah verifikasi WA) |
| Profil & ganti password | ✓ | ✓ | ✓ | |
| Dashboard | ✓ (+ pendapatan) | ✓ (operasional) | | |
| Kelola pesanan, pembayaran, batal, ubah isi | ✓ | ✓ | | |
| Cetak struk, kirim nota WA | ✓ | ✓ | | |
| Laporan harian | ✓ | ✓ | | |
| Lihat produk & layanan, tambah stok masuk | ✓ | ✓ | | |
| CRUD kategori, produk, layanan, pengguna | ✓ | | | |
| Statistik, laporan keuangan + export | ✓ | | | |

Pembatasan dilakukan di **route** lewat middleware `role`, bukan sekadar menyembunyikan tombol.
`role:pelanggan,tamu` berarti pengunjung tanpa login boleh belanja, sedangkan staf dan pemilik ditolak.

Nomor invoice berurutan dan mudah ditebak, jadi detail pesanan tamu (alamat, catatan, hasil scan, pembayaran) hanya terbuka
setelah pengunjung memasukkan **4 digit terakhir nomor WA** pemesan. Status pesanan tetap terlihat oleh siapa saja.

### Pembayaran

| Aturan | Letak kode |
|--------|------------|
| Cara bayar: tunai, QRIS, transfer. Status bayar: Belum bayar, Menunggu verifikasi, Kurang bayar, Lunas | `Payment`, `Order::syncPayment()` |
| Di Cek pesanan pemesan memilih **Bayar sekarang** (QRIS/transfer + bukti) atau **bayar di toko / ke kurir**. Form unggah baru terbuka setelah dipilih, jadi pemesan tidak merasa wajib unggah | `front/partials/payment-panel.blade.php` |
| Pemesan mengunggah bukti di Cek pesanan; staf menekan Terima atau Tolak (alasan wajib) | `HomeController@uploadPayment`, `OrderController@acceptPayment/rejectPayment` |
| Bukti bayar hanya gambar dan bisa dipalsukan, jadi tombol **Terima** baru aktif setelah staf mencentang "uang sudah saya lihat masuk" di aplikasi merchant atau mutasi rekening. Berlaku juga saat staf mencatat QRIS/transfer sendiri | `_payments.blade.php`, `OrderController@acceptPayment/storePayment` |
| Nomor referensi (RRN / Ref ID / No. Referensi) diisi pemesan, dianjurkan tapi tidak wajib karena tidak semua aplikasi menampilkannya. Satu nomor hanya untuk satu pembayaran; `000465275536` dan `465275536` dianggap sama. Bisa dicari di daftar pesanan | `Payment::referenceKey()`, `Payment::findDuplicateReference()` |
| Transfer bank: pemesan diminta menulis nomor invoice di berita transfer, supaya staf mudah mencocokkan di mutasi | `payment-panel.blade.php`, `Order::whatsappInvoiceText()` |
| Uang yang diterima langsung di toko atau oleh kurir dicatat staf | `OrderController@storePayment` |
| Jasa cetak ≥ Rp20.000 (`payment.prepay_min_service`) tidak bisa ditandai Diproses sebelum lunas | `OrderController@updateStatus` |
| Selesai terkunci selama ada sisa tagihan; kelebihan bayar otomatis dicatat sebagai pengembalian | `OrderController@updateStatus` |
| Pesanan dibatalkan setelah dibayar: staf memilih cara mengembalikan uang (tunai/transfer), dicatat sebagai baris bernilai negatif, status bayar jadi *Dana dikembalikan* | `Order::cancel()`, `OrderController@cancel` |
| Batalkan pembayaran (salah tekan Terima, salah nominal): staf hanya untuk pembayaran yang ia terima sendiri hari itu; pembayaran hari sebelumnya hanya oleh pemilik. Baris tidak dihapus, tercatat di riwayat dan laporan harian | `Payment::voidBlockedReason()`, `OrderController@voidPayment` |
| Laporan harian menghitung uang yang benar-benar diterima hari itu (`verified_at`), dipisah per metode dan per staf; pengembalian mengurangi setoran | `DailyReportController` |

### Pesanan

```
menunggu → diproses → siap_diambil   (ambil di toko) → selesai
                    → sedang_diantar (diantar)       → selesai

menunggu / diproses / siap_diambil / sedang_diantar → dibatalkan (staf/pemilik, wajib alasan)
```

| Fitur | Cara kerja | Letak kode |
|-------|-----------|------------|
| Ubah status | Hanya langkah berikutnya yang tersedia; tombol terkunci beserta alasannya (belum bayar, hasil scan belum diunggah) | `Order::nextStatus()`, `OrderController@updateStatus` |
| Perkiraan jadi & jam buka | Terisi otomatis +1 jam, digeser ke jam buka berikutnya; checkout memberi tahu jika toko tutup. Di luar jam buka, halaman staf menampilkan banner "Toko sedang tutup" dan perubahan status butuh centang "Saya sedang bekerja di luar jam buka", lalu tercatat "(di luar jam buka)" di riwayat | `app/Support/StoreHours.php`, `OrderController@updateStatus` |
| Batalkan pesanan | Alasan wajib dan terlihat pemesan; stok dikembalikan; tidak dihitung sebagai pendapatan | `Order::cancel()` |
| Batal oleh pemesan | Hanya saat Menunggu dan belum ada pembayaran | `HomeController@cancelOwn` |
| Ubah isi pesanan | Saat Menunggu/Diproses: ubah jumlah barang (stok disesuaikan) atau hapus item; total dihitung ulang | `OrderController@updateItem/removeItem` |
| Koreksi jumlah jasa | Hanya jumlah dari perkiraan pelanggan (fotokopi, scan, finishing, print dari Word) | `OrderItem::isCorrectable()`, `OrderController@correctService` |
| Hasil scan | Staf mengunggah, pemesan mengunduh. Jumlah halaman dicek; jika beda, tunggu staf mencentang "Sesuaikan tagihan" | `OrderController@uploadResult` |
| Riwayat perubahan | Setiap ubah status, pembayaran, batal, koreksi tercatat dan terlihat staf serta pemesan | tabel `order_logs`, `Order::log()` |
| Struk | Lebar 80 mm atau 58 mm (`?w=58`), tinggi kertas mengikuti panjang struk | `views/receipt.blade.php` |
| Kirim nota ke WA | Membuka WhatsApp ke nomor pemesan dengan nota siap kirim (item, total, sisa tagihan, cara bayar, link). Terkirim dari akun WA yang login di perangkat staf; tanpa API berbayar | `Order::whatsappInvoiceText()` |

### Layanan cetak & perhitungan

| Jenis (`service_type`) | Input pelanggan | Ditagih per |
|------------------------|-----------------|-------------|
| `print` | Unggah file, pilih halaman, rangkap, bolak-balik | lembar |
| `fotokopi` | Jumlah halaman dokumen asli, rangkap, bolak-balik | lembar |
| `scan` | Jumlah lembar yang di-scan | lembar |
| `finishing` | Jumlah unit (jilid, laminating) | unit |

- Jumlah halaman: PDF dibaca di server (`smalot/pdfparser`) dan dipratinjau di browser (PDF.js); JPG/PNG = 1 halaman; DOCX diisi pelanggan (`app/Support/PageCounter.php`)
- `lembar = bolak-balik ? ceil(halaman / 2) × rangkap : halaman × rangkap` (`PrintCalculator::sheets()`)
- Harga grosir dari tabel `service_price_tiers`, mis. fotokopi ≥100 lembar Rp250 (`PrintService::priceFor()`)
- `subtotal = quantity × unit_price`, harga selalu diambil ulang dari database, bukan dari form
- Ongkir: 0 jika ambil di toko; diantar ≤2 km Rp5.000, lalu +Rp2.000/km, maks. 10 km (`ShippingCalculator`, `config/yucopy.php`)
- `total_amount = Σ subtotal + shipping_cost`; `sisa tagihan = total_amount − paid_amount`

### Desain "kertas & tinta"

| Keputusan | Alasan |
|-----------|--------|
| Konten di atas "lembar" putih pada latar abu-abu | Seperti kertas di atas mesin fotokopi; satu lembar = satu kelompok informasi (Gestalt: *common region*) |
| Warna tinta CMYK, satu warna satu tugas | Cyan = aksi, magenta = butuh tindakan, kuning stabilo = sorotan (Gestalt: *similarity*) |
| Komponen nota (Courier Prime, tepi bergerigi) | Meniru struk toko, dipakai di keranjang, checkout, Cek pesanan, kalkulator |
| Beranda dibuka dengan papan daftar harga | Seperti daftar harga di dinding toko fotokopi |
| Tombol menyebut hasilnya ("Tandai Diproses") | Norman: *signifier* |
| Hanya tombol status berikutnya yang aktif | Norman: *constraint* |
| Jumlah halaman dan harga muncul saat mengetik | Norman: *feedback* |
| Timeline status mengikuti urutan kerja di toko | Norman: *mapping* |
| Filter menempel di atas tabel yang difilternya | Gestalt: *proximity* |

Semua font, ikon, Bootstrap, Leaflet, PDF.js, dan Chart.js ada di `public/vendor`, tanpa CDN.
Yang butuh internet hanya gambar peta (OpenStreetMap); kalau offline, checkout meminta alamat diketik dan ongkir memakai tarif dasar.

### Database & file

Tabel: `users`, `password_reset_tokens`, `categories`, `products`, `print_services`, `service_price_tiers`, `orders`, `order_items`, `order_logs`, `payments` (lihat `database/migrations`).
Satu baris `order_items` berisi **salah satu**: `product_id` (alat tulis) atau `print_service_id` (jasa cetak, dengan `page_count`, `page_range`, `copies`, `duplex`, `document_file`, `result_file`).

File unggahan ada di `storage/app/public/`: `documents/` (file cetak), `scans/` (hasil scan), `products/` (gambar produk), `payments/` (bukti bayar). Nama file diacak oleh Laravel sehingga tidak bisa ditebak.

`php artisan migrate:fresh --seed` mengisi akun demo, contoh pesanan, dan riwayat penjualan 60 hari (`DemoSalesSeeder`, sekitar 300 pesanan, angkanya selalu sama).
