<?php

namespace App\Exceptions;

use RuntimeException;

/** A heartbeat the server will not count: the lesson has no video, or it claims more than real time allows. */
class ImplausibleProgressException extends RuntimeException {}
