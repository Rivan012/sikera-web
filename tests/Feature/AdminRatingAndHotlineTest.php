<?php

namespace Tests\Feature;

use App\Models\EmergencyHotline;
use App\Models\Rating;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\TestCase;

class AdminRatingAndHotlineTest extends TestCase
{
    use RefreshDatabase;

    #[TestWith(['GET', '/api/v1/admin/ratings'])]
    #[TestWith(['GET', '/api/v1/admin/hotlines'])]
    public function test_returns_401_for_unauthenticated_and_403_for_non_admin_on_rating_and_hotline_apis(
        string $method,
        string $uri,
    ): void {
        $student = User::factory()->create(['role' => 'mahasiswa', 'is_biodata_filled' => true]);

        $this->json($method, $uri)->assertUnauthorized();

        $this->withToken($student->createToken('student')->plainTextToken)
            ->json($method, $uri)
            ->assertForbidden();
    }

    public function test_non_admin_cannot_access_web_rating_and_hotline_admin_pages(): void
    {
        $student = User::factory()->create(['role' => 'mahasiswa', 'is_biodata_filled' => true]);

        $this->actingAs($student)->get(route('admin.ratings.index'))->assertForbidden();
        $this->actingAs($student)->get(route('admin.hotlines.index'))->assertForbidden();
    }

    public function test_admin_can_view_filter_update_and_delete_ratings_via_web(): void
    {
        $admin = User::factory()->create(['role' => 'admin', 'is_biodata_filled' => true]);
        $studentA = User::factory()->create(['name' => 'Alya Safitri', 'role' => 'mahasiswa', 'nim' => 'A1A026001']);
        $studentB = User::factory()->create(['name' => 'Bima Pratama', 'role' => 'mahasiswa', 'nim' => 'A1A026002']);

        $ratingA = Rating::create(['user_id' => $studentA->id, 'rating' => 5]);
        Rating::create(['user_id' => $studentB->id, 'rating' => 3]);

        $this->actingAs($admin)
            ->get(route('admin.ratings.index', ['rating' => '5', 'q' => 'Alya']))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Admin/Ratings/Index')
                ->where('totalRatings', 2)
                ->where('averageRating', 4)
                ->where('ratingFilter', '5')
                ->has('ratings.data', 1)
                ->where('ratings.data.0.user.name', 'Alya Safitri')
            );

        $this->actingAs($admin)
            ->put(route('admin.ratings.update', $ratingA), ['rating' => 4])
            ->assertRedirect(route('admin.ratings.index'))
            ->assertSessionHas('success');

        $this->assertDatabaseHas('ratings', ['id' => $ratingA->id, 'rating' => 4]);

        $this->actingAs($admin)
            ->delete(route('admin.ratings.destroy', $ratingA))
            ->assertRedirect(route('admin.ratings.index'))
            ->assertSessionHas('success');

