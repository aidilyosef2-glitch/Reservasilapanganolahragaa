<p align="center"><a href="https://laravel.com" target="_blank"><img src="https://raw.githubusercontent.com/laravel/art/master/logo-lockup/5%20SVG/2%20CMYK/1%20Full%20Color/laravel-logolockup-cmyk-red.svg" width="400" alt="Laravel Logo"></a></p>

<p align="center">
<a href="https://github.com/laravel/framework/actions"><img src="https://github.com/laravel/framework/workflows/tests/badge.svg" alt="Build Status"></a>
<a href="https://packagist.org/packages/laravel/framework"><img src="https://img.shields.io/packagist/dt/laravel/framework" alt="Total Downloads"></a>
<a href="https://packagist.org/packages/laravel/framework"><img src="https://img.shields.io/packagist/v/laravel/framework" alt="Latest Stable Version"></a>
<a href="https://packagist.org/packages/laravel/framework"><img src="https://img.shields.io/packagist/l/laravel/framework" alt="License"></a>
</p>

## Sistem Reservasi Lapangan

Fondasi aplikasi memakai Laravel session, verifikasi email, RBAC melalui tabel `roles` dan `permissions`, serta shared database/shared schema untuk multi-tenant.

### Struktur Backend dan Frontend

Proyek sedang bermigrasi bertahap ke JavaScript. Laravel lama tetap tersedia sebagai aplikasi lengkap selama pemindahan dan verifikasi fitur belum selesai.

**Backend**

- `backend/` — backend Express baru; konfigurasi database membaca `DB_*` dari `.env`, session memakai tabel `sessions` dengan ID berawalan `js_`.
- `app/`, `routes/`, `database/`, `config/`, `bootstrap/`, `composer.json`, dan `composer.lock` — backend Laravel lama selama migrasi bertahap.

**Frontend**

- `frontend/` — React/Vite baru; `src/api.js` mengakses Express API dan `src/ui/` berisi komponen antarmuka.
- `resources/views/`, `resources/css/`, `resources/js/`, dan `vite.config.js` di root — antarmuka Blade/Vite lama.
- `package.json` dan `package-lock.json` — dependensi JavaScript untuk backend dan frontend baru.
- `public/` — aset publik Laravel lama; jangan menyimpan bukti pembayaran privat di sini.

Fitur Express yang sudah dipindahkan saat ini mencakup login, logout, identitas pengguna, registrasi/verifikasi email pelanggan, dashboard ringkasan Super Admin dan Admin Tenant, katalog pelanggan, serta alur pemesanan dasar. Pelanggan dapat membuka detail lapangan, melihat slot dan harga yang dihitung server, lalu membuat reservasi dengan penahanan slot 15 menit. Dashboard Admin Tenant memakai tenant dari akun terautentikasi; pemesanan memakai tenant dari lapangan aktif di database. `tenant_id` dan harga dari frontend tidak dipercaya. Filter lokasi mencocokkan teks dengan alamat venue yang tersimpan. Katalog publik juga memuat direktori fasilitas dan tarif per sesi dari listing AYO; pemesanan direktori diarahkan ke sumbernya dan tidak membuat reservasi lokal. Harga dan ketersediaan dapat berubah mengikuti sumber. Pemilihan metode/bukti pembayaran, pengelolaan tenant, jadwal, laporan, dan notifikasi masih harus dimigrasikan; gunakan Laravel lama untuk fitur tersebut sampai ada parity dan pengujian.

Untuk menjalankan versi JavaScript, isi `NODE_SESSION_SECRET` dengan nilai acak minimal 32 karakter serta pastikan `DB_*` menunjuk ke database yang sudah dimigrasikan, lalu jalankan `npm run dev`. Halaman React berjalan di port 5173 dan API Express di port 3001. Build frontend menggunakan `npm run build`; server production menggunakan `npm start`.

Skema JavaScript dapat disiapkan pada database MySQL dengan `npm run db:migrate`, lalu role, permission, dan kategori olahraga dengan `npm run db:seed`. Migrasi JavaScript menggunakan nama yang sama dengan riwayat migrasi Laravel agar skema yang sudah dimigrasikan tidak dibuat ulang. Migrator menolak database yang memiliki tabel aplikasi tanpa catatan migrasi inti; tinjau dan backup database sebelum migrasi. Jika koneksi MySQL gagal atau migrasi terhenti, jangan hapus tabel migrasi secara manual—periksa kondisi skema terlebih dahulu.

