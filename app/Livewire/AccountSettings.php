<?php

declare(strict_types=1);

namespace App\Livewire;

use App\Livewire\Concerns\GuardsRepeatedSubmission;
use App\Models\User;
use App\Support\Avatars;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Validate;
use Livewire\Component;
use Livewire\WithFileUploads;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;

/**
 * The account's own screen: the person's name and picture, the password only they know,
 * the language the screens speak, and the look they read them in.
 *
 * Nothing here touches the clinic. This is the signed-in person's own row, and every
 * write on it is theirs. A picture is kept in the row and served by a route of its own,
 * for the same reason the centre's logo is: a disk this runs on survives neither a
 * deploy nor a host without a public path.
 */
#[Layout('components.layouts.app')]
final class AccountSettings extends Component
{
    use GuardsRepeatedSubmission;
    use WithFileUploads;

    /** The themes the account may pick: the app's own light, and the dark one. */
    public const THEMES = ['light', 'dark'];

    /** The colours the account may pick. `brand` is the centre's own coral. */
    public const ACCENTS = ['brand', 'teal', 'lime', 'peach', 'ink'];

    /** The two languages the screens are written in: standard Arabic, and English. */
    public const LOCALES = ['ar', 'ar-EG', 'en'];

    #[Validate('required|string|min:2|max:255')]
    public string $name = '';

    public string $locale = 'ar';

    public string $theme = 'light';

    public string $accent = 'brand';

    /** The new picture, held here until the person presses save. */
    #[Validate('nullable|image|max:2048')]
    public mixed $photo = null;

    #[Validate('required|string')]
    public string $currentPassword = '';

    #[Validate('required|string|min:12|different:currentPassword')]
    public string $password = '';

    #[Validate('required|string|same:password')]
    public string $passwordConfirmation = '';

    public ?string $notice = null;

    public ?string $refusal = null;

    public function mount(): void
    {
        $user = $this->user();

        $this->name = (string) $user->name;
        // A language the screens no longer carry falls back to the standard Arabic
        // rather than leaving the person on a set that has no words.
        $saved = (string) ($user->locale ?? session('locale') ?? app()->getLocale());
        $this->locale = in_array($saved, self::LOCALES, true) ? $saved : 'ar';
        $this->theme = (string) ($user->theme ?? 'light');
        $this->accent = (string) ($user->accent ?? 'brand');

        // A change that reloads the page to draw itself (the language, the look) says
        // what it did on the page it lands on.
        $said = session('account_notice');

        if (is_string($said) && $said !== '') {
            $this->notice = $said;
        }
    }

    public function saveName(): void
    {
        if (! $this->claimOnce('account-name')) {
            return;
        }

        $this->notice = null;
        $this->refusal = null;

        $this->validateOnly('name');

        $name = trim($this->name);

        $this->user()->forceFill(['name' => $name])->save();
        $this->name = $name;
        $this->notice = __('app.account.name_saved');
    }

    public function savePhoto(): void
    {
        if (! $this->claimOnce('account-photo')) {
            return;
        }

        $this->notice = null;
        $this->refusal = null;

        $this->validateOnly('photo');

        if ($this->photo === null) {
            $this->refusal = __('app.account.photo_missing');

            return;
        }

        // The bytes go in the row, not on the disk: the disk keeps neither the file nor
        // a public path to it, and the picture has to survive a deploy.
        $bytes = (string) file_get_contents($this->photo->getRealPath());
        $checksum = hash('sha256', $bytes);
        $now = now();

        DB::table('user_avatars')->updateOrInsert(
            ['user_id' => (string) $this->user()->id],
            [
                'id' => (string) Str::uuid(),
                'mime_type' => (string) $this->photo->getMimeType(),
                'byte_size' => strlen($bytes),
                'bytes_base64' => base64_encode($bytes),
                'checksum' => $checksum,
                'updated_at' => $now,
                'created_at' => $now,
            ],
        );

        // A doctor's face is the same picture: the profile the marketplace reads gets
        // its address, so a patient choosing a doctor sees the face that was just saved.
        $this->publishToDoctorProfile($checksum);

        $this->photo = null;
        $this->notice = __('app.account.photo_saved');
    }

