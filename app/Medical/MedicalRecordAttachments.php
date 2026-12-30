<?php

declare(strict_types=1);

namespace App\Medical;

use App\Authorization\ClinicalAccess;
use App\Media\UploadedImage;
use App\Support\ProviderSlug;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Filesystem\FilesystemAdapter;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;

/**
 * The images and PDFs that belong to one version of a clinical note.
 *
 * Bytes live on the private disk, never in the database and never on a public URL:
 * a reader is handed a signed link that expires in minutes, and the link is only
 * minted for someone who may already read the record. The read rule is the record's
 * own rule: the visit's doctor, any doctor working at the centre, or the patient it
 * belongs to. Staff hold no capability that opens a clinical document, so the centre's
 * desk is not a reader here.
 */
final class MedicalRecordAttachments
{
    /** The states a visit is finished in: nothing is written onto one of these. */
    private const CLOSED_VISIT = [
        'completed',
        'no_show',
        'cancelled',
        'cancelled_by_patient',
        'cancelled_by_provider',
        'cancelled_by_platform',
        'rescheduled',
        'expired',
    ];

    // The ceiling for a direct-to-storage upload: 50 MB.
    //
    // The number is no longer Vercel's. The browser sends the bytes straight to the
    // bucket, so the function never carries them and the 4.5 MB request-body limit that
    // forced the old 4 MB ceiling does not apply. 50 MB is a full-resolution panoramic
    // radiograph with room to spare, or a scanned multi-page referral, and it is still a
    // single PUT far inside what the bucket accepts.
    public const MAX_BYTES = 52428800;

    // The ceiling for a file posted through the API itself. Vercel refuses a request
    // body over 4.5 MB before PHP ever sees it, so a bigger multipart post fails with no
    // sentence and nothing in the log. A file above this goes direct to storage instead.
    public const INLINE_MAX_BYTES = 4194304;

    /** @var array<int, string> */
    public const ALLOWED_MIME_TYPES = ['application/pdf', 'image/jpeg', 'image/png'];

    /** @var array<string, string> */
    private const EXTENSIONS = [
        'application/pdf' => 'pdf',
        'image/jpeg' => 'jpg',
        'image/png' => 'png',
    ];

    private const LINK_MINUTES = 5;

    private const UPLOAD_LINK_MINUTES = 15;

    /** Disks whose bytes survive the process that wrote them. */
    private const DURABLE_DRIVERS = ['s3', 'sftp', 'ftp', 'scp'];

    /**
     * @return array<string, mixed>
     */
    public function store(string $providerId, string $recordId, string $actorId, UploadedFile $file, ?string $kind = null): array
    {
        $this->assertDurableStorage();

        $record = $this->assertAuthor($providerId, $recordId, $actorId);

        $mime = (string) $file->getMimeType();

        if (! in_array($mime, self::ALLOWED_MIME_TYPES, true)) {
            throw new MedicalRefused('unsupported_attachment_type', 422);
        }

        $size = (int) $file->getSize();

        if ($size <= 0 || $size > self::INLINE_MAX_BYTES) {
            throw new MedicalRefused('attachment_too_large', 422);
        }

        $bytes = (string) file_get_contents($file->getRealPath());

        // A picture attached to a visit is stored the way every other picture here is;
        // a PDF or a document is stored exactly as it arrived, and says so.
        $image = UploadedImage::webp($bytes, $mime);

        if ($image['converted']) {
            $bytes = $image['bytes'];
            $mime = $image['mime_type'];
            $size = strlen($bytes);
        }

        $id = (string) Str::uuid();
        $path = $this->pathFor($providerId, $recordId, $id, $mime);

        Storage::disk($this->disk())->put($path, $bytes);

        DB::table('medical_record_attachments')->insert([
            'id' => $id,
            'provider_id' => $providerId,
            'medical_record_id' => $recordId,
            'appointment_id' => (string) $record['appointment_id'],
            'filename' => mb_substr($file->getClientOriginalName(), 0, 255),
            'mime_type' => $mime,
            // What the file is, as the person uploading it said. A client that does not
            // say leaves the column's own default: a file is still a file.
            'kind' => $this->kind($kind),
            'byte_size' => $size,
            'disk' => $this->disk(),
            'path' => $path,
            'checksum_sha256' => hash('sha256', $bytes),
            'uploaded_by_user_id' => $actorId,
            'created_at' => now(),
        ]);

        return $this->present($providerId, $recordId, $this->row($providerId, $id), $actorId);
    }

