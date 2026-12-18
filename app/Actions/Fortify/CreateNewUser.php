<?php

namespace App\Actions\Fortify;

use App\Concerns\PasswordValidationRules;
use App\Concerns\ProfileValidationRules;
use App\Models\InviteCode;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use Laravel\Fortify\Contracts\CreatesNewUsers;

// Accounts are invite-only: a usable code is spent on sign-up
class CreateNewUser implements CreatesNewUsers
{
    use PasswordValidationRules, ProfileValidationRules;

    /**
     * @param  array<string, string>  $input
     */
    public function create(array $input): User
    {
        Validator::make($input, [
            ...$this->profileRules(),
            'password' => $this->passwordRules(),
            'invite_code' => ['required', 'string', 'max:40'],
        ])->validate();

        return DB::transaction(function () use ($input) {
            $invite = InviteCode::query()->where('code', strtoupper(trim($input['invite_code'])))->lockForUpdate()->first();
            if (! $invite?->usable()) {
                throw ValidationException::withMessages(['invite_code' => 'That invite code is not valid or has been used.']);
            }
            $invite->update(['uses_left' => $invite->uses_left - 1, 'used' => $invite->used + 1]);

            return User::create([
                'name' => $input['name'],
                'email' => $input['email'],
                'password' => $input['password'],
            ]);
        });
    }
}
