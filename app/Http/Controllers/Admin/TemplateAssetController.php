<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\CertificateTemplate;
use App\Models\Department;
use App\Models\TemplateAsset;
use App\Support\Audit;
use App\Support\ImageReencoder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;

/** Certificate images: re-encoded to PNG on the private disk and served only to the department's managers. */
class TemplateAssetController extends Controller
{
    public function store(Request $request): JsonResponse
    {
        Gate::authorize('viewAny', CertificateTemplate::class);
        $data = $request->validate([
            'type' => ['required', Rule::in(TemplateAsset::TYPES)],
            // 'image' refuses SVG (it is not image:allow_svg).
            'file' => ['required', 'file', 'image', 'mimes:png,jpg,jpeg', 'max:5120'],
        ] + $this->departmentRule($request));

        $department = $this->department($request, $data);
        $file = $request->file('file');
        $path = ImageReencoder::storePrivatePng((string) file_get_contents($file->getRealPath()), $this->dir($department), 'file', $data['type'] === 'background');

        $asset = $this->createAsset($department, $data['type'], $path, $file->getClientOriginalName());
        Audit::log('template_asset.uploaded', $asset, ['type' => $asset->type, 'department_id' => $department->id]);

        return response()->json($this->payload($asset));
    }

    /** Copy the department logo (public disk) into a new private 'logo' asset. */
    public function logo(Request $request): JsonResponse
    {
        Gate::authorize('viewAny', CertificateTemplate::class);
        $department = $this->department($request, $request->validate($this->departmentRule($request)));

        $logo = $department->logo_path;
        if (! $logo || ! Storage::disk('public')->exists($logo)) {
            throw ValidationException::withMessages(['logo' => 'This department has no logo yet. Add one on the department page first.']);
        }

        $path = ImageReencoder::storePrivatePng((string) Storage::disk('public')->get($logo), $this->dir($department), 'logo');
        $asset = $this->createAsset($department, 'logo', $path, basename($logo));
        Audit::log('template_asset.logo_copied', $asset, ['department_id' => $department->id]);

        return response()->json($this->payload($asset));
    }

    /** Insert the asset row; if that fails, remove the file just written so no orphan is left. */
    private function createAsset(Department $department, string $type, string $path, string $originalName): TemplateAsset
    {
        try {
            return TemplateAsset::create([
                'department_id' => $department->id,
                'type' => $type,
                'path' => $path,
                'original_name' => mb_substr($originalName, 0, 255),
            ]);
        } catch (Throwable $e) {
            Storage::disk('local')->delete($path);

            throw $e;
        }
    }

    public function show(TemplateAsset $asset): StreamedResponse
    {
        Gate::authorize('manage', [CertificateTemplate::class, $asset->department]);
        abort_unless(Storage::disk('local')->exists($asset->path), 404);

        return Storage::disk('local')->response($asset->path, null, [
            'Content-Type' => 'image/png',
            'Cache-Control' => 'private, max-age=86400',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    /** @return array<string, mixed> */
    private function departmentRule(Request $request): array
    {
        return $request->user()->isSuperAdmin()
            ? ['department_id' => ['required', 'integer', Rule::exists('departments', 'id')]]
            : [];
    }

    /** The super admin names the department; a dept admin always works in their own. */
    private function department(Request $request, array $data): Department
    {
        $user = $request->user();
        $department = Department::findOrFail($user->isSuperAdmin() ? $data['department_id'] : $user->department_id);
        Gate::authorize('manage', [CertificateTemplate::class, $department]);

        return $department;
    }

    private function dir(Department $department): string
    {
        return 'certificate-assets/'.$department->id;
    }

    /** @return array{id: int, url: string, type: string, original_name: string} */
    private function payload(TemplateAsset $asset): array
    {
        return [
            'id' => $asset->id,
            'url' => route('admin.template-assets.show', $asset),
            'type' => $asset->type,
            'original_name' => $asset->original_name,
        ];
    }
}
