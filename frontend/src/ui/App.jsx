import { useEffect, useRef, useState } from 'react';
import { Link, Navigate, Route, Routes, useLocation, useNavigate, useParams, useSearchParams } from 'react-router-dom';
import Chart from 'chart.js/auto';
import { api } from '../api.js';

function formatIdr(amount) {
    return new Intl.NumberFormat('id-ID', {
        style: 'currency',
        currency: 'IDR',
        maximumFractionDigits: 0,
    }).format(Number(amount || 0));
}

function localDateValue() {
    const now = new Date();
    return `${now.getFullYear()}-${String(now.getMonth() + 1).padStart(2, '0')}-${String(now.getDate()).padStart(2, '0')}`;
}

function ChartCanvas({ type, data, options, height = 240 }) {
    const canvasRef = useRef(null);

    useEffect(() => {
        if (!canvasRef.current) return undefined;
        const chart = new Chart(canvasRef.current, {
            type,
            data,
            options: {
                responsive: true,
                maintainAspectRatio: false,
                plugins: {
                    legend: {
                        labels: {
                            font: { family: '"Plus Jakarta Sans", sans-serif', size: 12 },
                            color: '#52635b',
                            boxWidth: 10,
                            usePointStyle: true,
                        },
                    },
                    tooltip: {
                        backgroundColor: '#111c17',
                        titleFont: { family: '"Plus Jakarta Sans", sans-serif', size: 12 },
                        bodyFont: { family: '"Plus Jakarta Sans", sans-serif', size: 12 },
                        padding: 10,
                        cornerRadius: 6,
                    },
                },
                ...options,
            },
        });
        return () => chart.destroy();
    }, [type, data, options]);

    return (
        <div className="chart-box" style={{ height: `${height}px` }}>
            <canvas ref={canvasRef} />
        </div>
    );
}

function buildDailySeries(dailyTrend = []) {
    const map = new Map(dailyTrend.map((d) => [d.day, d]));
    const labels = [];
    const totalCounts = [];
    const confirmedCounts = [];
    const pendingCounts = [];
    const amounts = [];
    const now = new Date();
    for (let offset = 6; offset >= 0; offset -= 1) {
        const d = new Date(now.getFullYear(), now.getMonth(), now.getDate() - offset);
        const key = `${d.getFullYear()}-${String(d.getMonth() + 1).padStart(2, '0')}-${String(d.getDate()).padStart(2, '0')}`;
        const label = d.toLocaleDateString('id-ID', { day: '2-digit', month: 'short' });
        const row = map.get(key);
        labels.push(label);
        totalCounts.push(row?.reservations || 0);
        confirmedCounts.push(row?.confirmed || 0);
        pendingCounts.push(row?.pending || 0);
        amounts.push(row?.amount || 0);
    }
    return { labels, totalCounts, confirmedCounts, pendingCounts, amounts };
}

function buildMonthlySeries(monthlyTrend = []) {
    const monthNames = ['Jan', 'Feb', 'Mar', 'Apr', 'Mei', 'Jun', 'Jul', 'Agu', 'Sep', 'Okt', 'Nov', 'Des'];
    const map = new Map(monthlyTrend.map((m) => [m.month, m]));
    return {
        labels: monthNames,
        confirmed: monthNames.map((_, i) => map.get(i + 1)?.confirmed || 0),
        pending: monthNames.map((_, i) => map.get(i + 1)?.pending || 0),
        cancelled: monthNames.map((_, i) => map.get(i + 1)?.cancelled || 0),
    };
}

function GaugeRatioCard({ title, subtitle, value, total }) {
    const pct = total > 0 ? Math.round((value / total) * 100) : 0;
    const rest = Math.max(0, 100 - pct);
    return (
        <article className="analytics-card analytics-card--gauge">
            <div className="analytics-card__head">
                <div>
                    <h2>{title}</h2>
                    <span className="muted">{subtitle}</span>
                </div>
            </div>
            <div className="gauge-wrap">
                <ChartCanvas
                    type="doughnut"
                    height={165}
                    data={{
                        labels: ['Tercapai', 'Sisa'],
                        datasets: [{
                            data: [pct || 0.001, rest],
                            backgroundColor: ['#0ea5e9', '#e6edf2'],
                            borderWidth: 0,
                            borderRadius: 10,
                        }],
                    }}
                    options={{
                        rotation: -120,
                        circumference: 240,
                        cutout: '78%',
                        plugins: { legend: { display: false }, tooltip: { enabled: false } },
                    }}
                />
                <div className="gauge-center">
                    <strong className="num-tabular">{pct}%</strong>
                    <span className="num-tabular">{value} / {total}</span>
                </div>
            </div>
            <div className="gauge-scale num-tabular">
                <span>0%</span>
                <span>100%</span>
            </div>
        </article>
    );
}

function SparklineCard({ title, value, subtitle, color, points }) {
    const safePoints = points.length > 1 ? points : [0, ...(points.length ? points : [0])];
    return (
        <article className="analytics-card sparkline-card">
            <div>
                <span className="sparkline-card__label">{title}</span>
                <strong className="sparkline-card__value num-tabular">{value}</strong>
                <small className="muted">{subtitle}</small>
            </div>
            <div className="sparkline-card__chart">
                <ChartCanvas
                    type="line"
                    height={52}
                    data={{
                        labels: safePoints.map((_, i) => i + 1),
                        datasets: [{
                            data: safePoints,
                            borderColor: color,
                            borderWidth: 2,
                            tension: 0.35,
                            pointRadius: 0,
                            fill: false,
                        }],
                    }}
                    options={{
                        plugins: { legend: { display: false }, tooltip: { enabled: false } },
                        scales: { x: { display: false }, y: { display: false, beginAtZero: true } },
                    }}
                />
            </div>
        </article>
    );
}

function MiniDonutRing({ label, value, total, color }) {
    const pct = total > 0 ? Math.round((value / total) * 100) : 0;
    return (
        <div className="mini-ring">
            <div className="mini-ring__chart">
                <ChartCanvas
                    type="doughnut"
                    height={74}
                    data={{
                        labels: [label, 'Sisa'],
                        datasets: [{
                            data: [pct || 0.001, Math.max(0, 100 - pct)],
                            backgroundColor: [color, '#e6edf2'],
                            borderWidth: 0,
                        }],
                    }}
                    options={{
                        cutout: '74%',
                        plugins: { legend: { display: false }, tooltip: { enabled: false } },
                    }}
                />
                <span className="mini-ring__pct num-tabular">{pct}%</span>
            </div>
            <small>{label}</small>
        </div>
    );
}

function buildStatusChartData(statusRows = []) {
    const colorMap = {
        confirmed: '#0f3d2e',
        pending_confirmation: '#d97706',
        pending_payment: '#eab308',
        cancelled: '#dc2626',
        rejected: '#991b1b',
        expired: '#94a3b8',
    };
    const filtered = statusRows.filter((r) => r.total > 0);
    if (filtered.length === 0) {
        return {
            labels: ['Belum ada reservasi'],
            datasets: [{ data: [1], backgroundColor: ['#dde4e0'], borderWidth: 0 }],
        };
    }
    return {
        labels: filtered.map((r) => RESERVATION_STATUS_LABELS[r.status] || r.status),
        datasets: [{
            data: filtered.map((r) => r.total),
            backgroundColor: filtered.map((r) => colorMap[r.status] || '#64748b'),
            borderWidth: 2,
            borderColor: '#ffffff',
        }],
    };
}

const RESERVATION_STATUS_LABELS = {
    pending_payment: 'Menunggu Pembayaran',
    pending_confirmation: 'Menunggu Konfirmasi',
    confirmed: 'Terkonfirmasi',
    cancelled: 'Dibatalkan',
    rejected: 'Ditolak',
    expired: 'Kedaluwarsa',
};

const PAYMENT_STATUS_LABELS = {
    unpaid: 'Belum Dibayar',
    waiting_verification: 'Menunggu Verifikasi',
    cash_due: 'Bayar di Tempat',
    verified: 'Terverifikasi',
    rejected: 'Ditolak',
    expired: 'Kedaluwarsa',
};

const TENANT_STATUS_LABELS = {
    active: 'Aktif',
    inactive: 'Nonaktif',
    suspended: 'Ditangguhkan',
};

const FIELD_STATUS_LABELS = {
    available: 'Tersedia',
    maintenance: 'Perawatan',
    inactive: 'Nonaktif',
};

const PAYMENT_METHOD_LABELS = {
    qris: 'QRIS',
    ewallet: 'E-Wallet',
    bank_transfer: 'Transfer Bank',
    unselected: 'Belum Dipilih',
};

function statusTone(status) {
    if (['confirmed', 'verified', 'active', 'available'].includes(status)) return 'success';
    if (['pending_payment', 'pending_confirmation', 'waiting_verification', 'cash_due', 'maintenance'].includes(status)) return 'warning';
    if (['cancelled', 'rejected', 'expired', 'suspended', 'inactive'].includes(status)) return 'danger';
    return 'neutral';
}

function BrandMark() {
    return (
        <svg className="brand-mark-svg" viewBox="0 0 28 28" fill="none" aria-hidden="true">
            <rect x="2" y="4" width="24" height="20" rx="3" stroke="currentColor" strokeWidth="2" />
            <line x1="14" y1="4" x2="14" y2="24" stroke="currentColor" strokeWidth="1.75" />
            <circle cx="14" cy="14" r="3.5" stroke="currentColor" strokeWidth="1.75" />
        </svg>
    );
}

function Icon({ name }) {
    const props = {
        className: 'ui-icon',
        viewBox: '0 0 20 20',
        fill: 'none',
        stroke: 'currentColor',
        strokeWidth: '1.75',
        strokeLinecap: 'round',
        strokeLinejoin: 'round',
        'aria-hidden': 'true',
    };
    switch (name) {
        case 'search':
            return (
                <svg {...props}>
                    <circle cx="9" cy="9" r="5.5" />
                    <path d="M13.5 13.5L17 17" />
                </svg>
            );
        case 'building':
            return (
                <svg {...props}>
                    <path d="M4 17V4a1 1 0 0 1 1-1h6a1 1 0 0 1 1 1v13M12 8h3a1 1 0 0 1 1 1v8M2 17h16" />
                </svg>
            );
        case 'users':
            return (
                <svg {...props}>
                    <circle cx="7.5" cy="6.5" r="2.5" />
                    <path d="M3 16c0-2.5 2-4 4.5-4s4.5 1.5 4.5 4" />
                    <circle cx="14" cy="7.5" r="2" />
                    <path d="M13.5 12c2 0 3.5 1.2 3.5 3.5" />
                </svg>
            );
        case 'calendar':
            return (
                <svg {...props}>
                    <rect x="3" y="4.5" width="14" height="12.5" rx="2" />
                    <path d="M6.5 2.5v3M13.5 2.5v3M3 8.5h14" />
                </svg>
            );
        case 'wallet':
            return (
                <svg {...props}>
                    <rect x="2.5" y="4.5" width="15" height="11" rx="2" />
                    <path d="M2.5 8.5h15M13 12h1.5" />
                </svg>
            );
        case 'court':
            return (
                <svg {...props}>
                    <rect x="2.5" y="4" width="15" height="12" rx="1.5" />
                    <path d="M10 4v12" />
                    <circle cx="10" cy="10" r="2.2" />
                </svg>
            );
        case 'check':
            return (
                <svg {...props}>
                    <circle cx="10" cy="10" r="7.5" />
                    <path d="M6.8 10.2l2.1 2.1 4.4-4.6" />
                </svg>
            );
        case 'eye':
            return (
                <svg {...props}>
                    <path d="M2.2 10s2.8-5 7.8-5 7.8 5 7.8 5-2.8 5-7.8 5-7.8-5-7.8-5Z" />
                    <circle cx="10" cy="10" r="2.3" />
                </svg>
            );
        case 'eye-off':
            return (
                <svg {...props}>
                    <path d="M3 3l14 14M8.5 5.2A8.5 8.5 0 0 1 10 5c5 0 7.8 5 7.8 5a13.6 13.6 0 0 1-2.3 3M5.3 6.8C3.3 8.2 2.2 10 2.2 10s2.8 5 7.8 5c1.1 0 2.1-.2 3-.6" />
                </svg>
            );
        default:
            return null;
    }
}