    /**
     * A short-lived PUT the browser sends the bytes to, straight into the bucket.
     *
     * Nothing travels through the function, which is what lifts the ceiling: the upload
     * is signed for here, the file goes up from the browser, and `recordUpload()` is what turns
     * it into an attachment once the object is there and says what it claims to be.
     *
     * @return array<string, mixed>
     */
    public function sign(string $providerId, string $recordId, string $actorId, string $mimeType, int $byteSize): array
    {
        $this->assertDurableStorage();
        $this->assertAuthor($providerId, $recordId, $actorId);
        $this->assertTypeAndSize($mimeType, $byteSize);

        $path = $this->pathFor($providerId, $recordId, (string) Str::uuid(), $mimeType);
        $expires = now()->addMinutes(self::UPLOAD_LINK_MINUTES);

        /** @var FilesystemAdapter $disk */
        $disk = Storage::disk($this->disk());

        // The adapter answers with the signed URL and the headers the PUT must carry;
        // an s3-backed disk always does, and a disk that cannot is refused above.
        $signed = $disk->temporaryUploadUrl($path, $expires, [
            'ContentType' => $mimeType,
        ]);

        return [
            'upload' => [
                'path' => $path,
                'url' => (string) ($signed['url'] ?? ''),
                'method' => 'PUT',
                'headers' => $signed['headers'] ?? ['Content-Type' => $mimeType],
                'expires_at' => $expires->toIso8601String(),
                'expires_in_seconds' => self::UPLOAD_LINK_MINUTES * 60,
            ],
            'limits' => [
                'max_bytes' => self::MAX_BYTES,
                'inline_max_bytes' => self::INLINE_MAX_BYTES,
                'allowed_mime_types' => self::ALLOWED_MIME_TYPES,
            ],
        ];
    }

