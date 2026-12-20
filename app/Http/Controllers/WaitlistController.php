<?php

namespace App\Http\Controllers;

use App\Models\BookingWaitlist;
use App\Models\Package;
use Illuminate\Http\Request;

class WaitlistController extends Controller
{
    public function store(Request $request, string $slug)
    {
        $package = Package::where('slug', $slug)->where('is_active', true)->firstOrFail();

        $validated = $request->validate([
            'name' => 'required|string|max:100',
            'phone' => 'required|string|max:30',
            'email' => 'nullable|email|max:150',
            'notes' => 'nullable|string|max:1000',
        ]);

        BookingWaitlist::firstOrCreate(
            [
                'package_id' => $package->id,
                'phone' => $validated['phone'],
            ],
            [
                'name' => $validated['name'],
                'email' => $validated['email'] ?? null,
                'notes' => $validated['notes'] ?? null,
                'status' => 'waiting',
            ]
        );

        return back()->with('success', 'Terima kasih! Anda sudah masuk daftar tunggu. Tim kami akan menghubungi Anda saat kuota tersedia.');
    }
}