const SAVED_LOGIN_KEY = 'arena_saved_login';

function readSavedLogin() {
    try {
        const raw = window.localStorage.getItem(SAVED_LOGIN_KEY);
        if (!raw) return { email: '', password: '', remember: false };
        const parsed = JSON.parse(raw);
        return {
            email: typeof parsed.email === 'string' ? parsed.email : '',
            password: typeof parsed.password === 'string' ? parsed.password : '',
            remember: Boolean(parsed.remember),
        };
    } catch {
        return { email: '', password: '', remember: false };
    }
}

function LoginForm({ onLogin, onShowRegistration, onShowHome, notice }) {
    const initial = readSavedLogin();
    const [email, setEmail] = useState(initial.email);
    const [password, setPassword] = useState(initial.password);
    const [remember, setRemember] = useState(initial.remember);
    const [showPassword, setShowPassword] = useState(false);
    const [error, setError] = useState('');
    const [busy, setBusy] = useState(false);

    async function submit(event) {
        event.preventDefault();
        setError('');
        setBusy(true);

        try {
            const result = await api.login({ email, password });
            if (remember) {
                window.localStorage.setItem(SAVED_LOGIN_KEY, JSON.stringify({ email, password, remember: true }));
            } else {
                window.localStorage.removeItem(SAVED_LOGIN_KEY);
            }
            onLogin(result.user);
        } catch (requestError) {
            setError(requestError.message);
        } finally {
            setBusy(false);
        }
    }

    return (
        <main className="auth-page">
            <section className="auth-card auth-card--login">
                <h1>Reservasi Lapangan Olahraga</h1>
                <p className="muted">Masuk dengan akun yang sudah terdaftar.</p>
                {notice && <p className="notice" role="status">{notice}</p>}
                <form onSubmit={submit} className="stack">
                    <label>
                        Email
                        <input
                            name="email"
                            type="email"
                            autoComplete="email"
                            value={email}
                            onChange={(e) => setEmail(e.target.value)}
                            required
                            maxLength="150"
                        />
                    </label>
                    <label>
                        Kata sandi
                        <div className="password-field">
                            <input
                                name="password"
                                type={showPassword ? 'text' : 'password'}
                                autoComplete="current-password"
                                value={password}
                                onChange={(e) => setPassword(e.target.value)}
                                required
                            />
                            <button
                                type="button"
                                className="password-toggle"
                                aria-label={showPassword ? 'Sembunyikan sandi' : 'Lihat sandi'}
                                title={showPassword ? 'Sembunyikan sandi' : 'Lihat sandi'}
                                onClick={() => setShowPassword((prev) => !prev)}
                            >
                                <Icon name={showPassword ? 'eye-off' : 'eye'} />
                            </button>
                        </div>
                    </label>
                    <label className="remember-check">
                        <input
                            type="checkbox"
                            checked={remember}
                            onChange={(e) => setRemember(e.target.checked)}
                        />
                        <span>Simpan sandi</span>
                    </label>
                    {error && <p className="error" role="alert">{error}</p>}
                    <button type="submit" disabled={busy}>{busy ? 'Memeriksa...' : 'Masuk'}</button>
                </form>
                <div className="auth-footer auth-footer--centered">
                    <p>
                        Belum punya akun?{' '}
                        <button className="text-button" type="button" onClick={onShowRegistration}>
                            Daftar akun
                        </button>
                    </p>
                    <p>
                        <button className="text-button" type="button" onClick={onShowHome}>
                            Kembali ke Dashboard
                        </button>
                    </p>
                </div>
            </section>
        </main>
    );
}

function RegistrationForm({ onShowLogin, onShowHome, onRegistered }) {
    const [error, setError] = useState('');
    const [busy, setBusy] = useState(false);

    async function submit(event) {
        event.preventDefault();
        setError('');
        setBusy(true);

        const formData = new FormData(event.currentTarget);
        try {
            const result = await api.register({
                name: formData.get('name'),
                email: formData.get('email'),
                password: formData.get('password'),
                password_confirmation: formData.get('password_confirmation'),
            });
            onRegistered(result.message);
        } catch (requestError) {
            setError(requestError.message);
        } finally {
            setBusy(false);
        }
    }

    return (
        <main className="auth-page">
            <section className="auth-card">
                <div className="auth-brand">
                    <span className="brand-mark"><BrandMark /></span>
                    <div>
                        <strong>ARENA</strong>
                        <span>Pendaftaran Pelanggan</span>
                    </div>
                </div>
                <h1>Buat Akun Baru</h1>
                <p className="muted">Daftarkan akun untuk memesan jadwal dan memantau status reservasi Anda.</p>
                <form onSubmit={submit} className="stack">
                    <label>
                        Nama Lengkap
                        <input name="name" autoComplete="name" placeholder="Nama lengkap Anda" required minLength="2" maxLength="150" />
                    </label>
                    <label>
                        Alamat Email
                        <input name="email" type="email" autoComplete="email" placeholder="nama@email.com" required maxLength="150" />
                    </label>
                    <label>
                        Kata Sandi (minimal 12 karakter)
                        <input name="password" type="password" autoComplete="new-password" required minLength="12" maxLength="200" />
                    </label>
                    <label>
                        Konfirmasi Kata Sandi
                        <input name="password_confirmation" type="password" autoComplete="new-password" required minLength="12" maxLength="200" />
                    </label>
                    {error && <p className="error" role="alert">{error}</p>}
                    <button type="submit" disabled={busy}>{busy ? 'Mendaftarkan...' : 'Daftar Akun'}</button>
                </form>
                <div className="auth-footer">
                    <p>
                        Sudah punya akun?{' '}
                        <button className="text-button" type="button" onClick={onShowLogin}>
                            Masuk
                        </button>
                    </p>
                    <p>
                        <button className="text-button" type="button" onClick={onShowHome}>
                            ← Kembali ke Katalog Lapangan
                        </button>
                    </p>
                </div>
            </section>
        </main>
    );
}

