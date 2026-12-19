@extends('layouts.tenant-admin')

@section('title', 'Jadwal Operasional')
@section('page-heading', 'Jadwal Operasional')

@section('content')
    @include('components.form-errors')

    <div class="dashboard-welcome compact-welcome">
        <div>
            <p class="eyebrow">Jadwal & ketersediaan</p>
            <h2>Atur jam buka setiap lapangan</h2>
            <p>Gunakan beberapa interval untuk jeda, dan tambahkan penutupan khusus atau maintenance sesuai tanggal.</p>
        </div>
    </div>

    @if ($fields->isEmpty())
        <section class="dashboard-panel dashboard-empty-state">
            <x-super-admin.icon name="calendar" />
            <strong>Belum ada lapangan untuk dijadwalkan</strong>
            <span>Tambahkan lapangan sebelum mengatur jam operasional atau maintenance.</span>
            <a class="button button-primary" href="{{ route('tenant.fields.create') }}">Tambah lapangan</a>
        </section>
    @else
        <section class="dashboard-filter-panel" aria-label="Pilih lapangan dan tanggal">
            <div>
                <strong>Jadwal per lapangan</strong>
                <span>Zona waktu: {{ config('app.timezone') }}</span>
            </div>
            <form method="GET" action="{{ route('tenant.schedule.index') }}" class="dashboard-filter-form schedule-date-filter">
                <label>
                    Lapangan
                    <select name="field_id" required>
                        @foreach ($fields as $item)
                            <option value="{{ $item->id }}" @selected($field?->id === $item->id)>{{ $item->name }}</option>
                        @endforeach
                    </select>
                </label>
                <label>
                    Tanggal
                    <input type="date" name="date" value="{{ $selectedDate->format('Y-m-d') }}" required>
                </label>
                <button class="button button-secondary" type="submit">Lihat jadwal</button>
            </form>
        </section>

        @if ($field)
            @php
                $fieldStatus = [
                    'available' => 'Tersedia',
                    'active' => 'Tersedia',
                    'maintenance' => 'Maintenance',
                    'inactive' => 'Nonaktif',
                ][$field->status] ?? $field->status;
                $statusClass = in_array($field->status, ['available', 'active'], true)
                    ? 'status-success'
                    : ($field->status === 'maintenance' ? 'status-pending' : 'status-neutral');
            @endphp

            <section class="dashboard-panel schedule-day-panel">
                <div class="dashboard-panel-heading">
                    <div>
                        <h2>{{ $field->name }} · {{ $selectedDate->translatedFormat('l, d F Y') }}</h2>
                        <p>Status lapangan: <span class="status-badge {{ $statusClass }}">{{ $fieldStatus }}</span></p>
                    </div>
                    <form method="GET" action="{{ route('tenant.fields.availability', $field) }}" class="schedule-availability-check" data-schedule-availability>
                        <label>
                            Mulai
                            <input type="datetime-local" name="starts_at" value="{{ $selectedDate->format('Y-m-d') }}T09:00" required>
                        </label>
                        <label>
                            Selesai
                            <input type="datetime-local" name="ends_at" value="{{ $selectedDate->format('Y-m-d') }}T10:00" required>
                        </label>
                        <button class="button button-secondary" type="submit">Cek ketersediaan</button>
                        <output class="schedule-availability-result" aria-live="polite"></output>
                    </form>
                </div>

                <div class="schedule-day-grid">
                    <div class="schedule-day-section">
                        <h3>Jam operasional</h3>
                        @if ($daySchedule['hours']->isEmpty())
                            <p class="muted">Jam operasional tanggal ini belum diatur; lapangan tidak dianggap tersedia.</p>
                        @elseif ($daySchedule['hours']->contains(fn ($hour) => $hour->is_closed))
                            <span class="status-badge status-neutral">Tutup</span>
                        @else
                            <ul class="schedule-interval-summary">
                                @foreach ($daySchedule['hours']->where('is_closed', false) as $hour)
                                    <li>{{ substr($hour->open_time, 0, 5) }}–{{ substr($hour->close_time, 0, 5) }}</li>
                                @endforeach
                            </ul>
                        @endif
                    </div>
                    <div class="schedule-day-section">
                        <h3>Penutupan & maintenance</h3>
                        @forelse ($daySchedule['blocks'] as $block)
                            <div class="schedule-event-summary">
                                <span class="status-badge {{ $block->type === \App\Models\ScheduleBlock::TYPE_MAINTENANCE ? 'status-pending' : 'status-neutral' }}">
                                    {{ $block->type === \App\Models\ScheduleBlock::TYPE_MAINTENANCE ? 'Maintenance' : 'Penutupan' }}
                                </span>
                                <strong>{{ $block->reason }}</strong>
                                <small>{{ $block->starts_at->format('d/m/Y H:i') }}–{{ $block->ends_at->format('d/m/Y H:i') }}</small>
                            </div>
                        @empty
                            <p class="muted">Tidak ada penutupan atau maintenance terjadwal.</p>
                        @endforelse
                    </div>
                    <div class="schedule-day-section">
                        <h3>Reservasi aktif</h3>
                        @forelse ($daySchedule['reservations'] as $detail)
                            <div class="schedule-event-summary">
                                <strong>{{ $detail->reservation?->reservation_code ?? 'Reservasi' }}</strong>
                                <span>{{ $detail->reservation?->customer?->name ?? 'Pelanggan' }}</span>
                                <small>{{ $detail->start_datetime->format('H:i') }}–{{ $detail->end_datetime->format('H:i') }}</small>
                            </div>
                        @empty
                            <p class="muted">Belum ada reservasi aktif pada tanggal ini.</p>
                        @endforelse
                    </div>
                </div>
            </section>

            <section class="dashboard-panel">
                <div class="dashboard-panel-heading">
                    <div>
                        <h2>Jam operasional mingguan</h2>
                        <p>Atur sampai 8 interval per hari. Hari tutup harus ditandai secara eksplisit.</p>
                    </div>
                </div>

                <form method="POST" action="{{ route('tenant.schedule.hours.update', $field) }}" class="schedule-hours-form">
                    @csrf
                    @method('PUT')
                    <input type="hidden" name="date" value="{{ $selectedDate->format('Y-m-d') }}">

                    <div class="schedule-week-grid">
                        @foreach ($days as $day => $dayLabel)
                            @php
                                $storedHours = $hours->get($day, collect());
                                $isClosed = $storedHours->isNotEmpty() && $storedHours->every(fn ($hour) => $hour->is_closed);
                                $intervals = $storedHours->where('is_closed', false)->values();
                            @endphp
                            <section class="schedule-day-card">
                                <div class="schedule-day-card-heading">
                                    <h3>{{ $dayLabel }}</h3>
                                    <label class="schedule-closed-toggle">
                                        <input
                                            type="checkbox"
                                            name="days[{{ $day }}][is_closed]"
                                            value="1"
                                            class="operating-day-toggle"
                                            @checked($isClosed)
                                        >
                                        <span>Tutup</span>
                                    </label>
                                </div>
                                <div class="operating-hours-intervals" @if ($isClosed) hidden @endif>
                                    <div class="operating-interval-list" data-next-index="{{ $intervals->count() }}">
                                        @foreach ($intervals as $index => $interval)
                                            <div class="operating-interval-row">
                                                <label>
                                                    Buka
                                                    <input
                                                        type="time"
                                                        name="days[{{ $day }}][intervals][{{ $index }}][open_time]"
                                                        value="{{ substr($interval->open_time, 0, 5) }}"
                                                        required
                                                    >
                                                </label>
                                                <label>
                                                    Tutup
                                                    <input
                                                        type="time"
                                                        name="days[{{ $day }}][intervals][{{ $index }}][close_time]"
                                                        value="{{ substr($interval->close_time, 0, 5) }}"
                                                        required
                                                    >
                                                </label>
                                                <button class="text-action remove-operating-interval" type="button">Hapus</button>
                                            </div>
                                        @endforeach
                                    </div>
                                    <button class="button button-secondary add-operating-interval" type="button" data-day="{{ $day }}">Tambah interval</button>
                                </div>
                                @if ($storedHours->isEmpty())
                                    <p class="schedule-unconfigured-note">Belum diatur</p>
                                @endif
                            </section>
                        @endforeach
                    </div>

                    <div class="dashboard-form-action">
                        <button class="button button-primary" type="submit">Simpan jam operasional</button>
                    </div>
                </form>
            </section>
        @endif

        <section class="dashboard-panel">
            <div class="dashboard-panel-heading">
                <div>
                    <h2>Tambah penutupan atau maintenance</h2>
                    <p>Penutupan tanpa pilihan lapangan berlaku untuk seluruh lapangan. Maintenance wajib memilih minimal satu lapangan.</p>
                </div>
            </div>
            <form method="POST" action="{{ route('tenant.schedule.blocks.store') }}" class="schedule-block-form">
                @csrf
                <input type="hidden" name="selected_field_id" value="{{ $field?->id }}">
                <input type="hidden" name="date" value="{{ $selectedDate->format('Y-m-d') }}">
                <div class="dashboard-form-grid">
                    <label>
                        Jenis jadwal
                        <select name="type" required>
                            <option value="closure">Hari libur / penutupan</option>
                            <option value="maintenance">Maintenance</option>
                        </select>
                    </label>
                    <label>
                        Alasan
                        <input type="text" name="reason" maxlength="1000" required placeholder="Contoh: libur nasional atau perawatan lantai">
                    </label>
                    <label>
                        Tanggal mulai
                        <input type="date" name="start_date" value="{{ $selectedDate->format('Y-m-d') }}" required>
                    </label>
                    <label>
                        Tanggal selesai
                        <input type="date" name="end_date" value="{{ $selectedDate->format('Y-m-d') }}" required>
                    </label>
                    <label>
                        Jam mulai (opsional)
                        <input type="time" name="start_time">
                    </label>
                    <label>
                        Jam selesai (opsional)
                        <input type="time" name="end_time">
                    </label>
                </div>
                <div class="schedule-fields-control">
                    <label class="schedule-all-fields-toggle-label">
                        <input type="checkbox" name="apply_to_all_fields" value="1" class="schedule-all-fields-toggle">
                        <span>Terapkan ke seluruh lapangan (khusus penutupan)</span>
                    </label>
                    <div class="schedule-field-selection">
                        @foreach ($fields as $item)
                            <label class="schedule-field-checkbox">
                                <input type="checkbox" name="field_ids[]" value="{{ $item->id }}" @checked($field?->id === $item->id)>
                                <span>{{ $item->name }}</span>
                            </label>
                        @endforeach
                    </div>
                </div>
                <p class="muted schedule-form-help">Biarkan kedua jam kosong untuk menutup satu atau beberapa hari penuh. Untuk penutupan sebagian, isi kedua jam.</p>
                <button class="button button-primary" type="submit">Simpan jadwal khusus</button>
            </form>
        </section>

        <section class="dashboard-panel">
            <div class="dashboard-panel-heading">
                <div>
                    <h2>Daftar penutupan & maintenance</h2>
                    <p>Jadwal dibatasi ke tenant {{ $tenant->name }}. Penutupan tanpa lapangan berlaku untuk semua lapangan.</p>
                </div>
            </div>
            @if ($blocks->isEmpty())
                <div class="dashboard-empty-state"><strong>Belum ada jadwal khusus</strong><span>Penutupan dan maintenance yang dibuat akan muncul di sini.</span></div>
            @else
                <div class="schedule-block-list">
                    @foreach ($blocks as $block)
                        @php
                            $appliesToAll = $block->fields->isEmpty();
                            $allDay = $block->starts_at->format('H:i:s') === '00:00:00'
                                && $block->ends_at->format('H:i:s') === '23:59:59';
                        @endphp
                        <article class="schedule-block-card">
                            <div class="schedule-block-card-heading">
                                <div>
                                    <span class="status-badge {{ $block->type === \App\Models\ScheduleBlock::TYPE_MAINTENANCE ? 'status-pending' : 'status-neutral' }}">
                                        {{ $block->type === \App\Models\ScheduleBlock::TYPE_MAINTENANCE ? 'Maintenance' : 'Penutupan' }}
                                    </span>
                                    <h3>{{ $block->reason }}</h3>
                                    <p>
                                        {{ $block->starts_at->format('d/m/Y') }}–{{ $block->ends_at->format('d/m/Y') }}
                                        ·
                                        {{ $allDay ? 'Sehari penuh' : $block->starts_at->format('H:i').'–'.$block->ends_at->format('H:i') }}
                                    </p>
                                </div>
                                <div class="schedule-block-field-tags">
                                    @if ($appliesToAll)
                                        <span class="field-tag">Semua lapangan</span>
                                    @else
                                        @foreach ($block->fields as $affectedField)
                                            <span class="field-tag">{{ $affectedField->name }}</span>
                                        @endforeach
                                    @endif
                                </div>
                            </div>
                            <details class="schedule-block-edit">
                                <summary>Ubah jadwal</summary>
                                <form method="POST" action="{{ route('tenant.schedule.blocks.update', $block) }}" class="schedule-block-form">
                                    @csrf
                                    @method('PUT')
                                    <input type="hidden" name="selected_field_id" value="{{ $field?->id }}">
                                    <input type="hidden" name="date" value="{{ $selectedDate->format('Y-m-d') }}">
                                    <div class="dashboard-form-grid">
                                        <label>
                                            Jenis jadwal
                                            <select name="type" required>
                                                <option value="closure" @selected($block->type === 'closure')>Hari libur / penutupan</option>
                                                <option value="maintenance" @selected($block->type === 'maintenance')>Maintenance</option>
                                            </select>
                                        </label>
                                        <label>
                                            Alasan
                                            <input type="text" name="reason" value="{{ $block->reason }}" maxlength="1000" required>
                                        </label>
                                        <label>
                                            Tanggal mulai
                                            <input type="date" name="start_date" value="{{ $block->starts_at->format('Y-m-d') }}" required>
                                        </label>
                                        <label>
                                            Tanggal selesai
                                            <input type="date" name="end_date" value="{{ $block->ends_at->format('Y-m-d') }}" required>
                                        </label>
                                        <label>
                                            Jam mulai (opsional)
                                            <input type="time" name="start_time" value="{{ $allDay ? '' : $block->starts_at->format('H:i') }}">
                                        </label>
                                        <label>
                                            Jam selesai (opsional)
                                            <input type="time" name="end_time" value="{{ $allDay ? '' : $block->ends_at->format('H:i') }}">
                                        </label>
                                    </div>
                                    <div class="schedule-fields-control">
                                        <label class="schedule-all-fields-toggle-label">
                                            <input type="checkbox" name="apply_to_all_fields" value="1" class="schedule-all-fields-toggle" @checked($appliesToAll)>
                                            <span>Terapkan ke seluruh lapangan (khusus penutupan)</span>
                                        </label>
                                        <div class="schedule-field-selection" @if ($appliesToAll) hidden @endif>
                                            @foreach ($fields as $item)
                                                <label class="schedule-field-checkbox">
                                                    <input type="checkbox" name="field_ids[]" value="{{ $item->id }}" @checked($block->fields->contains('id', $item->id))>
                                                    <span>{{ $item->name }}</span>
                                                </label>
                                            @endforeach
                                        </div>
                                    </div>
                                    <p class="muted schedule-form-help">Untuk penutupan sebagian, isi jam mulai dan selesai. Maintenance selalu memerlukan lapangan terdampak.</p>
                                    <div class="schedule-block-actions">
                                        <button class="button button-primary" type="submit">Simpan perubahan</button>
                                    </div>
                                </form>
                                <form method="POST" action="{{ route('tenant.schedule.blocks.destroy', $block) }}" class="schedule-block-delete" onsubmit="return confirm('Hapus jadwal khusus ini?')">
                                    @csrf
                                    @method('DELETE')
                                    <input type="hidden" name="selected_field_id" value="{{ $field?->id }}">
                                    <input type="hidden" name="date" value="{{ $selectedDate->format('Y-m-d') }}">
                                    <button class="button button-danger" type="submit">Hapus jadwal</button>
                                </form>
                            </details>
                        </article>
                    @endforeach
                </div>
                <div class="pagination-wrap">{{ $blocks->links() }}</div>
            @endif
        </section>
    @endif

    <template id="operating-interval-template">
        <div class="operating-interval-row">
            <label>
                Buka
                <input type="time" name="days[__DAY__][intervals][__INDEX__][open_time]" value="08:00" required>
            </label>
            <label>
                Tutup
                <input type="time" name="days[__DAY__][intervals][__INDEX__][close_time]" value="12:00" required>
            </label>
            <button class="text-action remove-operating-interval" type="button">Hapus</button>
        </div>
    </template>
@endsection
