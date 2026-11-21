<?php

namespace App\Services\Certificates;

use chillerlan\QRCode\Common\EccLevel;
use chillerlan\QRCode\Output\QROutputInterface;
use chillerlan\QRCode\QRCode;
use chillerlan\QRCode\QROptions;

/** QR codes for certificate verification links. */
final class QrImage
{
    /** PNG bytes of a QR code for the URL. */
    public static function png(string $url): string
    {
        $options = new QROptions([
            'outputType' => QROutputInterface::GDIMAGE_PNG,
            'outputBase64' => false,
            'eccLevel' => EccLevel::M,
            'scale' => 10,
            'quietzoneSize' => 2,
        ]);

        return (new QRCode($options))->render($url);
    }
}
