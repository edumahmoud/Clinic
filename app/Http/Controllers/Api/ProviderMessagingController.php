<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Authorization\ProviderAccess;
use App\Http\Controllers\Concerns\RecordsAudit;
use App\Http\Controllers\Controller;
use App\Messaging\MessagingCredentials;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * The messaging credential the centre sends its patient codes with.
 *
 * A manager cannot fix what he cannot see: until now the key lived in an environment
 * variable, so a code that never arrived was a question with no answer on any screen. This
 * is the screen's server side - read the state, write a new key, and send one real message
 * so the provider answers for itself.
 *
 * The secret is write-only. It goes in, four characters come back out, and no route here
 * returns the rest of it whatever the caller asks for.
 */
final class ProviderMessagingController extends Controller
{
    use RecordsAudit;

    public function show(Request $request, string $provider): JsonResponse
    {
        $this->supervisorOnly($request, $provider);

        return response()->json($this->payload($provider));
    }

    public function update(Request $request, string $provider): JsonResponse
    {
        $this->supervisorOnly($request, $provider);

        $data = $request->validate([
            // The gateway the centre's codes go through. One today; the column is a value
            // so a second is a value and a class rather than a migration of the screen.
            'gateway' => ['sometimes', 'string', 'in:authevo'],
            // An empty box means "keep the key I already have": saving the endpoint must
            // not erase the secret beside it.
            'api_key' => ['sometimes', 'nullable', 'string', 'max:255'],
            'base_url' => ['sometimes', 'nullable', 'string', 'max:255'],
            'language' => ['sometimes', 'nullable', 'string', 'in:ar,en'],
        ]);

        /** @var User $user */
        $user = $request->user();

        $result = MessagingCredentials::save($provider, $data, (string) $user->id);

        $this->audit(
            $request,
            $provider,
            'messaging.updated',
            'provider_messaging_credentials',
            $provider,
            $result['before'],
            $result['after'],
        );

        return response()->json($this->payload($provider));
    }

    /**
     * One real message, and the provider's own answer.
     *
     * It takes a key that has not been saved yet on purpose: the manager pastes a key,
     * presses this, and only saves once the provider answers well. A test that only ran
     * after saving would mean the wrong key was already stored by the time he found out.
     */
    public function test(Request $request, string $provider): JsonResponse
    {
        $this->supervisorOnly($request, $provider);

        $data = $request->validate([
            'phone' => ['required', 'string', 'regex:/^\+[1-9][0-9]{7,14}$/'],
            'api_key' => ['sometimes', 'nullable', 'string', 'max:255'],
            'code' => ['sometimes', 'nullable', 'string', 'max:8'],
        ]);

        $answer = MessagingCredentials::probe(
            $provider,
            (string) $data['phone'],
            isset($data['api_key']) ? (string) $data['api_key'] : null,
            isset($data['code']) ? (string) $data['code'] : null,
        );

        // What the provider said is worth a line in the trail, and the key is not: the
        // row says a test was sent, to which number, and whether it was accepted.
        $this->audit($request, $provider, 'messaging.tested', 'provider_messaging_credentials', $provider, [], [
            'phone' => (string) $data['phone'],
            'accepted' => $answer['ok'],
            'status' => $answer['status'],
            'error_code' => $answer['error_code'],
            'used_unsaved_key' => isset($data['api_key']) && trim((string) $data['api_key']) !== '',
        ]);

        return response()->json([
            'ok' => $answer['ok'],
            'status' => $answer['status'],
            'message' => $answer['message'],
            'error_code' => $answer['error_code'],
            'provider_answer' => $answer['raw'],
        ]);
    }

    /**
     * What the screen may know: the state of the credential, never the credential.
     *
     * @return array<string, mixed>
     */
    private function payload(string $provider): array
    {
        $credential = MessagingCredentials::forProvider($provider);

        return [
            'gateway' => $credential['gateway'],
            'base_url' => $credential['base_url'],
            'language' => $credential['language'],
            'key_set' => $credential['key'] !== '',
            // Four characters, and only four: there is no parameter that returns more.
            'key_last4' => $credential['last4'],
            'source' => $credential['source'],
            'updated_at' => $credential['updated_at'],
            'updated_by' => $credential['updated_by'],
        ];
    }

    private function supervisorOnly(Request $request, string $provider): void
    {
        /** @var User $user */
        $user = $request->user();

        abort_unless(
            (new ProviderAccess((string) $user->id))->hasRole($provider, 'provider_supervisor'),
            403,
            'supervisor_required',
        );
    }
}
