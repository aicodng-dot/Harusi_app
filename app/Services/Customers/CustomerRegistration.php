<?php

namespace App\Services\Customers;

use App\Models\User;
use App\Services\PhoneNumberService;
use App\Support\LandingDesigns;
use Illuminate\Database\QueryException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Customer self-registration shared by the website form and the Android app API.
 * One set of normalization, validation rules, messages and account defaults.
 */
class CustomerRegistration
{
    public function __construct(private readonly PhoneNumberService $phones) {}

    /**
     * Validates the request and creates the customer account.
     *
     * @return array{user: User, design: ?string, language: string}
     *
     * @throws ValidationException
     */
    public function register(Request $request, string $language): array
    {
        $phones = $this->phones;
        if (is_string($request->input('email'))) {
            $request->merge(['email' => Str::lower(trim($request->input('email')))]);
        }
        if (is_string($request->input('phone_number'))) {
            $phone = trim($request->input('phone_number'));
            $request->merge(['phone_number' => $phones->normalize($phone) ?? $phone]);
        }

        // Existing clients can still supply their optional profile fields.
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:120', 'not_regex:/[\x00-\x1F\x7F]/u'],
            'email' => [
                'bail', 'required', 'string', 'email', 'max:160',
                function (string $attribute, mixed $value, \Closure $fail) use ($language): void {
                    if (User::query()->useWritePdo()->whereRaw('LOWER(email) = ?', [$value])->exists()) {
                        $fail(__('register.identity_exists', [], $language));
                    }
                },
            ],
            'phone_number' => [
                'bail', 'nullable', 'string', 'max:40',
                function (string $attribute, mixed $value, \Closure $fail) use ($phones, $language): void {
                    if ($phones->normalize($value) === null) {
                        $fail(__('register.phone_error', [], $language));
                    }
                },
                Rule::unique('users', 'phone_number'),
            ],
            'password' => [
                'bail', 'required', 'string', 'min:8',
                function (string $attribute, string $value, \Closure $fail) use ($language): void {
                    if (strlen($value) > 72 || str_contains($value, "\0")) {
                        $fail(__('register.password_error', [], $language));
                    }
                },
                Rule::when($request->exists('password_confirmation'), ['confirmed']),
            ],
            'preferred_language' => ['sometimes', 'required', 'string', Rule::in(User::SUPPORTED_LANGUAGES)],
            'terms' => ['accepted'],
            'design' => ['nullable', 'string', Rule::in([...array_keys(LandingDesigns::CARDS), 'own'])],
        ], [
            'name.*' => __('register.name_error', [], $language),
            'email.required' => __('register.email_error', [], $language),
            'email.string' => __('register.email_error', [], $language),
            'email.email' => __('register.email_error', [], $language),
            'email.max' => __('register.email_error', [], $language),
            'phone_number.unique' => __('register.identity_exists', [], $language),
            'phone_number.*' => __('register.phone_error', [], $language),
            'password.confirmed' => __('register.password_mismatch', [], $language),
            'password.*' => __('register.password_error', [], $language),
            'preferred_language.*' => __('register.language_error', [], $language),
            'terms.*' => __('register.terms_required', [], $language),
            'design.*' => __('landing.design_error', [], $language),
        ]);

        $design = $validated['design'] ?? null;
        $preferredLanguage = $validated['preferred_language'] ?? $language;
        try {
            $user = new User([
                'name' => $validated['name'],
                'email' => $validated['email'],
                'phone_number' => $validated['phone_number'] ?? null,
                'password' => $validated['password'],
                'preferred_language' => $preferredLanguage,
                'role' => User::ROLE_CUSTOMER,
            ]);
            $user->forceFill([
                'preferred_invitation_design' => $design === 'own' ? null : $design,
                'terms_accepted_at' => now(),
            ])->save();
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages([
                'email' => __('register.identity_exists', [], $language),
            ]);
        } catch (QueryException $exception) {
            Log::error('Account registration unavailable.', ['exception_type' => $exception::class]);

            throw ValidationException::withMessages([
                'form' => __('register.unexpected_error', [], $language),
            ]);
        }

        return ['user' => $user, 'design' => $design, 'language' => $preferredLanguage];
    }
}
