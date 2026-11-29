<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Booking;
use Illuminate\Http\Request;

class QueueController extends Controller
{
    public function live()
    {
        $bookings = Booking::with('user')
            ->whereDate('created_at', today())
            ->orderBy('scheduled_time')
            ->orderBy('created_at')
            ->get();

        return response()->json($bookings);
    }

    public function callNext()
    {
        $next = Booking::where('status', 'menunggu')
            ->whereDate('created_at', today())
            ->orderBy('scheduled_time')
            ->orderBy('created_at')
            ->first();

        if (! $next) {
            return response()->json(['message' => 'Tidak ada antrean menunggu'], 404);
        }

        $next->update(['status' => 'dipanggil']);

        return response()->json([
            'called' => $next->queue_number,
            'booking' => $next->load('user'),
        ]);
    }

    public function skip(Request $request, Booking $booking)
    {
        abort_unless(in_array($booking->status, ['menunggu', 'dipanggil']), 422, 'Antrean ini tidak dapat dilewati.');

        $validated = $request->validate([
            'reason' => 'required|string|max:500',
        ]);

        $booking->update([
            'status' => 'dilewati',
            'skip_reason' => $validated['reason'],
        ]);

        return response()->json($booking);
    }

    public function stats()
    {
        $today = Booking::whereDate('created_at', today());

        $pendapatan = (clone $today)->where('status', 'selesai')->get()
            ->sum(fn (Booking $booking) => $booking->service_price);

        return response()->json([
            'total' => (clone $today)->count(),
            'menunggu' => (clone $today)->where('status', 'menunggu')->count(),
            'proses' => (clone $today)->where('status', 'proses')->count(),
            'selesai' => (clone $today)->where('status', 'selesai')->count(),
            'pendapatan' => $pendapatan,
        ]);
    }

    public function checkIn(Request $request)
    {
        $validated = $request->validate([
            'queue_number' => 'required|string',
        ]);

        $queryVal = trim($validated['queue_number']);

        $booking = Booking::with('user')
            ->where(function ($q) use ($queryVal) {
                $q->where('queue_number', strtoupper($queryVal))
                  ->orWhere('queue_number', $queryVal)
                  ->orWhere('qr_token', $queryVal)
                  ->orWhere('qr_token_hash', hash('sha256', $queryVal));
            })
            ->latest()
            ->first();

        if (! $booking) {
            return response()->json([
                'message' => "Nomor antrean atau kode '{$queryVal}' tidak ditemukan.",
            ], 404);
        }

        if (! $booking->barcode_active || $booking->payment_status !== 'paid') {
            return response()->json([
                'message' => "Scan Gagal: Bukti pembayaran untuk antrean {$booking->queue_number} belum disetujui / tidak valid oleh admin! Barcode tidak dapat masuk ke antrean cuci.",
                'booking' => $booking,
            ], 422);
        }

        if (in_array($booking->status, ['menunggu', 'dipanggil'])) {
            $booking->update([
                'status' => 'proses',
                'washer_name' => $request->user()?->name ?? 'Admin MotoWash',
                'started_at' => now(),
            ]);
            $msg = "Antrean {$booking->queue_number} ({$booking->bike_model}) berhasil diverifikasi! Kendaraan langsung masuk ke antrean pencucian (Sedang Dicuci).";
        } elseif ($booking->status === 'proses') {
            $msg = "Antrean {$booking->queue_number} saat ini sudah dalam proses pencucian.";
        } else {
            $msg = "Antrean {$booking->queue_number} berstatus {$booking->status}.";
        }

        return response()->json([
            'message' => $msg,
            'booking' => $booking->fresh(['user']),
        ]);
    }
}