Pendaftaran publik hanya membuat akun pelanggan dan mengirim tautan verifikasi yang berlaku 24 jam. Admin Tenant tidak dapat dipilih dari form pendaftaran; akun Admin Tenant dikelola oleh Super Admin. Konfigurasikan `MAIL_HOST`, `MAIL_PORT`, `MAIL_USERNAME`, `MAIL_PASSWORD`, `MAIL_FROM_ADDRESS`, dan `MAIL_FROM_NAME` untuk SMTP. Tetapkan `FRONTEND_URL` pada production agar tautan verifikasi kembali ke domain frontend yang benar.

### Isolasi Multi-Tenant

- Akun Admin Tenant terikat ke satu `tenant_id`; konteks tenant diambil dari akun yang terautentikasi, bukan dari input request.
- Akun pelanggan bersifat global dengan email unik dan dapat bergabung ke beberapa tenant melalui tabel `customer_tenants`.
- Data operasional menyimpan `tenant_id`, menggunakan global scope sebagai lapisan tambahan, policy untuk otorisasi, dan composite foreign key untuk mencegah relasi lintas-tenant.
- Super Admin hanya melewati scope pada jalur yang sudah dilindungi role dan permission.
- Status tenant `inactive` atau `suspended` menghentikan akses operasional. Tenant tidak dihapus agar data historis tetap tersedia.
- Migrasi shared-domain menolak email duplikat lintas tenant dan akun pelanggan dengan role campuran; rekonsiliasi harus dilakukan manual sebelum migrasi.

Super Admin dapat membuat dan mencari tenant, mengubah profil/status, serta mengelola beberapa akun Admin Tenant pada halaman detail tenant. Status nonaktif Admin Tenant langsung memblokir akses aplikasi.

### Dashboard Super Admin

Dashboard Super Admin tersedia di `/super-admin/dashboard` dan dilindungi autentikasi, status akun aktif, verifikasi email, role, serta permission. Statistik platform diambil dari tabel operasional; grafik menampilkan reservasi, pembayaran terverifikasi, status reservasi, dan tenant baru dalam rentang tanggal yang dipilih (maksimal 24 bulan). Pendapatan tidak memasukkan pembayaran yang belum diverifikasi atau reservasi yang dibatalkan/ditolak/kedaluwarsa.

Menu pengguna, lapangan, reservasi, pembayaran, laporan, dan pengaturan pada panel Super Admin masih berupa placeholder. Katalog, booking, pembayaran pelanggan, dan daftar transaksi Admin Tenant tersedia pada panel masing-masing.

### Dashboard Admin Tenant

Dashboard Admin Tenant tersedia di `/tenant/dashboard`. Semua statistik, grafik, jadwal, pencarian, dan daftar reservasi dipaksa menggunakan `tenant_id` dari konteks akun terautentikasi; query terkait tidak hanya bergantung pada global scope. Daftar reservasi tersedia di `/tenant/reservations`, dengan filter tanggal, lapangan, status, dan pencarian; detail menggunakan policy tenant. Grafik pendapatan menghitung pembayaran terverifikasi yang tidak terhubung ke reservasi batal/ditolak/kedaluwarsa. Dashboard versi React/Express saat ini menampilkan ringkasan lapangan, reservasi, pembayaran, pelanggan, admin, dan pendapatan; endpoint `GET /api/tenant/dashboard` hanya dapat diakses Admin Tenant terverifikasi dan seluruh query menggunakan `req.tenantId`.

Profil tempat olahraga dapat diubah dari dashboard. Manajemen lapangan, kategori olahraga, fasilitas, aturan harga dasar, jadwal operasional, metode pembayaran, dan daftar transaksi tersedia pada modul masing-masing. Pengelolaan pelanggan dan laporan masih berupa placeholder. Jumlah reservasi baru pada hari ini mengikuti zona waktu aplikasi.

### Manajemen Lapangan

Admin Tenant mengelola lapangan melalui `/tenant/fields`, dengan halaman kategori olahraga di `/tenant/sports` dan fasilitas di `/tenant/facilities`. Modul menyediakan pencarian/filter/pagination, detail, pengubahan status `available`/`maintenance`/`inactive`, pengarsipan soft delete, aturan harga per lapangan, dan unggah beberapa foto JPG/JPEG/PNG/WebP (maksimal 5 MB per file). Harga, lapangan, foto, fasilitas, dan kategori tenant dibatasi ke tenant akun; kategori global yang disediakan sistem dapat digunakan lintas tenant.

