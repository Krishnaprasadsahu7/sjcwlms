<?php

namespace App\Http\Controllers;

use App\Support\Appearance\AppearanceDefaults;
use App\Support\Appearance\AppearanceStore;
use App\Support\Audit;
use App\Support\ImageReencoder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Appearance images: uploaded by the super admin into the draft (re-encoded PNG on the private
 * disk, a new file every time), and served to everyone by GET /branding/{uuid}.png.
 */
class BrandingAssetController extends Controller
{
    /** Exactly the names storeBrandingPng() creates; nothing else under storage can be named. */
    public const FILE_PATTERN = '[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}\.png';

    public function store(Request $request, AppearanceStore $store): JsonResponse|RedirectResponse
    {
        abort_unless($request->user()->isSuperAdmin(), 403);

        $data = $request->validate([
            'kind' => ['required', Rule::in(ImageReencoder::BRANDING_KINDS)],
            // 'image' refuses SVG (it is not image:allow_svg).
            'file' => ['required', 'file', 'image', 'mimes:png,jpg,jpeg', 'max:5120'],
        ], ['file.max' => 'Images can be at most 5 MB.', 'file.image' => 'Upload a PNG or JPG image.', 'file.mimes' => 'Upload a PNG or JPG image.']);
        $kind = $data['kind'];

        $draft = $store->draft();
        if ($kind === 'banner' && count($draft['login']['banners']) >= AppearanceDefaults::MAX_BANNERS) {
            throw ValidationException::withMessages(['file' => 'The landing page can have at most '.AppearanceDefaults::MAX_BANNERS.' banners. Remove one first.']);
        }

        $file = ImageReencoder::storeBrandingPng($request->file('file'), $kind);

        if ($kind === 'banner') {
            $draft['login']['banners'][] = $file;
        } elseif ($kind === 'login_background') {
            $draft['login']['background_image'] = $file;
            $draft['login']['background_type'] = 'image';
        } else {
            $draft['identity'][$kind] = $file;
        }
        $store->saveDraft($draft);
        Audit::log('appearance.asset_uploaded', null, ['kind' => $kind, 'file' => $file]);

        if ($request->expectsJson()) {
            return response()->json(['file' => $file, 'url' => route('branding.show', $file)]);
        }

        return redirect()->route('admin.appearance.edit')->with('status', 'Image uploaded to the draft.');
    }

    public function show(string $file): StreamedResponse
    {
        abort_unless(preg_match('/^'.self::FILE_PATTERN.'$/D', $file) === 1, 404);
        $path = 'branding/'.$file;
        abort_unless(Storage::disk('local')->exists($path), 404);

        return Storage::disk('local')->response($path, $file, [
            'Content-Type' => 'image/png',
            'Cache-Control' => 'public, max-age=31536000, immutable',
            'X-Content-Type-Options' => 'nosniff',
        ], 'inline');
    }
}