function SuperAdminPanel() {
    const [tab, setTab] = useState('overview');
    const [summary, setSummary] = useState(null);
    const [tenants, setTenants] = useState([]);
    const [reservations, setReservations] = useState([]);
    const [statusFilter, setStatusFilter] = useState('');
    const [updatingTenantId, setUpdatingTenantId] = useState(null);
    const [newTenantName, setNewTenantName] = useState('');
    const [newTenantSlug, setNewTenantSlug] = useState('');
    const [creatingTenant, setCreatingTenant] = useState(false);
    const [error, setError] = useState('');

    useEffect(() => {
        setError('');
        if (tab === 'overview') {
            api.superAdminDashboard()
                .then(setSummary)
                .catch((err) => setError(err.message));
        } else if (tab === 'tenants') {
            api.superAdminTenants()
                .then((res) => setTenants(res.tenants))
                .catch((err) => setError(err.message));
        } else if (tab === 'reservations') {
            api.superAdminReservations(statusFilter)
                .then((res) => setReservations(res.reservations))
                .catch((err) => setError(err.message));
        }
    }, [tab, statusFilter]);

    async function handleTenantStatusChange(tenantId, nextStatus) {
        setUpdatingTenantId(tenantId);
        setError('');
        try {
            await api.updateTenantStatus(tenantId, nextStatus);
            setTenants((prev) => prev.map((t) => (t.id === tenantId ? { ...t, status: nextStatus } : t)));
        } catch (err) {
            setError(err.message);
        } finally {
            setUpdatingTenantId(null);
        }
    }

    async function handleCreateTenant(event) {
        event.preventDefault();
        setCreatingTenant(true);
        setError('');
        try {
            const result = await api.createTenant({ name: newTenantName, slug: newTenantSlug });
            setTenants((prev) => [result.tenant, ...prev]);
            setNewTenantName('');
            setNewTenantSlug('');
        } catch (err) {
            setError(err.message);
        } finally {
            setCreatingTenant(false);
        }
    }

    return (
        <div className="admin-workspace">
            <aside className="admin-sidebar" aria-label="Menu Super Admin">
                <div className="admin-sidebar__section">
                    <span className="admin-sidebar__label">Administrasi Platform</span>
                    <button
                        type="button"
                        className={`admin-nav-btn${tab === 'overview' ? ' is-active' : ''}`}
                        onClick={() => setTab('overview')}
                    >
                        <Icon name="building" />
                        <span>Ringkasan Platform</span>
                    </button>
                    <button
                        type="button"
                        className={`admin-nav-btn${tab === 'tenants' ? ' is-active' : ''}`}
                        onClick={() => setTab('tenants')}
                    >
                        <Icon name="users" />
                        <span>Daftar Tenant</span>
                    </button>
                    <button
                        type="button"
                        className={`admin-nav-btn${tab === 'reservations' ? ' is-active' : ''}`}
                        onClick={() => setTab('reservations')}
                    >
                        <Icon name="calendar" />
                        <span>Aktivitas Reservasi</span>
                    </button>
                </div>
            </aside>

            <section className="admin-main">
                {error && <p className="error" role="alert">{error}</p>}

                {tab === 'overview' && (
                    !summary ? (
                        <p className="loading-message">Memuat ringkasan platform...</p>
                    ) : (
                        <>
                            <header className="page-header">
                                <div>
                                    <h1>Ringkasan Platform</h1>
                                    <p className="muted">Statistik tenant, pengguna, lapangan, dan reservasi.</p>
                                </div>
                                <span className="status-pill status-pill--success">Aktif</span>
                            </header>

                            <div className="kpi-grid">
                                <article className="kpi-card">
                                    <div className="kpi-card__head">
                                        <span>Total Tenant</span>
                                        <Icon name="building" />
                                    </div>
                                    <strong>{summary.tenants.total}</strong>
                                    <small>{summary.tenants.active} aktif</small>
                                </article>
                                <article className="kpi-card">
                                    <div className="kpi-card__head">
                                        <span>Pengguna</span>
                                        <Icon name="users" />
                                    </div>
                                    <strong>{summary.users.customers + summary.users.tenantAdmins}</strong>
                                    <small>{summary.users.tenantAdmins} admin · {summary.users.customers} pelanggan</small>
                                </article>
                                <article className="kpi-card">
                                    <div className="kpi-card__head">
                                        <span>Lapangan Aktif</span>
                                        <Icon name="court" />
                                    </div>
                                    <strong>{summary.fields.available}</strong>
                                    <small>dari {summary.fields.total} lapangan</small>
                                </article>
                                <article className="kpi-card">
                                    <div className="kpi-card__head">
                                        <span>Pendapatan Terverifikasi</span>
                                        <Icon name="wallet" />
                                    </div>
                                    <strong className="num-tabular">{formatIdr(summary.verifiedRevenue)}</strong>
                                    <small>{summary.reservations.confirmed} terkonfirmasi</small>
                                </article>
                            </div>

                            <div className="analytics-bento">
                                <GaugeRatioCard
                                    title="Rasio Konfirmasi"
                                    subtitle="Dari total reservasi"
                                    value={summary.reservations.confirmed}
                                    total={summary.reservations.total}
                                />

                                <article className="analytics-card analytics-card--span2">
                                    <div className="analytics-card__head">
                                        <h2>Aktivitas 7 Hari Terakhir</h2>
                                    </div>
                                    {(() => {
                                        const daily = buildDailySeries(summary.charts?.dailyTrend);
                                        return (
                                            <ChartCanvas
                                                type="line"
                                                height={200}
                                                data={{
                                                    labels: daily.labels,
                                                    datasets: [
                                                        {
                                                            label: 'Total',
                                                            data: daily.totalCounts,
                                                            borderColor: '#3b82f6',
                                                            backgroundColor: 'rgba(59, 130, 246, 0.16)',
                                                            fill: true,
                                                            tension: 0.4,
                                                            pointRadius: 2,
                                                        },
                                                        {
                                                            label: 'Terkonfirmasi',
                                                            data: daily.confirmedCounts,
                                                            borderColor: '#10b981',
                                                            backgroundColor: 'rgba(16, 185, 129, 0.18)',
                                                            fill: true,
                                                            tension: 0.4,
                                                            pointRadius: 2,
                                                        },
                                                        {
                                                            label: 'Menunggu',
                                                            data: daily.pendingCounts,
                                                            borderColor: '#06b6d4',
                                                            backgroundColor: 'rgba(6, 182, 212, 0.14)',
                                                            fill: true,
                                                            tension: 0.4,
                                                            pointRadius: 2,
                                                        },
                                                    ],
                                                }}
                                                options={{
                                                    scales: {
                                                        x: { grid: { display: false }, ticks: { color: '#5e6d66' } },
                                                        y: { beginAtZero: true, ticks: { precision: 0, color: '#5e6d66' }, grid: { color: '#eef2f0' } },
                                                    },
                                                }}
                                            />
                                        );
                                    })()}
                                </article>

                                <article className="analytics-card">
                                    <div className="analytics-card__head">
                                        <h2>Performa per Tenant</h2>
                                    </div>
                                    <ChartCanvas
                                        type="bar"
                                        height={195}
                                        data={{
                                            labels: (summary.charts?.tenantPerformance || []).map((t) => t.name.split(' ').slice(0, 2).join(' ')),
                                            datasets: [
                                                {
                                                    label: 'Reservasi',
                                                    data: (summary.charts?.tenantPerformance || []).map((t) => t.reservations),
                                                    backgroundColor: '#10b981',
                                                    borderRadius: 4,
                                                    barThickness: 12,
                                                },
                                                {
                                                    label: 'Pendapatan (rb)',
                                                    data: (summary.charts?.tenantPerformance || []).map((t) => Math.round(t.revenue / 1000)),
                                                    backgroundColor: '#3b82f6',
                                                    borderRadius: 4,
                                                    barThickness: 12,
                                                },
                                            ],
                                        }}
                                        options={{
                                            scales: {
                                                x: { grid: { display: false }, ticks: { color: '#5e6d66', font: { size: 11 } } },
                                                y: { beginAtZero: true, ticks: { precision: 0, color: '#5e6d66', font: { size: 11 } }, grid: { color: '#eef2f0' } },
                                            },
                                        }}
                                    />
                                </article>

                                <article className="analytics-card">
                                    <div className="analytics-card__head">
                                        <h2>Sebaran Olahraga</h2>
                                    </div>
                                    <ChartCanvas
                                        type="radar"
                                        height={195}
                                        data={{
                                            labels: (summary.charts?.sportSpread || []).map((s) => s.name),
                                            datasets: [
                                                {
                                                    label: 'Lapangan',
                                                    data: (summary.charts?.sportSpread || []).map((s) => s.fields),
                                                    borderColor: '#10b981',
                                                    backgroundColor: 'rgba(16, 185, 129, 0.22)',
                                                    borderWidth: 1.75,
                                                },
                                                {
                                                    label: 'Reservasi',
                                                    data: (summary.charts?.sportSpread || []).map((s) => s.reservations),
                                                    borderColor: '#3b82f6',
                                                    backgroundColor: 'rgba(59, 130, 246, 0.18)',
                                                    borderWidth: 1.75,
                                                },
                                            ],
                                        }}
                                        options={{
                                            scales: {
                                                r: {
                                                    beginAtZero: true,
                                                    ticks: { stepSize: 1, display: false },
                                                    grid: { color: '#e6ece8' },
                                                    pointLabels: { color: '#5e6d66', font: { size: 11 } },
                                                },
                                            },
                                        }}
                                    />
                                </article>

                                <article className="analytics-card">
                                    <div className="analytics-card__head">
                                        <h2>Indikator Operasional</h2>
                                    </div>
                                    <div className="mini-rings-grid">
                                        <MiniDonutRing label="Tenant Aktif" value={summary.tenants.active} total={summary.tenants.total} color="#10b981" />
                                        <MiniDonutRing label="Lapangan Aktif" value={summary.fields.available} total={summary.fields.total} color="#06b6d4" />
                                        <MiniDonutRing label="Terkonfirmasi" value={summary.reservations.confirmed} total={summary.reservations.total} color="#3b82f6" />
                                        <MiniDonutRing label="Bayar Lunas" value={summary.paymentsSummary?.verified || 0} total={summary.paymentsSummary?.total || 0} color="#0f3d2e" />
                                    </div>
                                </article>

                                <article className="analytics-card analytics-card--span3">
                                    <div className="analytics-card__head">
                                        <h2>Statistik Bulanan</h2>
                                    </div>
                                    {(() => {
                                        const monthly = buildMonthlySeries(summary.charts?.monthlyTrend);
                                        return (
                                            <ChartCanvas
                                                type="bar"
                                                height={180}
                                                data={{
                                                    labels: monthly.labels,
                                                    datasets: [
                                                        { label: 'Terkonfirmasi', data: monthly.confirmed, backgroundColor: '#10b981', borderRadius: 3, barThickness: 12 },
                                                        { label: 'Menunggu', data: monthly.pending, backgroundColor: '#06b6d4', borderRadius: 3, barThickness: 12 },
                                                        { label: 'Dibatalkan', data: monthly.cancelled, backgroundColor: '#3b82f6', borderRadius: 3, barThickness: 12 },
                                                    ],
                                                }}
                                                options={{
                                                    scales: {
                                                        x: { stacked: true, grid: { display: false }, ticks: { color: '#5e6d66', font: { size: 11 } } },
                                                        y: { stacked: true, beginAtZero: true, ticks: { precision: 0, color: '#5e6d66' }, grid: { color: '#eef2f0' } },
                                                    },
                                                }}
                                            />
                                        );
                                    })()}
                                </article>
                            </div>
                        </>
                    )
                )}

                {tab === 'tenants' && (
                    <>
                        <header className="page-header">
                            <div>
                                <h1>Daftar Tenant</h1>
                                <p className="muted">Kelola status operasional dan daftarkan pengelola venue baru.</p>
                            </div>
                        </header>
                        <form className="inline-create-form" onSubmit={handleCreateTenant}>
                            <label>
                                Nama Tenant / Venue
                                <input
                                    type="text"
                                    required
                                    minLength="2"
                                    maxLength="150"
                                    placeholder="Contoh: Gelora Sport Center"
                                    value={newTenantName}
                                    onChange={(e) => {
                                        const val = e.target.value;
                                        setNewTenantName(val);
                                        if (!newTenantSlug) {
                                            setNewTenantSlug(val.toLowerCase().replace(/[^a-z0-9]+/g, '-').replace(/^-|-$/g, ''));
                                        }
                                    }}
                                />
                            </label>
                            <label>
                                Slug URL
                                <input
                                    type="text"
                                    required
                                    maxLength="100"
                                    pattern="^[a-z0-9]+(?:-[a-z0-9]+)*$"
                                    placeholder="gelora-sport-center"
                                    value={newTenantSlug}
                                    onChange={(e) => setNewTenantSlug(e.target.value)}
                                />
                            </label>
                            <button type="submit" disabled={creatingTenant}>
                                {creatingTenant ? 'Menyimpan...' : 'Tambah Tenant'}
                            </button>
                        </form>
                        <div className="table-card">
                            <table className="data-table">
                                <thead>
                                    <tr>
                                        <th>Nama Tenant</th>
                                        <th>Slug</th>
                                        <th>Lapangan</th>
                                        <th>Admin</th>
                                        <th>Reservasi</th>
                                        <th>Status</th>
                                        <th>Ubah Status</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    {tenants.length === 0 ? (
                                        <tr><td colSpan="7" className="table-empty">Belum ada tenant terdaftar.</td></tr>
                                    ) : tenants.map((tenant) => (
                                        <tr key={tenant.id}>
                                            <td><strong>{tenant.name}</strong></td>
                                            <td><code>{tenant.slug}</code></td>
                                            <td className="num-tabular">{tenant.field_count}</td>
                                            <td className="num-tabular">{tenant.admin_count}</td>
                                            <td className="num-tabular">{tenant.reservation_count}</td>
                                            <td>
                                                <span className={`status-pill status-pill--${statusTone(tenant.status)}`}>
                                                    {TENANT_STATUS_LABELS[tenant.status] || tenant.status}
                                                </span>
                                            </td>
                                            <td>
                                                <select
                                                    aria-label={`Ubah status ${tenant.name}`}
                                                    value={tenant.status}
                                                    disabled={updatingTenantId === tenant.id}
                                                    onChange={(e) => handleTenantStatusChange(tenant.id, e.target.value)}
                                                >
                                                    <option value="active">Aktif</option>
                                                    <option value="inactive">Nonaktif</option>
                                                    <option value="suspended">Ditangguhkan</option>
                                                </select>
                                            </td>
                                        </tr>
                                    ))}
                                </tbody>
                            </table>
                        </div>
                    </>
                )}

                {tab === 'reservations' && (
                    <>
                        <header className="page-header">
                            <div>
                                <h1>Aktivitas Reservasi</h1>
                                <p className="muted">Daftar reservasi terbaru di seluruh tenant.</p>
                            </div>
                            <select
                                className="filter-select"
                                aria-label="Filter status reservasi"
                                value={statusFilter}
                                onChange={(e) => setStatusFilter(e.target.value)}
                            >
                                <option value="">Semua Status</option>
                                {Object.entries(RESERVATION_STATUS_LABELS).map(([key, label]) => (
                                    <option key={key} value={key}>{label}</option>
                                ))}
                            </select>
                        </header>
                        <div className="table-card">
                            <table className="data-table">
                                <thead>
                                    <tr>
                                        <th>Kode</th>
                                        <th>Tenant</th>
                                        <th>Lapangan</th>
                                        <th>Pelanggan</th>
                                        <th>Jadwal</th>
                                        <th>Total</th>
                                        <th>Status</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    {reservations.length === 0 ? (
                                        <tr><td colSpan="7" className="table-empty">Belum ada data reservasi.</td></tr>
                                    ) : reservations.map((row) => (
                                        <tr key={row.id}>
                                            <td><code>{row.reservation_code}</code></td>
                                            <td>{row.tenant_name}</td>
                                            <td>{row.field_name || '-'}</td>
                                            <td>{row.customer_name}</td>
                                            <td className="num-tabular">{row.start_datetime}–{row.end_time}</td>
                                            <td className="num-tabular">{formatIdr(row.total_amount)}</td>
                                            <td>
                                                <span className={`status-pill status-pill--${statusTone(row.status)}`}>
                                                    {RESERVATION_STATUS_LABELS[row.status] || row.status}
                                                </span>
                                            </td>
                                        </tr>
                                    ))}
                                </tbody>
                            </table>
                        </div>
                    </>
                )}
            </section>
        </div>
    );
}

