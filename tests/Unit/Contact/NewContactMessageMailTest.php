<?php

namespace Tests\Unit\Contact;

use App\Contact\Mail\NewContactMessageMail;
use App\Contact\Models\ContactMessage;
use Illuminate\Contracts\Queue\ShouldQueue;
use Tests\TestCase;

class NewContactMessageMailTest extends TestCase
{
    public function test_mail_is_queued_with_retries(): void
    {
        config(['site.name' => 'Site Test']);
        $mail = new NewContactMessageMail(new ContactMessage([
            'name' => 'Jeanne', 'email' => 'jeanne@example.com', 'message' => 'Bonjour',
        ]));

        $this->assertInstanceOf(ShouldQueue::class, $mail);
        $this->assertSame(3, $mail->tries);
        $this->assertSame(60, $mail->backoff);
        $mail->assertHasSubject('Nouveau message de contact — Site Test');
        $mail->assertSeeInHtml('Bonjour');
    }
}
