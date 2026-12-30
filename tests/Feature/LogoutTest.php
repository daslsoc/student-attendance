<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class LogoutTest extends TestCase
{
    use RefreshDatabase;

    public function test_after_signing_out_a_protected_page_redirects_to_login(): void
    {
        $teacher = User::factory()->create(['login_token' => 'tok', 'login_token_expires_at' => now()->addHour()]);
        $this->actingAsTeacher($teacher);

        $this->post(route('logout'))
            ->assertRedirect(route('login.form'))
            ->assertSessionHas('message', 'Signed out.');

        $this->get(route('attendance.selection'))->assertRedirect(route('login.form'));
        $this->assertFalse(session()->has('teacher_id'));
    }

    public function test_signing_out_clears_the_stored_login_token(): void
    {
        $teacher = User::factory()->create(['login_token' => 'tok', 'login_token_expires_at' => now()->addHour()]);
        $this->actingAsTeacher($teacher);

        $this->post(route('logout'));

        $teacher->refresh();
        $this->assertNull($teacher->login_token);
        $this->assertNull($teacher->login_token_expires_at);
    }

    public function test_logout_needs_a_post(): void
    {
        $this->actingAsTeacher();

        $this->get('/logout')->assertStatus(405);
    }

    public function test_the_sign_out_button_shows_for_signed_in_teachers_only(): void
    {
        $this->get(route('login.form'))->assertDontSee('Sign out');

        $this->actingAsTeacher();
        $this->get(route('help'))
            ->assertOk()
            ->assertSee('action="'.route('logout').'"', false)
            ->assertSee('Sign out');
    }
}
