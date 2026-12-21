<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Auth\CodeRefusal;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Factory;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Http;
use Tests\Support\TenantFixtures;
use Tests\TestCase;

/**
 * Every refusal on the code door names itself.
 *
 * A client that is only told "it did not work" invents the reason, and the invention is
 * worse than the truth: the app told a patient their number could not receive WhatsApp
 * while the provider had simply run out of credit. Each test here asserts the reason the
 * client receives, so a client can never be left guessing again.
 */
final class PatientCodeRefusalTest extends TestCase
{
    use RefreshDatabase;
    use TenantFixtures;

    protected function setUp(): void
    {
        parent::setUp();

        // A provider that takes the message. These tests are about the door's own
        // limits and refusals, and a request that hits a limit must not be confused
        // with a message the provider refused: each test that needs the provider to
        // fail fakes its own answer over this one.
        $this->acceptProviderMessages();
    }

    public function test_an_invalid_number_says_phone_invalid(): void
    {
        $this->postJson('/api/v1/auth/patient/code', ['phone' => 'not-a-number'])
            ->assertStatus(422)
            ->assertJsonPath('errors.phone.0', 'phone_invalid');
    }

    public function test_a_second_request_inside_the_cooldown_says_code_recently_sent(): void
    {
        $this->makeRegisteredPatient('+201555000111');

        $this->postJson('/api/v1/auth/patient/code', ['phone' => '+201555000111'])->assertOk();

        $again = $this->postJson('/api/v1/auth/patient/code', ['phone' => '+201555000111']);

        $again->assertStatus(429)
            ->assertJsonPath('reason', CodeRefusal::CODE_RECENTLY_SENT)
            ->assertJsonPath('message', __('errors.code.code_recently_sent'))
            ->assertJsonStructure(['reason', 'message', 'retry_after']);
    }

    public function test_the_hourly_limit_says_code_limit_reached(): void
    {
        Config::set('services.authevo.key', 'test-key');

        Http::fake([
            '*/v1/otp/deliver' => Http::response(['data' => ['message_id' => 'msg-1']], 200),
        ]);

        $reasons = [];

        // The limit is configuration, so it is walked rather than assumed: the door must
        // answer with the limit's own reason whichever number it stops at. The cooldown
        // sits in front of the hourly limit, so the clock is moved past it between
        // requests - otherwise the test would only ever see the cooldown.
        $perHour = max(1, (int) config('throttles.patient_codes_per_hour', 5));

        $this->makeRegisteredPatient('+201555000222');

        for ($i = 0; $i < $perHour + 1; $i++) {
            $response = $this->postJson('/api/v1/auth/patient/code', ['phone' => '+201555000222']);
            $reasons[] = $response->json('reason');

            $this->travel(2)->minutes();

            if ($response->status() === 429 && $response->json('reason') === CodeRefusal::CODE_LIMIT_REACHED) {
                $response->assertJsonPath('message', __('errors.code.code_limit_reached'));

                return;
            }
        }

        $this->fail('The door never named the hourly limit; it answered: '.implode(', ', array_map(
            static fn (mixed $reason): string => (string) $reason,
            $reasons,
        )));
    }

    public function test_a_provider_out_of_credit_says_credit_exhausted_and_keeps_its_own_code(): void
    {
        Config::set('services.authevo.key', 'test-key');

        // A client of this test's own: the accepting provider setUp registered answers
        // first and would take the message this test needs refused.
        Http::swap(new Factory);

        Http::fake([
            '*/v1/otp/deliver' => Http::response(['error' => ['code' => 'FREE_TRIAL_EXHAUSTED']], 422),
        ]);

        $this->makeRegisteredPatient('+201555000333');

        $response = $this->postJson('/api/v1/auth/patient/code', ['phone' => '+201555000333']);

        // The number is fine and the account may exist: what failed is the clinic's
        // provider, and the client is told exactly that instead of blaming the number.
        $response->assertStatus(502)
            ->assertJsonPath('sent', false)
            ->assertJsonPath('error', 'code_not_sent')
            ->assertJsonPath('reason', CodeRefusal::PROVIDER_CREDIT_EXHAUSTED)
            ->assertJsonPath('provider_code', 'FREE_TRIAL_EXHAUSTED')
            ->assertJsonPath('message', __('errors.code.provider_credit_exhausted'))
            ->assertJsonPath('failure_reason', CodeRefusal::PROVIDER_CREDIT_EXHAUSTED);
    }

