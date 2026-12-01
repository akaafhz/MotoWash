<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Booking;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class BookingController extends Controller
{
    public function index(Request $request)
    {
        $query = Booking::with('user')->latest();

        if ($request->user()->role === 'customer') {
            $query->where('user_id', $request->user()->id);
        }

        return response()->json($query->get());
    }

    public function store(Request $request)
    {
        $validated = $request->validate([
            'vehicle_type' => 'nullable|in:motor,mobil',
            'bike_model' => 'required|string|max:255',
            'plat_nomor' => 'required|string|max:20',
            'scheduled_time' => ['required', 'string', 'in:08:00,08:30,09:00,09:30,10:00,10:30,11:00,11:30,12:00,13:00,13:30,14:00,14:30,15:00,15:30,16:00,16:30,17:00'],
            'service_type' => 'required|in:Cuci Biasa,Steam,Detailing,Cuci Motor,Service Motor',
            'location' => 'nullable|string',
            'notes' => 'nullable|string|max:500',
        ]);

        $prices = [
            'motor' => [
                'Cuci Biasa' => 15000,
                'Steam' => 25000,
                'Detailing' => 50000,
            ],
            'mobil' => [
                'Cuci Biasa' => 40000,
                'Steam' => 60000,
                'Detailing' => 120000,
            ],
        ];

        $vType = $validated['vehicle_type'] ?? 'motor';
        $rawService = $validated['service_type'];
        $sType = ($rawService === 'Cuci Motor' || $rawService === 'Service Motor') ? 'Cuci Biasa' : $rawService;
        $amount = $prices[$vType][$sType] ?? 15000;

        $existingNumbers = Booking::where('queue_number', 'like', 'C-%')
            ->pluck('queue_number')
            ->map(fn ($q) => (int) substr($q, 2))
            ->filter(fn ($n) => $n > 0);

        $nextNum = $existingNumbers->isNotEmpty() ? ($existingNumbers->max() + 1) : 1;

        do {
            $queueCode = 'C-'.str_pad((string) $nextNum, 2, '0', STR_PAD_LEFT);
            $nextNum++;
        } while (Booking::where('queue_number', $queueCode)->exists());

        $tokenData = Booking::generateUniqueToken();

        $booking = Booking::create([
            ...$validated,
            'vehicle_type' => $vType,
            'service_type' => $sType,
            'user_id' => $request->user()->id,
            'location' => $validated['location'] ?? 'MotoWash Station',
            'queue_number' => $queueCode,
            'qr_token' => $tokenData['token'],
            'qr_token_hash' => $tokenData['hash'],
            'qr_token_expires_at' => now()->addDay(),
            'status' => 'menunggu',
            'payment_status' => 'unpaid',
            'payment_amount' => $amount,
            'barcode_active' => false,
        ]);

        return response()->json($booking->load('user'), 201);
    }

    public function show(Request $request, Booking $booking)
    {
        $this->authorizeBookingAccess($request, $booking);

        return response()->json($booking->load('user'));
    }

    public function update(Request $request, Booking $booking)
    {
        $this->authorizeBookingAccess($request, $booking);

        $validated = $request->validate([
            'scheduled_time' => ['sometimes', 'required', 'string', 'in:08:00,08:30,09:00,09:30,10:00,10:30,11:00,11:30,12:00,13:00,13:30,14:00,14:30,15:00,15:30,16:00,16:30,17:00'],
            'service_type' => ['sometimes', 'required', 'in:Cuci Biasa,Steam,Detailing'],
            'notes' => 'sometimes|nullable|string|max:500',
        ]);

        $booking->update($validated);

        return response()->json($booking);
    }

    public function destroy(Request $request, Booking $booking)
    {
        $this->authorizeBookingAccess($request, $booking);

        $booking->delete();

        return response()->json(null, 204);
    }

    public function startWash(Request $request, Booking $booking)
    {
        $booking->update([
            'status' => 'proses',
            'washer_name' => $request->user()->name,
            'started_at' => now(),
        ]);

        return response()->json($booking);
    }

    public function finishWash(Booking $booking)
    {
        $booking->update([
            'status' => 'selesai',
            'finished_at' => now(),
        ]);

        return response()->json($booking);
    }

    public function completeWash(Request $request, Booking $booking)
    {
        $booking->update([
            'status' => 'selesai',
            'finished_at' => now(),
        ]);

        return response()->json([
            'message' => "Pencucian antrean {$booking->queue_number} berhasil diselesaikan!",
            'booking' => $booking->fresh(['user']),
        ]);
    }

    public function uploadProof(Request $request, Booking $booking)
    {
        $this->authorizeBookingAccess($request, $booking);

        $request->validate([
            'proof' => 'required',
        ]);

        $proofUrl = null;

        if ($request->hasFile('proof')) {
            $file = $request->file('proof');
            $path = $file->store('proofs', 'public');
            $proofUrl = '/storage/'.$path;
        } elseif (is_string($request->input('proof'))) {
            $data = $request->input('proof');
            if (str_starts_with($data, 'data:image')) {
                // Base64 image
                $parts = explode(',', $data);
                $imageData = base64_decode($parts[1] ?? '');
                $fileName = 'proofs/proof_'.time().'_'.Str::random(10).'.png';
                Storage::disk('public')->put($fileName, $imageData);
                $proofUrl = '/storage/'.$fileName;
            } else {
                $proofUrl = $data;
            }
        }

        $booking->update([
            'payment_proof' => $proofUrl,
            'payment_method' => 'qris',
            'payment_status' => 'pending_verification',
            'payment_rejection_reason' => null,
            'barcode_active' => false,
        ]);

        return response()->json([
            'message' => 'Bukti pembayaran berhasil diupload. Menunggu verifikasi admin.',
            'booking' => $booking->fresh(['user']),
        ]);
    }

    public function verifyPayment(Request $request, Booking $booking)
    {
        $validated = $request->validate([
            'is_valid' => 'required|boolean',
            'rejection_reason' => 'nullable|string|max:255',
        ]);

        if ($validated['is_valid']) {
            $booking->update([
                'payment_status' => 'paid',
                'barcode_active' => true,
                'paid_at' => now(),
                'payment_rejection_reason' => null,
            ]);
            $msg = "Pembayaran antrean {$booking->queue_number} diverifikasi valid! Barcode antrean telah aktif.";
        } else {
            $booking->update([
                'payment_status' => 'rejected',
                'barcode_active' => false,
                'payment_rejection_reason' => $validated['rejection_reason'] ?? 'Bukti pembayaran tidak sesuai atau tidak valid.',
            ]);
            $msg = "Pembayaran antrean {$booking->queue_number} ditolak. Barcode tidak valid.";
        }

        return response()->json([
            'message' => $msg,
            'booking' => $booking->fresh(['user']),
        ]);
    }

    public function pay(Request $request, Booking $booking)
    {
        $this->authorizeBookingAccess($request, $booking);

        $validated = $request->validate([
            'payment_method' => 'required|in:qris,cash',
        ]);

        $amount = $booking->service_price;

        $updateData = [
            'payment_method' => $validated['payment_method'],
            'payment_amount' => $amount,
        ];

        if ($validated['payment_method'] === 'qris') {
            $updateData['payment_status'] = 'pending_verification';
            $updateData['barcode_active'] = false;
        } else {
            $updateData['payment_status'] = 'unpaid';
            $updateData['barcode_active'] = false;
        }

        $booking->update($updateData);

        return response()->json($booking->fresh(['user']));
    }

    public function confirmPayment(Request $request, Booking $booking)
    {
        $booking->update([
            'payment_method' => 'cash',
            'payment_status' => 'paid',
            'barcode_active' => true,
            'paid_at' => now(),
            'payment_rejection_reason' => null,
        ]);

        return response()->json($booking->fresh(['user']));
    }

    private function authorizeBookingAccess(Request $request, Booking $booking): void
    {
        abort_unless(
            $request->user()->role !== 'customer' || $booking->user_id === $request->user()->id,
            403,
            'Anda tidak memiliki akses ke booking ini.'
        );
    }
}
