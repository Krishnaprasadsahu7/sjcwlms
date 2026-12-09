<?php

namespace App\Services\Video;

/** YouTube gave a definite answer (401, 403 or 404): the video is private or gone, not merely unreachable. */
class VideoUnavailableException extends VideoLookupException {}