function TenantAdminPanel() {
    const [tab, setTab] = useState('overview');
    const [summary, setSummary] = useState(null);
    const [fields, setFields] = useState([]);
    const [fieldOptions, setFieldOptions] = useState({ venues: [], sports: [] });
    const [newField, setNewField] = useState({ venue_id: '', sport_id: '', name: '', surface_type: '', price: '' });
    const [creatingField, setCreatingField] = useState(false);
    const [reservations, setReservations] = useState([]);
    const [payments, setPayments] = useState([]);
    const [statusFilter, setStatusFilter] = useState('');
    const [updatingId, setUpdatingId] = useState(null);
    const [error, setError] = useState('');

    useEffect(() => {
        setError('');
        if (tab === 'overview') {
            api.tenantDashboard()
                .then(setSummary)
                .catch((err) => setError(err.message));
        } else if (tab === 'reservations') {
            api.tenantReservations(statusFilter)
                .then((res) => setReservations(res.reservations))
                .catch((err) => setError(err.message));
        } else if (tab === 'fields') {
            Promise.all([api.tenantFields(), api.tenantFieldOptions()])
                .then(([fieldsRes, optionsRes]) => {
                    setFields(fieldsRes.fields);
                    setFieldOptions(optionsRes);
                    setNewField((prev) => ({
                        ...prev,
                        venue_id: prev.venue_id || String(optionsRes.venues[0]?.id || ''),
                        sport_id: prev.sport_id || String(optionsRes.sports[0]?.id || ''),
                    }));
                })
                .catch((err) => setError(err.message));
        } else if (tab === 'payments') {
            api.tenantPayments()
                .then((res) => setPayments(res.payments))
                .catch((err) => setError(err.message));
        }
    }, [tab, statusFilter]);

    async function handleCreateField(event) {
        event.preventDefault();
        setCreatingField(true);
        setError('');
        try {
            const res = await api.createTenantField({
                venue_id: Number(newField.venue_id),
                sport_id: Number(newField.sport_id),
                name: newField.name,
                surface_type: newField.surface_type,
                price: Number(newField.price),
            });
            setFields((prev) => [res.field, ...prev]);
            setNewField((prev) => ({ ...prev, name: '', surface_type: '', price: '' }));
        } catch (err) {
            setError(err.message);
        } finally {
            setCreatingField(false);
        }
    }

    async function handleFieldStatusChange(fieldId, nextStatus) {
        setUpdatingId(fieldId);
        setError('');
        try {
            await api.updateTenantField(fieldId, { status: nextStatus });
            setFields((prev) => prev.map((f) => (f.id === fieldId ? { ...f, status: nextStatus } : f)));
        } catch (err) {
            setError(err.message);
        } finally {
            setUpdatingId(null);
        }
    }

    async function handleDeleteField(fieldId) {
        setUpdatingId(fieldId);
        setError('');
        try {
            await api.deleteTenantField(fieldId);
            setFields((prev) => prev.filter((f) => f.id !== fieldId));
        } catch (err) {
            setError(err.message);
        } finally {
            setUpdatingId(null);
        }
    }

    async function handleReservationAction(reservationId, nextStatus) {
        setUpdatingId(reservationId);
        setError('');
        try {
            await api.updateTenantReservationStatus(reservationId, nextStatus);
            setReservations((prev) => prev.map((r) => (r.id === reservationId ? { ...r, status: nextStatus } : r)));
        } catch (err) {
            setError(err.message);
        } finally {
            setUpdatingId(null);
        }
    }

    async function handlePaymentAction(paymentId, nextStatus) {
        setUpdatingId(paymentId);
        setError('');
        try {
            await api.updateTenantPaymentStatus(paymentId, nextStatus);
            setPayments((prev) => prev.map((p) => (p.id === paymentId ? { ...p, status: nextStatus } : p)));
        } catch (err) {
            setError(err.message);
        } finally {
            setUpdatingId(null);
        }
    }

    return (
        <div className="admin-workspace">
            <aside className="admin-sidebar" aria-label="Menu Admin Venue">
                <div className="admin-sidebar__section">
                    <span className="admin-sidebar__label">Manajemen Venue</span>
                    <button type="button" className={`admin-nav-btn${tab === 'overview' ? ' is-active' : ''}`} onClick={() => setTab('overview')}>
                        <Icon name="building" />
                        <span>Ringkasan Venue</span>
                    </button>
                    <button type="button" className={`admin-nav-btn${tab === 'reservations' ? ' is-active' : ''}`} onClick={() => setTab('reservations')}>
                        <Icon name="calendar" />
                        <span>Daftar Reservasi</span>
                    </button>
                    <button type="button" className={`admin-nav-btn${tab === 'fields' ? ' is-active' : ''}`} onClick={() => setTab('fields')}>
                        <Icon name="court" />
                        <span>Data Lapangan</span>
                    </button>
                    <button type="button" className={`admin-nav-btn${tab === 'payments' ? ' is-active' : ''}`} onClick={() => setTab('payments')}>
                        <Icon name="wallet" />
                        <span>Transaksi Pembayaran</span>
                    </button>
                </div>
            </aside>

            <section className="admin-main">
                {error && <p className="error" role="alert">{error}</p>}

                {tab === 'overview' && (
                    !summary ? (
                        <p className="loading-message">Memuat ringkasan venue...</p>
                    ) : (
                        <>
                            <header className="page-header">
                                <div>
                                    <h1>{summary.tenant.name}</h1>
                                    <p className="muted">Ringkasan operasional lapangan, reservasi, dan pembayaran venue Anda.</p>
                                </div>
                                <span className={`status-pill status-pill--${statusTone(summary.tenant.status)}`}>
                                    {TENANT_STATUS_LABELS[summary.tenant.status] || summary.tenant.status}
                                </span>
                            </header>

                            <div className="kpi-grid">
                                <article className="kpi-card">
                                    <div className="kpi-card__head">
                                        <span>Lapangan Tersedia</span>
                                        <Icon name="court" />
                                    </div>
                                    <strong>{summary.fields.available}</strong>
                                    <small>dari {summary.fields.total} lapangan</small>
                                </article>
                                <article className="kpi-card">
                                    <div className="kpi-card__head">
                                        <span>Reservasi Menunggu</span>
                                        <Icon name="calendar" />
                                    </div>
                                    <strong>{summary.reservations.pending}</strong>
                                    <small>{summary.reservations.confirmed} terkonfirmasi</small>
                                </article>
                                <article className="kpi-card">
                                    <div className="kpi-card__head">
                                        <span>Pembayaran Diperiksa</span>
                                        <Icon name="wallet" />
                                    </div>
                                    <strong>{summary.payments.awaitingReview}</strong>
                                    <small>{summary.payments.total} total transaksi</small>
                                </article>
                                <article className="kpi-card">
                                    <div className="kpi-card__head">
                                        <span>Pendapatan Terverifikasi</span>
                                        <Icon name="check" />
                                    </div>
                                    <strong className="num-tabular">{formatIdr(summary.payments.verifiedRevenue)}</strong>
                                    <small>{summary.payments.verifiedCount} pembayaran selesai</small>
                                </article>
                            </div>

                            <div className="analytics-bento">
                                <GaugeRatioCard
                                    title="Rasio Konfirmasi"
                                    subtitle="Reservasi venue terkonfirmasi"
                                    value={summary.reservations.confirmed}
                                    total={summary.reservations.total}
                                />

                                <article className="analytics-card">
                                    <div className="analytics-card__head">
                                        <div>
                                            <h2>Okupansi per Lapangan</h2>
                                            <span className="muted">Total reservasi masing-masing lapangan</span>
                                        </div>
                                    </div>
                                    <ChartCanvas
                                        type="bar"
                                        height={185}
                                        data={{
                                            labels: (summary.charts?.fieldPerformance || []).map((f) => f.name.replace('Lapangan ', '')),
                                            datasets: [{
                                                label: 'Reservasi',
                                                data: (summary.charts?.fieldPerformance || []).map((f) => f.reservations),
                                                backgroundColor: '#10b981',
                                                borderRadius: 4,
                                                barThickness: 16,
                                            }],
                                        }}
                                        options={{
                                            plugins: { legend: { display: false } },
                                            scales: {
                                                x: { grid: { display: false }, ticks: { color: '#52635b', font: { size: 11 } } },
                                                y: { beginAtZero: true, ticks: { precision: 0, color: '#52635b' }, grid: { color: '#eef2f5' } },
                                            },
                                        }}
                                    />
                                </article>

                                <div className="sparkline-stack">
                                    {(() => {
                                        const daily = buildDailySeries(summary.charts?.dailyTrend);
                                        return (
                                            <>
                                                <SparklineCard
                                                    title="Pendapatan Terverifikasi"
                                                    value={formatIdr(summary.payments.verifiedRevenue)}
                                                    subtitle={`${summary.payments.verifiedCount} transaksi selesai`}
                                                    color="#10b981"
                                                    points={daily.amounts}
                                                />
                                                <SparklineCard
                                                    title="Tagihan Menunggu"
                                                    value={formatIdr(summary.payments.pendingRevenue || 0)}
                                                    subtitle={`${summary.payments.awaitingReview} pembayaran diperiksa`}
                                                    color="#3b82f6"
                                                    points={daily.pendingCounts}
                                                />
                                            </>
                                        );
                                    })()}
                                </div>

                                <article className="analytics-card analytics-card--span2">
                                    <div className="analytics-card__head">
                                        <div>
                                            <h2>Aktivitas Harian Venue</h2>
                                            <span className="muted">Aliran pemesanan 7 hari terakhir</span>
                                        </div>
                                    </div>
                                    {(() => {
                                        const daily = buildDailySeries(summary.charts?.dailyTrend);
                                        return (
                                            <ChartCanvas
                                                type="line"
                                                height={210}
                                                data={{
                                                    labels: daily.labels,
                                                    datasets: [
                                                        {
                                                            label: 'Total Reservasi',
                                                            data: daily.totalCounts,
                                                            borderColor: '#3b82f6',
                                                            backgroundColor: 'rgba(59, 130, 246, 0.25)',
                                                            fill: true,
                                                            tension: 0.42,
                                                            pointRadius: 2,
                                                        },
                                                        {
                                                            label: 'Terkonfirmasi',
                                                            data: daily.confirmedCounts,
                                                            borderColor: '#06b6d4',
                                                            backgroundColor: 'rgba(6, 182, 212, 0.28)',
                                                            fill: true,
                                                            tension: 0.42,
                                                            pointRadius: 2,
                                                        },
                                                        {
                                                            label: 'Menunggu',
                                                            data: daily.pendingCounts,
                                                            borderColor: '#10b981',
                                                            backgroundColor: 'rgba(16, 185, 129, 0.25)',
                                                            fill: true,
                                                            tension: 0.42,
                                                            pointRadius: 2,
                                                        },
                                                    ],
                                                }}
                                                options={{
                                                    scales: {
                                                        x: { grid: { display: false }, ticks: { color: '#52635b' } },
                                                        y: { beginAtZero: true, ticks: { precision: 0, color: '#52635b' }, grid: { color: '#eef2f5' } },
                                                    },
                                                }}
                                            />
                                        );
                                    })()}
                                </article>

                                <article className="analytics-card">
                                    <div className="analytics-card__head">
                                        <div>
                                            <h2>Persentase Operasional</h2>
                                            <span className="muted">Indikator kesehatan venue</span>
                                        </div>
                                    </div>
                                    <div className="mini-rings-grid">
                                        <MiniDonutRing label="Lapangan Aktif" value={summary.fields.available} total={summary.fields.total} color="#10b981" />
                                        <MiniDonutRing label="Terkonfirmasi" value={summary.reservations.confirmed} total={summary.reservations.total} color="#3b82f6" />
                                        <MiniDonutRing label="Terverifikasi" value={summary.payments.verifiedCount} total={summary.payments.total} color="#06b6d4" />
                                        <MiniDonutRing label="Menunggu" value={summary.reservations.pending} total={summary.reservations.total} color="#d97706" />
                                    </div>
                                </article>

                                <article className="analytics-card analytics-card--span3">
                                    <div className="analytics-card__head">
                                        <div>
                                            <h2>Statistik Bulanan Venue</h2>
                                            <span className="muted">Ringkasan Jan–Des tahun berjalan</span>
                                        </div>
                                    </div>
                                    {(() => {
                                        const monthly = buildMonthlySeries(summary.charts?.monthlyTrend);
                                        return (
                                            <ChartCanvas
                                                type="bar"
                                                height={190}
                                                data={{
                                                    labels: monthly.labels,
                                                    datasets: [
                                                        { label: 'Terkonfirmasi', data: monthly.confirmed, backgroundColor: '#10b981', borderRadius: 3, barThickness: 12 },
                                                        { label: 'Menunggu', data: monthly.pending, backgroundColor: '#06b6d4', borderRadius: 3, barThickness: 12 },
                                                        { label: 'Dibatalkan', data: monthly.cancelled, backgroundColor: '#3b82f6', borderRadius: 3, barThickness: 12 },
                                                    ],
                                                }}
                                                options={{
                                                    scales: {
                                                        x: { stacked: true, grid: { display: false }, ticks: { color: '#52635b', font: { size: 11 } } },
                                                        y: { stacked: true, beginAtZero: true, ticks: { precision: 0, color: '#52635b' }, grid: { color: '#eef2f5' } },
                                                    },
                                                }}
                                            />
                                        );
                                    })()}
                                </article>
                            </div>
                        </>
                    )
                )}

                {tab === 'reservations' && (
                    <>
                        <header className="page-header">
                            <div>
                                <h1>Daftar Reservasi</h1>
                                <p className="muted">Konfirmasi atau tinjau pesanan lapangan di venue Anda.</p>
                            </div>
                            <select
                                className="filter-select"
                                aria-label="Filter status reservasi"
                                value={statusFilter}
                                onChange={(e) => setStatusFilter(e.target.value)}
                            >
                                <option value="">Semua Status</option>
                                {Object.entries(RESERVATION_STATUS_LABELS).map(([key, label]) => (
                                    <option key={key} value={key}>{label}</option>
                                ))}
                            </select>
                        </header>
                        <div className="table-card">
                            <table className="data-table">
                                <thead>
                                    <tr>
                                        <th>Kode</th>
                                        <th>Pelanggan</th>
                                        <th>Lapangan</th>
                                        <th>Jadwal</th>
                                        <th>Total</th>
                                        <th>Status</th>
                                        <th>Tindakan</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    {reservations.length === 0 ? (
                                        <tr><td colSpan="7" className="table-empty">Belum ada reservasi untuk venue ini.</td></tr>
                                    ) : reservations.map((row) => (
                                        <tr key={row.id}>
                                            <td><code>{row.reservation_code}</code></td>
                                            <td>
                                                <div>{row.customer_name}</div>
                                                <small className="muted">{row.customer_email}</small>
                                            </td>
                                            <td>{row.field_name || '-'}</td>
                                            <td className="num-tabular">{row.start_datetime}–{row.end_time}</td>
                                            <td className="num-tabular">{formatIdr(row.total_amount)}</td>
                                            <td>
                                                <span className={`status-pill status-pill--${statusTone(row.status)}`}>
                                                    {RESERVATION_STATUS_LABELS[row.status] || row.status}
                                                </span>
                                            </td>
                                            <td>
                                                {['pending_payment', 'pending_confirmation'].includes(row.status) ? (
                                                    <div className="table-actions">
                                                        <button
                                                            type="button"
                                                            className="btn-sm"
                                                            disabled={updatingId === row.id}
                                                            onClick={() => handleReservationAction(row.id, 'confirmed')}
                                                        >
                                                            Konfirmasi
                                                        </button>
                                                        <button
                                                            type="button"
                                                            className="btn-sm btn-sm--danger"
                                                            disabled={updatingId === row.id}
                                                            onClick={() => handleReservationAction(row.id, 'rejected')}
                                                        >
                                                            Tolak
                                                        </button>
                                                    </div>
                                                ) : (
                                                    <span className="muted">Selesai</span>
                                                )}
                                            </td>
                                        </tr>
                                    ))}
                                </tbody>
                            </table>
                        </div>
                    </>
                )}

                {tab === 'fields' && (
                    <>
                        <header className="page-header">
                            <div>
                                <h1>Data Lapangan</h1>
                                <p className="muted">Tambah, perbarui status, atau hapus lapangan di venue Anda.</p>
                            </div>
                        </header>
                        <form className="field-create-form" onSubmit={handleCreateField}>
                            <label>
                                Nama Lapangan
                                <input
                                    type="text"
                                    required
                                    minLength="2"
                                    maxLength="150"
                                    placeholder="Contoh: Lapangan Futsal B"
                                    value={newField.name}
                                    onChange={(e) => setNewField({ ...newField, name: e.target.value })}
                                />
                            </label>
                            <label>
                                Venue
                                <select
                                    required
                                    value={newField.venue_id}
                                    onChange={(e) => setNewField({ ...newField, venue_id: e.target.value })}
                                >
                                    {fieldOptions.venues.map((v) => (
                                        <option key={v.id} value={v.id}>{v.name}</option>
                                    ))}
                                </select>
                            </label>
                            <label>
                                Olahraga
                                <select
                                    required
                                    value={newField.sport_id}
                                    onChange={(e) => setNewField({ ...newField, sport_id: e.target.value })}
                                >
                                    {fieldOptions.sports.map((s) => (
                                        <option key={s.id} value={s.id}>{s.name}</option>
                                    ))}
                                </select>
                            </label>
                            <label>
                                Permukaan
                                <input
                                    type="text"
                                    maxLength="100"
                                    placeholder="Rumput Sintetis"
                                    value={newField.surface_type}
                                    onChange={(e) => setNewField({ ...newField, surface_type: e.target.value })}
                                />
                            </label>
                            <label>
                                Tarif / Jam (Rp)
                                <input
                                    type="number"
                                    required
                                    min="0"
                                    step="1000"
                                    placeholder="150000"
                                    value={newField.price}
                                    onChange={(e) => setNewField({ ...newField, price: e.target.value })}
                                />
                            </label>
                            <button type="submit" disabled={creatingField}>
                                {creatingField ? 'Menyimpan...' : 'Tambah Lapangan'}
                            </button>
                        </form>
                        <div className="table-card">
                            <table className="data-table">
                                <thead>
                                    <tr>
                                        <th>Nama Lapangan</th>
                                        <th>Venue</th>
                                        <th>Olahraga</th>
                                        <th>Permukaan</th>
                                        <th>Tarif Mulai</th>
                                        <th>Status</th>
                                        <th>Tindakan</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    {fields.length === 0 ? (
                                        <tr><td colSpan="7" className="table-empty">Belum ada lapangan terdaftar.</td></tr>
                                    ) : fields.map((field) => (
                                        <tr key={field.id}>
                                            <td><strong>{field.name}</strong></td>
                                            <td>{field.venue_name}</td>
                                            <td>{field.sport_name}</td>
                                            <td>{field.surface_type || '-'}</td>
                                            <td className="num-tabular">
                                                {field.starting_price !== null ? formatIdr(field.starting_price) : 'Belum diatur'}
                                            </td>
                                            <td>
                                                <select
                                                    aria-label={`Status ${field.name}`}
                                                    value={field.status}
                                                    disabled={updatingId === field.id}
                                                    onChange={(e) => handleFieldStatusChange(field.id, e.target.value)}
                                                >
                                                    <option value="available">Tersedia</option>
                                                    <option value="maintenance">Perawatan</option>
                                                    <option value="inactive">Nonaktif</option>
                                                </select>
                                            </td>
                                            <td>
                                                <button
                                                    type="button"
                                                    className="btn-sm btn-sm--danger"
                                                    disabled={updatingId === field.id}
                                                    onClick={() => handleDeleteField(field.id)}
                                                >
                                                    Hapus
                                                </button>
                                            </td>
                                        </tr>
                                    ))}
                                </tbody>
                            </table>
                        </div>
                    </>
                )}

                {tab === 'payments' && (
                    <>
                        <header className="page-header">
                            <div>
                                <h1>Transaksi Pembayaran</h1>
                                <p className="muted">Riwayat tagihan dan status pembayaran reservasi pelanggan.</p>
                            </div>
                        </header>
                        <div className="table-card">
                            <table className="data-table">
                                <thead>
                                    <tr>
                                        <th>Kode Transaksi</th>
                                        <th>Kode Reservasi</th>
                                        <th>Pelanggan</th>
                                        <th>Metode</th>
                                        <th>Nominal</th>
                                        <th>Status</th>
                                        <th>Tanggal</th>
                                        <th>Tindakan</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    {payments.length === 0 ? (
                                        <tr><td colSpan="8" className="table-empty">Belum ada transaksi pembayaran.</td></tr>
                                    ) : payments.map((p) => (
                                        <tr key={p.id}>
                                            <td><code>{p.transaction_code || `#${p.id}`}</code></td>
                                            <td><code>{p.reservation_code}</code></td>
                                            <td>{p.customer_name || '-'}</td>
                                            <td>
                                                <div>{PAYMENT_METHOD_LABELS[p.payment_method] || p.payment_method || '-'}</div>
                                                {p.reference && <small className="muted">Ref: {p.reference}</small>}
                                            </td>
                                            <td className="num-tabular">{formatIdr(p.amount_paid ?? p.amount)}</td>
                                            <td>
                                                <span className={`status-pill status-pill--${statusTone(p.status)}`}>
                                                    {PAYMENT_STATUS_LABELS[p.status] || p.status}
                                                </span>
                                            </td>
                                            <td className="num-tabular">{p.created_at}</td>
                                            <td>
                                                {['unpaid', 'waiting_verification', 'cash_due'].includes(p.status) ? (
                                                    <div className="table-actions">
                                                        <button
                                                            type="button"
                                                            className="btn-sm"
                                                            disabled={updatingId === p.id}
                                                            onClick={() => handlePaymentAction(p.id, 'verified')}
                                                        >
                                                            Verifikasi
                                                        </button>
                                                        <button
                                                            type="button"
                                                            className="btn-sm btn-sm--danger"
                                                            disabled={updatingId === p.id}
                                                            onClick={() => handlePaymentAction(p.id, 'rejected')}
                                                        >
                                                            Tolak
                                                        </button>
                                                    </div>
                                                ) : (
                                                    <span className="muted">Selesai</span>
                                                )}
                                            </td>
                                        </tr>
                                    ))}
                                </tbody>
                            </table>
                        </div>
                    </>
                )}
            </section>
        </div>
    );
}

