<?php

namespace App\Enums;

/** What kind of evidence file a report has (FR-14). */
enum MediaType: string
{
    case Image = 'image';
    case Video = 'video';

    /** From the real file type, for example "video/mp4" -> Video. */
    public static function fromMime(string $mime): self
    {
        return str_starts_with($mime, 'video/') ? self::Video : self::Image;
    }
}
