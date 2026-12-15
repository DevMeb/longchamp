<?php

namespace App\Auth\Http\Requests;

use Illuminate\Auth\Events\Lockout;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Connexion par mot de passe seul (décision du 15/12/2026), compensée par un blocage temporaire :
 * - par appareil (e-mail + adresse IP) : 5 mauvais mots de passe ;
 * - par compte, toutes adresses confondues : 20, contre une attaque répartie sur plusieurs machines.
 * Un téléphone resté connecté n'est pas touché par le blocage.
 */
class LoginRequest extends FormRequest
{
    public const int ESSAIS_PAR_APPAREIL = 5;

    public const int ESSAIS_PAR_COMPTE = 20;

    public const int BLOCAGE_EN_MINUTES = 15;

    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        if (is_string($this->input('email'))) {
            $this->merge(['email' => Str::lower(trim($this->input('email')))]);
        }
    }

    /** @return array<string, ValidationRule|array<mixed>|string> */
    public function rules(): array
    {
        return [
            // ascii : MySQL ignore les signes Unicode invisibles, le compteur d'essais non ; sans cette règle,
            // « patron<signe>@… » viserait le même compte avec un compteur neuf à chaque fois
            'email' => ['required', 'string', 'ascii', 'email', 'max:180'],
            'password' => ['required', 'string'],
        ];
    }

    public function attributes(): array
    {
        return ['email' => 'e-mail', 'password' => 'mot de passe'];
    }

    public function authenticate(): void
    {
        $limites = $this->limites();

        foreach ($limites as $cle => $essais) {
            if (RateLimiter::tooManyAttempts($cle, $essais)) {
                event(new Lockout($this));

                $minutes = max(1, (int) ceil(RateLimiter::availableIn($cle) / 60));

                throw ValidationException::withMessages([
                    'email' => 'Trop d’essais. Attendez '.$minutes.' '.($minutes > 1 ? 'minutes' : 'minute').' avant de recommencer, ou appelez Mehdi.',
                ]);
            }
        }

        if (! Auth::attempt($this->only('email', 'password'), $this->boolean('remember'))) {
            foreach (array_keys($limites) as $cle) {
                RateLimiter::hit($cle, self::BLOCAGE_EN_MINUTES * 60);
            }

            throw ValidationException::withMessages(['email' => 'E-mail ou mot de passe incorrect.']);
        }

        foreach (array_keys($limites) as $cle) {
            RateLimiter::clear($cle);
        }

        Auth::user()?->forceFill(['last_login_at' => now()])->save();
    }

    /** @return array<string, int> Clé de comptage → nombre d'essais permis */
    private function limites(): array
    {
        $email = Str::transliterate((string) $this->string('email'));

        return [
            'connexion:'.$email.'|'.$this->ip() => self::ESSAIS_PAR_APPAREIL,
            'connexion:'.$email => self::ESSAIS_PAR_COMPTE,
        ];
    }
}