        $this->assertModelMissing($ratingA);
    }

    public function test_admin_can_crud_ratings_via_rest_api(): void
    {
        $admin = User::factory()->create(['role' => 'admin', 'is_biodata_filled' => true]);
        $student = User::factory()->create(['name' => 'Citra Dewi', 'role' => 'mahasiswa', 'nim' => 'G1A026050']);
        $token = $admin->createToken('admin')->plainTextToken;

        $this->withToken($token)
            ->postJson('/api/v1/admin/ratings', ['user_id' => $student->id, 'rating' => 6])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('rating');

        $createResponse = $this->withToken($token)
            ->postJson('/api/v1/admin/ratings', ['user_id' => $student->id, 'rating' => 5]);

        $createResponse->assertCreated()
            ->assertJsonPath('data.rating.rating', 5)
            ->assertJsonPath('data.rating.user.name', 'Citra Dewi');

        $ratingId = (int) $createResponse->json('data.rating.id');

        $this->withToken($token)
            ->getJson('/api/v1/admin/ratings?rating=5&q=Citra')
            ->assertOk()
            ->assertJsonPath('data.summary.total_ratings', 1)
            ->assertJsonPath('data.summary.average_rating', 5)
            ->assertJsonPath('data.ratings.0.id', $ratingId);

        $this->withToken($token)
            ->getJson("/api/v1/admin/ratings/{$ratingId}")
            ->assertOk()
            ->assertJsonPath('data.rating.user_id', $student->id);

        $this->withToken($token)
            ->patchJson("/api/v1/admin/ratings/{$ratingId}", ['rating' => 4])
            ->assertOk()
            ->assertJsonPath('data.rating.rating', 4);

        $this->assertDatabaseHas('ratings', ['id' => $ratingId, 'rating' => 4]);

        $this->withToken($token)
            ->deleteJson("/api/v1/admin/ratings/{$ratingId}")
            ->assertOk()
            ->assertJsonPath('success', true);

        $this->assertDatabaseMissing('ratings', ['id' => $ratingId]);
    }

    public function test_admin_can_crud_hotlines_via_web_and_changes_reflect_on_landing(): void
    {
        $admin = User::factory()->create(['role' => 'admin', 'is_biodata_filled' => true]);

        $this->actingAs($admin)
            ->post(route('admin.hotlines.store'), [
                'name' => 'Puskesmas Kandang Limun',
                'category' => 'Faskes & Rumah Sakit',
                'phone_number' => '0736-341122',
                'whatsapp_number' => '0811-7365-111',
                'address' => 'Jl. WR Supratman, Bengkulu',
                'operating_hours' => 'Senin - Sabtu (08.00 - 14.00 WIB)',
                'description' => 'Pelayanan kesehatan reproduksi tingkat pertama.',
            ])
            ->assertRedirect(route('admin.hotlines.index'))
            ->assertSessionHas('success');

        $hotline = EmergencyHotline::where('name', 'Puskesmas Kandang Limun')->firstOrFail();

        $this->actingAs($admin)
            ->get(route('admin.hotlines.index', ['category' => 'Faskes & Rumah Sakit', 'q' => 'Kandang']))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Admin/Hotlines/Index')
                ->where('totalHotlines', 1)
                ->where('verifiedPhoneCount', 1)
                ->where('verifiedWhatsappCount', 1)
                ->where('hotlines.0.id', $hotline->id)
            );

        $this->actingAs($admin)
            ->put(route('admin.hotlines.update', $hotline), [
                'name' => 'Puskesmas Kandang Limun Utama',
                'category' => 'Faskes & Rumah Sakit',
                'phone_number' => '0736-341199',
                'whatsapp_number' => '628117365222',
                'address' => 'Jl. WR Supratman No. 5, Bengkulu',
                'operating_hours' => '24 Jam',
                'description' => 'Diperbarui.',
            ])
            ->assertRedirect(route('admin.hotlines.index'))
            ->assertSessionHas('success');

        $this->get(route('home'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Welcome')
                ->where('hotlines.0.name', 'Puskesmas Kandang Limun Utama')
                ->where('hotlines.0.tel_href', 'tel:0736341199')
                ->where('hotlines.0.whatsapp_href', 'https://wa.me/628117365222')
            );

        $this->actingAs($admin)
            ->delete(route('admin.hotlines.destroy', $hotline))
            ->assertRedirect(route('admin.hotlines.index'))
            ->assertSessionHas('success');

        $this->assertModelMissing($hotline);
    }

    public function test_admin_can_crud_hotlines_and_public_api_returns_verified_contacts(): void
    {
        $admin = User::factory()->create(['role' => 'admin', 'is_biodata_filled' => true]);
        $token = $admin->createToken('admin')->plainTextToken;

        $this->withToken($token)
            ->postJson('/api/v1/admin/hotlines', [])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['name', 'category', 'phone_number']);

        $createResponse = $this->withToken($token)
            ->postJson('/api/v1/admin/hotlines', [
                'name' => 'Klinik Pratama UNIB',
                'category' => 'Faskes & Rumah Sakit',
                'phone_number' => '0736-21170',
                'whatsapp_number' => '0811-7365-333',
                'address' => 'Kampus UNIB',
                'operating_hours' => 'Senin - Jumat (08.00 - 15.00 WIB)',
                'description' => 'Layanan dokter umum dan konsultasi kesehatan mahasiswa.',
            ]);

        $createResponse->assertCreated()
            ->assertJsonPath('data.hotline.is_verified_phone', true)
            ->assertJsonPath('data.hotline.tel_href', 'tel:073621170')
            ->assertJsonPath('data.hotline.whatsapp_href', 'https://wa.me/628117365333');

        $hotlineId = (int) $createResponse->json('data.hotline.id');

        $this->withToken($token)
            ->getJson('/api/v1/admin/hotlines?q=Klinik')
            ->assertOk()
            ->assertJsonPath('data.summary.total_hotlines', 1)
            ->assertJsonPath('data.hotlines.0.id', $hotlineId);

        $this->getJson('/api/v1/hotlines')
            ->assertOk()
            ->assertJsonPath('data.hotlines.0.name', 'Klinik Pratama UNIB')
            ->assertJsonPath('data.hotlines.0.tel_href', 'tel:073621170')
            ->assertJsonPath('data.hotlines.0.whatsapp_href', 'https://wa.me/628117365333');

        $this->withToken($token)
            ->patchJson("/api/v1/admin/hotlines/{$hotlineId}", [
                'name' => 'Klinik Pratama UNIB Baru',
                'phone_number' => '0812-7890-1234',
            ])
            ->assertOk()
            ->assertJsonPath('data.hotline.name', 'Klinik Pratama UNIB Baru')
            ->assertJsonPath('data.hotline.is_verified_phone', false)
            ->assertJsonPath('data.hotline.tel_href', null);

        $this->withToken($token)
            ->deleteJson("/api/v1/admin/hotlines/{$hotlineId}")
            ->assertOk()
            ->assertJsonPath('success', true);

        $this->assertDatabaseMissing('emergency_hotlines', ['id' => $hotlineId]);
    }
}
