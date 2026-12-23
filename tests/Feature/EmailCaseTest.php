<?php

namespace Tests\Feature;

use App\Actions\Fortify\UpdateUserProfileInformation;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class EmailCaseTest extends TestCase
{
    use RefreshDatabase;

    public function test_people_can_log_in_however_they_capitalise_their_email(): void
    {
        $this->register('Jo@Example.org')->assertSessionHasNoErrors();
        $this->assertDatabaseHas('users', ['email' => 'jo@example.org']);
        $this->post('/logout');

        $this->post('/login', ['email' => 'JO@example.org', 'password' => 'a-long-enough-password'])->assertSessionHasNoErrors();

        $this->assertAuthenticated();
    }

    public function test_an_email_cannot_be_registered_twice_in_another_case(): void
    {
        $this->makeUser('jo@example.org');

        $this->register('Jo@example.org')->assertSessionHasErrors('email');
    }

    public function test_a_changed_email_is_saved_in_lowercase(): void
    {
        $user = $this->makeUser('jo@example.org');

        app(UpdateUserProfileInformation::class)->update($user, [
            'name' => $user->name,
            'email' => 'New@Example.org',
            'current_password' => 'password',
        ]);

        $this->assertSame('new@example.org', $user->fresh()->email);
    }

    public function test_migration_lowercases_emails_saved_before(): void
    {
        $user = $this->makeUser('Jo@Example.org');

        (require database_path('migrations/2026_12_23_120000_lowercase_user_emails.php'))->up();

        $this->assertSame('jo@example.org', $user->fresh()->email);
    }

    private function register(string $email)
    {
        return $this->post('/register', [
            'name' => 'Jo',
            'email' => $email,
            'password' => 'a-long-enough-password',
            'password_confirmation' => 'a-long-enough-password',
            'terms' => true,
        ]);
    }
}
