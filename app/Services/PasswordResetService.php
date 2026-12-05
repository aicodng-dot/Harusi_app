<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Contracts\Auth\PasswordBroker;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password as PasswordRule;
use Illuminate\Validation\ValidationException;

/**
 * Password-reset rules shared by the website reset form and the Android app API:
 * link validity, input validation and the locked reset transaction.
 */
class PasswordResetService
{
    public const INVALID_RESET = 'This password reset link is invalid or expired. Request a new link and try again.';

    /** Link validity is read through the broker against an eligible account only. */
    public function linkValid(string $token, string $email): bool
    {
        $user = $email === '' || strlen($token) > 255 ? null : User::query()
            ->where('email', $email)
            ->where('is_active', true)
            ->whereIn('role', [User::ROLE_ADMIN, User::ROLE_SCANNER, User::ROLE_CUSTOMER])
            ->first();

        return $user !== null && Password::broker('users')->tokenExists($user, $token);
    }

    public function expireMinutes(): int
    {
        return (int) config('auth.passwords.users.expire', 60);
    }

    /**
     * Validates and applies a reset. Every failure is a ValidationException:
     * field errors, `form` for storage failure, `email` for an invalid link.
     *
     * @throws ValidationException
     */
    public function reset(array $input, string $language): void
    {
        $validated = Validator::make($input, [
            'token' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:255'],
            'password' => [
                'bail', 'required', 'string', 'confirmed', PasswordRule::min(8),
                function (string $attribute, string $value, \Closure $fail) use ($language): void {
                    if (strlen($value) > 72 || str_contains($value, "\0")) {
                        $fail(__('register.password_error', [], $language));
                    }
                },
            ],
        ], [
            'password.required' => __('password_reset.password_required', [], $language),
            'password.confirmed' => __('password_reset.password_mismatch', [], $language),
            'password.*' => __('password_reset.password_min', [], $language),
        ])->validate();

        $broker = Password::broker('users');
        $connection = $broker->getRepository()->getConnection();

        try {
            $status = $this->performReset($broker, $connection, $validated);
        } catch (QueryException $exception) {
            // Never report the exception itself: its bindings include the new hash.
            Log::error('Password reset unavailable.', ['exception_type' => $exception::class]);

            throw ValidationException::withMessages([
                'form' => __('password_reset.unexpected_error', [], $language),
            ]);
        }

        if ($status !== Password::PASSWORD_RESET) {
            throw ValidationException::withMessages(['email' => self::INVALID_RESET]);
        }
    }

    private function performReset(PasswordBroker $broker, ConnectionInterface $connection, array $validated): string
    {
        // Both contenders serialize on the user and token rows. Token validation,
        // password replacement and token deletion share the same transaction.
        return $connection->transaction(function () use ($broker, $connection, $validated): string {
            User::on($connection->getName())->where('email', $validated['email'])->lockForUpdate()->first();
            $connection->table(config('auth.passwords.users.table'))
                ->where('email', $validated['email'])->lockForUpdate()->first();

            return $broker->reset($validated + [
                'is_active' => true,
                'role' => [User::ROLE_ADMIN, User::ROLE_SCANNER, User::ROLE_CUSTOMER],
            ], function (User $user, string $password): void {
                $user->forceFill(['password' => Hash::make($password), 'remember_token' => Str::random(60)])->save();
                $user->tokens()->delete();
                event(new PasswordReset($user));
            });
        });
    }
}