    public function test_an_unknown_provider_refusal_says_provider_refused(): void
    {
        Config::set('services.authevo.key', 'test-key');

        Http::swap(new Factory);

        Http::fake([
            '*/v1/otp/deliver' => Http::response(['error' => ['code' => 'SOMETHING_NEW']], 500),
        ]);

        $this->makeRegisteredPatient('+201555000444');

        $this->postJson('/api/v1/auth/patient/code', ['phone' => '+201555000444'])
            ->assertStatus(502)
            ->assertJsonPath('sent', false)
            ->assertJsonPath('error', 'code_not_sent')
            ->assertJsonPath('reason', CodeRefusal::PROVIDER_REFUSED)
            ->assertJsonPath('provider_code', 'SOMETHING_NEW')
            ->assertJsonPath('message', __('errors.code.provider_refused'));
    }

    public function test_no_provider_configured_says_channel_disabled(): void
    {
        Config::set('services.authevo.key', '');

        $this->makeRegisteredPatient('+201555000555');

        $this->postJson('/api/v1/auth/patient/code', ['phone' => '+201555000555'])
            ->assertStatus(502)
            ->assertJsonPath('sent', false)
            ->assertJsonPath('error', 'code_not_sent')
            ->assertJsonPath('reason', CodeRefusal::CHANNEL_DISABLED)
            ->assertJsonPath('message', __('errors.code.channel_disabled'));
    }

    public function test_a_sent_code_carries_no_reason_at_all(): void
    {
        Config::set('services.authevo.key', 'test-key');

        Http::fake([
            '*/v1/otp/deliver' => Http::response(['data' => ['message_id' => 'msg-1']], 200),
        ]);

        $this->makeRegisteredPatient('+201555000666');

        $this->postJson('/api/v1/auth/patient/code', ['phone' => '+201555000666'])
            ->assertOk()
            ->assertJsonPath('sent', true)
            ->assertJsonPath('reason', null)
            ->assertJsonPath('message', null)
            ->assertJsonPath('provider_code', null);
    }

    public function test_every_reason_in_the_set_has_a_sentence_of_its_own_in_both_languages(): void
    {
        $reasons = [
            CodeRefusal::PHONE_INVALID,
            CodeRefusal::CODE_RECENTLY_SENT,
            CodeRefusal::CODE_LIMIT_REACHED,
            CodeRefusal::CODE_ATTEMPTS_EXHAUSTED,
            CodeRefusal::CODE_EXPIRED,
            CodeRefusal::CHANNEL_DISABLED,
            CodeRefusal::PROVIDER_CREDIT_EXHAUSTED,
            CodeRefusal::PROVIDER_RATE_LIMITED,
            CodeRefusal::PROVIDER_NUMBER_UNREACHABLE,
            CodeRefusal::PROVIDER_UNAVAILABLE,
            CodeRefusal::PROVIDER_REFUSED,
            CodeRefusal::DELIVERY_UNKNOWN,
        ];

        foreach ($reasons as $reason) {
            foreach (['en', 'ar'] as $locale) {
                app()->setLocale($locale);

                // Every code has its own sentence: none of them may be the raw key, and
                // none may borrow another code's sentence.
                $this->assertNotSame("errors.code.{$reason}", __("errors.code.{$reason}"), "errors.code.{$reason} is missing in {$locale}");

                if ($reason !== CodeRefusal::DELIVERY_UNKNOWN) {
                    $this->assertNotSame(
                        __('errors.code.delivery_unknown'),
                        __("errors.code.{$reason}"),
                        "errors.code.{$reason} reads as delivery_unknown in {$locale}",
                    );
                }
            }
        }

        app()->setLocale('ar');
    }

    public function test_the_provider_vocabulary_maps_into_the_closed_set(): void
    {
        $this->assertSame(CodeRefusal::PROVIDER_CREDIT_EXHAUSTED, CodeRefusal::fromProvider('FREE_TRIAL_EXHAUSTED'));
        $this->assertSame(CodeRefusal::PROVIDER_RATE_LIMITED, CodeRefusal::fromProvider('TOO_MANY_REQUESTS'));
        $this->assertSame(CodeRefusal::PROVIDER_NUMBER_UNREACHABLE, CodeRefusal::fromProvider('phone_not_on_whatsapp'));
        $this->assertSame(CodeRefusal::CHANNEL_DISABLED, CodeRefusal::fromProvider('no_provider'));
        $this->assertSame(CodeRefusal::PROVIDER_UNAVAILABLE, CodeRefusal::fromProvider('provider_unreachable'));
        $this->assertSame(CodeRefusal::PROVIDER_REFUSED, CodeRefusal::fromProvider('SOMETHING_NEW'));
        $this->assertSame(CodeRefusal::DELIVERY_UNKNOWN, CodeRefusal::fromProvider(null));
        $this->assertSame(CodeRefusal::PROVIDER_RATE_LIMITED, CodeRefusal::fromProvider(null, 429));
    }
}
