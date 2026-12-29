<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\CertificateTemplate;
use App\Models\CertificateTemplateVersion;
use App\Models\Department;
use App\Models\TemplateAsset;
use App\Support\Audit;
use App\Support\Certificates\PrincipalSignature;
use App\Support\Certificates\TemplateElements;
use App\Support\ImageReencoder;
use App\Support\Settings;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;

/**
 * Signatures on certificates: the Principal's, set once for the college by a super admin
 * (Settings), and a department's HoD signature set from the templates page, which saves a
 * new version of the department's default template.
 */
class CertificateSignatureController extends Controller
{
    /** Title of the department signature element the HoD card fills in. */
    public const HOD_TITLE = 'Head of Department';

    /** Save the Principal's image (optional once one is set), name and title. */
    public function updatePrincipal(Request $request): RedirectResponse
    {
        abort_unless($request->user()->isSuperAdmin(), 403);
        $current = PrincipalSignature::get();

        $data = $request->validate([
            // 'image' refuses SVG (it is not image:allow_svg).
            // Optional: a new Principal's name can be saved before their signature scan arrives.
            'signature' => ['nullable', 'file', 'image', 'mimes:png,jpg,jpeg,webp', 'max:2048'],
            'name' => ['nullable', 'string', 'max:'.TemplateElements::MAX_LABEL_LENGTH],
            'title' => ['nullable', 'string', 'max:'.TemplateElements::MAX_LABEL_LENGTH],
        ]);

        $path = $current['path'];
        if ($request->hasFile('signature')) {
            $path = ImageReencoder::storePrivatePng((string) file_get_contents($request->file('signature')->getRealPath()), PrincipalSignature::DIR, 'signature');
        }

        try {
            Settings::set(PrincipalSignature::KEY, [
                'path' => $path,
                'name' => trim((string) ($data['name'] ?? '')),
                'title' => trim((string) ($data['title'] ?? '')) ?: PrincipalSignature::DEFAULT_TITLE,
            ]);
        } catch (Throwable $e) {
            if ($path !== $current['path']) {
                Storage::disk('local')->delete($path);
            }

            throw $e;
        }
        // The old image file is kept: issued certificates' thumbnails and verification pages
        // show the signature they were issued with (data_snapshot.principal_signature_path).

        Audit::log('settings.principal_signature_updated', null, [
            'image' => $path === $current['path'] ? ($path === null ? 'none' : 'kept') : ($current['path'] === null ? 'added' : 'replaced'),
            'name_changed' => $current['name'] !== PrincipalSignature::get()['name'],
        ]);

        return redirect()->route('admin.settings.edit')->with('status', "The Principal's signature is saved. New certificates use it; issued ones do not change.");
    }

    /** Remove the Principal's image; certificates then print the name and title only. */
    public function destroyPrincipal(Request $request): RedirectResponse
    {
        abort_unless($request->user()->isSuperAdmin(), 403);
        $current = PrincipalSignature::get();

        if ($current['path'] !== null) {
            // The file is kept for certificates already issued with it.
            Settings::set(PrincipalSignature::KEY, ['path' => null, 'name' => $current['name'], 'title' => $current['title']]);
            Audit::log('settings.principal_signature_updated', null, ['image' => 'removed', 'name_changed' => false]);
        }

        return redirect()->route('admin.settings.edit')->with('status', "The Principal's signature image is removed. New certificates print the name and title only.");
    }

