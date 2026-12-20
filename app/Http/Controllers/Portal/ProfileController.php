<?php

namespace App\Http\Controllers\Portal;

use App\Http\Controllers\Controller;
use App\Models\Pilgrim;
use Illuminate\Http\Request;

class ProfileController extends Controller
{
    public function show(Request $request)
    {
        $pilgrim = Pilgrim::findOrFail($request->session()->get('portal_pilgrim_id'));

        return view('portal.profile', compact('pilgrim'));
    }

    public function update(Request $request)
    {
        $pilgrim = Pilgrim::findOrFail($request->session()->get('portal_pilgrim_id'));

        $validated = $request->validate([
            'phone' => 'required|string|max:20',
            'email' => 'nullable|email|max:255',
            'address' => 'nullable|string|max:500',
            'city' => 'nullable|string|max:100',
            'province' => 'nullable|string|max:100',
            'postal_code' => 'nullable|string|max:10',
            'emergency_name' => 'nullable|string|max:255',
            'emergency_relation' => 'nullable|string|max:50',
            'emergency_phone' => 'nullable|string|max:20',
        ]);

        // Data identitas (NIK, paspor, nama) tidak boleh diubah sendiri dari portal.
        $pilgrim->update($validated);

        return back()->with('success', 'Profil berhasil diperbarui.');
    }
}
