<?php

namespace Tests\Feature;

use App\Models\ActivityLogEntry;
use App\Models\User;
use App\Services\TwoFactor;
use App\Support\Totp;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Two-factor sign-in (OPS-11), the same design as student-registration and
 * pebl's TRANSCO-12, after the emailed sign-in link.
 */
class TwoFactorTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        // phpunit.xml switches the requirement off for every other test. Most
        // tests here use the admins-only setting so they can also cover a
        // teacher who may turn it off; the everyone default has its own test.
        config(['two_factor.required_for_admins' => true, 'two_factor.required_for_everyone' => false]);
    }

    /** A teacher with two-factor on; returns [teacher, secret, recovery codes]. */
    private function enrolled(array $atoms = []): array
    {
        $teacher = $atoms ? User::factory()->withAtoms($atoms)->create() : User::factory()->create();
        $secret = TwoFactor::begin($teacher);
        $codes = TwoFactor::confirm($teacher, Totp::code($secret, $this->step()));

        return [$teacher->fresh(), $secret, $codes];
    }

    private function step(int $offset = 0): int
    {
        return intdiv(time(), 30) + $offset;
    }

    /** Open the emailed sign-in link. */
    private function openLink(User $teacher)
    {
        $teacher->forceFill(['login_token' => 'link-'.$teacher->id, 'login_token_expires_at' => now()->addHour()])->save();

        return $this->get(route('login.token', ['token' => 'link-'.$teacher->id]));
    }

    public function test_by_default_every_teacher_must_have_it(): void
    {
        // phpunit.xml sets the variable, so read the file's own default.
        $this->assertStringContainsString("env('TWO_FACTOR_REQUIRED_FOR_EVERYONE', true)", file_get_contents(base_path('config/two_factor.php')));

        config(['two_factor.required_for_everyone' => true]);
        $teacher = User::factory()->withAtoms(['mark_attendance'])->create();
        $this->actingAsTeacher($teacher);

        $this->get(route('attendance.selection'))->assertRedirect(route('two-factor.settings'));
        $this->get(route('two-factor.settings'))->assertOk()->assertSee('set it up to continue');
    }

    public function test_with_the_admins_only_setting_other_teachers_are_not_forced(): void
    {
        $this->actingAsTeacher(User::factory()->withAtoms(['mark_attendance'])->create());
        $this->get(route('attendance.selection'))->assertOk();

        $this->actingAsTeacher(User::factory()->create());
        $this->get(route('attendance.selection'))->assertRedirect(route('two-factor.settings'));
    }

    public function test_setting_it_up_stores_an_encrypted_secret_and_shows_recovery_codes_once(): void
    {
        $admin = $this->actingAsTeacher();

        $this->post(route('two-factor.settings.setup'))->assertRedirect(route('two-factor.settings'));
        $admin->refresh();
        $secret = TwoFactor::secret($admin);
        $this->assertNotNull($secret);
        $this->assertStringNotContainsString($secret, (string) $admin->getRawOriginal('two_factor_secret'));

        $this->get(route('two-factor.settings'))->assertOk()
            ->assertSee('data-qr="otpauth://totp/', false)
            ->assertHeader('Cache-Control', 'no-store, private');

        $this->post(route('two-factor.settings.confirm'), ['code' => '000000'])->assertSessionHasErrors('code');

        $response = $this->post(route('two-factor.settings.confirm'), ['code' => Totp::code($secret, $this->step())]);
        $response->assertRedirect(route('two-factor.settings'));
        $response->assertSessionHas('two_factor_recovery_codes', fn ($codes) => count($codes) === 8);
        $this->assertTrue(TwoFactor::isEnabled($admin->fresh()));
        $this->assertTrue(ActivityLogEntry::where('action', 'auth.2fa.enabled')->exists());

        $this->get(route('attendance.selection'))->assertOk();
    }

    public function test_the_link_alone_is_not_enough_and_a_code_works_only_once(): void
    {
        [$teacher, $secret] = $this->enrolled();

        $this->openLink($teacher)->assertRedirect(route('two-factor.challenge'));
        $this->get(route('attendance.selection'))->assertRedirect(route('two-factor.challenge'));
        $this->get(route('admin.users.index'))->assertRedirect(route('two-factor.challenge'));
        $this->get(route('two-factor.challenge'))->assertOk()->assertDontSee('Audit Log');

        // The enrolment code's step is spent; the next one works.
        $this->post(route('two-factor.challenge.verify'), ['code' => Totp::code($secret, $this->step())])
            ->assertSessionHasErrors('code');
        $this->post(route('two-factor.challenge.verify'), ['code' => Totp::code($secret, $this->step(1))])
            ->assertRedirect(route('attendance.selection'));
        $this->get(route('attendance.selection'))->assertOk();

        // Opening the link again and replaying the same code is refused.
        $this->openLink($teacher);
        $this->post(route('two-factor.challenge.verify'), ['code' => Totp::code($secret, $this->step(1))])
            ->assertSessionHasErrors('code');
    }

    public function test_too_many_wrong_codes_end_the_sign_in(): void
    {
        [$teacher] = $this->enrolled();
        $this->openLink($teacher);

        for ($i = 1; $i < 5; $i++) {
            $this->post(route('two-factor.challenge.verify'), ['code' => '000000'])->assertSessionHasErrors('code');
        }
        $this->post(route('two-factor.challenge.verify'), ['code' => '000000'])->assertRedirect(route('login.form'));

        $this->assertNull(session('teacher_logged_in'));
        $this->assertSame(5, ActivityLogEntry::where('action', 'auth.2fa.failure')->count());
    }

    public function test_opening_the_link_again_does_not_reset_the_account_lockout(): void
    {
        config(['two_factor.account_max_failures' => 6]);
        [$teacher, $secret] = $this->enrolled();

        $this->openLink($teacher);
        for ($i = 0; $i < 5; $i++) {
            $this->post(route('two-factor.challenge.verify'), ['code' => '000000']);
        }
        $this->openLink($teacher);
        $this->post(route('two-factor.challenge.verify'), ['code' => '000000']);

        $this->post(route('two-factor.challenge.verify'), ['code' => Totp::code($secret, $this->step(1))])
            ->assertSessionHasErrors(['code' => 'Too many wrong codes for this account. Try again in 15 minutes.']);
        $this->get(route('attendance.selection'))->assertRedirect(route('two-factor.challenge'));
    }

    public function test_a_recovery_code_signs_in_once(): void
    {
        [$teacher, , $codes] = $this->enrolled();

        $this->openLink($teacher);
        $this->post(route('two-factor.challenge.verify'), ['code' => strtoupper($codes[0])])
            ->assertRedirect(route('attendance.selection'))
            ->assertSessionHas('message', fn ($m) => str_contains($m, '7 left'));

        $this->openLink($teacher);
        $this->post(route('two-factor.challenge.verify'), ['code' => $codes[0]])->assertSessionHasErrors('code');
    }

    public function test_cancel_ends_the_half_signed_in_session(): void
    {
        [$teacher] = $this->enrolled();
        $this->openLink($teacher);

        $this->post(route('two-factor.challenge.cancel'))->assertRedirect(route('login.form'));
        $this->assertNull(session('teacher_logged_in'));
    }

    public function test_a_reset_while_waiting_for_the_code_sends_them_to_set_it_up_again(): void
    {
        [$teacher] = $this->enrolled();
        $this->openLink($teacher);

        TwoFactor::disable($teacher);

        $this->get(route('two-factor.challenge'))->assertRedirect(route('attendance.selection'));
        $this->get(route('attendance.selection'))->assertRedirect(route('two-factor.settings'));
    }

    public function test_a_teacher_who_does_not_need_it_can_turn_it_off_with_a_code(): void
    {
        [$teacher, $secret] = $this->enrolled(['mark_attendance']);
        $this->actingAsTeacher($teacher);

        $this->post(route('two-factor.settings.disable'), ['code' => '000000'])->assertSessionHasErrors('code');
        $this->post(route('two-factor.settings.disable'), ['code' => Totp::code($secret, $this->step(1))])
            ->assertRedirect(route('two-factor.settings'));

        $this->assertFalse(TwoFactor::isEnabled($teacher->fresh()));
    }

    public function test_an_administrator_cannot_turn_it_off(): void
    {
        [$admin, $secret] = $this->enrolled();
        $this->actingAsTeacher($admin);

        $this->post(route('two-factor.settings.disable'), ['code' => Totp::code($secret, $this->step(1))])
            ->assertSessionHasErrors('code');

        $this->assertTrue(TwoFactor::isEnabled($admin->fresh()));
    }

    public function test_another_administrator_can_reset_it_but_not_their_own(): void
    {
        [$admin] = $this->enrolled();
        [$colleague] = $this->enrolled();
        $this->actingAsTeacher($admin);

        $this->post(route('admin.users.two-factor.reset', $admin))->assertSessionHasErrors('user');
        $this->assertTrue(TwoFactor::isEnabled($admin->fresh()));

        $this->post(route('admin.users.two-factor.reset', $colleague))->assertSessionHas('message');
        $this->assertFalse(TwoFactor::isEnabled($colleague->fresh()));
        $this->assertTrue(ActivityLogEntry::where('action', 'auth.2fa.admin_reset')->where('subject_id', $colleague->id)->exists());

        [$marker] = $this->enrolled(['mark_attendance']);
        $this->actingAsTeacher($marker);
        $this->post(route('admin.users.two-factor.reset', $colleague))->assertForbidden();
    }

    public function test_the_secret_and_recovery_codes_never_serialise(): void
    {
        [$teacher] = $this->enrolled();

        $this->assertArrayNotHasKey('two_factor_secret', $teacher->toArray());
        $this->assertArrayNotHasKey('two_factor_recovery_codes', $teacher->toArray());
    }
}
