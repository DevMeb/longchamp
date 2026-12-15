<?php

namespace App\Contact\Actions;

use App\Contact\Mail\NewContactMessageMail;
use App\Contact\Models\ContactMessage;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Throwable;

class SubmitContactMessage
{
    public const DUPLICATE_WINDOW_MINUTES = 10;

    /**
     * Enregistre d'abord le message (filet de sécurité), puis met le mail en file.
     * Si la mise en file échoue, le message reste en base et l'erreur est journalisée.
     *
     * @param  array<string, mixed>  $data  champs validés par StoreContactMessageRequest
     */
    public function handle(array $data): ContactMessage
    {
        // Double clic, renvoi après retour arrière, connexion lente : un message identique
        // reçu il y a moins de 10 minutes n'est ni réenregistré ni renvoyé.
        $duplicate = ContactMessage::query()
            ->where('email', $data['email'])
            ->where('message', $data['message'])
            ->where('created_at', '>=', now()->subMinutes(self::DUPLICATE_WINDOW_MINUTES))
            ->first();
        if ($duplicate) {
            return $duplicate;
        }

        $message = ContactMessage::create($data);

        try {
            Mail::to(config('company.email'))->queue(new NewContactMessageMail($message));
        } catch (Throwable $e) {
            Log::error('Message de contact enregistré mais mail non mis en file', [
                'contact_message_id' => $message->id,
                'exception' => $e->getMessage(),
            ]);
        }

        return $message;
    }
}
