<?php

namespace Tests\Feature\Contact;

use App\Contact\Mail\NewContactMessageMail;
use App\Contact\Models\ContactMessage;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

class SubmitContactMessageTest extends TestCase
{
    use RefreshDatabase;

    private const string FLASH = 'Merci, votre message a bien été envoyé.';

    protected function setUp(): void
    {
        parent::setUp();
        config(['company.email' => 'contact@entreprise.test']);
    }

    /**
     * @param  array<string, mixed>  $override
     * @return array<string, mixed>
     */
    private function payload(array $override = []): array
    {
        return array_merge([
            'name' => 'Jeanne Test',
            'email' => 'jeanne@example.com',
            'phone' => '0601020304',
            'message' => 'Bonjour, je souhaite un renseignement.',
        ], $override);
    }

    public function test_contact_page_renders(): void
    {
        $this->get(route('contact.create'))->assertOk()
            ->assertInertia(fn ($page) => $page->component('Contact'));
    }

    public function test_valid_message_is_stored_and_mail_queued(): void
    {
        Mail::fake();

        $this->post(route('contact.store'), $this->payload())
            ->assertRedirect(route('contact.create'))
            ->assertSessionHas('success', self::FLASH);

        $this->assertDatabaseHas('contact_messages', ['email' => 'jeanne@example.com', 'name' => 'Jeanne Test']);
        Mail::assertQueued(NewContactMessageMail::class, fn (NewContactMessageMail $mail) => $mail->hasTo('contact@entreprise.test')
            && $mail->hasReplyTo('jeanne@example.com'));
    }

    public function test_validation_messages_are_french(): void
    {
        $this->post(route('contact.store'), [])
            ->assertSessionHasErrors([
                'name' => 'Le champ nom est obligatoire.',
                'email' => 'Le champ adresse e-mail est obligatoire.',
                'message' => 'Le champ message est obligatoire.',
            ]);
    }

    public function test_honeypot_filled_is_silently_ignored(): void
    {
        Mail::fake();

        $this->post(route('contact.store'), $this->payload(['site_web' => 'http://spam.example']))
            ->assertRedirect(route('contact.create'))
            ->assertSessionHas('success', self::FLASH);

        $this->assertSame(0, ContactMessage::count());
        Mail::assertNothingQueued();
    }

    public function test_message_kept_when_mail_queue_fails(): void
    {
        Mail::shouldReceive('to')->andThrow(new \RuntimeException('file d\'attente indisponible'));
        $log = Log::spy();

        $this->post(route('contact.store'), $this->payload())
            ->assertRedirect(route('contact.create'))
            ->assertSessionHas('success', self::FLASH);

        $this->assertSame(1, ContactMessage::count());
        $log->shouldHaveReceived('error')->once();
    }

    public function test_throttled_after_five_posts_with_french_message(): void
    {
        Mail::fake();

        for ($i = 0; $i < 5; $i++) {
            $this->post(route('contact.store'), $this->payload(['message' => "Message $i"]))->assertRedirect();
        }

        $this->from(route('contact.create'))->post(route('contact.store'), $this->payload())
            ->assertRedirect(route('contact.create'))
            ->assertSessionHas('error', 'Trop d\'envois en peu de temps. Réessayez dans une minute.');
    }

    public function test_double_submission_is_stored_and_mailed_once(): void
    {
        Mail::fake();

        $this->post(route('contact.store'), $this->payload())->assertSessionHas('success', self::FLASH);
        $this->post(route('contact.store'), $this->payload())->assertSessionHas('success', self::FLASH);

        $this->assertSame(1, ContactMessage::count());
        Mail::assertQueuedCount(1);
    }

    public function test_expired_page_gives_french_message(): void
    {
        Route::post('/_test-419', fn () => abort(419));

        $this->from(route('contact.create'))->post('/_test-419')
            ->assertRedirect(route('contact.create'))
            ->assertSessionHas('error', 'La page a expiré. Merci de renvoyer votre message.');
    }

    public function test_contact_page_gives_the_form_a_csrf_token_for_a_native_post(): void
    {
        // HTML pré-rendu (SSR) : le formulaire peut être envoyé avant le JavaScript, en POST classique
        // (jamais en GET, qui mettrait le nom, l'e-mail et le message dans l'adresse et les journaux)
        $this->get(route('contact.create'))->assertInertia(fn ($page) => $page->where('csrf', csrf_token()));
    }
}