    /**
     * Turn an object the browser already put in the bucket into an attachment.
     *
     * The path is not taken on trust: it has to be one this note's own signing could
     * have produced, the object has to be there, its size has to be the size that was
     * signed for, and its first bytes have to be the type that was declared. Anything
     * else is removed and refused, so a mislabelled or substituted file never becomes a
     * clinical document.
     *
     * @return array<string, mixed>
     */
    public function recordUpload(
        string $providerId,
        string $recordId,
        string $actorId,
        string $path,
        string $filename,
        string $mimeType,
        int $byteSize,
        ?string $kind = null,
    ): array {
        $this->assertDurableStorage();
        $record = $this->assertAuthor($providerId, $recordId, $actorId);
        $this->assertTypeAndSize($mimeType, $byteSize);

        $id = $this->attachmentIdFromPath($providerId, $recordId, $path, $mimeType);
        $disk = Storage::disk($this->disk());

        if (! $disk->exists($path)) {
            throw new MedicalRefused('attachment_upload_missing', 422);
        }

        $storedSize = (int) $disk->size($path);

        if ($storedSize !== $byteSize) {
            $disk->delete($path);

            throw new MedicalRefused('attachment_size_mismatch', 422);
        }

        $sniffed = $this->sniff($disk, $path);

        if ($sniffed !== $mimeType) {
            $disk->delete($path);

            throw new MedicalRefused('attachment_type_mismatch', 422);
        }

        $checksum = $this->checksum($disk, $path);

        if ($checksum === null) {
            $disk->delete($path);

            throw new MedicalRefused('attachment_upload_missing', 422);
        }

        if (DB::table('medical_record_attachments')
            ->where('provider_id', $providerId)
            ->where('path', $path)
            ->exists()
        ) {
            throw new MedicalRefused('attachment_already_recorded', 409);
        }

        DB::table('medical_record_attachments')->insert([
            'id' => $id,
            'provider_id' => $providerId,
            'medical_record_id' => $recordId,
            'appointment_id' => (string) $record['appointment_id'],
            'filename' => mb_substr($filename, 0, 255),
            'mime_type' => $mimeType,
            'kind' => $this->kind($kind),
            'byte_size' => $byteSize,
            'disk' => $this->disk(),
            'path' => $path,
            'checksum_sha256' => $checksum,
            'uploaded_by_user_id' => $actorId,
            'created_at' => now(),
        ]);

        return $this->present($providerId, $recordId, $this->row($providerId, $id), $actorId);
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function list(string $providerId, string $recordId, string $actorId, ?string $purpose = null, ?string $consentProviderId = null): array
    {
        $record = $this->record($providerId, $recordId);
        $role = $this->assertMayRead($providerId, $record, $actorId, null, $purpose, $consentProviderId);

        $rows = DB::table('medical_record_attachments')
            ->where('provider_id', $providerId)
            ->where('medical_record_id', $recordId)
            ->whereNull('deleted_at')
            ->orderBy('created_at')
            ->get();

        // The list hands out a signed link per attachment, so each one is a read of that
        // attachment and is recorded as one, at the moment the link is minted. One insert
        // for the whole list: a log row per attachment must not cost a query per row.
        $readRows = [];

        foreach ($rows as $row) {
            /** @var array<string, mixed> $data */
            $data = (array) $row;
            $readRows[] = $this->readRow($providerId, $record, $actorId, $role, (string) $data['id'], 'allowed', $purpose, $consentProviderId);
        }

        if ($readRows !== []) {
            DB::table('medical_record_access_log')->insert($readRows);
        }

        return $rows
            ->map(fn (object $row): array => $this->present($providerId, $recordId, (array) $row, $actorId, $purpose, $consentProviderId))
            ->all();
    }

    /**
     * A short-lived link to the bytes. Minting it proves the caller may read the
     * record; using it needs nothing but the signature, which is why it is short.
     */
    public function link(string $providerId, string $recordId, string $attachmentId, string $actorId, ?string $purpose = null, ?string $consentProviderId = null): string
    {
        $record = $this->record($providerId, $recordId);
        $role = $this->assertMayRead($providerId, $record, $actorId, $attachmentId, $purpose, $consentProviderId);
        $this->row($providerId, $attachmentId, $recordId);

        $this->logRead($providerId, $record, $actorId, $role, $attachmentId, 'allowed', $purpose, $consentProviderId);

        return $this->signedUrl($providerId, $recordId, $attachmentId, $actorId, $purpose, $consentProviderId);
    }

    /**
     * @return array{path: string, disk: string, filename: string, mime_type: string}
     */
    public function download(
        string $providerId,
        string $recordId,
        string $attachmentId,
        string $actorId,
        ?string $purpose = null,
        ?string $consentProviderId = null,
    ): array {
        // The signature protects the link parameters; the live access check makes
        // revocation effective immediately, even for a link minted before revocation.
        $record = $this->record($providerId, $recordId);
        $role = $this->readerRole($actorId);
        if (! app(ClinicalAccess::class)->mayRead(
            $providerId,
            (string) $record['appointment_id'],
            $actorId,
            $purpose,
            $consentProviderId,
        )) {
            $this->logRead($providerId, $record, $actorId, $role, $attachmentId, 'denied', $purpose, $consentProviderId);
            throw new MedicalRefused('not_allowed_to_read_record', 403);
        }

        $row = $this->row($providerId, $attachmentId, $recordId);
        $path = (string) $row['path'];

        if (! Storage::disk((string) $row['disk'])->exists($path)) {
            throw new MedicalRefused('attachment_missing', 404);
        }

        $this->logRead($providerId, $record, $actorId, $role, $attachmentId, 'allowed', $purpose, $consentProviderId);

        return [
            'path' => $path,
            'disk' => (string) $row['disk'],
            'filename' => (string) $row['filename'],
            'mime_type' => (string) $row['mime_type'],
        ];
    }

    public function delete(string $providerId, string $recordId, string $attachmentId, string $actorId): void
    {
        $record = $this->assertAuthor($providerId, $recordId, $actorId);

        $row = $this->row($providerId, $attachmentId, $recordId);

        DB::transaction(function () use ($providerId, $attachmentId, $row, $actorId): void {
            DB::table('medical_record_attachments')
                ->where('provider_id', $providerId)
                ->where('id', $attachmentId)
                ->whereNull('deleted_at')
                ->update(['deleted_at' => now(), 'deleted_by_user_id' => $actorId]);

            Storage::disk((string) $row['disk'])->delete((string) $row['path']);
        });
    }

    /**
     * @param  array<string, mixed>  $row
     * @return array<string, mixed>
     */
    /** The four kinds a file can be, and the default when the client names none. */
    private function kind(?string $kind): string
    {
        $wanted = is_string($kind) ? trim($kind) : '';

        return in_array($wanted, ['imaging', 'lab', 'report', 'other'], true) ? $wanted : 'other';
    }

    /**
     * @param  array<string, mixed>  $row
     * @return array<string, mixed>
     */
    private function present(
        string $providerId,
        string $recordId,
        array $row,
        string $actorId,
        ?string $purpose = null,
        ?string $consentProviderId = null,
    ): array {
        return [
            'id' => (string) $row['id'],
            'filename' => (string) $row['filename'],
            'mime_type' => (string) $row['mime_type'],
            'kind' => (string) ($row['kind'] ?? 'other'),
            'byte_size' => (int) $row['byte_size'],
            'checksum_sha256' => (string) $row['checksum_sha256'],
            'uploaded_by_user_id' => (string) $row['uploaded_by_user_id'],
            'created_at' => (string) $row['created_at'],
            // The signed link carries the reader and consent scope so revocation can
            // be rechecked at download time without trusting a stale permission.
            'download_url' => $this->signedUrl(
                $providerId,
                $recordId,
                (string) $row['id'],
                $actorId,
                $purpose,
                $consentProviderId,
            ),
        ];
    }

    /**
     * The disk the bytes live on.
     *
     * Configuration, not a constant: a deployment that keeps its files on object
     * storage says so once, and nothing else in this class changes.
     */
    private function disk(): string
    {
        $disk = (string) config('medical.attachments_disk', 'local');

        return $disk === '' ? 'local' : $disk;
    }

    /**
     * A clinical document written to a filesystem that dies with the instance is a
     * document the clinic has lost. In production the disk has to be one that keeps
     * its bytes; everywhere else a local disk is the convenient answer.
     */
    private function assertDurableStorage(): void
    {
        if (! app()->isProduction()) {
            return;
        }

        $driver = (string) config('filesystems.disks.'.$this->disk().'.driver', '');

        if (! in_array($driver, self::DURABLE_DRIVERS, true)) {
            throw new MedicalRefused('attachment_storage_not_durable', 503);
        }
    }

    private function signedUrl(
        string $providerId,
        string $recordId,
        string $attachmentId,
        string $actorId,
        ?string $purpose = null,
        ?string $consentProviderId = null,
    ): string {
        $parameters = [
            'provider' => ProviderSlug::of($providerId),
            'record' => $recordId,
            'attachment' => $attachmentId,
            'actor_user_id' => $actorId,
        ];
        if ($purpose !== null) {
            $parameters['purpose'] = $purpose;
        }
        if ($consentProviderId !== null) {
            $parameters['consent_provider_id'] = $consentProviderId;
        }

        return URL::temporarySignedRoute(
            'medical-records.attachments.download',
            now()->addMinutes(self::LINK_MINUTES),
            $parameters,
        );
    }

    /**
     * One batched read for the doctor's longitudinal file, avoiding one request/query per visit.
     *
     * @return array<int, array<string, mixed>>
     */
    public function listForPatientFile(
        string $receivingProviderId,
        string $patientId,
        string $actorId,
        ?string $purpose = null,
    ): array {
        $access = app(ClinicalAccess::class);
        if (! $access->mayReadPatientFile($receivingProviderId, $patientId, $actorId, $purpose)) {
            throw new MedicalRefused('not_allowed_to_read_record', 403);
        }

        $crossProviderConsent = $purpose !== null
            && $access->hasActiveCrossProviderConsent($receivingProviderId, $patientId, $actorId, $purpose);
        $rows = DB::table('medical_record_attachments as attachment')
            ->join('medical_records as record', function ($join): void {
                $join->on('record.provider_id', '=', 'attachment.provider_id')
                    ->on('record.id', '=', 'attachment.medical_record_id');
            })
            ->join('appointments as appointment', function ($join): void {
                $join->on('appointment.provider_id', '=', 'record.provider_id')
                    ->on('appointment.id', '=', 'record.appointment_id');
            })
            ->where('appointment.patient_id', $patientId)
            ->whereNull('attachment.deleted_at')
            // The same rule the file itself follows: a doctor reading a patient at their
            // own centre reads the whole record, so a colleague's note is not a note whose
            // attachments answer 404.
            ->when(! $crossProviderConsent, function ($query) use ($receivingProviderId): void {
                $query->where('appointment.provider_id', $receivingProviderId);
            })
            ->orderBy('attachment.created_at')
            ->get([
                'attachment.*',
                'record.id as record_id',
                'record.provider_id as source_provider_id',
                'record.appointment_id',
                'record.doctor_profile_id',
            ]);

        if ($rows->isEmpty()) {
            return [];
        }

        $presented = [];
        $auditRows = [];
        foreach ($rows as $row) {
            $sourceProviderId = (string) $row->source_provider_id;
            $recordId = (string) $row->record_id;
            $record = [
                'id' => $recordId,
                'appointment_id' => (string) $row->appointment_id,
                'doctor_profile_id' => (string) $row->doctor_profile_id,
            ];
            $attachment = $this->present($sourceProviderId, $recordId, (array) $row, $actorId, $purpose, $receivingProviderId);
            $attachment['record_id'] = $recordId;
            $presented[] = $attachment;
            $auditRows[] = $this->readRow($sourceProviderId, $record, $actorId, 'doctor', (string) $row->id, 'allowed', $purpose, $receivingProviderId);
        }

        DB::table('medical_record_access_log')->insert($auditRows);

        return $presented;
    }

    /**
     * The files on a patient's own record, for the patient reading it.
     *
     * The staff route asks "may this doctor read this patient's file at this centre",
     * and the patient's own door answers that question by being their door. What is left
     * is the same rule either way: the files of their own visits, newest last, with the
     * signed link that carries the reader.
     *
     * @return array<int, array<string, mixed>>
     */
    public function listForOwner(string $patientId, string $actorId): array
    {
        $rows = DB::table('medical_record_attachments as attachment')
            ->join('medical_records as record', function ($join): void {
                $join->on('record.provider_id', '=', 'attachment.provider_id')
                    ->on('record.id', '=', 'attachment.medical_record_id');
            })
            ->join('appointments as appointment', function ($join): void {
                $join->on('appointment.provider_id', '=', 'record.provider_id')
                    ->on('appointment.id', '=', 'record.appointment_id');
            })
            ->where('appointment.patient_id', $patientId)
            ->whereNull('attachment.deleted_at')
            ->orderBy('attachment.created_at')
            ->get([
                'attachment.*',
                'record.id as record_id',
                'record.provider_id as source_provider_id',
                'record.appointment_id',
                'record.doctor_profile_id',
            ]);

        $presented = [];
        foreach ($rows as $row) {
            $sourceProviderId = (string) $row->source_provider_id;
            $recordId = (string) $row->record_id;
            $attachment = $this->present($sourceProviderId, $recordId, (array) $row, $actorId, null, $sourceProviderId);
            $attachment['record_id'] = $recordId;
            $presented[] = $attachment;
        }

        return $presented;
    }

    /**
     * The newest record of an appointment, for the patient's own route.
     *
     * @return array{id: string, provider_id: string}
     */
    public function recordIdForAppointment(string $appointmentId): array
    {
        $row = DB::table('medical_records')
            ->where('appointment_id', $appointmentId)
            ->orderByDesc('created_at')
            ->first();

        if ($row === null) {
            throw new MedicalRefused('medical_record_not_found', 404);
        }

        /** @var array<string, mixed> $data */
        $data = (array) $row;

        return ['id' => (string) $data['id'], 'provider_id' => (string) $data['provider_id']];
    }

    /**
     * @return array<string, mixed>
     */
    private function record(string $providerId, string $recordId): array
    {
        $record = DB::table('medical_records')
            ->where('provider_id', $providerId)
            ->where('id', $recordId)
            ->first();

        if ($record === null) {
            throw new MedicalRefused('medical_record_not_found', 404);
        }

        return (array) $record;
    }

    /**
     * @return array<string, mixed>
     */
    private function row(string $providerId, string $attachmentId, ?string $recordId = null): array
    {
        $query = DB::table('medical_record_attachments')
            ->where('provider_id', $providerId)
            ->where('id', $attachmentId)
            ->whereNull('deleted_at');

        if ($recordId !== null) {
            $query->where('medical_record_id', $recordId);
        }

        $row = $query->first();

        if ($row === null) {
            throw new MedicalRefused('attachment_not_found', 404);
        }

        return (array) $row;
    }

    /**
     * @param  array<string, mixed>  $record
     */
    private function author(array $record): string
    {
        return (string) DB::table('doctor_profiles')
            ->where('id', (string) $record['doctor_profile_id'])
            ->value('user_id');
    }

    /**
     * The role the actor reads under, or a refusal. The role is the one the access log
     * records, so it is decided here, once, and used by every read path.
     *
     * @param  array<string, mixed>  $record
     */
    private function assertMayRead(string $providerId, array $record, string $actorId, ?string $attachmentId = null, ?string $purpose = null, ?string $consentProviderId = null): string
    {
        // The record's own policy: the visit's doctor, or its patient. A capability
        // never opens a clinical document, so there is no staff role to return.
        $role = $this->readerRole($actorId);
        if (! app(ClinicalAccess::class)->mayRead($providerId, (string) $record['appointment_id'], $actorId, $purpose, $consentProviderId)) {
            $this->logRead($providerId, $record, $actorId, $role, $attachmentId, 'denied', $purpose, $consentProviderId);
            throw new MedicalRefused('not_allowed_to_read_record', 403);
        }

        return $role;
    }

    /**
     * Reading an attachment is recorded where the note's own read is recorded.
     *
     * The download route carries no token because the signature is the authorisation, so
     * the trace has to exist by the time the link is minted, while the actor is known.
     *
     * @param  array<string, mixed>  $record
     */
    private function logRead(
        string $providerId,
        array $record,
        string $actorId,
        string $role,
        ?string $attachmentId,
        string $result = 'allowed',
        ?string $purpose = null,
        ?string $consentProviderId = null,
    ): void {
        DB::table('medical_record_access_log')->insert(
            $this->readRow($providerId, $record, $actorId, $role, $attachmentId, $result, $purpose, $consentProviderId)
        );
    }

    private function readerRole(string $actorId): string
    {
        if (DB::table('doctor_profiles')->where('user_id', $actorId)->exists()) {
            return 'doctor';
        }
        if (DB::table('patients')->where('user_id', $actorId)->exists()) {
            return 'patient';
        }
        if (DB::table('provider_memberships')->where('user_id', $actorId)->exists()) {
            return 'staff';
        }

        return 'platform';
    }

    /**
     * @param  array<string, mixed>  $record
     * @return array<string, mixed>
     */
    private function readRow(
        string $providerId,
        array $record,
        string $actorId,
        string $role,
        ?string $attachmentId,
        string $result = 'allowed',
        ?string $purpose = null,
        ?string $consentProviderId = null,
    ): array {
        return [
            'id' => (string) Str::uuid(),
            'provider_id' => $providerId,
            'appointment_id' => (string) $record['appointment_id'],
            'attachment_id' => $attachmentId,
            'medical_record_id' => $record['id'] ?? null,
            'actor_user_id' => $actorId,
            'actor_role' => $role,
            'purpose' => $purpose,
            'consent_provider_id' => $consentProviderId,
            'result' => $result,
            'occurred_at' => now(),
        ];
    }

    /**
     * The object's name on the disk, and the only shape `record()` accepts.
     */
    private function pathFor(string $providerId, string $recordId, string $attachmentId, string $mimeType): string
    {
        return sprintf(
            'medical-records/%s/%s/%s.%s',
            $providerId,
            $recordId,
            $attachmentId,
            self::EXTENSIONS[$mimeType] ?? 'bin',
        );
    }

    /**
     * The attachment id a path carries, or a refusal when the path is not one this
     * note's own signing could have produced. A client cannot point a row at another
     * note's object, or at a name of its own choosing.
     */
    private function attachmentIdFromPath(string $providerId, string $recordId, string $path, string $mimeType): string
    {
        $prefix = sprintf('medical-records/%s/%s/', $providerId, $recordId);
        $extension = preg_quote(self::EXTENSIONS[$mimeType] ?? 'bin', '/');

        if (! str_starts_with($path, $prefix)) {
            throw new MedicalRefused('attachment_path_not_ours', 422);
        }

        $name = substr($path, strlen($prefix));

        if (preg_match('/^([0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12})\.'.$extension.'$/', $name, $matches) !== 1) {
            throw new MedicalRefused('attachment_path_not_ours', 422);
        }

        return (string) $matches[1];
    }

    private function assertTypeAndSize(string $mimeType, int $byteSize): void
    {
        if (! in_array($mimeType, self::ALLOWED_MIME_TYPES, true)) {
            throw new MedicalRefused('unsupported_attachment_type', 422);
        }

        if ($byteSize <= 0 || $byteSize > self::MAX_BYTES) {
            throw new MedicalRefused('attachment_too_large', 422);
        }
    }

    /**
     * The record, once the caller is proved to be its author.
     *
     * @return array<string, mixed>
     */
    private function assertAuthor(string $providerId, string $recordId, string $actorId): array
    {
        $record = $this->record($providerId, $recordId);

        if (
            $this->author($record) !== $actorId
            || ! app(ClinicalAccess::class)->mayWrite($providerId, (string) $record['appointment_id'], $actorId)
        ) {
            throw new MedicalRefused('not_the_record_author', 403);
        }

        // A file belongs to a visit that is open: a finished visit takes no new
        // attachment - a lab result that arrives later is recorded on the next visit, not
        // back-filled onto a closed one (owner, 2026-12-30) - and a visit that has not
        // started yet has nothing to attach to.
        $visit = DB::table('appointments')
            ->where('id', (string) $record['appointment_id'])
            ->first(['status', 'starts_at']);

        $status = $visit === null ? '' : (string) $visit->status;

        if (in_array($status, self::CLOSED_VISIT, true)) {
            throw new MedicalRefused('visit_closed', 409);
        }

        // Started, not "the time has come": the doctor opens the visit and then adds
        // the file, whenever they actually saw the patient (owner, 2026-12-30).
        if ($status !== 'in_progress') {
            throw new MedicalRefused('visit_not_started', 409);
        }

        return $record;
    }

    /**
     * What the bytes actually are, read from their first eight bytes.
     *
     * The declared type is signed into the upload and the object's own metadata says
     * what the client claimed; this is the check that the file is what it says. A PDF
     * named .jpg, or a page saved as an image and relabelled, is refused and removed.
     */
    private function sniff(Filesystem $disk, string $path): ?string
    {
        $stream = $disk->readStream($path);

        if ($stream === null) {
            return null;
        }

        $head = (string) fread($stream, 8);
        fclose($stream);

        return match (true) {
            str_starts_with($head, '%PDF-') => 'application/pdf',
            str_starts_with($head, "\xFF\xD8\xFF") => 'image/jpeg',
            str_starts_with($head, "\x89PNG\r\n\x1A\n") => 'image/png',
            default => null,
        };
    }

    /**
     * The hash of the object as it lies in the bucket, streamed in chunks so a 50 MB
     * scan costs no more memory than a 40 KB one.
     */
    private function checksum(Filesystem $disk, string $path): ?string
    {
        $stream = $disk->readStream($path);

        if ($stream === null) {
            return null;
        }

        $hash = hash_init('sha256');

        while (! feof($stream)) {
            $chunk = fread($stream, 1048576);

            if ($chunk === false) {
                fclose($stream);

                return null;
            }

            hash_update($hash, $chunk);
        }

        fclose($stream);

        return hash_final($hash);
    }
}
