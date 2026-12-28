<?php

namespace App\Http\Requests\Admin;

use App\Models\Course;
use App\Models\Lesson;
use App\Services\Video\VideoInfo;
use App\Services\Video\VideoLookupException;
use App\Services\Video\VideoMetadata;
use App\Services\Video\VideoUnavailableException;
use App\Support\YouTubeUrl;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;

class LessonRequest extends FormRequest
{
    /** Parsed video id, or null when the lesson has no video. */
    public ?string $videoId = null;

    /** Metadata fetched for a new or changed video; null when unchanged or no video. */
    public ?VideoInfo $videoInfo = null;

    public ?int $videoDuration = null;

    /** Set when an unchanged, flagged video could not be re-checked: the lesson still saves, with this warning. */
    public ?string $videoWarning = null;

    private function lesson(): ?Lesson
    {
        $l = $this->route('lesson');

        return $l instanceof Lesson ? $l : null;
    }

    public function course(): Course
    {
        return $this->lesson()?->course ?? $this->route('course');
    }

    public function authorize(): bool
    {
        return $this->user()->can('update', $this->course());
    }

    protected function prepareForValidation(): void
    {
        $url = $this->input('youtube_url');
        if (is_string($url)) {
            $url = trim($url);
            if ($url !== '' && ! preg_match('#^[a-z][a-z0-9+.-]*://#i', $url)) {
                $url = 'https://'.$url;
            }
            $this->merge(['youtube_url' => $url === '' ? null : $url]);
        }
    }

    public function rules(): array
    {
        return [
            'title' => ['required', 'string', 'max:150'],
            'youtube_url' => ['nullable', 'string', 'max:500'],
            'video_duration_seconds' => ['nullable', 'integer', 'between:1,86400'],
            'notes_text' => ['nullable', 'string', 'max:50000'],
            'notes_pdf' => ['nullable', 'file', 'mimetypes:application/pdf', 'max:20480'],
            'remove_pdf' => ['nullable', 'boolean'],
            'is_preview' => ['nullable', 'boolean'],
        ];
    }

    public function after(): array
    {
        return [function (Validator $validator) {
            $url = $this->input('youtube_url');
            if (! $url || $validator->errors()->has('youtube_url')) {
                return;
            }
            $id = YouTubeUrl::parseId($url);
            if ($id === null) {
                $validator->errors()->add('youtube_url', 'Paste a YouTube video link (youtube.com/watch, youtu.be or shorts)');

                return;
            }
            $this->videoId = $id;
            $existing = $this->lesson();
            $unchanged = $existing && $existing->youtube_video_id === $id;

            $apiDuration = null;
            // A flagged video is re-checked on save even when the link is the same, so fixing it on YouTube clears the flag.
            if (! $unchanged || $existing->video_status === 'unavailable') {
                try {
                    $this->videoInfo = app(VideoMetadata::class)->lookup($id);
                } catch (VideoLookupException $e) {
                    if (! $unchanged) {
                        $validator->errors()->add('youtube_url', $e->getMessage());

                        return;
                    }
                    // Same link, already flagged: the other edits still save and the flag stays.
                    $this->videoWarning = $e instanceof VideoUnavailableException
                        ? 'The video is still unavailable on YouTube.'
                        : "Couldn't reach YouTube to re-check the video; it stays flagged.";
                }
            }
            if ($this->videoInfo) {
                $api = $this->videoInfo->durationSeconds;
                // Anything outside 1..86400 counts as absent, so the form value is used and validated.
                $apiDuration = $api !== null && $api >= 1 && $api <= 86400 ? $api : null;
            }

            $formDuration = $this->filled('video_duration_seconds') ? $this->integer('video_duration_seconds') : null;
            $duration = $apiDuration ?? $formDuration ?? ($unchanged ? $existing->video_duration_seconds : null);
            if (! $duration) {
                if (! $validator->errors()->has('video_duration_seconds')) {
                    $validator->errors()->add('video_duration_seconds', 'The video length could not be read. Check the link and try again.');
                }

                return;
            }
            $this->videoDuration = $duration;
        }];
    }
}
