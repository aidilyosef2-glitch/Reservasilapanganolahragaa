@extends('layouts.app')

@section('title', 'Transaksi Saya')

@section('content')
    <div class="dashboard-welcome compact-welcome">
        <div><p class="eyebrow">Akun pelanggan</p><h2>Riwayat transaksi</h2><p>Tagihan dan status pembayaran reservasi Anda.</p></div>
    </div>

    <section class="dashboard-panel">
        @if ($payments->isEmpty())
            <div class="dashboard-empty-state"><strong>Belum ada transaksi</strong><span>Transaksi akan muncul setelah reservasi dibuat.</span></div>
        @else
            <div class="dashboard-table-wrap">
                <table class="dashboard-table">
                    <thead><tr><th>Kode transaksi</th><th>Kode reservasi</th><th>Tempat olahraga</th><th>Nominal</th><th>Status</th><th>Aksi</th></tr></thead>
                    <tbody>
                    @foreach ($payments as $payment)
                        <tr>
                            <td><strong>{{ $payment->transaction_code }}</strong></td>
                            <td>{{ $payment->reservation?->reservation_code ?? '—' }}</td>
                            <td>{{ $payment->reservation?->tenant?->name ?? '—' }}</td>
                            <td>Rp {{ number_format((float) $payment->amount, 0, ',', '.') }}</td>
                            <td>{{ str_replace('_', ' ', ucfirst($payment->status)) }}</td>
                            <td><a class="table-action" href="{{ route('customer.payments.show', $payment) }}">Detail</a></td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            </div>
            <div class="pagination-wrap">{{ $payments->links() }}</div>
        @endif
    </section>
@endsection
