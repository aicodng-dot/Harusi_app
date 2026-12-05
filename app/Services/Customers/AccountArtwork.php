<?php

namespace App\Services\Customers;

use App\Models\User;
use App\Support\LandingDesigns;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

/**
 * The account's chosen sample design or private uploaded artwork, shared by the
 * website and the Android app.
 */
class AccountArtwork
{
    /** @return array<string, array<int, mixed>> */
    public static function uploadRules(): array
    {
        return ['artwork' => ['required', 'file', 'mimes:jpg,jpeg,png,webp,pdf', 'max:10240']];
    }

    public function validateDesign(array $input): string
    {
        return Validator::make($input, [
            'design' => ['required', 'string', Rule::in(array_keys(LandingDesigns::CARDS))],
        ])->validate()['design'];
    }

    public function selectDesign(User $user, string $design): void
    {
        $user->forceFill(['preferred_invitation_design' => $design])->save();
    }

    /** Stores the new file privately, then replaces (and removes) the previous one. */
    public function replace(User $account, UploadedFile $file): void
    {
        $disk = Storage::disk('invitations');
        $path = $disk->putFile('account-artwork/'.$account->getKey(), $file);

        try {
            $previous = DB::transaction(function () use ($account, $path): ?string {
                $user = User::query()->lockForUpdate()->findOrFail($account->getKey());
                $previous = $user->invitation_artwork_path;
                $user->forceFill([
                    'invitation_artwork_path' => $path,
                    'preferred_invitation_design' => null,
                ])->save();

                return $previous;
            });
        } catch (\Throwable $exception) {
            $disk->delete($path);
            throw $exception;
        }

        if ($previous !== null) {
            try {
                $disk->delete($previous);
            } catch (\Throwable $exception) {
                report($exception);
            }
        }
    }
}