    /** The Principal's image, for everyone who designs certificates. */
    public function showPrincipal(): StreamedResponse
    {
        Gate::authorize('viewAny', CertificateTemplate::class);
        $path = PrincipalSignature::get()['path'];
        abort_if($path === null || ! Storage::disk('local')->exists($path), 404);

        return Storage::disk('local')->response($path, null, [
            'Content-Type' => 'image/png',
            'Cache-Control' => 'private, max-age=86400',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    /**
     * The templates page's HoD card: store the uploaded image as a department signature asset
     * and save a new version of the default template with its HoD signature element(s) updated.
     */
    public function updateHod(Request $request, Department $department): RedirectResponse
    {
        Gate::authorize('manage', [CertificateTemplate::class, $department]);

        $data = $request->validate([
            'hod_signature' => ['nullable', 'file', 'image', 'mimes:png,jpg,jpeg,webp', 'max:2048'],
            'hod_name' => ['nullable', 'string', 'max:'.TemplateElements::MAX_LABEL_LENGTH],
        ]);

        $template = $department->defaultTemplate()->where('department_id', $department->id)->with('latestVersion')->first();
        $latest = $template?->latestVersion;
        if ($template?->is_archived) {
            throw ValidationException::withMessages(['hod' => self::archivedMessage($template)]);
        }
        if ($latest === null || self::hodIndexes($latest->elements ?? []) === []) {
            throw ValidationException::withMessages(['hod' => 'The default template has no Head of Department signature. Add a signature titled "'.self::HOD_TITLE.'" in the designer.']);
        }

        $path = null;
        if ($request->hasFile('hod_signature')) {
            $path = ImageReencoder::storePrivatePng((string) file_get_contents($request->file('hod_signature')->getRealPath()), 'certificate-assets/'.$department->id, 'hod_signature');
        }

        try {
            [$version, $asset] = DB::transaction(function () use ($template, $department, $request, $data, $path) {
                // Lock the template row so two saves can't take the same version number.
                CertificateTemplate::whereKey($template->id)->lockForUpdate()->first();
                $latest = $template->latestVersion()->first();
                if (self::hodIndexes($latest->elements ?? []) === []) {
                    throw ValidationException::withMessages(['hod' => 'The default template changed and has no Head of Department signature any more. Reload the page.']);
                }

                $asset = $path === null ? null : TemplateAsset::create([
                    'department_id' => $department->id,
                    'type' => 'signature',
                    'path' => $path,
                    'original_name' => mb_substr($request->file('hod_signature')->getClientOriginalName(), 0, 255),
                ]);

                $elements = $latest->elements ?? [];
                foreach (self::hodIndexes($elements) as $i) {
                    $elements[$i]['name'] = trim((string) ($data['hod_name'] ?? ''));
                    if ($asset !== null) {
                        $elements[$i]['asset_id'] = $asset->id;
                    }
                }

                $version = CertificateTemplateVersion::create([
                    'template_id' => $template->id,
                    'version' => (int) CertificateTemplateVersion::where('template_id', $template->id)->max('version') + 1,
                    'page_size' => $latest->page_size,
                    'orientation' => $latest->orientation,
                    'background_asset_id' => $latest->background_asset_id,
                    'elements' => TemplateElements::validateForPage($elements, $latest->page_size, $latest->orientation, $department->id),
                    'created_by' => $request->user()->id,
                ]);

                return [$version, $asset];
            });
        } catch (Throwable $e) {
            if ($path !== null) {
                Storage::disk('local')->delete($path);
            }

            throw $e;
        }

        if ($asset !== null) {
            Audit::log('template_asset.uploaded', $asset, ['type' => 'signature', 'department_id' => $department->id]);
        }
        Audit::log('template.version_saved', $template, ['template_id' => $template->id, 'version' => $version->version, 'via' => 'hod_signature']);

        return redirect()->route('admin.templates.index', $request->user()->isSuperAdmin() ? ['department_id' => $department->id] : [])
            ->with('status', "The HoD signature is saved as version {$version->version} of \"{$template->name}\".");
    }

    /** Why the HoD card refuses an archived default template. */
    public static function archivedMessage(CertificateTemplate $template): string
    {
        return 'The default template "'.$template->name.'" is archived, so no certificate uses it. Unarchive it or set another template as the default first.';
    }

    /**
     * Indexes of the department signature elements titled "Head of Department".
     *
     * @param  array<int, mixed>  $elements
     * @return list<int>
     */
    public static function hodIndexes(array $elements): array
    {
        $found = [];
        foreach ($elements as $i => $el) {
            if (is_array($el) && ($el['type'] ?? null) === 'signature'
                && ($el['source'] ?? TemplateElements::SOURCE_DEPARTMENT) === TemplateElements::SOURCE_DEPARTMENT
                && strcasecmp(trim((string) ($el['title'] ?? '')), self::HOD_TITLE) === 0) {
                $found[] = $i;
            }
        }

        return $found;
    }
}
