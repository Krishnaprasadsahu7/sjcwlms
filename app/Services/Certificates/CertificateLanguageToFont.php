<?php

namespace App\Services\Certificates;

use Mpdf\Language\LanguageToFont;

/**
 * mPDF's language-to-font map, but Devanagari runs (tagged by autoScriptToLang) use
 * the configured devanagari font (FreeSans) instead of mPDF's default FreeSerif.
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

        return parent::getLanguageOptions($llcc, $adobeCJK);
    }
}
