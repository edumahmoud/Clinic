<?php

declare(strict_types=1);

namespace App\Notifications\Campaigns;

use App\Notifications\Outbox;
use App\Notifications\Types\Offer;
use App\Notifications\Types\Registry;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * An offer: who it reaches, what it says, and the record of it going out.
 *
 * Sending is one write - the campaign row and the outbox event that carries it - and the
 * existing dispatcher does the rest: one in-app copy per person, one push per phone that
 * wants it, one delivery row per channel, the same retry and the same log as every
 * automatic message. That is what makes a composed message and an automatic one the same
 * animal, and why a new kind of offer needs no new sending code.
 */
final class CampaignSender
{
    /** Where a person turns these off, said in the message itself. */
    public const OFF_LINE_AR = 'يمكنك إيقاف هذه العروض من إعدادات الإشعارات في التطبيق.';

    public const OFF_LINE_EN = 'You can turn these offers off in the app\'s notification settings.';

    public function __construct(
        private readonly Audience $audience,
        private readonly Registry $types,
    ) {}

    /**
     * What the person composing it is shown before anything goes out.
     *
     * @param  array<string, mixed>  $filters
     * @return array<string, mixed>
     */
    public function preview(string $providerId, array $filters): array
    {
        $resolved = $this->audience->resolve($providerId, $filters);

        $sample = $resolved['user_ids'] === []
            ? []
            : DB::table('users')->whereIn('id', $resolved['user_ids'])->orderBy('name')->limit(5)->pluck('name')->all();

        return [
            'recipients' => count($resolved['user_ids']),
            'sample' => array_map('strval', $sample),
            'excluded' => $resolved['excluded'],
            'filter' => (string) ($filters['filter'] ?? 'attended_12m'),
        ];
    }

    /**
     * @param  array<string, mixed>  $input
     * @return array{campaign_id: string, recipients: int}
     */
    public function send(string $providerId, string $composedBy, array $input): array
    {
        $type = $this->types->byKey((string) ($input['type'] ?? 'offer'));

        if (! $type instanceof Offer) {
            throw new RuntimeException('campaign_type_unknown');
        }

        $title = trim((string) ($input['title'] ?? ''));
        $bodyAr = trim((string) ($input['body_ar'] ?? ''));
        $bodyEn = isset($input['body_en']) && trim((string) $input['body_en']) !== ''
            ? trim((string) $input['body_en'])."\n\n".self::OFF_LINE_EN
            : null;

        if ($title === '' || $bodyAr === '') {
            throw new RuntimeException('campaign_needs_words');
        }

        // The line is added here, not typed by the sender: a message that leaves without it
        // is one the person cannot get out of.
        $bodyAr .= "\n\n".self::OFF_LINE_AR;

        $filters = is_array($input['audience'] ?? null) ? $input['audience'] : [];
        $resolved = $this->audience->resolve($providerId, $filters);

        if ($resolved['user_ids'] === []) {
            throw new RuntimeException('campaign_has_no_audience');
        }

        $campaignId = (string) Str::uuid();
        $now = now();

        DB::table('notification_campaigns')->insert([
            'id' => $campaignId,
            'provider_id' => $providerId,
            'type' => $type->key(),
            'title' => $title,
            'body_ar' => $bodyAr,
            'body_en' => $bodyEn,
            'audience' => json_encode($filters, JSON_THROW_ON_ERROR),
            'audience_size' => count($resolved['user_ids']),
            'composed_by_user_id' => $composedBy,
            'status' => 'sent',
            'sent_at' => $now,
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        Outbox::record(
            Outbox::CAMPAIGN_OFFER,
            'campaign',
            $campaignId,
            [
                'campaign_id' => $campaignId,
                'title' => $title,
                'body_ar' => $bodyAr,
                'body_en' => $bodyEn,
            ],
            $resolved['user_ids'],
            $providerId,
        );

        return ['campaign_id' => $campaignId, 'recipients' => count($resolved['user_ids'])];
    }
}
