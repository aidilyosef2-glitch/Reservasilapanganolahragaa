<!doctype html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>{{ config('app.name') }}</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body>
    <header class="site-header">
        <nav class="navbar" aria-label="Navigasi utama">
            <a class="brand" href="/" aria-label="Beranda">
                <span class="brand-mark" aria-hidden="true">R</span>
                <span>Sport Reserve</span>
            </a>

            <button class="nav-toggle" type="button" aria-label="Buka menu" aria-expanded="false">
                <span></span>
                <span></span>
                <span></span>
            </button>

            <div class="nav-links">
                <a class="active" href="/">Beranda</a>
                <a href="#lapangan">Lapangan</a>
                <a href="#tentang">Tentang</a>
            </div>

            <a class="nav-action" href="#lapangan">Cari Lapangan</a>
        </nav>
    </header>

    <main>
        <section class="hero">
            <div class="hero-content">
                <p class="eyebrow">Platform Reservasi Olahraga</p>
                <h1>Temukan lapangan terbaik untuk aktivitasmu.</h1>
                <p class="hero-text">
                    Cari lapangan, lihat jadwal tersedia, dan lakukan reservasi
                    dengan proses yang cepat dan mudah.
                </p>
                <div class="hero-actions">
                    <a class="button button-primary" href="#lapangan">Mulai Reservasi</a>
                    <a class="button button-secondary" href="#tentang">Pelajari</a>
                </div>
            </div>

            <div class="hero-card" aria-label="Ringkasan reservasi">
                <div class="hero-card-head">
                    <span>Area Lapangan</span>
                    <span class="status-dot">Tersedia</span>
                </div>
                <div class="court-preview">
                    <div class="court-line court-line-horizontal"></div>
                    <div class="court-line court-line-vertical"></div>
                    <div class="court-circle"></div>
                </div>
                <div class="hero-card-info">
                    <strong>Pilih waktu terbaikmu</strong>
                    <span>Jadwal diperbarui secara real-time</span>
                </div>
            </div>
        </section>

        <section class="section" id="lapangan">
            <div class="section-heading">
                <p class="eyebrow">Lapangan Populer</p>
                <h2>Pilih sesuai kebutuhanmu</h2>
            </div>
            <div class="feature-grid">
                <article class="feature-card">
                    <span class="feature-icon">01</span>
                    <h3>Pencarian Mudah</h3>
                    <p>Temukan lapangan berdasarkan jenis olahraga dan lokasi.</p>
                </article>
                <article class="feature-card">
                    <span class="feature-icon">02</span>
                    <h3>Jadwal Real-Time</h3>
                    <p>Lihat ketersediaan slot sebelum melakukan pemesanan.</p>
                </article>
                <article class="feature-card">
                    <span class="feature-icon">03</span>
                    <h3>Pembayaran Fleksibel</h3>
                    <p>Transfer bank, QR, atau pembayaran di tempat sesuai kebijakan tenant.</p>
                </article>
            </div>
        </section>

        <section class="info-section" id="tentang">
            <div>
                <p class="eyebrow">Tentang Platform</p>
                <h2>Reservasi olahraga dalam satu aplikasi.</h2>
            </div>
            <p>
                Platform ini dirancang untuk mendukung banyak pengelola lapangan
                dengan data terpisah, jadwal terverifikasi, dan proses pembayaran
                yang terdokumentasi.
            </p>
        </section>
    </main>

    <footer class="footer">
        <p>&copy; {{ date('Y') }} Sport Reserve</p>
        <p>Sistem Reservasi Lapangan Olahraga</p>
    </footer>
</body>
</html>
