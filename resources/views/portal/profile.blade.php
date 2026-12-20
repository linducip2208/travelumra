@extends('portal.layout')

@section('title', 'Profil Saya')
@section('content')

<div class="mb-6">
    <h1 class="text-2xl font-bold text-gray-900">Profil Saya</h1>
    <p class="text-gray-500 mt-1">Perbarui kontak & alamat Anda. Perubahan data identitas (NIK/paspor) harus melalui admin.</p>
</div>

@if (session('success'))
    <div class="mb-6 p-4 bg-green-50 border border-green-200 rounded-xl text-sm text-green-700">{{ session('success') }}</div>
@endif

@if ($errors->any())
    <div class="mb-6 p-4 bg-red-50 border border-red-200 rounded-xl text-sm text-red-700">
        <ul class="list-disc pl-5 space-y-1">
            @foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach
        </ul>
    </div>
@endif

<div class="bg-white rounded-2xl shadow-sm border border-gray-100 p-6">
    <div class="grid grid-cols-1 sm:grid-cols-2 gap-4 mb-6 text-sm">
        <div><span class="text-gray-500">No. Registrasi</span><div class="font-mono font-semibold">{{ $pilgrim->registration_number }}</div></div>
        <div><span class="text-gray-500">Nama Lengkap</span><div class="font-semibold">{{ $pilgrim->full_name }}</div></div>
    </div>

    <form action="{{ route('portal.profile.update') }}" method="POST" class="grid grid-cols-1 sm:grid-cols-2 gap-4">
        @csrf @method('PUT')

        <div>
            <label for="phone" class="block text-sm font-medium text-gray-700 mb-1">No. Telepon / WA *</label>
            <input id="phone" type="text" name="phone" required value="{{ old('phone', $pilgrim->phone) }}" class="w-full px-3.5 py-2.5 border border-gray-300 rounded-xl text-sm focus:ring-2 focus:ring-primary-200 focus:border-primary-500 outline-none">
        </div>
        <div>
            <label for="email" class="block text-sm font-medium text-gray-700 mb-1">Email</label>
            <input id="email" type="email" name="email" value="{{ old('email', $pilgrim->email) }}" class="w-full px-3.5 py-2.5 border border-gray-300 rounded-xl text-sm focus:ring-2 focus:ring-primary-200 focus:border-primary-500 outline-none">
        </div>
        <div class="sm:col-span-2">
            <label for="address" class="block text-sm font-medium text-gray-700 mb-1">Alamat</label>
            <textarea id="address" name="address" rows="2" class="w-full px-3.5 py-2.5 border border-gray-300 rounded-xl text-sm focus:ring-2 focus:ring-primary-200 focus:border-primary-500 outline-none">{{ old('address', $pilgrim->address) }}</textarea>
        </div>
        <div>
            <label for="city" class="block text-sm font-medium text-gray-700 mb-1">Kota</label>
            <input id="city" type="text" name="city" value="{{ old('city', $pilgrim->city) }}" class="w-full px-3.5 py-2.5 border border-gray-300 rounded-xl text-sm">
        </div>
        <div>
            <label for="province" class="block text-sm font-medium text-gray-700 mb-1">Provinsi</label>
            <input id="province" type="text" name="province" value="{{ old('province', $pilgrim->province) }}" class="w-full px-3.5 py-2.5 border border-gray-300 rounded-xl text-sm">
        </div>
        <div>
            <label for="postal_code" class="block text-sm font-medium text-gray-700 mb-1">Kode Pos</label>
            <input id="postal_code" type="text" name="postal_code" value="{{ old('postal_code', $pilgrim->postal_code) }}" class="w-full px-3.5 py-2.5 border border-gray-300 rounded-xl text-sm">
        </div>
        <div>
            <label for="emergency_name" class="block text-sm font-medium text-gray-700 mb-1">Kontak Darurat - Nama</label>
            <input id="emergency_name" type="text" name="emergency_name" value="{{ old('emergency_name', $pilgrim->emergency_name) }}" class="w-full px-3.5 py-2.5 border border-gray-300 rounded-xl text-sm">
        </div>
        <div>
            <label for="emergency_relation" class="block text-sm font-medium text-gray-700 mb-1">Hubungan</label>
            <input id="emergency_relation" type="text" name="emergency_relation" value="{{ old('emergency_relation', $pilgrim->emergency_relation) }}" class="w-full px-3.5 py-2.5 border border-gray-300 rounded-xl text-sm">
        </div>
        <div>
            <label for="emergency_phone" class="block text-sm font-medium text-gray-700 mb-1">Kontak Darurat - Telepon</label>
            <input id="emergency_phone" type="text" name="emergency_phone" value="{{ old('emergency_phone', $pilgrim->emergency_phone) }}" class="w-full px-3.5 py-2.5 border border-gray-300 rounded-xl text-sm">
        </div>

        <div class="sm:col-span-2 flex justify-end">
            <button type="submit" class="px-5 py-2.5 bg-primary-600 text-white text-sm font-semibold rounded-xl hover:bg-primary-700 transition">Simpan Perubahan</button>
        </div>
    </form>
</div>

@endsection
