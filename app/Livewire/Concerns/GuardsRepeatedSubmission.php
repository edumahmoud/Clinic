<?php

declare(strict_types=1);

namespace App\Livewire\Concerns;

use App\Support\SubmissionGuard;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;

/**
 * The screen half of "one press, one change".
 *
 * `$submission` travels with the component: the page is rendered with one token, every
 * request that page sends carries it, and the token is replaced the moment a press has
 * been claimed. Two presses from the same rendered page therefore carry the same token,
 * the second one finds the claim taken, and nothing runs twice - which is what a thumb
 * that hit the button twice, on a connection slow enough to keep the button live, gets.
 *
 * One line at the top of an action is the whole contract:
 *
 *     if (! $this->claimOnce('add-branch')) {
 *         return;
 *     }
 */
trait GuardsRepeatedSubmission
{
    /** The token this rendered page submits under. Empty until the first press. */
    public string $submission = '';

    /** True when this press was a repeat of one already claimed, so nothing ran. */
    public bool $repeatIgnored = false;

    /**
     * Claim this press. False means somebody already claimed it and the work must not run.
     */
    protected function claimOnce(string $action): bool
    {
        $this->repeatIgnored = false;

        $actor = Auth::guard('web')->user();
        $actorId = $actor === null ? null : (string) $actor->getAuthIdentifier();

        // A page that has not been answered yet presses under the component's own id:
        // it is one page, so every press it sends is one press - and two pages opened
        // by the same person are two different ids, never one claim.
        $token = $this->submission;

        if ($token === '') {
            // A page that has not been answered yet presses under the component's own
            // id: it is one page, so every press it sends is one press - and two pages
            // opened by the same person are two different ids, never one claim.
            $token = (string) ($this->getId() ?? '');

            if ($token === '') {
                // No identity to borrow (a component driven outside a request): give it
                // one and keep it, so its own second press is still the same press.
                $token = (string) Str::uuid();
                $this->submission = $token;
            }
        }
        $key = SubmissionGuard::key($action, $actorId, $token);

        if (! SubmissionGuard::claim($key, $action, $actorId)) {
            $this->repeatIgnored = true;

            return false;
        }

        // Answered from here on: the next deliberate press is a new press.
        $this->submission = (string) Str::uuid();

        return true;
    }
}
