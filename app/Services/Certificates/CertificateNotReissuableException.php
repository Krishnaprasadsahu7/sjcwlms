<?php

namespace App\Services\Certificates;

use RuntimeException;

/** A reissue was refused: the certificate is already revoked, or the course has no template. */
class CertificateNotReissuableException extends RuntimeException {}
