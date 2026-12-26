<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class ProfileTest extends TestCase
{
    use RefreshDatabase;

    /** @return array<string, mixed> */
    private function studentProfile(User $user): array
    {
        return [
            'name' => 'Dewi Anggraini', 'initials' => 'DA', 'email' => $user->email,
            'nim' => 'a123', 'usia' => 20, 'gender' => 'P', 'agama' => 'Islam',
            'prodi' => 'Farmasi', 'fakultas' => 'MIPA', 'pendidikan_terakhir' => 'SMA',
            'tempat_tinggal' => User::TEMPAT_TINGGAL_KOS,
            'pendidikan_terakhir_orang_tua' => 'Sarjana (S1)',
            'pekerjaan_orang_tua' => 'Wiraswasta / Pedagang',
            'menarche_age' => 12, 'avatar' => 'https://example.test/foto.jpg',
        ];
    }

    public function test_guest_cannot_read_or_update_a_profile(): void
    {
        $this->get('/profil')->assertRedirectToRoute('login');
        $this->put('/profil')->assertRedirectToRoute('login');
        $this->getJson('/api/v1/auth/me')->assertUnauthorized();
        $this->putJson('/api/v1/auth/me')->assertUnauthorized();
    }

    public function test_first_login_form_saves_all_biodata_for_the_profile_editor(): void
    {
        $user = User::factory()->create(['role' => 'mahasiswa', 'pendidikan_terakhir' => 'D2']);
        $data = $this->studentProfile($user);
        unset($data['avatar'], $data['email']);

        $this->actingAs($user)
            ->get('/biodata')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Auth/Biodata')
                ->where('user.pendidikan_terakhir', 'D2')
            );

        $this->post('/biodata', $data)->assertRedirectToRoute('mahasiswa.dashboard');
        $this->get('/profil')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Profile/Edit')
                ->where('user.nim', 'A123')
                ->where('user.fakultas', 'MIPA')
                ->where('user.tempat_tinggal', User::TEMPAT_TINGGAL_KOS)
                ->where('user.pendidikan_terakhir_orang_tua', 'Sarjana (S1)')
                ->where('user.pekerjaan_orang_tua', 'Wiraswasta / Pedagang')
            );
        $this->assertDatabaseHas('users', [...$data, 'id' => $user->id, 'nim' => 'A123', 'is_biodata_filled' => true]);
    }

    public function test_mobile_biodata_saves_new_fields_and_accepts_older_clients(): void
    {
        $user = User::factory()->create(['role' => 'mahasiswa']);
        $this->withToken($user->createToken('test')->plainTextToken);

        $this->getJson('/api/v1/auth/biodata')
            ->assertOk()
            ->assertJsonPath('data.is_biodata_filled', false)
            ->assertJsonPath('data.needs_biodata', true)
            ->assertJsonPath('data.options.tempat_tinggal', User::TEMPAT_TINGGAL_OPTIONS);

        $core = [
            'usia' => 19,
            'gender' => 'P',
            'agama' => 'Islam',
            'prodi' => 'Farmasi',
            'pendidikan_terakhir' => 'SMA',
            'tempat_tinggal' => User::TEMPAT_TINGGAL_KOS,
            'pendidikan_terakhir_orang_tua' => 'Sarjana (S1)',
            'pekerjaan_orang_tua' => 'PNS / ASN',
        ];
        $this->putJson('/api/v1/auth/biodata', [
            ...$core, 'name' => 'Dewi', 'nim' => 'a123', 'menarche_age' => 12, 'fakultas' => 'MIPA',
            'initials' => 'DA', 'role' => 'admin', 'email' => 'other@example.test',
        ])->assertOk()
            ->assertJsonPath('data.is_biodata_filled', true)
            ->assertJsonPath('data.needs_biodata', false)
            ->assertJsonPath('data.user.is_biodata_filled', true)
            ->assertJsonPath('data.user.tempat_tinggal', User::TEMPAT_TINGGAL_KOS)
            ->assertJsonPath('data.user.pendidikan_terakhir_orang_tua', 'Sarjana (S1)')
            ->assertJsonPath('data.user.pekerjaan_orang_tua', 'PNS / ASN');

        $this->postJson('/api/v1/auth/biodata', [
            ...$core,
            'fakultas' => null,
            'usia' => 20,
            'tempat_tinggal' => User::TEMPAT_TINGGAL_KELUARGA,
            'pekerjaan_orang_tua' => 'Petani / Pekebun',
        ])->assertOk()
            ->assertJsonPath('data.user.usia', 20)
            ->assertJsonPath('data.user.tempat_tinggal', User::TEMPAT_TINGGAL_KELUARGA)
            ->assertJsonPath('data.user.pekerjaan_orang_tua', 'Petani / Pekebun');

        $this->getJson('/api/v1/auth/me')->assertOk()
            ->assertJsonPath('data.needs_biodata', false)
            ->assertJsonPath('data.user.nim', 'A123')
            ->assertJsonPath('data.user.menarche_age', 12)
            ->assertJsonPath('data.user.name', 'Dewi')
            ->assertJsonPath('data.user.fakultas', 'MIPA')
            ->assertJsonPath('data.user.initials', 'DA')
            ->assertJsonPath('data.user.tempat_tinggal', User::TEMPAT_TINGGAL_KELUARGA)
            ->assertJsonPath('data.user.pendidikan_terakhir_orang_tua', 'Sarjana (S1)')
            ->assertJsonPath('data.user.pekerjaan_orang_tua', 'Petani / Pekebun')
            ->assertJsonPath('data.user.email', $user->email)
            ->assertJsonPath('data.user.role', 'mahasiswa');
    }

    public function test_biodata_requires_valid_residence_and_parent_fields_on_web_and_api(): void
    {
        $user = User::factory()->create(['role' => 'mahasiswa', 'is_biodata_filled' => false]);
        $base = [
            'usia' => 19,
            'gender' => 'P',
            'agama' => 'Islam',
            'prodi' => 'Farmasi',
            'pendidikan_terakhir' => 'SMA/SMK/MA/Sederajat',
        ];

        $this->actingAs($user)
            ->from('/biodata')
            ->post('/biodata', $base)
            ->assertRedirect('/biodata')
            ->assertSessionHasErrors([
                'tempat_tinggal',
                'pendidikan_terakhir_orang_tua',
                'pekerjaan_orang_tua',
            ]);

        $this->assertDatabaseHas('users', ['id' => $user->id, 'is_biodata_filled' => false]);

        $token = $user->createToken('test')->plainTextToken;

        $this->withToken($token)->postJson('/api/v1/auth/biodata', [
            ...$base,
            'tempat_tinggal' => 'Rumah Teman',
            'pendidikan_terakhir_orang_tua' => '   ',
            'pekerjaan_orang_tua' => '   ',
        ])->assertUnprocessable()
            ->assertJsonValidationErrors([
                'tempat_tinggal' => 'Pilih tempat tinggal saat ini antara Kos/Kontrakan/Asrama atau Bersama Orang Tua/Keluarga.',
                'pendidikan_terakhir_orang_tua',
                'pekerjaan_orang_tua',
            ]);

        $this->assertDatabaseHas('users', ['id' => $user->id, 'is_biodata_filled' => false]);
    }

    public function test_invalid_biodata_does_not_mark_onboarding_complete(): void
    {
        $user = User::factory()->create(['role' => 'mahasiswa']);
        User::factory()->create(['nim' => 'A123']);
        $this->withToken($user->createToken('test')->plainTextToken)
            ->putJson('/api/v1/auth/biodata', [...$this->studentProfile($user), 'menarche_age' => 30])
            ->assertUnprocessable()->assertJsonPath('success', false)->assertJsonValidationErrors(['nim', 'menarche_age']);
        $this->assertDatabaseHas('users', ['id' => $user->id, 'is_biodata_filled' => false, 'nim' => null]);
    }

    public function test_student_can_edit_completed_profile_from_web_and_read_changes_via_api(): void
    {
        $user = User::factory()->create(['role' => 'mahasiswa', 'is_biodata_filled' => true, 'pretest_completed' => true]);
        $profile = $this->studentProfile($user);

        $this->actingAs($user)
            ->get('/profil')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Profile/Edit')
                ->where('user.email', $user->email)
            );
        $this->put('/profil', $profile)->assertRedirectToRoute('profile.edit')->assertSessionHas('success');
        $this->get('/profil')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Profile/Edit')
                ->where('user.name', 'Dewi Anggraini')
                ->where('user.nim', 'A123')
            );
        $this->getJson('/api/v1/auth/me')->assertOk()->assertJsonPath('data.user.fakultas', 'MIPA');
        $this->assertDatabaseHas('users', [...$profile, 'nim' => 'A123', 'id' => $user->id, 'pretest_completed' => true]);
    }

    public function test_api_updates_only_the_token_owners_profile_and_completes_biodata(): void
    {
        $user = User::factory()->create(['role' => 'mahasiswa', 'nim' => 'A123']);
        $other = User::factory()->create();
        $data = [...$this->studentProfile($user), 'email' => 'dewi@example.test', 'current_password' => 'password'];
        $token = $user->createToken('test')->plainTextToken;

        $this->withToken($token)->putJson('/api/v1/auth/me', [
            ...$data, 'id' => $other->id, 'role' => 'admin', 'points' => 999,
            'is_biodata_filled' => false, 'pretest_completed' => true,
        ])->assertOk()->assertJsonPath('data.user.id', $user->id)
            ->assertJsonPath('data.user.is_biodata_filled', true)
            ->assertJsonPath('data.user.email', 'dewi@example.test')->assertJsonMissingPath('data.user.password');
        $this->assertDatabaseHas('users', [
            'id' => $user->id, 'email' => 'dewi@example.test', 'email_verified_at' => null,
            'role' => 'mahasiswa', 'points' => 0, 'pretest_completed' => false,
        ]);
        $this->assertDatabaseHas('users', ['id' => $other->id, 'name' => $other->name, 'email' => $other->email]);
    }

    public function test_invalid_web_submission_preserves_input_and_does_not_save_changes(): void
    {
        $user = User::factory()->create(['role' => 'mahasiswa']);
        $other = User::factory()->create(['nim' => 'ABC123']);

        $this->actingAs($user)->from('/profil')->put('/profil', [
            'name' => 'Dewi', 'email' => $other->email, 'nim' => 'abc123',
            'usia' => 41, 'avatar' => 'http://example.test/photo.jpg',
        ])->assertRedirect('/profil')->assertSessionHasInput('name', 'Dewi')
            ->assertSessionHasErrors(['email', 'nim', 'usia', 'gender', 'agama', 'prodi', 'pendidikan_terakhir', 'avatar', 'current_password']);
        $this->assertDatabaseHas('users', ['id' => $user->id, 'name' => $user->name, 'is_biodata_filled' => false]);
    }

    public function test_admin_can_edit_identity_without_student_biodata(): void
    {
        $user = User::factory()->create(['role' => 'admin', 'fakultas' => 'MIPA', 'avatar' => 'https://example.test/avatar.jpg']);

        $this->withToken($user->createToken('test')->plainTextToken)
            ->putJson('/api/v1/auth/me', ['name' => 'Rina', 'email' => $user->email, 'avatar' => null])
            ->assertOk()->assertJsonPath('data.user.name', 'Rina');
        $this->assertDatabaseHas('users', [
            'id' => $user->id, 'name' => 'Rina', 'is_biodata_filled' => false, 'avatar' => null, 'fakultas' => 'MIPA',
        ]);
    }

    public function test_email_change_requires_correct_password(): void
    {
        $user = User::factory()->create(['role' => 'admin']);

        $this->withToken($user->createToken('test')->plainTextToken)->putJson('/api/v1/auth/me', [
            'name' => $user->name, 'email' => 'new@example.test', 'current_password' => 'incorrect',
        ])->assertUnprocessable()->assertJsonValidationErrors('current_password');
        $this->assertDatabaseHas('users', ['id' => $user->id, 'email' => $user->email]);
    }

    public function test_google_identity_is_preserved_while_biodata_can_be_edited(): void
    {
        $user = User::factory()->create(['google_id' => 'linked', 'role' => 'mahasiswa', 'avatar' => 'https://example.test/google.jpg']);
        $data = $this->studentProfile($user);
        $this->withToken($user->createToken('test')->plainTextToken)->putJson('/api/v1/auth/me', [
            ...$data, 'email' => 'other@example.test',
        ])->assertUnprocessable()->assertJsonValidationErrors(['email', 'avatar']);

        unset($data['avatar']);
        $this->putJson('/api/v1/auth/me', $data)->assertOk()->assertJsonPath('data.user.avatar', $user->avatar);
        $this->assertDatabaseHas('users', ['id' => $user->id, 'email' => $user->email, 'prodi' => 'Farmasi']);
    }
}