    public function removePhoto(): void
    {
        if (! $this->claimOnce('account-photo-remove')) {
            return;
        }

        $this->notice = null;
        $this->refusal = null;

        DB::table('user_avatars')->where('user_id', (string) $this->user()->id)->delete();
        $this->publishToDoctorProfile(null);

        $this->notice = __('app.account.photo_removed');
    }

    public function savePassword(): void
    {
        if (! $this->claimOnce('account-password')) {
            return;
        }

        $this->notice = null;
        $this->refusal = null;

        $this->validateOnly('currentPassword');
        $this->validateOnly('password');
        $this->validateOnly('passwordConfirmation');

        $user = $this->user();

        // Proving you hold the current password is what makes this a step the person
        // took, not a step somebody who found an open session took.
        if ($user->password === null || Hash::check($this->currentPassword, (string) $user->password) === false) {
            $this->refusal = __('app.password_change.invalid');

            return;
        }

        $user->forceFill([
            'password' => Hash::make($this->password),
            'password_change_required' => false,
        ])->save();

        // A bearer token issued under the old password is a token somebody else may
        // hold. The browser session stays: it is the session that made the change.
        DB::table('personal_access_tokens')->where('tokenable_id', (string) $user->id)->delete();

        $this->currentPassword = '';
        $this->password = '';
        $this->passwordConfirmation = '';

        $this->notice = __('app.password_change.changed');
    }

    public function saveLanguage(string $locale): void
    {
        if (! $this->claimOnce('account-language')) {
            return;
        }

        $this->notice = null;
        $this->refusal = null;

        if (! in_array($locale, self::LOCALES, true)) {
            $this->refusal = __('app.account.language_refused');

            return;
        }

        $this->user()->forceFill(['locale' => $locale])->save();
        session(['locale' => $locale]);

        $this->reload(__('app.account.language_saved'));
    }

    public function saveAppearance(): void
    {
        if (! $this->claimOnce('account-appearance')) {
            return;
        }

        $this->notice = null;
        $this->refusal = null;

        if (! in_array($this->theme, self::THEMES, true) || ! in_array($this->accent, self::ACCENTS, true)) {
            $this->refusal = __('app.account.appearance_refused');

            return;
        }

        $this->user()->forceFill(['theme' => $this->theme, 'accent' => $this->accent])->save();

        $this->reload(__('app.account.appearance_saved'));
    }

    public function render(): mixed
    {
        $user = $this->user();

        return view('livewire.account-settings', [
            'photoUrl' => Avatars::urlFor((string) $user->id),
            'themes' => self::THEMES,
            'accents' => self::ACCENTS,
            'locales' => self::LOCALES,
        ]);
    }

    /**
     * Draw the whole page again, with what just changed already on it.
     *
     * The language and the look live on the <html> element, which a Livewire update
     * does not redraw, so the page is asked for again rather than half-changed.
     */
    private function reload(string $said): void
    {
        session()->flash('account_notice', $said);

        $this->redirect(route('account'));
    }

    /**
     * The doctor's own profile carries the picture's address, and only that.
     *
     * The row is one picture; this is the copy of its URL that the patient's app reads,
     * so a picture saved on the account is the picture the marketplace draws.
     */
    private function publishToDoctorProfile(?string $checksum): void
    {
        $profileId = DB::table('doctor_profiles')
            ->where('user_id', (string) $this->user()->id)
            ->value('id');

        if ($profileId === null) {
            return;
        }

        DB::table('doctor_profiles')->where('id', (string) $profileId)->update([
            'photo_url' => $checksum === null
                ? null
                : route('doctors.photo.show', ['doctor' => (string) $profileId, 'v' => substr($checksum, 0, 12)]),
            'updated_at' => now(),
        ]);
    }

    private function user(): User
    {
        $user = Auth::guard('web')->user();

        if (! $user instanceof User) {
            // A thrown refusal, not abort(): the analyser reads a throw as the end of the
            // path, so the answer below is a User and not the contract's nullable one.
            throw new AccessDeniedHttpException;
        }

        return $user;
    }
}