Sebelum digunakan, terapkan migrasi baru setelah backup dan pemeriksaan database: migrasi ini menambahkan atribut lapangan, soft delete, fasilitas/pivot tenant-safe, dan kepemilikan tenant pada kategori. Pastikan tautan storage publik Laravel telah dibuat agar foto dapat ditampilkan:

```sh
php artisan migrate
php artisan storage:link
```

Arsip lapangan tidak menghapus detail reservasi historis. Kategori atau fasilitas yang masih digunakan sebaiknya dinonaktifkan, bukan dihapus. Katalog pelanggan hanya menampilkan lapangan aktif; layanan booking memeriksa ulang status dan ketersediaan sebelum menyimpan reservasi.

### Manajemen Jadwal dan Ketersediaan

Admin Tenant mengatur jadwal di `/tenant/schedule`. Jam operasional dapat disimpan per lapangan untuk Senin–Minggu, dengan beberapa interval buka/tutup per hari atau hari tutup. Penutupan khusus mendukung rentang tanggal dan waktu parsial, dapat berlaku untuk seluruh lapangan atau lapangan tertentu. Jadwal maintenance mendukung satu atau beberapa lapangan. Admin dapat mengubah atau menghapus jadwal khusus; penghapusan tercatat pada audit log.

Endpoint terkait:

- `GET /tenant/schedule` — tampilan jadwal mingguan dan agenda per tanggal.
- `PUT /tenant/fields/{field}/operating-hours` — simpan jam operasional.
- `POST /tenant/schedule/blocks`, `PUT /tenant/schedule/blocks/{block}`, dan `DELETE /tenant/schedule/blocks/{block}` — buat, ubah, atau hapus penutupan/maintenance.
- `GET /tenant/fields/{field}/availability?starts_at=YYYY-MM-DDTHH:mm&ends_at=YYYY-MM-DDTHH:mm` — periksa ketersediaan lapangan.

Semua endpoint berada di grup Admin Tenant dan membatasi data menggunakan tenant dari pengguna terautentikasi. Waktu memakai zona `APP_TIMEZONE`. Sebelum menyimpan atau mengubah penutupan/maintenance, sistem menolak rentang yang bertabrakan dengan reservasi aktif; reservasi batal, ditolak, kedaluwarsa, atau hold pembayaran yang telah habis tidak memblokir waktu. Pemeriksaan ketersediaan hanya menyatakan tersedia jika tenant dan tempat aktif, lapangan tersedia, jam operasional mencakup seluruh rentang, serta tidak ada jadwal khusus maupun reservasi yang bentrok.

Jadwal operasional belum mendukung interval yang melewati tengah malam. Hari tanpa jam operasional yang diatur tidak dianggap tersedia. Penutupan dan maintenance disimpan sebagai data tenant-scoped terpisah dari jam mingguan sehingga histori reservasi tetap utuh.

Migrasi `2026_12_18_000002_add_field_schedule_management.php` mengizinkan beberapa baris jam untuk kombinasi lapangan/hari dan menambahkan tabel `schedule_blocks` serta `schedule_block_fields`. Migrasi bersifat aditif; rollback ditolak jika akan menghapus jadwal atau menggabungkan interval. Buat backup, tinjau perubahan, lalu jalankan migrasi melalui prosedur deployment proyek sebelum memakai fitur ini.

### Pemesanan dan Reservasi Pelanggan

Pelanggan dapat mencari lapangan aktif dari berbagai tenant di `/customer/fields`, melihat detail dan tarif, memilih tanggal, durasi, serta slot, lalu melihat rincian biaya sebelum konfirmasi. Riwayat dan detail milik akun pelanggan tersedia di `/customer/reservations`; Admin Tenant melihat reservasi tenantnya di `/tenant/reservations`.

Pada versi React/Express, dashboard pelanggan `/customer/fields` dapat dibuka sebelum login untuk melihat daftar lapangan, mencari fasilitas, memilih olahraga/lokasi, dan menentukan tanggal rencana. Detail jadwal juga dapat dilihat sebagai tamu; login dan verifikasi pelanggan diminta saat konfirmasi reservasi. Halaman detail menyediakan pemilihan durasi, pemeriksaan jadwal operasional dan bentrok, serta perhitungan tarif dari aturan harga aktif. `POST /api/customer/fields/:fieldId/reservations` menghitung ulang slot dan harga dalam transaksi, mengunci lapangan agar pemesanan bersamaan tidak mengambil slot yang sama, menyimpan reservasi dan tagihan awal, serta mengikat akses detail reservasi ke pelanggan pemiliknya. Reservasi menunggu pembayaran dan menahan slot selama 15 menit; alur metode pembayaran dan unggah bukti belum tersedia di versi JavaScript.

