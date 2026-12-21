<?php

declare(strict_types=1);

namespace App\Auth;

/**
 * Why a sign-in code did not arrive.
 *
 * A client that is only told "it did not work" invents a reason, and the invention is
 * always worse than the truth: the app told a patient their number could not receive
 * WhatsApp when the provider had simply run out of credit. So every refusal carries a
 * code from this closed set, and a sentence that belongs to that code.
 *
 * The set is closed on purpose. A provider's own vocabulary is wider than a person can
 * act on, and it changes without notice, so the provider's code is mapped into one of
 * these and the original travels beside it in `provider_code`, unmapped and unedited:
 * nothing is invented, and support still has the provider's word.
 *
 * Whose refusal it is stays visible: a `code_*` reason is ours (a limit we keep, a code
 * that expired), a `provider_*` reason is the provider's, and `delivery_unknown` is us
 * admitting we could not read the answer.
 */
final class CodeRefusal
{
    /** Ours: the number, or a limit this platform keeps. */
    public const PHONE_INVALID = 'phone_invalid';

    public const CODE_RECENTLY_SENT = 'code_recently_sent';

    public const CODE_LIMIT_REACHED = 'code_limit_reached';

    public const CODE_ATTEMPTS_EXHAUSTED = 'code_attempts_exhausted';

    public const CODE_EXPIRED = 'code_expired';

    /** The provider's: mapped from its own code, never guessed. */
    public const CHANNEL_DISABLED = 'channel_disabled';

    public const PROVIDER_CREDIT_EXHAUSTED = 'provider_credit_exhausted';

    public const PROVIDER_RATE_LIMITED = 'provider_rate_limited';

    public const PROVIDER_NUMBER_UNREACHABLE = 'provider_number_unreachable';

    public const PROVIDER_UNAVAILABLE = 'provider_unavailable';

    public const PROVIDER_REFUSED = 'provider_refused';

    /** Neither: we could not read what the provider said. */
    public const DELIVERY_UNKNOWN = 'delivery_unknown';

    /**
     * Not a delivery reason but the answer's own word: the message never left, so the
     * request is not a success. Every door that hands out a code answers with it when
     * the provider did not take the message.
     */
    public const CODE_NOT_SENT = 'code_not_sent';

    /**
     * The provider's code, mapped into this set.
     *
     * `$status` is the HTTP status the provider answered with, used only when it carries
     * a meaning the body does not (429 is a rate limit whatever the body says).
     */
    public static function fromProvider(?string $code, ?int $status = null): string
    {
        $code = $code === null ? '' : trim($code);

        if ($code === '') {
            return $status === 429 ? self::PROVIDER_RATE_LIMITED : self::DELIVERY_UNKNOWN;
        }

        $normalized = strtoupper($code);

        return match (true) {
            in_array($normalized, self::CREDIT_CODES, true) => self::PROVIDER_CREDIT_EXHAUSTED,
            in_array($normalized, self::RATE_CODES, true) => self::PROVIDER_RATE_LIMITED,
            in_array($normalized, self::UNREACHABLE_CODES, true) => self::PROVIDER_NUMBER_UNREACHABLE,
            in_array($normalized, self::DISABLED_CODES, true) => self::CHANNEL_DISABLED,
            in_array($normalized, self::UNAVAILABLE_CODES, true) => self::PROVIDER_UNAVAILABLE,
            default => self::PROVIDER_REFUSED,
        };
    }

    /** The reasons this class speaks for, so a caller can tell it apart from the rest. */
    public static function covers(string $reason): bool
    {
        return in_array($reason, self::ALL, true);
    }

    /** The sentence a person reads. Every code in the set has one; none falls back to "other". */
    public static function message(string $reason): string
    {
        $key = 'errors.code.'.$reason;
        $line = __($key);

        return $line === $key ? __('errors.code.delivery_unknown') : $line;
    }

    /** @var array<int, string> */
    private const ALL = [
        self::PHONE_INVALID,
        self::CODE_RECENTLY_SENT,
        self::CODE_LIMIT_REACHED,
        self::CODE_ATTEMPTS_EXHAUSTED,
        self::CODE_EXPIRED,
        self::CHANNEL_DISABLED,
        self::PROVIDER_CREDIT_EXHAUSTED,
        self::PROVIDER_RATE_LIMITED,
        self::PROVIDER_NUMBER_UNREACHABLE,
        self::PROVIDER_UNAVAILABLE,
        self::PROVIDER_REFUSED,
        self::DELIVERY_UNKNOWN,
    ];

    /** @var array<int, string> The provider is out of credit or over its quota. */
    private const CREDIT_CODES = [
        'FREE_TRIAL_EXHAUSTED',
        'TRIAL_EXHAUSTED',
        'INSUFFICIENT_CREDIT',
        'INSUFFICIENT_BALANCE',
        'QUOTA_EXCEEDED',
        'BILLING_REQUIRED',
        'PAYMENT_REQUIRED',
        'ACCOUNT_SUSPENDED',
    ];

    /** @var array<int, string> Too many messages, now or in this window. */
    private const RATE_CODES = [
        'PROVIDER_RATE_LIMITED',
        'RATE_LIMITED',
        'RATE_LIMIT_EXCEEDED',
        'TOO_MANY_REQUESTS',
    ];

    /** @var array<int, string> The number cannot receive this message. */
    private const UNREACHABLE_CODES = [
        'INVALID_PHONE',
        'INVALID_RECIPIENT',
        'RECIPIENT_INVALID',
        'PHONE_NOT_ON_WHATSAPP',
        'NOT_ON_WHATSAPP',
        'WHATSAPP_NOT_AVAILABLE',
        'UNREACHABLE',
    ];

    /** @var array<int, string> The channel itself is switched off. */
    private const DISABLED_CODES = [
        'NO_PROVIDER',
        'CHANNEL_DISABLED',
        'WHATSAPP_DISABLED',
        'CHANNEL_NOT_CONFIGURED',
    ];

    /** @var array<int, string> The provider could not be reached at all. */
    private const UNAVAILABLE_CODES = [
        'PROVIDER_UNREACHABLE',
        'PROVIDER_UNAVAILABLE',
        'SERVICE_UNAVAILABLE',
        'TIMEOUT',
    ];
}
