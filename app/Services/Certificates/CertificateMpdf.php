<?php

namespace App\Services\Certificates;

use Mpdf\Mpdf;

/**
 * mPDF without its page-number and date aliases. Stock mPDF rewrites {PAGENO}, {nb},
 * {nbpg} and {DATE ...} anywhere in the finished page content, which would let template
 * text or a student's details change printed values. Certificates use none of them.
 */
final class CertificateMpdf extends Mpdf
{
    protected function aliasReplace($html, $PAGENO, $NbPgGp, $NbPg)
    {
        return $html;
    }
}
