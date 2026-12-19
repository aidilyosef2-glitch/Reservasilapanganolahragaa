@if (auth()->user()->hasRole('tenant-admin'))
    @extends('layouts.tenant-admin')
@elseif (auth()->user()->hasRole('super-admin'))
    @extends('layouts.super-admin')
@else
    @extends('layouts.app')
@endif

@section('title', 'Notifikasi')
@section('page-heading', 'Notifikasi')

@section('content')
    <section class="notification-page">
        <div class="notification-page-heading">
            <div>
                <p class="eyebrow">PEMBARUAN AKUN</p>
                <h2>Notifikasi</h2>
                <p>{{ $unreadCount }} notifikasi belum dibaca</p>
            </div>
            @if ($unreadCount > 0)
                <form method="POST" action="{{ route('notifications.read-all') }}">
                    @csrf
                    @method('PATCH')
                    <button class="button button-secondary" type="submit">Tandai semua dibaca</button>
                </form>
            @endif
        </div>

        <div class="notification-list">
            @forelse ($notifications as $notification)
                @php($data = $notification->data)
                <article class="notification-item {{ $notification->read_at ? '' : 'notification-item-unread' }}">
                    <div class="notification-item-copy">
                        <div class="notification-item-title">
                            <h3>{{ $data['title'] ?? 'Notifikasi' }}</h3>
                            @unless ($notification->read_at)
                                <span class="notification-unread-label">Baru</span>
                            @endunless
                        </div>
                        <p>{{ $data['message'] ?? '' }}</p>
                        <time datetime="{{ $notification->created_at->toIso8601String() }}">
                            {{ $notification->created_at->timezone(config('app.timezone'))->format('d M Y, H:i') }}
                        </time>
                    </div>
                    <a class="button button-secondary" href="{{ route('notifications.open', $notification->id) }}">
                        Buka
                    </a>
                </article>
            @empty
                <div class="empty-state">
                    <h3>Belum ada notifikasi</h3>
                    <p>Pembaruan reservasi dan pembayaran akan tampil di sini.</p>
                </div>
            @endforelse
        </div>

        {{ $notifications->links() }}
    </section>
@endsection