function FieldImage({ field }) {
    const [imageFailed, setImageFailed] = useState(false);

    if (!field.photo_url || imageFailed) {
        return (
            <div className="field-image-fallback" aria-hidden="true">
                <BrandMark />
                <span>{field.sport_name || 'Lapangan'}</span>
            </div>
        );
    }

    return (
        <img
            src={field.photo_url}
            alt={field.photo_alt || `Foto ${field.name}`}
            loading="lazy"
            onError={() => setImageFailed(true)}
        />
    );
}

function FieldBookingPage({ user }) {
    const { fieldId } = useParams();
    const navigate = useNavigate();
    const [searchParams] = useSearchParams();
    const [field, setField] = useState(null);
    const [date, setDate] = useState(() => {
        const preferredDate = searchParams.get('date');
        return /^\d{4}-\d{2}-\d{2}$/.test(preferredDate || '') ? preferredDate : localDateValue();
    });
    const [duration, setDuration] = useState(10);
    const [availability, setAvailability] = useState([]);
    const [selectedSlot, setSelectedSlot] = useState(null);
    const [guestName, setGuestName] = useState('');
    const [guestEmail, setGuestEmail] = useState('');
    const [note, setNote] = useState('');
    const [loadingField, setLoadingField] = useState(true);
    const [loadingSlots, setLoadingSlots] = useState(false);
    const [submitting, setSubmitting] = useState(false);
    const [error, setError] = useState('');

    useEffect(() => {
        let current = true;
        setLoadingField(true);
        api.fieldDetails(fieldId)
            .then((result) => {
                if (current) setField(result.field);
            })
            .catch((requestError) => {
                if (current) setError(requestError.message);
            })
            .finally(() => {
                if (current) setLoadingField(false);
            });
        return () => {
            current = false;
        };
    }, [fieldId]);

    useEffect(() => {
        if (!field || !date) return undefined;
        let current = true;
        setLoadingSlots(true);
        setAvailability([]);
        setSelectedSlot(null);
        setError('');
        api.fieldAvailability(fieldId, { date, duration_minutes: duration })
            .then((result) => {
                if (current) setAvailability(result.times);
            })
            .catch((requestError) => {
                if (current) setError(requestError.message);
            })
            .finally(() => {
                if (current) setLoadingSlots(false);
            });
        return () => {
            current = false;
        };
    }, [field, fieldId, date, duration]);

    async function submitReservation(event) {
        event.preventDefault();
        if (!selectedSlot) return;
        setError('');
        setSubmitting(true);
        try {
            const payload = {
                date,
                start_time: selectedSlot.start_time,
                duration_minutes: duration,
                customer_note: note,
            };
            if (!user) {
                payload.guest_name = guestName;
                payload.guest_email = guestEmail;
            }
            const result = await api.createReservation(fieldId, payload);
            navigate(`/customer/reservations/${result.reservation.id}`);
        } catch (requestError) {
            setError(requestError.message);
        } finally {
            setSubmitting(false);
        }
    }

    if (loadingField) {
        return <p className="loading-message">Memuat informasi lapangan...</p>;
    }
    if (!field) {
        return (
            <section className="booking-page">
                <Link className="booking-back" to="/customer/fields">← Kembali ke Katalog</Link>
                <p className="error" role="alert">{error || 'Lapangan tidak tersedia.'}</p>
            </section>
        );
    }

    const durationOptions = [];
    for (
        let minutes = field.booking.minimumDurationMinutes;
        minutes <= field.booking.maximumDurationMinutes;
        minutes += field.booking.durationStepMinutes
    ) {
        durationOptions.push(minutes);
    }

    return (
        <section className="booking-page">
            <Link className="booking-back" to="/customer/fields">← Kembali ke Katalog Lapangan</Link>
            <div className="field-detail-layout">
                <div className="field-detail-main">
                    <section className="field-detail-hero">
                        <div className="field-detail-hero__media">
                            {field.photos.length > 0 ? (
                                <img src={field.photos[0].url} alt={field.photos[0].alt} />
                            ) : (
                                <div className="field-image-fallback"><BrandMark /><span>{field.sport_name}</span></div>
                            )}
                        </div>
                        <div className="field-detail-hero__copy">
                            <div className="field-detail-hero__tags">
                                <span className="status-pill status-pill--neutral">{field.sport_name}</span>
                                <span className="status-pill status-pill--success">Tersedia</span>
                            </div>
                            <h1>{field.name}</h1>
                            <p className="muted">{field.venue_name} · {field.tenant_name}</p>
                            <p className="field-detail-address">{field.address}</p>
                        </div>
                    </section>

                    <section className="panel-card">
                        <h2>Spesifikasi & Fasilitas</h2>
                        <p className="booking-description">
                            {field.description || 'Informasi lapangan dikelola langsung oleh pengelola tempat olahraga.'}
                        </p>
                        <dl className="field-facts">
                            <div><dt>Cabang Olahraga</dt><dd>{field.sport_name}</dd></div>
                            <div><dt>Permukaan</dt><dd>{field.surface_type || 'Belum dicantumkan'}</dd></div>
                            <div><dt>Kapasitas</dt><dd>{field.capacity ? `${field.capacity} pemain` : 'Belum dicantumkan'}</dd></div>
                            <div><dt>Ukuran</dt><dd>{field.dimensions || 'Belum dicantumkan'}</dd></div>
                            <div><dt>Kontak Venue</dt><dd>{field.phone || 'Belum dicantumkan'}</dd></div>
                        </dl>
                        {field.facilities.length > 0 && (
                            <div className="booking-facilities">
                                <h3>Fasilitas Tersedia</h3>
                                <div className="booking-facility-list">
                                    {field.facilities.map((facility) => <span key={facility}>{facility}</span>)}
                                </div>
                            </div>
                        )}
                    </section>

                    <section className="panel-card">
                        <h2>Jam Operasional</h2>
                        <div className="booking-hours-list">
                            {field.operating_hours.map((hour, index) => (
                                <div key={`${hour.day_of_week}-${hour.open_time}-${index}`}>
                                    <strong>{hour.day_name}</strong>
                                    <span className="num-tabular">{hour.is_closed ? 'Tutup' : `${hour.open_time}–${hour.close_time}`}</span>
                                </div>
                            ))}
                            {field.operating_hours.length === 0 && (
                                <p className="muted">Jadwal operasional belum diatur.</p>
                            )}
                        </div>
                    </section>
                </div>

                <aside className="booking-sidebar">
                    <form className="booking-form" onSubmit={submitReservation}>
                        <h2>Buat Reservasi</h2>
                        <p className="muted">Pilih tanggal, durasi, dan jam mulai yang tersedia.</p>
                        <label>
                            Tanggal Bermain
                            <input
                                type="date"
                                value={date}
                                min={localDateValue()}
                                onChange={(event) => setDate(event.target.value)}
                                required
                            />
                        </label>
                        <label>
                            Durasi Sesi
                            <select
                                value={duration}
                                onChange={(event) => setDuration(Number(event.target.value))}
                            >
                                {durationOptions.map((minutes) => (
                                    <option key={minutes} value={minutes}>{minutes} menit</option>
                                ))}
                            </select>
                        </label>
                        <div className="booking-slots">
                            <div className="booking-slots__heading">
                                <strong>Jam Mulai Tersedia</strong>
                                {!loadingSlots && <span className="muted">{availability.length} slot</span>}
                            </div>
                            {loadingSlots ? (
                                <p className="muted">Memeriksa ketersediaan...</p>
                            ) : availability.length > 0 ? (
                                <div className="booking-slot-grid">
                                    {availability.map((slot) => (
                                        <button
                                            className={`booking-slot${selectedSlot?.start_time === slot.start_time ? ' is-selected' : ''}`}
                                            key={slot.start_time}
                                            type="button"
                                            onClick={() => setSelectedSlot(slot)}
                                            aria-pressed={selectedSlot?.start_time === slot.start_time}
                                        >
                                            <strong className="num-tabular">{slot.start_time}</strong>
                                            <span className="num-tabular">{formatIdr(slot.total)}</span>
                                        </button>
                                    ))}
                                </div>
                            ) : (
                                <p className="booking-empty-slots">
                                    Tidak ada slot tersedia untuk tanggal dan durasi ini.
                                </p>
                            )}
                        </div>
                        {!user && (
                            <>
                                <label>
                                    Nama Pemesan
                                    <input
                                        type="text"
                                        required
                                        minLength="2"
                                        maxLength="150"
                                        value={guestName}
                                        onChange={(event) => setGuestName(event.target.value)}
                                        placeholder="Nama lengkap Anda"
                                    />
                                </label>
                                <label>
                                    Email Pemesan
                                    <input
                                        type="email"
                                        required
                                        maxLength="150"
                                        value={guestEmail}
                                        onChange={(event) => setGuestEmail(event.target.value)}
                                        placeholder="nama@email.com"
                                    />
                                </label>
                            </>
                        )}
                        <label>
                            Catatan Tambahan <span className="muted">(opsional)</span>
                            <textarea
                                rows="3"
                                maxLength="1000"
                                value={note}
                                onChange={(event) => setNote(event.target.value)}
                                placeholder="Contoh: permintaan perlengkapan tambahan"
                            />
                        </label>
                        {selectedSlot && (
                            <div className="booking-total">
                                <span className="num-tabular">
                                    {selectedSlot.start_time}–{selectedSlot.end_time} · {duration} menit
                                </span>
                                <strong className="num-tabular">{formatIdr(selectedSlot.total)}</strong>
                            </div>
                        )}
                        {error && <p className="error" role="alert">{error}</p>}
                        <button className="booking-submit" type="submit" disabled={!selectedSlot || submitting}>
                            {submitting ? 'Menyimpan Reservasi...' : 'Konfirmasi Reservasi'}
                        </button>
                        <p className="booking-hold-note">
                            Slot akan ditahan selama 15 menit setelah konfirmasi dibuat.
                        </p>
                    </form>
                </aside>
            </div>
        </section>
    );
}

