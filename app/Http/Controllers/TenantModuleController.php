<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\View\View;

class TenantModuleController extends Controller
{
    private const MODULES = [
        'fields' => 'Manajemen Lapangan',
        'prices' => 'Harga Sewa',
        'reservations' => 'Data Reservasi',
        'customers' => 'Data Pelanggan',
        'payments' => 'Pembayaran',
        'reports' => 'Laporan',
    ];

    public function show(Request $request, string $module): View
    {
        abort_unless(isset(self::MODULES[$module]), 404);

        return view('dashboards.tenant-placeholder', [
            'module' => self::MODULES[$module],
            'notificationCount' => $request->user()->unreadNotifications()->count(),
        ]);
    }
}