Pemeriksaan server memvalidasi tenant dan lapangan aktif, jam operasional, penutupan/maintenance, reservasi aktif, dan tarif pada waktu pemesanan. Saat booking, sistem mengunci row lapangan di dalam transaksi, memeriksa ketersediaan kembali, membuat membership pelanggan untuk tenant tersebut, lalu menyimpan reservasi dan rincian harga snapshot. Kode reservasi memakai nilai acak dan unique constraint tenant. Pelanggan tidak mengirim `tenant_id` atau `customer_id` sebagai sumber otorisasi.

Durasi yang dipilih saat ini 5–20 menit dengan interval 5 menit (`config/reservations.php`). Reservasi awal berstatus `pending_payment` dan langsung memiliki satu transaksi `unpaid` dengan nominal tagihan snapshot dari reservasi. Hold slot berlangsung 15 menit; jika belum ada pembayaran yang diajukan saat hold berakhir, reservasi dan transaksi ditandai `expired` ketika riwayat atau halaman pembayaran dibuka, dan slot tidak lagi diblokir. Setelah bukti dikirim atau pembayaran tunai dipilih, reservasi berstatus `pending_confirmation` dan menunggu tindakan petugas. Pembatalan pelanggan hanya tersedia untuk reservasi `pending_payment` yang belum dimulai dan hold-nya masih aktif. Harga tersegmentasi per aturan tarif aktif, disimpan sebagai snapshot agar perubahan tarif tidak mengubah histori.

Pelanggan melihat tagihan di `/customer/reservations/{id}/payment`, mengirim bukti transfer/QRIS, dan melihat transaksi di `/customer/payments`. Bukti JPG/JPEG/PNG/PDF maksimal 5 MB disimpan pada disk privat `local` dan hanya dikirim melalui route yang memeriksa pemilik transaksi. Admin Tenant mengelola metode di `/tenant/payment-methods`, melihat transaksi di `/tenant/payments`, dan mengakses bukti hanya untuk tenantnya. Data rekening/QRIS per tenant, snapshot metode, status, dan perubahan transaksi dicatat pada audit log.

Unggah bukti menghasilkan status `waiting_verification`, bukan `paid`. Pembayaran tunai menghasilkan `cash_due`; petugas harus mencatat penerimaan pada tahap verifikasi berikutnya. Reservasi tetap menunggu konfirmasi sampai tindakan petugas tersedia. Satu transaksi digunakan kembali jika pelanggan mengganti bukti sebelum verifikasi, sehingga unggahan berulang tidak membuat tagihan baru. Migrasi `2026_12_18_000004_add_payment_workflow_details.php` memperluas `payments` dan `payment_methods` tanpa membuat tabel duplikat. Tetapkan zona waktu aplikasi melalui `APP_TIMEZONE` (default `UTC`). Migrasi operasional belum dijalankan; setelah backup dan review database, jalankan `php artisan migrate` sesuai proses deployment. Uji SQLite tidak membuktikan perilaku lock konkurensi MySQL secara riil; uji concurrency tambahan diperlukan di lingkungan MySQL sebelum rilis.

### Notifikasi dan Pengingat Reservasi

Pelanggan dan Admin Tenant dapat melihat notifikasi internal dari ikon lonceng atau halaman `/notifications`. Pengguna hanya dapat membaca notifikasi miliknya; notifikasi Admin Tenant juga dibatasi pada `tenant_id` akunnya. Membuka notifikasi menandainya sudah dibaca dan mengarahkan ke detail reservasi atau transaksi terkait. Halaman menyediakan pagination dan aksi untuk menandai semua notifikasi sebagai sudah dibaca.

Notifikasi dibuat saat reservasi baru dibuat, pembayaran diajukan atau dipilih tunai, pembayaran diterima/ditolak, dan reservasi dibatalkan. Sistem juga mengirim satu pengingat internal kepada pelanggan sekitar 24 jam sebelum reservasi berstatus `confirmed` dimulai. Pengiriman pengingat idempoten untuk setiap reservasi. Kanal saat ini hanya database/aplikasi; email atau kanal eksternal tidak dikirim.

