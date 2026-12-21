<?php

declare(strict_types=1);

namespace App\Auth;

use Exception;
use Illuminate\Http\JsonResponse;

/**
 * A refused sign-in, with the reason a screen can branch on.
 *
 * The body keeps the shape a form already reads - `errors.email` - and adds `reason`,
 * so a screen says "no account with this address" or "the password is wrong" without
 * matching on translated text. The reason names neither a role nor a centre.
 */
final class LoginRefused extends Exception
{
    public function __construct(private readonly string $reason, string $message)
    {
        parent::__construct($message);
    }

    public function reason(): string
    {
        return $this->reason;
    }

    public function render(): JsonResponse
    {
        return response()->json([
            'message' => $this->getMessage(),
            'reason' => $this->reason,
            'errors' => ['email' => [$this->getMessage()]],
        ], 422);
    }
}
