<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Concerns\AnswersRefusals;
use App\Http\Controllers\Concerns\RecordsAudit;
use App\Http\Controllers\Controller;
use App\Medical\MedicalRecordAttachments;
use App\Medical\MedicalRefused;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Attachments on a clinical note.
 *
 * Uploading and deleting are the author's alone; reading follows the record's own read
 * rule. The bytes are handed out only through a short-lived signed link, and the
 * download route carries no token because the signature is what authorises it.
 */
final class MedicalRecordAttachmentController extends Controller
{
    use AnswersRefusals;
    use RecordsAudit;

    public function __construct(private readonly MedicalRecordAttachments $attachments) {}

    public function index(Request $request, string $provider, string $record): JsonResponse
    {
        $data = $request->validate([
            'purpose' => ['sometimes', 'string', 'min:1', 'max:120'],
            'consent_provider_id' => ['sometimes', 'uuid'],
        ]);

        return $this->attempt(fn (): JsonResponse => response()->json([
            'data' => $this->attachments->list(
                $provider,
                $record,
                $this->user($request),
                $data['purpose'] ?? null,
                $data['consent_provider_id'] ?? null,
            ),
        ]));
    }

    /**
     * The patient's own view: the appointment is theirs, so the record is found from
     * it and the service's read rule does the rest.
     */
    public function forPatient(Request $request, string $appointment): JsonResponse
    {
        return $this->attempt(function () use ($request, $appointment): JsonResponse {
            $record = $this->attachments->recordIdForAppointment($appointment);

            return response()->json([
                'data' => $this->attachments->list($record['provider_id'], $record['id'], $this->user($request)),
            ]);
        });
    }

    public function store(Request $request, string $provider, string $record): JsonResponse
    {
        $file = $request->file('file');

        if ($file === null) {
            return response()->json(['reason' => 'attachment_required'], 422);
        }

        // What the file is: an X-ray, a lab result, a report, or something else. Optional,
        // so a client that has not learned the field yet still uploads, and the file reads
        // as «other» rather than as nothing.
        $data = $request->validate([
            'kind' => ['sometimes', 'nullable', 'string', 'in:imaging,lab,report,other'],
        ]);

        return $this->attempt(fn (): JsonResponse => response()->json([
            'attachment' => $this->attachments->store(
                $provider,
                $record,
                $this->user($request),
                $file,
                is_string($data['kind'] ?? null) ? (string) $data['kind'] : null,
            ),
        ], 201));
    }

    /**
     * Sign an upload the browser sends straight to the bucket.
     *
     * The author check, the type and the ceiling are the service's, not this method's,
     * so the signed path and the posted path cannot drift apart. The bytes never touch
     * the function, which is what makes a 50 MB scan possible at all.
     */
    public function sign(Request $request, string $provider, string $record): JsonResponse
    {
        $data = $request->validate([
            'filename' => ['required', 'string', 'max:255'],
            'mime_type' => ['required', 'string', 'max:120'],
            'byte_size' => ['required', 'integer'],
        ]);

        return $this->attempt(fn (): JsonResponse => response()->json(
            $this->attachments->sign(
                $provider,
                $record,
                $this->user($request),
                (string) $data['mime_type'],
                (int) $data['byte_size'],
            )
        ));
    }

    /**
     * Record the object the browser has just uploaded: the attachment row is written
     * here, after the object is proved to be the size and the type that were signed for.
     */
    public function record(Request $request, string $provider, string $record): JsonResponse
    {
        $data = $request->validate([
            'path' => ['required', 'string', 'max:500'],
            'filename' => ['required', 'string', 'max:255'],
            'mime_type' => ['required', 'string', 'max:120'],
            'byte_size' => ['required', 'integer'],
            'kind' => ['sometimes', 'nullable', 'string', 'in:imaging,lab,report,other'],
        ]);

        return $this->attempt(fn (): JsonResponse => response()->json([
            'attachment' => $this->attachments->recordUpload(
                $provider,
                $record,
                $this->user($request),
                (string) $data['path'],
                (string) $data['filename'],
                (string) $data['mime_type'],
                (int) $data['byte_size'],
                is_string($data['kind'] ?? null) ? (string) $data['kind'] : null,
            ),
        ], 201));
    }

    public function destroy(Request $request, string $provider, string $record, string $attachment): JsonResponse
    {
        return $this->attempt(function () use ($provider, $record, $attachment, $request): JsonResponse {
            $filename = DB::table('medical_record_attachments')
                ->where('provider_id', $provider)
                ->where('id', $attachment)
                ->value('filename');

            $this->attachments->delete($provider, $record, $attachment, $this->user($request));

            // A clinical attachment is evidence: removing one is recorded with who did it
            // and which file it was.
            $this->audit($request, $provider, 'attachment.deleted', 'medical_record_attachment', $attachment, [
                'filename' => is_string($filename) ? $filename : null,
                'medical_record_id' => $record,
            ], []);

            return response()->json(['deleted' => true]);
        });
    }

    /**
     * Reached only with a valid signature: the `signed` middleware has already run.
     */
    public function download(Request $request, string $provider, string $record, string $attachment): StreamedResponse|JsonResponse
    {
        $actorId = $request->query('actor_user_id');
        if (! is_string($actorId) || $actorId === '') {
            return response()->json(['reason' => 'signed_reader_missing'], 403);
        }
        $purpose = $request->query('purpose');
        $consentProviderId = $request->query('consent_provider_id');

        return $this->attempt(function () use ($provider, $record, $attachment, $actorId, $purpose, $consentProviderId): StreamedResponse {
            $file = $this->attachments->download(
                $provider,
                $record,
                $attachment,
                $actorId,
                is_string($purpose) && $purpose !== '' ? $purpose : null,
                is_string($consentProviderId) && $consentProviderId !== '' ? $consentProviderId : null,
            );
            $disk = Storage::disk($file['disk']);

            return response()->streamDownload(function () use ($disk, $file): void {
                $stream = $disk->readStream($file['path']);

                if ($stream !== null) {
                    fpassthru($stream);
                    fclose($stream);
                }
            }, $file['filename'], [
                'Content-Type' => $file['mime_type'],
                'Cache-Control' => 'private, no-store',
            ]);
        });
    }

    private function user(Request $request): string
    {
        $user = $request->user();

        abort_unless($user instanceof User, 401);

        return (string) $user->id;
    }

    private function attempt(callable $work): mixed
    {
        try {
            return $work();
        } catch (MedicalRefused $refused) {
            return $this->refusal($refused);
        }
    }
}
