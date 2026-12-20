import io

# ---------------------------------------------------------------- logo upload
path = "/tmp/work/clinic/app/Http/Controllers/Api/ProviderLogoController.php"
text = io.open(path, encoding="utf-8").read()

text = text.replace(
    """use App\\Http\\Controllers\\Controller;
use Illuminate\\Http\\Response;
use Illuminate\\Support\\Facades\\DB;
use Symfony\\Component\\HttpKernel\\Exception\\NotFoundHttpException;""",
    """use App\\Authorization\\ProviderAccess;
use App\\Http\\Controllers\\Concerns\\RecordsAudit;
use App\\Http\\Controllers\\Controller;
use App\\Models\\User;
use Illuminate\\Http\\JsonResponse;
use Illuminate\\Http\\Request;
use Illuminate\\Http\\Response;
use Illuminate\\Http\\UploadedFile;
use Illuminate\\Support\\Facades\\DB;
use Illuminate\\Support\\Str;
use Symfony\\Component\\HttpKernel\\Exception\\NotFoundHttpException;""",
)

text = text.replace(
    """final class ProviderLogoController extends Controller
{
    public function show(string $provider): Response""",
    """final class ProviderLogoController extends Controller
{
    use RecordsAudit;

    public function show(string $provider): Response""",
)

anchor = "    public function show(string $provider): Response"
store = '''    /**
     * The centre's own logo, replaced by a supervisor.
     *
     * Same shape as the read above and as a service picture: the bytes live in the row,
     * the address carries their checksum, so every surface draws the new logo without
     * being told. Additive: the public read is untouched.
     */
    public function store(Request $request, string $provider): JsonResponse
    {
        $user = $request->user();
        abort_unless($user instanceof User, 401);

        abort_unless(
            (new ProviderAccess((string) $user->id))->hasRole($provider, 'provider_supervisor'),
            403,
            'supervisor_required',
        );

        $request->validate(['logo' => ['required', 'image', 'max:2048']]);

        $file = $request->file('logo');

        if (! $file instanceof UploadedFile) {
            return response()->json(['reason' => 'logo_missing'], 422);
        }

        $bytes = (string) file_get_contents((string) $file->getRealPath());
        $now = now();

        DB::table('provider_logos')->updateOrInsert(
            ['provider_id' => $provider],
            [
                'id' => (string) Str::uuid(),
                'mime_type' => (string) $file->getMimeType(),
                'byte_size' => strlen($bytes),
                'bytes_base64' => base64_encode($bytes),
                'checksum' => hash('sha256', $bytes),
                'updated_at' => $now,
                'created_at' => $now,
            ],
        );

        $this->audit($request, $provider, 'provider.logo_replaced', 'provider', $provider, [], [
            'checksum' => hash('sha256', $bytes),
        ]);

        return response()->json(['logo_url' => '/api/v1/providers/'.$provider.'/logo']);
    }

'''
assert anchor in text, "logo anchor missing"
text = text.replace(anchor, store + anchor, 1)
io.open(path, "w", encoding="utf-8").write(text)

# ---------------------------------------------------------------- profile update
path = "/tmp/work/clinic/app/Http/Controllers/Api/ProviderController.php"
text = io.open(path, encoding="utf-8").read()

text = text.replace(
    """use App\\Http\\Controllers\\Controller;""",
    """use App\\Authorization\\ProviderAccess;
use App\\Http\\Controllers\\Concerns\\RecordsAudit;
use App\\Http\\Controllers\\Controller;""",
)
text = text.replace(
    """final class ProviderController extends Controller
{""",
    """final class ProviderController extends Controller
{
    use RecordsAudit;
""",
)

anchor = "    public function show(Request $request, string $provider): JsonResponse"
update = '''    /**
     * The centre's own name, as it appears on every screen.
     *
     * Supervisor only, and additive: the read above is what every other screen uses.
     */
    public function update(Request $request, string $provider): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        abort_unless(
            (new ProviderAccess((string) $user->id))->hasRole($provider, 'provider_supervisor'),
            403,
            'supervisor_required',
        );

        $data = $request->validate([
            'display_name' => ['required', 'string', 'max:120'],
        ]);

        $change = ['display_name' => trim((string) $data['display_name']), 'updated_at' => now()];

        DB::table('providers')->where('id', $provider)->update($change);

        $this->audit($request, $provider, 'provider.updated', 'provider', $provider, [], $change);

        return response()->json(['provider_id' => $provider, 'display_name' => $change['display_name']]);
    }

'''
assert anchor in text, "provider anchor missing"
text = text.replace(anchor, update + anchor, 1)
io.open(path, "w", encoding="utf-8").write(text)

# ---------------------------------------------------------------- routes
path = "/tmp/work/clinic/routes/api.php"
text = io.open(path, encoding="utf-8").read()

anchor = """    Route::get('providers/{provider}/logo', [ProviderLogoController::class, 'show'])
        ->name('providers.logo.show');"""
addition = anchor + """

    // The centre's own settings: its name and its logo. Supervisor only, and additive -
    // the public logo read above is what every surface draws.
    Route::patch('providers/{provider}', [ProviderController::class, 'update'])
        ->middleware(['provider.staff', 'throttle:30,1'])
        ->name('providers.update');
    Route::post('providers/{provider}/logo', [ProviderLogoController::class, 'store'])
        ->middleware(['provider.staff', 'throttle:30,1'])
        ->name('providers.logo.store');"""
assert anchor in text, "route anchor missing"
text = text.replace(anchor, addition, 1)
io.open(path, "w", encoding="utf-8").write(text)

print("provider settings endpoints added")
