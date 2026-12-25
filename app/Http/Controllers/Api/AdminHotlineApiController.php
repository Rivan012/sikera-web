<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\StoreAdminHotlineRequest;
use App\Http\Requests\UpdateAdminHotlineRequest;
use App\Models\EmergencyHotline;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class AdminHotlineApiController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $categoryFilter = trim((string) $request->query('category', 'all'));
        $searchQuery = trim((string) $request->query('q', ''));

        $allHotlines = EmergencyHotline::query()->orderBy('id')->get();
        $categories = $allHotlines->pluck('category')->filter()->unique()->values()->all();

        $query = EmergencyHotline::query()->orderBy('id');

        if ($categoryFilter !== '' && $categoryFilter !== 'all') {
            $query->where('category', $categoryFilter);
        }

        if ($searchQuery !== '') {
            $query->where(function ($builder) use ($searchQuery): void {
                $builder->where('name', 'like', "%{$searchQuery}%")
                    ->orWhere('category', 'like', "%{$searchQuery}%")
                    ->orWhere('phone_number', 'like', "%{$searchQuery}%")
                    ->orWhere('whatsapp_number', 'like', "%{$searchQuery}%")
                    ->orWhere('address', 'like', "%{$searchQuery}%")
                    ->orWhere('description', 'like', "%{$searchQuery}%");
            });
        }

        $hotlines = $query->get()->map(
            fn (EmergencyHotline $hotline): array => $this->formatHotline($hotline)
        )->values();

        return response()->json([
            'success' => true,
            'message' => 'Daftar direktori layanan berhasil dimuat.',
            'data' => [
                'hotlines' => $hotlines,
                'categories' => $categories,
                'filters' => [
                    'category' => $categoryFilter !== '' ? $categoryFilter : 'all',
                    'q' => $searchQuery !== '' ? $searchQuery : null,
                ],
                'summary' => [
                    'total_hotlines' => $allHotlines->count(),
                    'verified_phone_count' => $allHotlines->filter(fn (EmergencyHotline $h): bool => $h->isVerifiedPhone())->count(),
                    'verified_whatsapp_count' => $allHotlines->filter(fn (EmergencyHotline $h): bool => $h->isVerifiedWhatsapp())->count(),
                ],
            ],
        ]);
    }

    public function show(EmergencyHotline $hotline): JsonResponse
    {
        return response()->json([
            'success' => true,
            'message' => 'Detail layanan berhasil dimuat.',
            'data' => [
                'hotline' => $this->formatHotline($hotline),
            ],
        ]);
    }

    public function store(StoreAdminHotlineRequest $request): JsonResponse
    {
        $validated = $request->validated();

        $hotline = EmergencyHotline::create([
            'name' => trim($validated['name']),
            'category' => trim($validated['category']),
            'phone_number' => trim($validated['phone_number']),
            'whatsapp_number' => filled($validated['whatsapp_number'] ?? null) ? trim((string) $validated['whatsapp_number']) : null,
            'address' => filled($validated['address'] ?? null) ? trim((string) $validated['address']) : null,
            'operating_hours' => filled($validated['operating_hours'] ?? null) ? trim((string) $validated['operating_hours']) : '24 Jam',
            'description' => filled($validated['description'] ?? null) ? trim((string) $validated['description']) : null,
        ]);

        return response()->json([
            'success' => true,
            'message' => "Layanan \"{$hotline->name}\" berhasil ditambahkan.",
            'data' => [
                'hotline' => $this->formatHotline($hotline),
            ],
        ], 201);
    }

    public function update(UpdateAdminHotlineRequest $request, EmergencyHotline $hotline): JsonResponse
    {
        $validated = $request->validated();

        foreach (['name', 'category', 'phone_number'] as $requiredField) {
            if (array_key_exists($requiredField, $validated)) {
                $hotline->{$requiredField} = trim((string) $validated[$requiredField]);
            }
        }

        foreach (['whatsapp_number', 'address', 'description'] as $nullableField) {
            if (array_key_exists($nullableField, $validated)) {
                $hotline->{$nullableField} = filled($validated[$nullableField]) ? trim((string) $validated[$nullableField]) : null;
            }
        }

        if (array_key_exists('operating_hours', $validated)) {
            $hotline->operating_hours = filled($validated['operating_hours']) ? trim((string) $validated['operating_hours']) : '24 Jam';
        }

        $hotline->save();

        return response()->json([
            'success' => true,
            'message' => "Layanan \"{$hotline->name}\" berhasil diperbarui.",
            'data' => [
                'hotline' => $this->formatHotline($hotline->fresh()),
            ],
        ]);
    }

    public function destroy(EmergencyHotline $hotline): JsonResponse
    {
        $name = $hotline->name;
        $hotline->delete();

        return response()->json([
            'success' => true,
            'message' => "Layanan \"{$name}\" berhasil dihapus.",
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function formatHotline(EmergencyHotline $hotline): array
    {
        return [
            'id' => $hotline->id,
            'name' => $hotline->name,
            'category' => $hotline->category,
            'phone_number' => $hotline->phone_number,
            'whatsapp_number' => $hotline->whatsapp_number,
            'address' => $hotline->address,
            'operating_hours' => $hotline->operating_hours,
            'description' => $hotline->description,
            'is_verified_phone' => $hotline->isVerifiedPhone(),
            'tel_href' => $hotline->telHref(),
            'is_verified_whatsapp' => $hotline->isVerifiedWhatsapp(),
            'whatsapp_href' => $hotline->whatsappHref(),
            'created_at' => $hotline->created_at?->toIso8601String(),
            'updated_at' => $hotline->updated_at?->toIso8601String(),
        ];
    }
}