function CustomerReservationsList() {
    const [reservations, setReservations] = useState([]);
    const [loading, setLoading] = useState(true);
    const [error, setError] = useState('');

    useEffect(() => {
        api.customerReservations()
            .then((res) => setReservations(res.reservations))
            .catch((err) => setError(err.message))
            .finally(() => setLoading(false));
    }, []);

    if (loading) return <p className="loading-message">Memuat riwayat reservasi...</p>;
    if (error) return <p className="error" role="alert">{error}</p>;

    return (
        <section className="customer-reservations-page">
            <header className="page-header">
                <div>
                    <h1>Reservasi Saya</h1>
                    <p className="muted">Pantau jadwal bermain dan status konfirmasi reservasi Anda.</p>
                </div>
                <Link className="btn-link" to="/customer/fields">Cari Lapangan Baru</Link>
            </header>

            <div className="table-card">
                <table className="data-table">
                    <thead>
                        <tr>
                            <th>Kode</th>
                            <th>Lapangan</th>
                            <th>Venue / Tenant</th>
                            <th>Jadwal</th>
                            <th>Total</th>
                            <th>Status</th>
                            <th>Detail</th>
                        </tr>
                    </thead>
                    <tbody>
                        {reservations.length === 0 ? (
                            <tr>
                                <td colSpan="7" className="table-empty">
                                    Anda belum memiliki reservasi. Silakan pilih lapangan dari katalog.
                                </td>
                            </tr>
                        ) : reservations.map((item) => (
                            <tr key={item.id}>
                                <td><code>{item.reservation_code}</code></td>
                                <td><strong>{item.field_name || '-'}</strong></td>
                                <td>{item.tenant_name}</td>
                                <td className="num-tabular">
                                    {item.start_datetime.slice(0, 10)} · {item.start_datetime.slice(11, 16)}–{item.end_datetime.slice(11, 16)}
                                </td>
                                <td className="num-tabular">{formatIdr(item.total_amount)}</td>
                                <td>
                                    <span className={`status-pill status-pill--${statusTone(item.status)}`}>
                                        {RESERVATION_STATUS_LABELS[item.status] || item.status}
                                    </span>
                                </td>
                                <td>
                                    <Link className="text-link" to={`/customer/reservations/${item.id}`}>Lihat Tiket</Link>
                                </td>
                            </tr>
                        ))}
                    </tbody>
                </table>
            </div>
        </section>
    );
}

function QrisCodeGraphic({ value }) {
    const size = 21;
    const seed = String(value || 'ARENA');
    const isFinder = (r, c) => (
        (r < 7 && c < 7)
        || (r < 7 && c >= size - 7)
        || (r >= size - 7 && c < 7)
    );
    const isFinderFilled = (r, c) => {
        const lr = r >= size - 7 ? r - (size - 7) : r;
        const lc = c >= size - 7 ? c - (size - 7) : c;
        if (lr === 0 || lr === 6 || lc === 0 || lc === 6) return true;
        return lr >= 2 && lr <= 4 && lc >= 2 && lc <= 4;
    };

    const cells = [];
    for (let r = 0; r < size; r += 1) {
        for (let c = 0; c < size; c += 1) {
            let filled = false;
            if (isFinder(r, c)) {
                filled = isFinderFilled(r, c);
            } else if (r === 6 || c === 6) {
                filled = (r + c) % 2 === 0;
            } else {
                const idx = (r * size + c) % seed.length;
                const code = seed.charCodeAt(idx) + r * 31 + c * 17;
                filled = code % 3 !== 0;
            }
            if (filled) {
                cells.push(<rect key={`${r}-${c}`} x={c} y={r} width="1" height="1" fill="#111c17" />);
            }
        }
    }

    return (
        <svg className="qris-svg" viewBox={`-1 -1 ${size + 2} ${size + 2}`} role="img" aria-label={`Kode QRIS ${seed}`}>
            <rect x="-1" y="-1" width={size + 2} height={size + 2} fill="#ffffff" />
            {cells}
        </svg>
    );
}

