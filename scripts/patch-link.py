import io

path = "/tmp/work/clinic/app/Http/Controllers/Api/ProviderPatientController.php"
text = io.open(path, encoding="utf-8").read()

# 1. the "already related" test now counts a link as well as a visit
old = """                $related = DB::table('appointments')
                    ->where('provider_id', $provider)
                    ->where('patient_id', $patientId)
                    ->exists();

                if (! $related) {
                    return response()->json(['reason' => 'patient_not_found'], 404);
                }
"""
new = """                $related = DB::table('appointments')
                    ->where('provider_id', $provider)
                    ->where('patient_id', $patientId)
                    ->exists()
                    || DB::table('provider_patient_links')
                        ->where('provider_id', $provider)
                        ->where('patient_id', $patientId)
                        ->exists();

                if (! $related) {
                    // The number is known to the platform but not to this clinic. Nothing
                    // about that patient is said here: the desk is asked to verify the
                    // person and to link the record on purpose.
                    return response()->json(['requires_link' => true]);
                }
"""
assert old in text, "store relation anchor missing"
text = text.replace(old, new, 1)

# 2. the explicit link
anchor = """    /**
     * A patient record the front desk creates for a walk-in."""

link = '''    /**
     * The desk says it verified the person behind a number this clinic has never seen.
     *
     * The phone is the only thing the client sends back: the patient's identity is
     * resolved here, and the answer is the first time this clinic learns the name. The
     * link is written with who made it and when, so the relationship is a decision on the
     * record rather than an inference from a phone number.
     */
    public function link(Request $request, string $provider): JsonResponse
    {
        $user = $request->user();
        abort_unless($user instanceof User, 401);

        $access = new ProviderAccess((string) $user->id);
        abort_unless(
            $access->hasRole($provider, 'provider_supervisor') || $access->hasCapability($provider, 'operations'),
            403,
            'operations_capability_required',
        );

        $data = $request->validate([
            'phone' => ['required', 'string', 'max:20'],
            'confirmed' => ['accepted'],
        ]);

        $phone = trim((string) $data['phone']);

        $existing = DB::table('patients')->where('phone', $phone)->whereNull('user_id')->first();

        if ($existing === null) {
            return response()->json(['reason' => 'patient_not_found'], 404);
        }

        /** @var array<string, mixed> $row */
        $row = (array) $existing;
        $patientId = (string) $row['id'];
        $now = now();

        $linked = DB::table('provider_patient_links')
            ->where('provider_id', $provider)
            ->where('patient_id', $patientId)
            ->exists();

        if (! $linked) {
            DB::table('provider_patient_links')->insert([
                'id' => (string) Str::uuid(),
                'provider_id' => $provider,
                'patient_id' => $patientId,
                'linked_by' => (string) $user->id,
                'reason' => 'desk_identity_check',
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        }

        return response()->json([
            'patient' => [
                'id' => $patientId,
                'display_name' => (string) $row['display_name'],
                'phone' => $row['phone'] === null ? null : (string) $row['phone'],
            ],
            'existing' => true,
            'linked' => true,
        ]);
    }

'''

assert anchor in text, "class anchor missing"
text = text.replace(anchor, link + anchor, 1)

io.open(path, "w", encoding="utf-8").write(text)

# 3. the route
path = "/tmp/work/clinic/routes/api.php"
text = io.open(path, encoding="utf-8").read()
old = """            Route::post('providers/{provider}/patients', [ProviderPatientController::class, 'store'])
                ->middleware(['provider.capability:operations', 'throttle:30,1'])
                ->name('providers.patients.store');"""
new = old + """

            // The explicit link: the desk has checked who the person is, and says so.
            Route::post('providers/{provider}/patients/link', [ProviderPatientController::class, 'link'])
                ->middleware(['provider.capability:operations', 'throttle:30,1'])
                ->name('providers.patients.link');"""
assert old in text, "route anchor missing"
text = text.replace(old, new, 1)
io.open(path, "w", encoding="utf-8").write(text)

print("link step added")
