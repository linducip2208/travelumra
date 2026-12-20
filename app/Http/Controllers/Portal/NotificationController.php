<?php

namespace App\Http\Controllers\Portal;

use App\Http\Controllers\Controller;
use App\Models\Pilgrim;
use App\Services\PilgrimNotificationService;
use Illuminate\Http\Request;

class NotificationController extends Controller
{
    public function index(Request $request, PilgrimNotificationService $service)
    {
        $pilgrim = Pilgrim::findOrFail($request->session()->get('portal_pilgrim_id'));

        return view('portal.notifications', [
            'notifications' => $service->forPilgrim($pilgrim),
        ]);
    }
}
