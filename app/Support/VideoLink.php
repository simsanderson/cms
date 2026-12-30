<?php

namespace App\Support;

/** Turns the address of a YouTube or Vimeo video into the address of its player. */
class VideoLink
{
    public static function embed(?string $url): ?string
    {
        $url = trim((string) $url);

        return match (true) {
            // A whole list of videos, played one after another.
            (bool) preg_match('~^(?:https?://)?(?:www\.|m\.)?youtube\.com/(?:playlist|embed/videoseries)\?(?:[^#]*&)?list=([A-Za-z0-9_-]{10,})~', $url, $found) => 'https://www.youtube.com/embed/videoseries?list='.$found[1],
            (bool) preg_match('~^(?:https?://)?(?:www\.|m\.)?(?:youtube\.com/(?:watch\?(?:[^#]*&)?v=|embed/|live/|shorts/)|youtu\.be/)([A-Za-z0-9_-]{11})~', $url, $found) => 'https://www.youtube.com/embed/'.$found[1],
            // A link to an unlisted Vimeo video carries a second part that the player needs.
            (bool) preg_match('~^(?:https?://)?(?:www\.|player\.)?vimeo\.com/(?:video/)?(\d+)(?:(?:/|\?h=)([a-f0-9]+))?~', $url, $found) => 'https://player.vimeo.com/video/'.$found[1].(isset($found[2]) ? '?h='.$found[2] : ''),
            default => null,
        };
    }
}
