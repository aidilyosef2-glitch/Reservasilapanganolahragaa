<?php

namespace App\Http\Controllers;

use App\Services\CustomerReservationService;
use App\Services\ReservationPaymentService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class CustomerPaymentController extends Controller
{
    public function index(Request $request, ReservationPaymentService $payments): View
    {
        return view('customer.payments.index', [
            'payments' => $payments->customerPayments($request->user()),
        ]);
    }

    public function invoice(
        Request $request,
        int $reservation,
        CustomerReservationService $reservations,
        ReservationPaymentService $payments,
    ): View {
        $record = $reservations->findForCustomer($request->user(), $reservation);

        return view('customer.payments.invoice', [
            ...$payments->invoiceForCustomer($request->user(), $reservation),
            'details' => $record->details,
        ]);
    }

    public function submit(
        Request $request,
        int $reservation,
        ReservationPaymentService $payments,
    ): RedirectResponse {
        $validated = $request->validate([
            'payment_method_id' => ['required', 'integer', 'min:1'],
            'reference' => ['nullable', 'string', 'max:120'],
            'proof' => [
                'nullable',
                'file',
                'mimes:jpg,jpeg,png,pdf',
                'mimetypes:image/jpeg,image/png,application/pdf',
                'max:5120',
            ],
        ]);

        $payment = $payments->submit(
            $request->user(),
            $reservation,
            (int) $validated['payment_method_id'],
            $validated['proof'] ?? null,
            $validated['reference'] ?? null,
            $request->ip(),
        );
        $message = $payment->status === 'cash_due'
            ? 'Pilihan tunai tercatat. Pembayaran masih menunggu pencatatan petugas dan belum dianggap lunas.'
            : 'Bukti pembayaran berhasil dikirim dan sedang menunggu verifikasi.';

        return redirect()
            ->route('customer.payments.invoice', $reservation)
            ->with('status', $message);
    }

    public function show(
        Request $request,
        int $payment,
        ReservationPaymentService $payments,
    ): View {
        return view('customer.payments.show', [
            'payment' => $payments->customerPayment($request->user(), $payment),
        ]);
    }

    public function proof(
        Request $request,
        int $payment,
        ReservationPaymentService $payments,
    ): StreamedResponse {
        $record = $payments->customerProof($request->user(), $payment);
        abort_unless($record->proof_path, 404);

        return $this->privateFile($record->proof_path);
    }

    public function qris(
        Request $request,
        int $paymentMethod,
        ReservationPaymentService $payments,
    ): StreamedResponse {
        $method = $payments->customerQris($request->user(), $paymentMethod);
        abort_unless($method->qris_image_path, 404);

        return $this->privateFile($method->qris_image_path);
    }

    private function privateFile(string $path): StreamedResponse
    {
        $disk = Storage::disk('local');
        abort_unless($disk->exists($path), 404);
        $stream = $disk->readStream($path);
        abort_unless(is_resource($stream), 404);
        $mime = $disk->mimeType($path) ?: 'application/octet-stream';

        return response()->stream(function () use ($stream): void {
            fpassthru($stream);
            fclose($stream);
        }, 200, [
            'Content-Type' => $mime,
            'Content-Disposition' => 'inline; filename="'.basename($path).'"',
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, no-store',
        ]);
    }
}