function CustomerReservationPage({ user }) {
    const { reservationId } = useParams();
    const [reservation, setReservation] = useState(null);
    const [selectedMethodId, setSelectedMethodId] = useState(null);
    const [reference, setReference] = useState('');
    const [submittingPayment, setSubmittingPayment] = useState(false);
    const [cancelling, setCancelling] = useState(false);
    const [copiedText, setCopiedText] = useState('');
    const [error, setError] = useState('');

    function copyToClipboard(text) {
        if (!navigator.clipboard) return;
        navigator.clipboard.writeText(String(text)).then(() => {
            setCopiedText(String(text));
            setTimeout(() => setCopiedText(''), 1800);
        }).catch(() => {});
    }

    useEffect(() => {
        let current = true;
        api.customerReservation(reservationId)
            .then((result) => {
                if (current) {
                    setReservation(result.reservation);
                    if (result.reservation.payment_methods?.length > 0) {
                        setSelectedMethodId(result.reservation.payment_methods[0].id);
                    }
                }
            })
            .catch((requestError) => {
                if (current) setError(requestError.message);
            });
        return () => {
            current = false;
        };
    }, [reservationId]);

    async function handlePaymentSubmit(event) {
        event.preventDefault();
        if (!selectedMethodId) return;
        setSubmittingPayment(true);
        setError('');
        try {
            const res = await api.submitReservationPayment(reservationId, {
                payment_method_id: selectedMethodId,
                reference,
            });
            setReservation((prev) => (prev ? {
                ...prev,
                status: res.status,
                payment_status: res.payment_status,
                payment_method: res.payment_method,
                payment_reference: res.payment_reference,
                hold_expires_at: null,
            } : prev));
        } catch (err) {
            setError(err.message);
        } finally {
            setSubmittingPayment(false);
        }
    }

    async function handleCancel() {
        setCancelling(true);
        setError('');
        try {
            await api.cancelCustomerReservation(reservationId);
            setReservation((prev) => (prev ? { ...prev, status: 'cancelled', payment_status: 'expired' } : prev));
        } catch (err) {
            setError(err.message);
        } finally {
            setCancelling(false);
        }
    }

    if (error && !reservation) {
        return <section className="reservation-confirmation"><p className="error" role="alert">{error}</p></section>;
    }
    if (!reservation) {
        return <p className="loading-message">Memuat detail reservasi...</p>;
    }

    const dateLabel = reservation.start_datetime.slice(0, 10);
    const startTime = reservation.start_datetime.slice(11, 16);
    const endTime = reservation.end_datetime.slice(11, 16);
    const methods = reservation.payment_methods || [];
    const activeMethod = methods.find((m) => m.id === selectedMethodId) || methods[0] || null;

    return (
        <section className="reservation-confirmation">
            <div className="reservation-confirmation__header">
                <span className="reservation-confirmation__badge">
                    <Icon name="check" />
                </span>
                <h1>Detail Reservasi</h1>
                <p className="muted">
                    {reservation.status === 'pending_payment'
                        ? 'Pilih metode pembayaran di bawah untuk menyelesaikan pemesanan Anda.'
                        : 'Simpan atau tunjukkan kode reservasi ini kepada petugas venue saat kedatangan.'}
                </p>
            </div>
            {error && <p className="error" role="alert">{error}</p>}
            <div className="reservation-ticket">
                <div className="reservation-ticket__top">
                    <div>
                        <span>Kode Reservasi</span>
                        <div className="copy-inline">
                            <strong>{reservation.reservation_code}</strong>
                            <button
                                type="button"
                                className="btn-copy"
                                onClick={() => copyToClipboard(reservation.reservation_code)}
                            >
                                {copiedText === reservation.reservation_code ? 'Tersalin' : 'Salin'}
                            </button>
                        </div>
                    </div>
                    <span className={`status-pill status-pill--${statusTone(reservation.status)}`}>
                        {RESERVATION_STATUS_LABELS[reservation.status] || reservation.status}
                    </span>
                </div>
                <dl className="reservation-ticket__details">
                    <div><dt>Lapangan</dt><dd>{reservation.field_name}</dd></div>
                    <div><dt>Pengelola</dt><dd>{reservation.tenant_name}</dd></div>
                    <div><dt>Tanggal</dt><dd className="num-tabular">{dateLabel}</dd></div>
                    <div><dt>Waktu</dt><dd className="num-tabular">{startTime}–{endTime} ({reservation.duration_minutes} menit)</dd></div>
                    <div>
                        <dt>Status Pembayaran</dt>
                        <dd>{PAYMENT_STATUS_LABELS[reservation.payment_status] || reservation.payment_status || 'Belum Dibayar'}</dd>
                    </div>
                    <div>
                        <dt>Metode Pembayaran</dt>
                        <dd>{PAYMENT_METHOD_LABELS[reservation.payment_method] || 'Belum Dipilih'}</dd>
                    </div>
                    {reservation.payment_reference && (
                        <div className="reservation-ticket__full"><dt>Referensi Pembayaran</dt><dd>{reservation.payment_reference}</dd></div>
                    )}
                </dl>
                <div className="reservation-ticket__total">
                    <span>Total Tagihan</span>
                    <strong className="num-tabular">{formatIdr(reservation.total_amount)}</strong>
                </div>
                {reservation.hold_expires_at && reservation.status === 'pending_payment' && (
                    <p className="reservation-ticket__deadline">
                        Batas penahanan slot: <strong className="num-tabular">{reservation.hold_expires_at}</strong>
                    </p>
                )}
            </div>

            {reservation.status === 'pending_payment' && methods.length > 0 && (
                <form className="payment-box" onSubmit={handlePaymentSubmit}>
                    <h2>Pilih Metode Pembayaran</h2>
                    <div className="payment-method-tabs" role="tablist" aria-label="Metode pembayaran">
                        {methods.map((method) => (
                            <button
                                key={method.id}
                                type="button"
                                role="tab"
                                aria-selected={activeMethod?.id === method.id}
                                className={`payment-tab${activeMethod?.id === method.id ? ' is-active' : ''}`}
                                onClick={() => setSelectedMethodId(method.id)}
                            >
                                <strong>{PAYMENT_METHOD_LABELS[method.method_type] || method.display_name}</strong>
                                <span>{method.display_name}</span>
                            </button>
                        ))}
                    </div>

                    {activeMethod && (
                        <div className="payment-method-detail">
                            {activeMethod.method_type === 'qris' && (
                                <div className="qris-panel">
                                    <QrisCodeGraphic value={`${reservation.reservation_code}-${reservation.total_amount}`} />
                                    <div className="qris-panel__info">
                                        <strong>{activeMethod.details?.merchant_name || reservation.tenant_name}</strong>
                                        {activeMethod.details?.nmid && (
                                            <span className="muted num-tabular">NMID: {activeMethod.details.nmid}</span>
                                        )}
                                        <p>{activeMethod.instructions}</p>
                                        <strong className="num-tabular">Total: {formatIdr(reservation.total_amount)}</strong>
                                    </div>
                                </div>
                            )}

                            {activeMethod.method_type === 'ewallet' && (
                                <div className="payment-account-panel">
                                    <dl className="payment-account-grid">
                                        <div><dt>Layanan E-Wallet</dt><dd>{activeMethod.details?.provider || 'GoPay / OVO / DANA / ShopeePay'}</dd></div>
                                        <div><dt>Nomor Tujuan</dt><dd className="num-tabular"><strong>{activeMethod.details?.account_number || '-'}</strong></dd></div>
                                        <div><dt>Atas Nama</dt><dd>{activeMethod.details?.account_name || reservation.tenant_name}</dd></div>
                                        <div><dt>Nominal Transfer</dt><dd className="num-tabular"><strong>{formatIdr(reservation.total_amount)}</strong></dd></div>
                                    </dl>
                                    <p className="muted">{activeMethod.instructions}</p>
                                </div>
                            )}

                            {activeMethod.method_type === 'bank_transfer' && (
                                <div className="payment-account-panel">
                                    <dl className="payment-account-grid">
                                        <div><dt>Nama Bank</dt><dd>{activeMethod.details?.bank_name || 'Transfer Bank'}</dd></div>
                                        <div><dt>Nomor Rekening</dt><dd className="num-tabular"><strong>{activeMethod.details?.account_number || '-'}</strong></dd></div>
                                        <div><dt>Atas Nama</dt><dd>{activeMethod.details?.account_name || reservation.tenant_name}</dd></div>
                                        <div><dt>Nominal Transfer</dt><dd className="num-tabular"><strong>{formatIdr(reservation.total_amount)}</strong></dd></div>
                                    </dl>
                                    <p className="muted">{activeMethod.instructions}</p>
                                </div>
                            )}
                        </div>
                    )}

                    <label>
                        Nama Pengirim / Nomor Referensi <span className="muted">(opsional)</span>
                        <input
                            type="text"
                            maxLength="150"
                            value={reference}
                            onChange={(e) => setReference(e.target.value)}
                            placeholder="Contoh: Budi Santoso / No. Ref 88219"
                        />
                    </label>
                    <button type="submit" className="booking-submit" disabled={submittingPayment}>
                        {submittingPayment ? 'Mengirim Konfirmasi...' : 'Konfirmasi Sudah Bayar'}
                    </button>
                </form>
            )}

            <div className="reservation-confirmation__actions">
                {reservation.status === 'pending_payment' && (
                    <button type="button" className="btn-sm--danger" disabled={cancelling} onClick={handleCancel}>
                        {cancelling ? 'Membatalkan...' : 'Batalkan Reservasi'}
                    </button>
                )}
                {user && (
                    <Link className="btn-link" to="/customer/reservations">Lihat Semua Reservasi</Link>
                )}
                <Link className="btn-link btn-link--secondary" to="/customer/fields">Kembali ke Katalog</Link>
            </div>
        </section>
    );
}

