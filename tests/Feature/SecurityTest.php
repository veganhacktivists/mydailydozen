<?php

namespace Tests\Feature;

use App\Livewire\DeleteUserForm;
use App\Livewire\UpdateProfileInformationForm;
use App\Mail\ContactFormEmail;
use App\Models\ContactTicket;
use App\Notifications\EmailChanged;
use Illuminate\Contracts\Auth\StatefulGuard;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use Laravel\Jetstream\Http\Livewire\UpdatePasswordForm;
use Livewire\Livewire;
use Tests\TestCase;

class SecurityTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
    }

    public function test_uploads_are_refused_before_anything_is_stored(): void
    {
        Storage::fake(config('filesystems.default'));
        $this->actingAs($this->makeUser());
        $url = URL::temporarySignedRoute('livewire.upload-file', now()->addMinutes(5), absolute: false);

        $this->postJson($url, ['files' => [UploadedFile::fake()->create('photo.png', 100, 'image/png'), UploadedFile::fake()->create('big.bin', 5000)]])
            ->assertUnprocessable();

        $this->assertSame([], Storage::disk(config('filesystems.default'))->allFiles());
    }

    public function test_changing_email_needs_the_current_password_and_tells_the_old_address(): void
    {
        Notification::fake();
        $user = $this->makeUser('old@example.com');
        $this->actingAs($user);

        Livewire::test(UpdateProfileInformationForm::class)
            ->set('state.email', 'new@example.com')
            ->call('updateProfileInformation')
            ->assertHasErrors('current_password');
        $this->assertSame('old@example.com', $user->fresh()->email);

        Livewire::test(UpdateProfileInformationForm::class)
            ->set('state.email', 'new@example.com')
            ->set('state.current_password', 'password')
            ->call('updateProfileInformation')
            ->assertHasNoErrors()
            ->assertSet('state.current_password', '');
        $this->app->terminate();

        $this->assertSame('new@example.com', $user->fresh()->email);
        Notification::assertSentOnDemand(EmailChanged::class, fn ($notification, $channels, $notifiable) => $notifiable->routes['mail'] === 'old@example.com');
    }

    public function test_a_new_name_alone_needs_no_password(): void
    {
        $user = $this->makeUser();
        $this->actingAs($user);

        Livewire::test(UpdateProfileInformationForm::class)
            ->set('state.name', 'Ada')
            ->call('updateProfileInformation')
            ->assertHasNoErrors();

        $this->assertSame('Ada', $user->fresh()->name);
    }

    public function test_changing_the_password_keeps_you_signed_in(): void
    {
        $user = $this->makeUser();
        $this->signIn();
        $this->get('/groups')->assertOk();

        // Sent the way the browser sends it, as Livewire::test() leaves the session out
        $this->newRequest();
        $html = $this->get('/user/profile')->assertOk()->getContent();
        preg_match_all('/wire:snapshot="([^"]+)"/', $html, $snapshots);
        $form = collect($snapshots[1])->map(fn ($snapshot) => html_entity_decode($snapshot, ENT_QUOTES))
            ->first(fn ($snapshot) => json_decode($snapshot)->memo->name === 'profile.update-password-form');

        $this->newRequest();
        $this->withHeader('X-Livewire', '1')->postJson(app('livewire')->getUpdateUri(), ['components' => [[
            'snapshot' => $form,
            'updates' => ['state.current_password' => 'password', 'state.password' => 'a-new-long-password', 'state.password_confirmation' => 'a-new-long-password'],
            'calls' => [['path' => '', 'method' => 'updatePassword', 'params' => []]],
        ]]])->assertOk();
        $this->assertTrue(password_verify('a-new-long-password', $user->fresh()->password));

        foreach (['/groups', '/settings', '/history', '/user/profile'] as $page) {
            $this->newRequest();
            $this->flushHeaders()->get($page)->assertOk();
        }
    }

    public function test_a_password_change_elsewhere_sends_other_sessions_to_the_login_page(): void
    {
        foreach (['/groups', '/user/profile', '/'] as $i => $page) {
            $user = $this->makeUser("ada$i@example.com");
            $this->signIn($user->email);
            $this->get($page);

            $user->forceFill(['password' => bcrypt('a-new-long-password')])->save();

            $this->newRequest();
            $this->get($page)->assertRedirect('/login');
            $this->assertGuest('web');
        }
    }

    private function signIn(string $email = 'test@example.com'): void
    {
        $this->post('/login', ['email' => $email, 'password' => 'password'])->assertRedirect();
        $this->newRequest();
    }

    // Tests share one app between requests, so forget who was signed in and which guard was last used
    private function newRequest(): void
    {
        Auth::forgetGuards();
        Auth::shouldUse('web');
        $this->app->forgetInstance(StatefulGuard::class);
    }

    public function test_password_guesses_are_limited_once_signed_in(): void
    {
        $user = $this->makeUser();
        $this->actingAs($user);

        for ($i = 0; $i < 5; $i++) {
            Livewire::test(DeleteUserForm::class)->set('password', "wrong$i")->call('deleteUser')->assertHasErrors('password');
        }
        Livewire::test(DeleteUserForm::class)->set('password', 'password')->call('deleteUser')->assertHasErrors(['password' => __('passwords.throttled')]);
        Livewire::test(UpdatePasswordForm::class)
            ->set('state', ['current_password' => 'password', 'password' => 'a-new-long-password', 'password_confirmation' => 'a-new-long-password'])
            ->call('updatePassword')
            ->assertHasErrors('current_password');

        $this->assertModelExists($user);
        $this->assertTrue(password_verify('password', $user->fresh()->password));
    }

    public function test_confirming_a_password_is_limited(): void
    {
        $this->actingAs($this->makeUser());

        for ($i = 0; $i < 5; $i++) {
            $this->post('/user/confirm-password', ['password' => "wrong$i"])->assertSessionHasErrors();
        }

        $this->post('/user/confirm-password', ['password' => 'password'])->assertTooManyRequests();
    }

    public function test_contact_messages_stay_text_in_the_staff_email(): void
    {
        $ticket = ContactTicket::create([
            'first_name' => 'Ada',
            'last_name' => 'Lovelace',
            'email' => 'ada@example.com',
            'message' => '[Click here](https://evil.example/) ![](https://evil.example/p.gif)',
        ]);

        $html = (new ContactFormEmail($ticket))->render();

        $this->assertStringNotContainsString('href="https://evil.example', $html);
        $this->assertStringNotContainsString('src="https://evil.example', $html);
        $this->assertStringContainsString('Click here', $html);
    }

    public function test_a_name_cannot_add_lines_to_the_staff_email(): void
    {
        $this->post('/contact/send', [
            'first_name' => "Ada\n- Email: someone@example.com",
            'last_name' => 'Lovelace',
            'email' => 'ada@example.com',
            'message' => 'Hello',
        ])->assertSessionHasErrors('first_name');
    }
}
