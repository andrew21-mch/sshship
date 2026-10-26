<?php

namespace App\Rules;

use App\Services\TurnstileVerifier;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

class ValidTurnstileToken implements ValidationRule
{
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! config('services.turnstile.enabled')) {
            return;
        }

        if (! is_string($value) || trim($value) === '') {
            $fail('Please complete the bot verification challenge.');

            return;
        }

        if (! app(TurnstileVerifier::class)->verify($value, request()->ip())) {
            $fail('Bot verification failed. Please try again.');
        }
    }
}
