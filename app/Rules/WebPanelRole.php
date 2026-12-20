<?php

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/** Only Admins, Super Admins and Sub Admins sign in on the website. */
class WebPanelRole implements ValidationRule
{
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (in_array($value, ['Supervisor', 'Vendor'], true)) {
            $fail('Supervisors and vendors sign in from the mobile app, not the website.');
        } elseif (! in_array($value, ['Admin', 'SuperAdmin', 'SubAdmin'], true)) {
            $fail('The selected role is invalid.');
        }
    }
}