Pengingat otomatis memerlukan Laravel Scheduler aktif. Untuk server yang memakai cron, jalankan `php artisan schedule:run` setiap menit. Di Windows, gunakan Task Scheduler untuk menjalankan perintah yang sama setiap menit dengan direktori kerja proyek, atau jalankan `php artisan schedule:work` sebagai proses terkelola. Command dapat dijalankan manual dengan `php artisan reservations:send-reminders`. Tidak diperlukan migrasi tambahan karena tabel `notifications` yang sudah ada mendukung data notifikasi dan `tenant_id`.

### Catatan Status Implementasi

- Migrasi shared-domain, detail lapangan, jadwal, booking, dan pembayaran belum diterapkan ke database MySQL/MariaDB. Pengujian otomatis menjalankan migrasi pada SQLite in-memory; sebelum migrasi operasional, buat backup, tinjau perubahan, dan pastikan pemeriksaan email duplikat serta akun dengan role campuran lolos.

### Menyiapkan Autentikasi

1. Isi koneksi database dan mailer pada `.env`. Gunakan SMTP/Mailpit untuk menerima tautan verifikasi dan reset password. Mailer `array` lokal sengaja tidak menulis tautan/token ke log.
2. Setelah backup dan pemeriksaan data selesai, jalankan migrasi dan seeder role:

   ```sh
   php artisan migrate --seed
   ```

3. Buat Super Admin pertama lewat perintah interaktif satu kali:

   ```sh
   php artisan app:make-super-admin
   ```

4. Jalankan aplikasi:

   ```sh
   php artisan serve
   ```

Admin Tenant login menggunakan email, password, serta slug tenant. Pelanggan dapat login tanpa slug atau mengisi slug tenant untuk menambahkan membership. Registrasi publik hanya membuat akun pelanggan; tenant dan role tidak dapat ditentukan bebas oleh pendaftar.

Jalankan pengujian autentikasi dan isolasi tenant dengan:

```sh
php artisan test
```

## About Laravel

Laravel is a web application framework with expressive, elegant syntax. We believe development must be an enjoyable and creative experience to be truly fulfilling. Laravel takes the pain out of development by easing common tasks used in many web projects, such as:

- [Simple, fast routing engine](https://laravel.com/docs/routing).
- [Powerful dependency injection container](https://laravel.com/docs/container).
- Multiple back-ends for [session](https://laravel.com/docs/session) and [cache](https://laravel.com/docs/cache) storage.
- Expressive, intuitive [database ORM](https://laravel.com/docs/eloquent).
- Database agnostic [schema migrations](https://laravel.com/docs/migrations).
- [Robust background job processing](https://laravel.com/docs/queues).
- [Real-time event broadcasting](https://laravel.com/docs/broadcasting).

Laravel is accessible, powerful, and provides tools required for large, robust applications.

## Learning Laravel

Laravel has the most extensive and thorough [documentation](https://laravel.com/docs) and video tutorial library of all modern web application frameworks, making it a breeze to get started with the framework. You can also check out [Laravel Learn](https://laravel.com/learn), where you will be guided through building a modern Laravel application.

If you don't feel like reading, [Laracasts](https://laracasts.com) can help. Laracasts contains thousands of video tutorials on a range of topics including Laravel, modern PHP, unit testing, and JavaScript. Boost your skills by digging into our comprehensive video library.

## Laravel Sponsors

We would like to extend our thanks to the following sponsors for funding Laravel development. If you are interested in becoming a sponsor, please visit the [Laravel Partners program](https://partners.laravel.com).

### Premium Partners

- **[Vehikl](https://vehikl.com)**
- **[Tighten Co.](https://tighten.co)**
- **[Kirschbaum Development Group](https://kirschbaumdevelopment.com)**
- **[64 Robots](https://64robots.com)**
- **[Curotec](https://www.curotec.com/services/technologies/laravel)**
- **[DevSquad](https://devsquad.com/hire-laravel-developers)**
- **[Redberry](https://redberry.international/laravel-development)**
- **[Active Logic](https://activelogic.com)**

## Contributing

Thank you for considering contributing to the Laravel framework! The contribution guide can be found in the [Laravel documentation](https://laravel.com/docs/contributions).

## Code of Conduct

In order to ensure that the Laravel community is welcoming to all, please review and abide by the [Code of Conduct](https://laravel.com/docs/contributions#code-of-conduct).

## Security Vulnerabilities

If you discover a security vulnerability within Laravel, please send an e-mail to Taylor Otwell via [taylor@laravel.com](mailto:taylor@laravel.com). All security vulnerabilities will be promptly addressed.

## License

The Laravel framework is open-sourced software licensed under the [MIT license](https://opensource.org/licenses/MIT).
