<?php

use App\Contact\Models\ContactMessage;
use Illuminate\Support\Facades\Schedule;

// Purge des messages de contact au-delà de la durée de conservation annoncée (12 mois)
Schedule::command('model:prune', ['--model' => [ContactMessage::class]])->daily();