function CustomerFields({ user }) {
    const [fields, setFields] = useState([]);
    const [sports, setSports] = useState([]);
    const [locations, setLocations] = useState([]);
    const [filters, setFilters] = useState({
        search: '',
        location: '',
        sport: '',
    });
    const [draftFilters, setDraftFilters] = useState(filters);
    const [preferredDate, setPreferredDate] = useState(localDateValue);
    const [loading, setLoading] = useState(true);
    const [error, setError] = useState('');
    const hasActiveFilters = Boolean(filters.search || filters.location || filters.sport);

    useEffect(() => {
        loadFields(filters);
    }, []);

    async function loadFields(nextFilters) {
        setLoading(true);
        setError('');
        try {
            const result = await api.fields(nextFilters);
            setFields(result.fields);
            setSports(result.sports);
            if (Array.isArray(result.locations)) {
                setLocations(result.locations);
            }
            setFilters(nextFilters);
        } catch (requestError) {
            setError(requestError.message);
        } finally {
            setLoading(false);
        }
    }

    function submitFilters(event) {
        event.preventDefault();
        loadFields(draftFilters);
    }

    function resetFilters() {
        const defaults = { search: '', location: '', sport: '' };
        setDraftFilters(defaults);
        setPreferredDate(localDateValue());
        loadFields(defaults);
    }

    return (
        <>
            <section className="hero-banner">
                <div className="hero-banner__copy">
                    <h1>
                        {user?.name
                            ? `Halo, ${user.name.split(' ')[0]}`
                            : 'Reservasi Lapangan Olahraga'}
                    </h1>
                    <p>
                        Pilih cabang olahraga, lokasi, dan jadwal bermain yang tersedia.
                    </p>
                </div>

                <form className="search-bar" onSubmit={submitFilters} aria-label="Pencarian lapangan">
                    <label className="search-bar__field search-bar__field--grow">
                        <span>Kata Kunci</span>
                        <div className="input-with-icon">
                            <Icon name="search" />
                            <input
                                type="search"
                                value={draftFilters.search}
                                onChange={(event) => setDraftFilters({ ...draftFilters, search: event.target.value })}
                                placeholder="Nama lapangan, venue, atau cabang olahraga"
                                maxLength="100"
                            />
                        </div>
                    </label>
                    <label className="search-bar__field">
                        <span>Olahraga</span>
                        <select
                            value={draftFilters.sport}
                            onChange={(event) => {
                                const next = { ...draftFilters, sport: event.target.value };
                                setDraftFilters(next);
                                loadFields(next);
                            }}
                        >
                            <option value="">Semua Olahraga</option>
                            {sports.map((sport) => (
                                <option key={sport.slug} value={sport.slug}>{sport.name}</option>
                            ))}
                        </select>
                    </label>
                    <label className="search-bar__field">
                        <span>Lokasi</span>
                        <select
                            value={draftFilters.location}
                            onChange={(event) => {
                                const next = { ...draftFilters, location: event.target.value };
                                setDraftFilters(next);
                                loadFields(next);
                            }}
                        >
                            <option value="">Semua Lokasi</option>
                            {locations.map((loc) => (
                                <option key={loc} value={loc}>{loc}</option>
                            ))}
                        </select>
                    </label>
                    <label className="search-bar__field">
                        <span>Tanggal</span>
                        <input
                            type="date"
                            min={localDateValue()}
                            value={preferredDate}
                            onChange={(event) => setPreferredDate(event.target.value)}
                        />
                    </label>
                    <div className="search-bar__actions">
                        <button type="submit" disabled={loading}>
                            {loading ? 'Mencari...' : 'Cari'}
                        </button>
                        {hasActiveFilters && (
                            <button className="secondary" type="button" onClick={resetFilters} disabled={loading}>
                                Reset
                            </button>
                        )}
                    </div>
                </form>
            </section>

            <section className="catalog-results" aria-live="polite">
                <div className="catalog-results__heading">
                    <h2>Daftar Lapangan Tersedia</h2>
                    {!loading && (
                        <p className="results-count num-tabular">
                            {fields.length} lapangan ditemukan
                        </p>
                    )}
                </div>

                {error && <p className="error" role="alert">{error}</p>}
                {loading && <p className="loading-message">Memuat daftar lapangan...</p>}

                {!loading && !error && fields.length === 0 && (
                    <div className="empty-catalog">
                        <h3>{hasActiveFilters ? 'Lapangan tidak ditemukan' : 'Belum ada lapangan yang dipublikasikan'}</h3>
                        <p className="muted">
                            {hasActiveFilters
                                ? 'Tidak ada lapangan yang sesuai dengan filter pencarian Anda. Coba ubah kata kunci atau reset filter.'
                                : 'Pengelola venue belum mempublikasikan lapangan aktif saat ini.'}
                        </p>
                        {hasActiveFilters && (
                            <button type="button" className="secondary" onClick={resetFilters}>
                                Tampilkan Semua Lapangan
                            </button>
                        )}
                    </div>
                )}

                {!loading && fields.length > 0 && (
                    <div className="field-grid">
                        {fields.map((field) => (
                            <article className="field-card" key={`${field.tenant_id}-${field.id}`}>
                                <div className="field-card__image">
                                    <FieldImage field={field} />
                                    <span className="field-card__sport">{field.sport_name}</span>
                                </div>
                                <div className="field-card__body">
                                    <h3>{field.name}</h3>
                                    <p className="field-card__venue">{field.venue_name} · {field.tenant_name}</p>
                                    <p className="field-card__address">{field.address}</p>
                                    <div className="field-card__meta-row">
                                        <span>
                                            {field.opens_at && field.closes_at
                                                ? `${field.opens_at}–${field.closes_at}`
                                                : 'Jadwal sesuai venue'}
                                        </span>
                                        <span>{Number(field.facility_count || 0)} fasilitas</span>
                                    </div>
                                    <div className="field-card__footer">
                                        <div>
                                            <span className="price-label">Mulai dari</span>
                                            <strong className="price num-tabular">
                                                {field.starting_price === null ? 'Hubungi Venue' : formatIdr(field.starting_price)}
                                            </strong>
                                        </div>
                                        <Link
                                            className="btn-link"
                                            to={{
                                                pathname: `/customer/fields/${field.id}`,
                                                search: new URLSearchParams({ date: preferredDate }).toString(),
                                            }}
                                        >
                                            Lihat Jadwal
                                        </Link>
                                    </div>
                                </div>
                            </article>
                        ))}
                    </div>
                )}
            </section>
        </>
    );
}

export default function App() {
    const [user, setUser] = useState(null);
    const [loading, setLoading] = useState(true);
    const [error, setError] = useState('');
    const [authMode, setAuthMode] = useState('login');
    const [showAuth, setShowAuth] = useState(false);
    const [authNotice, setAuthNotice] = useState('');
    const [verificationMessage, setVerificationMessage] = useState('');
    const [resendingVerification, setResendingVerification] = useState(false);
    const location = useLocation();

    useEffect(() => {
        const verificationToken = new URLSearchParams(window.location.search).get('verify');
        if (verificationToken) {
            window.history.replaceState({}, '', window.location.pathname);
            setShowAuth(true);
            api.verifyEmail({ token: verificationToken })
                .then((result) => {
                    setAuthMode('login');
                    setAuthNotice(result.message);
                })
                .catch((requestError) => setError(requestError.message))
                .finally(() => setLoading(false));
            return;
        }

        api.currentUser()
            .then((result) => setUser(result.user))
            .catch((requestError) => {
                if (!requestError.message.includes('masuk')) {
                    setError(requestError.message);
                }
            })
            .finally(() => setLoading(false));
    }, []);

    async function logout() {
        try {
            await api.logout();
            setUser(null);
            setShowAuth(false);
        } catch (requestError) {
            setError(requestError.message);
        }
    }

    async function resendVerification() {
        setVerificationMessage('');
        setResendingVerification(true);
        try {
            const result = await api.resendVerification();
            setVerificationMessage(result.message);
        } catch (requestError) {
            setError(requestError.message);
        } finally {
            setResendingVerification(false);
        }
    }

    if (loading) {
        return <main className="loading">Memuat portal...</main>;
    }

    if (!user) {
        if (showAuth) {
            return (
                <>
                    {error && <p className="global-error" role="alert">{error}</p>}
                    {authMode === 'register' ? (
                        <RegistrationForm
                            onShowLogin={() => setAuthMode('login')}
                            onShowHome={() => setShowAuth(false)}
                            onRegistered={(message) => {
                                setAuthMode('login');
                                setAuthNotice(message);
                                setError('');
                            }}
                        />
                    ) : (
                        <LoginForm
                            onLogin={(signedInUser) => {
                                setUser(signedInUser);
                                setShowAuth(false);
                            }}
                            onShowRegistration={() => {
                                setAuthNotice('');
                                setAuthMode('register');
                            }}
                            onShowHome={() => setShowAuth(false)}
                            notice={authNotice}
                        />
                    )}
                </>
            );
        }

        return (
            <div className="app-shell">
                <header className="topbar">
                    <div className="topbar__inner">
                        <Link className="brand" to="/customer/fields">
                            <span className="brand-mark"><BrandMark /></span>
                            <div>
                                <strong>ARENA</strong>
                                <span>Portal Reservasi Lapangan</span>
                            </div>
                        </Link>
                        <nav className="topbar__nav" aria-label="Navigasi utama">
                            <Link className={`nav-link${location.pathname.startsWith('/customer/fields') ? ' is-active' : ''}`} to="/customer/fields">
                                Katalog Lapangan
                            </Link>
                            <button
                                className="secondary"
                                type="button"
                                onClick={() => {
                                    setAuthMode('login');
                                    setAuthNotice('');
                                    setShowAuth(true);
                                }}
                            >
                                Masuk
                            </button>
                            <button
                                type="button"
                                onClick={() => {
                                    setAuthMode('register');
                                    setAuthNotice('');
                                    setShowAuth(true);
                                }}
                            >
                                Daftar
                            </button>
                        </nav>
                    </div>
                </header>
                {error && <p className="global-error" role="alert">{error}</p>}
                <main className="content">
                    <Routes>
                        <Route path="/customer/fields" element={<CustomerFields />} />
                        <Route path="/customer/fields/:fieldId" element={<FieldBookingPage user={null} />} />
                        <Route path="/customer/reservations/:reservationId" element={<CustomerReservationPage user={null} />} />
                        <Route path="*" element={<Navigate to="/customer/fields" replace />} />
                    </Routes>
                </main>
                <footer className="site-footer">
                    <div className="site-footer__inner">
                        <span>ARENA — Sistem Reservasi Lapangan Olahraga</span>
                        <span>© {new Date().getFullYear()}</span>
                    </div>
                </footer>
            </div>
        );
    }

    const isCustomer = user.roles.some((role) => role.name === 'customer');
    const isSuperAdmin = user.roles.some((role) => role.name === 'super-admin');
    const isTenantAdmin = user.roles.some((role) => role.name === 'tenant-admin');
    const isVerified = Boolean(user.emailVerifiedAt);
    const roleLabel = isSuperAdmin ? 'Super Admin' : isTenantAdmin ? 'Admin Venue' : 'Pelanggan';

    return (
        <div className="app-shell">
            <header className="topbar">
                <div className="topbar__inner">
                    <div className="brand">
                        <span className="brand-mark"><BrandMark /></span>
                        <div>
                            <strong>ARENA</strong>
                            <span>Portal Reservasi Lapangan</span>
                        </div>
                    </div>
                    <nav className="topbar__nav" aria-label="Navigasi akun">
                        {isCustomer && isVerified && (
                            <>
                                <Link className={`nav-link${location.pathname.startsWith('/customer/fields') ? ' is-active' : ''}`} to="/customer/fields">
                                    Katalog Lapangan
                                </Link>
                                <Link className={`nav-link${location.pathname.startsWith('/customer/reservations') ? ' is-active' : ''}`} to="/customer/reservations">
                                    Reservasi Saya
                                </Link>
                            </>
                        )}
                        <div className="account-pill">
                            <span className="account-pill__name">{user.name}</span>
                            <span className="account-pill__role">{roleLabel}</span>
                        </div>
                        <button className="secondary" type="button" onClick={logout}>Keluar</button>
                    </nav>
                </div>
            </header>
            <main className="content">
                {!isVerified && (
                    <div className="notice verification-banner">
                        <div>
                            <strong>Verifikasi Email Diperlukan</strong>
                            <p>Periksa kotak masuk Anda untuk tautan verifikasi sebelum menggunakan fitur reservasi atau manajemen.</p>
                        </div>
                        <button
                            className="secondary"
                            type="button"
                            onClick={resendVerification}
                            disabled={resendingVerification}
                        >
                            {resendingVerification ? 'Mengirim...' : 'Kirim Ulang Verifikasi'}
                        </button>
                        {verificationMessage && <p role="status">{verificationMessage}</p>}
                    </div>
                )}
                {error && <p className="error" role="alert">{error}</p>}
                {isCustomer && isVerified && (
                    <Routes>
                        <Route path="/customer/fields" element={<CustomerFields user={user} />} />
                        <Route
                            path="/customer/fields/:fieldId"
                            element={<FieldBookingPage user={user} />}
                        />
                        <Route path="/customer/reservations" element={<CustomerReservationsList />} />
                        <Route path="/customer/reservations/:reservationId" element={<CustomerReservationPage user={user} />} />
                        <Route path="*" element={<Navigate to="/customer/fields" replace />} />
                    </Routes>
                )}
                {isSuperAdmin && isVerified && <SuperAdminPanel />}
                {isTenantAdmin && isVerified && <TenantAdminPanel />}
                {!isCustomer && !isSuperAdmin && !isTenantAdmin && (
                    <section className="panel-card">
                        <h1>Selamat datang, {user.name}</h1>
                        <p className="muted">Akun Anda belum memiliki peran operasional yang aktif. Hubungi administrator platform.</p>
                    </section>
                )}
            </main>
            <footer className="site-footer">
                <div className="site-footer__inner">
                    <span>ARENA — Sistem Reservasi Lapangan Olahraga</span>
                    <span>© {new Date().getFullYear()}</span>
                </div>
            </footer>
        </div>
    );
}
