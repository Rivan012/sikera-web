<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\EmergencyHotline;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class HotlineController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $categoryFilter = trim((string) $request->query('category', 'all'));

        $query = EmergencyHotline::query()->orderBy('id');
        if ($categoryFilter !== '' && $categoryFilter !== 'all') {
            $query->where('category', $categoryFilter);
        }

        $hotlines = $query->get()->map(fn (EmergencyHotline $hotline): array => [
            'id' => $hotline->id,
            'name' => $hotline->name,
            'category' => $hotline->category,
            'phone_display' => $hotline->isVerifiedPhone() ? $hotline->phone_number : null,
            'tel_href' => $hotline->telHref(),
            'is_verified_phone' => $hotline->isVerifiedPhone(),
            'whatsapp_display' => $hotline->isVerifiedWhatsapp() ? $hotline->whatsapp_number : null,
            'whatsapp_href' => $hotline->whatsappHref(),
            'is_verified_whatsapp' => $hotline->isVerifiedWhatsapp(),
            'address' => $hotline->address,
            'operating_hours' => $hotline->operating_hours,
            'description' => $hotline->description,
        ])->values();

        return response()->json([
            'success' => true,
            'message' => 'Direktori layanan berhasil dimuat.',
            'data' => [
                'hotlines' => $hotlines,
            ],
        ]);
    }
}
