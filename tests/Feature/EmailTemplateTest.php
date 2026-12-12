<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class EmailTemplateTest extends TestCase
{
    use RefreshDatabase;

    public function test_verification_email_uses_branded_copy_and_layout(): void
    {
        $user = User::factory()->unverified()->create();

        $mail = (new VerifyEmail)->toMail($user);
        $html = (string) $mail->render();

        $this->assertSame('Verify your Betly email address', $mail->subject);
        $this->assertStringContainsString('Confirm this email address', $html);
        $this->assertStringContainsString('Verify email address', $html);
        $this->assertStringContainsString('Football intelligence, not guesswork', $html);
        $this->assertStringContainsString('The Betly team', $html);
    }

    public function test_password_reset_email_uses_branded_copy_and_layout(): void
    {
        $user = User::factory()->create();

        $mail = (new ResetPassword('a-test-token'))->toMail($user);
        $html = (string) $mail->render();

        $this->assertSame('Reset your Betly password', $mail->subject);
        $this->assertStringContainsString('Choose a new password', $html);
        $this->assertStringContainsString('This link expires in', $html);
        $this->assertStringContainsString('not a bookmaker', $html);
    }

    public function test_transactional_email_footer_links_to_preferences_and_shows_compliance_notice(): void
    {
        $user = User::factory()->unverified()->create();

        $html = (string) (new VerifyEmail)->toMail($user)->render();

        $this->assertStringContainsString(route('notification-preferences.edit'), $html);
        $this->assertStringContainsString(route('notifications.index'), $html);
        $this->assertStringContainsString('18+ only', $html);
    }
}
