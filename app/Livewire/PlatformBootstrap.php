<?php

declare(strict_types=1);

namespace App\Livewire;

use App\Models\User;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Validate;
use Livewire\Component;

/**
 * The first platform administrator, made from the browser.
 *
 * Platform authority cannot be granted over HTTP, so someone has to hold it first — but
 * a deployment with no shell has nobody to run the artisan command. This screen is that
 * one deliberate act, and it closes behind itself: once an active platform administrator
 * exists the page is a 404, so it is a bootstrap and not a second front door.
 *
 * The account it creates is held on the change-password screen like any other account
 * whose password somebody else chose.
 */
#[Layout('components.layouts.guest')]
final class PlatformBootstrap extends Component
{
    #[Validate('required|string|min:2|max:255')]
    public string $name = '';

    #[Validate('required|string|email:rfc|max:254')]
    public string $email = '';

    #[Validate('required|string|min:12|same:password')]
    public string $password = '';

    #[Validate('required|string')]
    public string $passwordConfirmation = '';

    public ?string $refusal = null;

    public function mount(): void
    {
        $this->guard();
    }

    public function create(): void
    {
        $this->guard();

        $this->refusal = null;

        $this->validate([
            'name' => ['required', 'string', 'min:2', 'max:255'],
            'email' => ['required', 'string', 'email:rfc', 'max:254'],
            'password' => ['required', 'string', 'min:12', 'same:password'],
        ]);

        $email = Str::lower(trim($this->email));

        if (DB::table('users')->where('email', $email)->exists()) {
            $this->refusal = __('app.platform_bootstrap.email_taken');

            return;
        }

        $now = now();
        $userId = (string) Str::uuid();

        DB::transaction(function () use ($email, $userId, $now): void {
            DB::table('users')->insert([
                'id' => $userId,
                'name' => trim($this->name),
                'email' => $email,
                'password' => Hash::make($this->password),
                'password_change_required' => true,
                'account_status' => 'active',
                'created_at' => $now,
                'updated_at' => $now,
            ]);

            DB::table('platform_role_assignments')->insert([
                'id' => (string) Str::uuid(),
                'user_id' => $userId,
                'role' => 'platform_admin',
                'status' => 'active',
                'starts_at' => $now,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        });

        $user = User::query()->findOrFail($userId);

        Auth::login($user);

        // The same first sign-in every account somebody else created goes through: the
        // number if there is one, then the password. The administrator who just set this
        // password up is signed in, and the flow carries them to the password step.
        $this->redirectRoute('onboarding');
    }

    /**
     * The door closes once somebody holds platform authority.
     */
    private function guard(): void
    {
        $exists = DB::table('platform_role_assignments')
            ->where('role', 'platform_admin')
            ->where('status', 'active')
            ->whereNull('revoked_at')
            ->exists();

        abort_if($exists, 404);
    }

    public function render(): mixed
    {
        return view('livewire.platform-bootstrap');
    }
}
