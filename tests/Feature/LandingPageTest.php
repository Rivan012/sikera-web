<?php

namespace Tests\Feature;

use App\Models\EmergencyHotline;
use App\Models\Rating;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class LandingPageTest extends TestCase
{
    use RefreshDatabase;

    public function test_landing_page_renders_curriculum_and_contact_states_without_posters_or_cases(): void
    {
        $this->seed();

        $response = $this->get(route('home'))->assertOk();

        $response->assertInertia(fn (Assert $page) => $page
            ->component('Welcome')
            ->where('modules.0.title', 'Anatomi, Fisiologi, & Higienitas Reproduksi')
            ->where('modules.0.topics.0.title', 'Pengenalan Anatomi Organ Reproduksi Pria & Wanita')
            ->missing('posters')
            ->missing('cases')
            ->where('dataLoadError', false)
        );

        $props = $response->viewData('page')['props'];

        $telHrefs = array_filter(array_column($props['hotlines'], 'tel_href'));
        $this->assertContains('tel:073621170', $telHrefs);
        $this->assertContains('tel:073652004', $telHrefs);
        $this->assertNotContains('tel:081278901234', $telHrefs);

        $waHrefs = array_filter(array_column($props['hotlines'], 'whatsapp_href'));
        $this->assertContains('https://wa.me/628117365200', $waHrefs);
        $this->assertNotContains('https://wa.me/6281278901234', $waHrefs);
    }

    public function test_landing_page_reflects_real_rating_summary_and_newly_added_hotlines(): void
    {
        $studentA = User::factory()->create(['role' => 'mahasiswa']);
        $studentB = User::factory()->create(['role' => 'mahasiswa']);

        Rating::create(['user_id' => $studentA->id, 'rating' => 5]);
        Rating::create(['user_id' => $studentB->id, 'rating' => 4]);

        EmergencyHotline::create([
            'name' => 'UPT Kesehatan Mahasiswa',
            'category' => 'Klinik Kampus',
            'phone_number' => '0736-345678',
            'whatsapp_number' => '0811-7365-999',
            'address' => 'Kampus Kandang Limun',
            'operating_hours' => 'Senin - Jumat (08.00 - 15.00 WIB)',
            'description' => 'Pemeriksaan kesehatan umum dan konsultasi reproduksi.',
        ]);

        $this->get(route('home'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Welcome')
                ->where('ratingSummary.total_ratings', 2)
                ->where('ratingSummary.average_rating', 4.5)
                ->where('hotlines.0.name', 'UPT Kesehatan Mahasiswa')
                ->where('hotlines.0.tel_href', 'tel:0736345678')
                ->where('hotlines.0.whatsapp_href', 'https://wa.me/628117365999')
            );
    }

    public function test_landing_page_renders_explicit_empty_states_when_records_do_not_exist(): void
    {
        $this->get(route('home'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Welcome')
                ->has('modules', 0)
                ->has('hotlines', 0)
                ->where('dataLoadError', false)
            );
    }

    public function test_authenticated_user_sees_workspace_actions_on_landing_page(): void
    {
        $user = User::create([
            'name' => 'Mahasiswa Uji',
            'initials' => 'MU',
            'email' => 'uji.landing@unib.ac.id',
            'role' => 'mahasiswa',
            'usia' => 19,
            'agama' => 'Islam',
            'pendidikan_terakhir' => 'SMA/SMK/MA/Sederajat',
            'fakultas' => 'Fakultas Teknik (FT)',
            'prodi' => 'Informatika',
            'gender' => 'P',
            'is_biodata_filled' => true,
            'pretest_completed' => false,
            'posttest_completed' => false,
            'password' => Hash::make('password'),
        ]);

        $this->actingAs($user)
            ->get(route('home'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Welcome')
                ->where('auth.user.id', $user->id)
                ->where('auth.user.name', 'Mahasiswa Uji')
            );
    }
}
