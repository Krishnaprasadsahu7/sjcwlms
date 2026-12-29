<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\CertificateTemplate;
use App\Models\CertificateTemplateVersion;
use App\Models\Department;
use App\Models\TemplateAsset;
use App\Services\Certificates\CertificateRenderer;
use App\Support\Audit;
use App\Support\Certificates\DefaultLayout;
use App\Support\Certificates\FieldValues;
use App\Support\Certificates\PageSize;
use App\Support\Certificates\PrincipalSignature;
use App\Support\Certificates\TemplateElements;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class CertificateTemplateController extends Controller
{
    public function index(Request $request): View
    {
        Gate::authorize('viewAny', CertificateTemplate::class);
        $user = $request->user();

        $departments = collect();
        if ($user->isSuperAdmin()) {
            $departments = Department::orderBy('name')->get();
            $department = $departments->firstWhere('id', $request->integer('department_id')) ?? $departments->first();
        } else {
            $department = $user->department;
        }

        $templates = collect();
        if ($department) {
            Gate::authorize('manage', [CertificateTemplate::class, $department]);
            $templates = $department->certificateTemplates()
                ->with('latestVersion')
                ->withCount(['versions', 'courses'])
                ->orderBy('is_archived')->orderBy('name')
                ->get();
        }

        $signatures = $department ? $this->signatureCard($department, $templates) : null;

        return view('admin.certificates.templates.index', compact('department', 'departments', 'templates', 'signatures'));
    }

    /**
     * The "Signatures on certificates" card: the default template's HoD signature (image URL
     * and name) and the college-wide Principal's, read only.
     *
     * @param  Collection<int, CertificateTemplate>  $templates
     * @return array{template: CertificateTemplate|null, has_hod: bool, uses_principal: bool, archived: bool, hod_name: string, hod_url: string|null, principal: array{name: string, title: string, url: string|null}}
     */
    private function signatureCard(Department $department, Collection $templates): array
    {
        $template = $templates->firstWhere('id', $department->default_template_id);
        $elements = $template?->latestVersion?->elements ?? [];
        $hod = ($i = CertificateSignatureController::hodIndexes($elements)[0] ?? null) === null ? null : $elements[$i];

        return [
            'template' => $template,
            'has_hod' => $hod !== null,
            'uses_principal' => PrincipalSignature::usedBy($elements),
            'archived' => (bool) $template?->is_archived,
            'hod_name' => (string) ($hod['name'] ?? ''),
            'hod_url' => isset($hod['asset_id']) ? route('admin.template-assets.show', (int) $hod['asset_id']) : null,
            'principal' => PrincipalSignature::forPage(),
        ];
    }

    /** Create a template with version 1 in the default layout. */
    public function store(Request $request): RedirectResponse
    {
        Gate::authorize('viewAny', CertificateTemplate::class);
        $user = $request->user();

        $rules = ['name' => ['required', 'string', 'max:120']];
        if ($user->isSuperAdmin()) {
            $rules['department_id'] = ['required', 'integer', Rule::exists('departments', 'id')];
        }
        $data = $request->validate($rules);

        $department = Department::findOrFail($user->isSuperAdmin() ? $data['department_id'] : $user->department_id);
        Gate::authorize('manage', [CertificateTemplate::class, $department]);

        $template = DB::transaction(function () use ($department, $data, $user) {
            $template = $department->certificateTemplates()->create(['name' => $data['name']]);
            $template->versions()->create([
                'version' => 1,
                'page_size' => DefaultLayout::PAGE_SIZE,
                'orientation' => DefaultLayout::ORIENTATION,
                'background_asset_id' => null,
                'elements' => DefaultLayout::elements(),
                'created_by' => $user->id,
            ]);

            return $template;
        });
        Audit::log('template.created', $template, ['name' => $template->name, 'department_id' => $department->id]);

        return redirect()->route('admin.templates.edit', $template)->with('status', 'Template created from the classic layout.');
    }

    /**
     * The designer. Its initial state carries only route URLs for images, never storage paths.
     */
    public function edit(Request $request, CertificateTemplate $template): View
    {
        Gate::authorize('update', $template);
        $template->load('department', 'latestVersion');
        $latest = $template->latestVersion;

        // The newest uploads for the pickers, plus any older asset the latest version still uses.
        $used = collect($latest?->elements ?? [])->pluck('asset_id')->push($latest?->background_asset_id)->filter()->map(fn ($id) => (int) $id);
        $recent = TemplateAsset::query()->where('department_id', $template->department_id)->latest('id')->limit(200)->get();
        $assets = $recent
            ->concat(TemplateAsset::query()->where('department_id', $template->department_id)
                ->whereIn('id', $used->diff($recent->modelKeys())->values())->get())
            ->map(fn (TemplateAsset $a) => [
                'id' => $a->id,
                'url' => route('admin.template-assets.show', $a),
                'type' => $a->type,
                'original_name' => $a->original_name,
            ])->values();

        $versions = $template->versions()->reorder('version', 'desc')->with('creator:id,name')->limit(50)->get()
            ->map(fn (CertificateTemplateVersion $v) => [
                'version' => $v->version,
                'date' => $v->created_at ? FieldValues::date($v->created_at).', '.$v->created_at->copy()->setTimezone(config('certificates.timezone'))->format('g:i a') : '',
                'author' => $v->creator?->name ?? 'Unknown',
            ])->values();

        $state = [
            'name' => $template->name,
            'version' => $latest?->version ?? 0,
            'pageSize' => $latest?->page_size ?? DefaultLayout::PAGE_SIZE,
            'orientation' => $latest?->orientation ?? DefaultLayout::ORIENTATION,
            'backgroundAssetId' => $latest?->background_asset_id,
            'elements' => $latest?->elements ?? [],
            'pageSizes' => PageSize::SIZES,
            'fields' => collect(TemplateElements::FIELD_LABELS)->map(fn ($label, $key) => ['key' => $key, 'label' => $label])->values(),
            'values' => FieldValues::sample(),
            'assets' => $assets,
            'versions' => $versions,
            'departmentId' => $template->department_id,
            'principal' => PrincipalSignature::forPage(),
            'me' => $request->user()->name,
            'limits' => [
                'elements' => TemplateElements::MAX_ELEMENTS,
                'minSize' => TemplateElements::MIN_FONT_SIZE,
                'maxSize' => TemplateElements::MAX_FONT_SIZE,
                'text' => TemplateElements::MAX_TEXT_LENGTH,
                'label' => TemplateElements::MAX_LABEL_LENGTH,
            ],
            'urls' => [
                'save' => route('admin.templates.versions.store', $template),
                'preview' => route('admin.templates.preview', $template),
                'upload' => route('admin.template-assets.store'),
                'logo' => route('admin.template-assets.logo'),
            ],
        ];

        return view('admin.certificates.templates.designer', compact('template', 'state'));
    }

    /** Save the posted layout as a new version; returns {version}. */
    public function storeVersion(Request $request, CertificateTemplate $template): JsonResponse
    {
        Gate::authorize('update', $template);
        $layout = $this->validatedLayout($request, $template);

        $version = $this->createVersion($template, $layout, $request->user()->id);
        Audit::log('template.version_saved', $template, ['template_id' => $template->id, 'version' => $version->version]);

        return response()->json(['version' => $version->version]);
    }

    /** Render the posted layout with sample values, without saving anything. */
    public function preview(Request $request, CertificateTemplate $template, CertificateRenderer $renderer): Response
    {
        Gate::authorize('update', $template);
        $layout = $this->validatedLayout($request, $template);

        // An unsaved version: the renderer only reads its attributes.
        $version = new CertificateTemplateVersion($layout + ['template_id' => $template->id, 'version' => 0]);
        $values = FieldValues::sample();
        $pdf = $renderer->render($version, $values, url('/verify/'.$values['certificate_number']));

        return response($pdf, 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline; filename="certificate-preview.pdf"',
            'Cache-Control' => 'private, no-store',
        ]);
    }

    /** Copy an old version's page, background and elements into a new version. */
    public function restore(Request $request, CertificateTemplate $template): JsonResponse|RedirectResponse
    {
        Gate::authorize('update', $template);
        $data = $request->validate([
            'version' => ['required', 'integer', Rule::exists('certificate_template_versions', 'version')->where('template_id', $template->id)],
        ]);

        $old = $template->versions()->where('version', $data['version'])->firstOrFail();
        $version = $this->createVersion($template, [
            'page_size' => $old->page_size,
            'orientation' => $old->orientation,
            'background_asset_id' => $old->background_asset_id,
            'elements' => $old->elements,
        ], $request->user()->id);
        Audit::log('template.version_saved', $template, ['template_id' => $template->id, 'version' => $version->version]);
        Audit::log('template.version_restored', $template, ['template_id' => $template->id, 'from_version' => $old->version, 'version' => $version->version]);

        if ($request->expectsJson()) {
            return response()->json(['version' => $version->version]);
        }

        return back()->with('status', "Version {$old->version} restored as version {$version->version}.");
    }

    public function archive(CertificateTemplate $template): RedirectResponse
    {
        Gate::authorize('update', $template);
        $template->update(['is_archived' => true]);
        Audit::log('template.archived', $template);

        return back()->with('status', 'Template archived. New certificates will not use it.');
    }

    public function unarchive(CertificateTemplate $template): RedirectResponse
    {
        Gate::authorize('update', $template);
        $template->update(['is_archived' => false]);
        Audit::log('template.unarchived', $template);

        return back()->with('status', 'Template restored.');
    }

    /** Make the template its department's default. */
    public function makeDefault(CertificateTemplate $template): RedirectResponse
    {
        Gate::authorize('update', $template);
        if ($template->is_archived) {
            throw ValidationException::withMessages(['template' => 'An archived template cannot be the department default. Unarchive it first.']);
        }

        $template->department->update(['default_template_id' => $template->id]);
        Audit::log('template.default_set', $template->department, ['department_id' => $template->department_id, 'template_id' => $template->id]);

        return back()->with('status', "\"{$template->name}\" is now the department default.");
    }

    /**
     * @return array{page_size: string, orientation: string, background_asset_id: int|null, elements: list<array<string, mixed>>}
     *
     * @throws ValidationException
     */
    private function validatedLayout(Request $request, CertificateTemplate $template): array
    {
        $data = $request->validate([
            'page_size' => ['required', 'string', Rule::in(array_keys(PageSize::SIZES))],
            'orientation' => ['required', 'string', Rule::in(PageSize::ORIENTATIONS)],
            'background_asset_id' => ['nullable', 'integer', Rule::exists('template_assets', 'id')
                ->where('department_id', $template->department_id)->where('type', 'background')],
            'elements' => ['present', 'array'],
        ], [
            'background_asset_id.exists' => 'The background must be a background image uploaded to this department.',
        ]);

        return [
            'page_size' => $data['page_size'],
            'orientation' => $data['orientation'],
            'background_asset_id' => isset($data['background_asset_id']) ? (int) $data['background_asset_id'] : null,
            'elements' => TemplateElements::validateForPage($data['elements'], $data['page_size'], $data['orientation'], $template->department_id),
        ];
    }

    /** @param  array<string, mixed>  $layout */
    private function createVersion(CertificateTemplate $template, array $layout, int $userId): CertificateTemplateVersion
    {
        return DB::transaction(function () use ($template, $layout, $userId) {
            // Lock the template row so two saves can't take the same version number.
            CertificateTemplate::whereKey($template->id)->lockForUpdate()->first();
            $next = (int) CertificateTemplateVersion::where('template_id', $template->id)->max('version') + 1;

            return CertificateTemplateVersion::create($layout + [
                'template_id' => $template->id,
                'version' => $next,
                'created_by' => $userId,
            ]);
        });
    }
}
