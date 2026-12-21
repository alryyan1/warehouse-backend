<?php

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Support\Facades\DB;

/**
 * Fails when the referenced row exists but is deactivated (is_active = false).
 * Pair it with an `exists:` rule, which reports rows that don't exist at all.
 */
class Active implements ValidationRule
{
    public function __construct(private readonly string $table) {}

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (DB::table($this->table)->where('id', $value)->where('is_active', false)->exists()) {
            $fail(':attribute موقوف');
        }
    }
}
