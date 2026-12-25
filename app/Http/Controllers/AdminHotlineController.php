<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreAdminHotlineRequest;
use App\Http\Requests\UpdateAdminHotlineRequest;
use App\Models\EmergencyHotline;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Inertia\Inertia;
use Inertia\Response;

class AdminHotlineController extends Controller
{
    private function authorizeAdmin(): void
    {
        if (! Auth::check() || ! Auth::user()->isAdmin()) {
            abort(403, 'Anda tidak memiliki hak akses ke halaman pengelolaan direktori layanan.');
        }
    }

    public function index(Request $request): Response
    {
        $this->authorizeAdmin();

        $categoryFilter = trim((string) $request->query('category', 'all'));
        $searchQuery = trim((string) $request->query('q', ''));

        $allHotlines = EmergencyHotline::query()->orderBy('id')->get();
        $categories = $allHotlines->pluck('category')->filter()->unique()->values()->all();
        $totalHotlines = $allHotlines->count();
        $verifiedPhoneCount = $allHotlines->filter(fn (EmergencyHotline $h): bool => $h->isVerifiedPhone())->count();
        $verifiedWhatsappCount = $allHotlines->filter(fn (EmergencyHotline $h): bool => $h->isVerifiedWhatsapp())->count();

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

        $hotlines = $query->get()->map(fn (EmergencyHotline $hotline): array => [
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
        ])->values()->all();

        return Inertia::render('Admin/Hotlines/Index', [
            'hotlines' => $hotlines,
            'categories' => $categories,
            'categoryFilter' => $categoryFilter !== '' ? $categoryFilter : 'all',
            'searchQuery' => $searchQuery,
            'totalHotlines' => $totalHotlines,
            'verifiedPhoneCount' => $verifiedPhoneCount,
            'verifiedWhatsappCount' => $verifiedWhatsappCount,
        ]);
    }

    public function store(StoreAdminHotlineRequest $request): RedirectResponse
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

        return redirect()->route('admin.hotlines.index')
            ->with('success', "Layanan \"{$hotline->name}\" berhasil ditambahkan ke Direktori Layanan.");
    }

    public function update(UpdateAdminHotlineRequest $request, EmergencyHotline $hotline): RedirectResponse
    {
        $validated = $request->validated();

        $hotline->update([
            'name' => trim($validated['name']),
            'category' => trim($validated['category']),
            'phone_number' => trim($validated['phone_number']),
            'whatsapp_number' => filled($validated['whatsapp_number'] ?? null) ? trim((string) $validated['whatsapp_number']) : null,
            'address' => filled($validated['address'] ?? null) ? trim((string) $validated['address']) : null,
            'operating_hours' => filled($validated['operating_hours'] ?? null) ? trim((string) $validated['operating_hours']) : '24 Jam',
            'description' => filled($validated['description'] ?? null) ? trim((string) $validated['description']) : null,
        ]);

        return redirect()->route('admin.hotlines.index')
            ->with('success', "Layanan \"{$hotline->name}\" berhasil diperbarui.");
    }

    public function destroy(EmergencyHotline $hotline): RedirectResponse
    {
        $this->authorizeAdmin();

        $name = $hotline->name;
        $hotline->delete();

        return redirect()->route('admin.hotlines.index')
            ->with('success', "Layanan \"{$name}\" berhasil dihapus dari Direktori Layanan.");
    }
}
