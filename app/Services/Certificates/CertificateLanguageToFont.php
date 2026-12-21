<?php

namespace App\Services\Certificates;

use Mpdf\Config\ConfigVariables;
use Mpdf\Config\FontVariables;
use Mpdf\Language\LanguageToFont;

/**
 * mPDF's language-to-font map, but Devanagari runs (tagged by autoScriptToLang) use
 * the configured devanagari font (FreeSans) instead of mPDF's default FreeSerif. When the font
 * mPDF would choose has no file in any font folder (a slim release zip), the sans font is used
 * instead, so a certificate still renders (the missing script prints as blank boxes).
 */
final class CertificateLanguageToFont extends LanguageToFont
{
    private const DEVANAGARI_LANGUAGES = ['hi', 'hin', 'mr', 'mar', 'sa', 'san', 'ne', 'nep', 'bh', 'bih'];

    public function getLanguageOptions($llcc, $adobeCJK)
    {
        $tags = explode('-', strtolower((string) $llcc));
        if (in_array($tags[0], self::DEVANAGARI_LANGUAGES, true) || in_array('deva', $tags, true)) {
            return [false, config('certificates.fonts.devanagari')];
        }

        [$coreSuitable, $font] = parent::getLanguageOptions($llcc, $adobeCJK);
        if ($font !== '' && ! $this->fontFileExists((string) $font)) {
            return [false, config('certificates.fonts.sans')];
        }

        return [$coreSuitable, $font];
    }

    /** The folders mPDF looks for font files in: the configured override, else mPDF's own plus resources/fonts. */
    public static function fontDirs(): array
    {
        return config('certificates.font_dirs')
            ?? [...(new ConfigVariables)->getDefaults()['fontDir'], resource_path('fonts')];
    }

    private function fontFileExists(string $font): bool
    {
        $data = ((new FontVariables)->getDefaults()['fontdata'] + config('certificates.font_files'))[$font] ?? null;
        if ($data === null || ! isset($data['R'])) {
            return true; // not a font we can check: leave it to mPDF
        }
        foreach (self::fontDirs() as $dir) {
            if (is_file(rtrim($dir, '/\\').DIRECTORY_SEPARATOR.$data['R'])) {
                return true;
            }
        }

        return false;
    }
}
