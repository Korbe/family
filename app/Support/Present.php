<?php

namespace App\Support;

use App\Models\CalendarEvent;
use App\Models\FeedMessage;
use App\Models\GalleryAlbum;
use App\Models\GalleryPhoto;
use App\Models\PrivateMessage;
use App\Models\Report;
use App\Models\SystemNotification;
use App\Models\User;
use Spatie\MediaLibrary\HasMedia;
use Spatie\MediaLibrary\MediaCollections\Models\Media;

/**
 * Einzige Stelle, die Modelle in Frontend-Daten übersetzt. Es werden nur
 * ausdrücklich genannte Felder ausgegeben.
 */
final class Present
{
    /** @return array<string, mixed> */
    public static function palette(User $user): array
    {
        $palette = $user->palette;
        $colors = $palette
            ? $palette->only(['bubble_color', 'text_color', 'accent_color'])
            : ColorPalette::derive(ColorPalette::PRESETS[ColorPalette::DEFAULT]['color']);

        return ['bubble' => $colors['bubble_color'], 'text' => $colors['text_color'], 'accent' => $colors['accent_color']];
    }

    /** @return array<string, mixed> */
    public static function person(User $user, CurrentFamily $current): array
    {
        $avatar = $current->hasMember($user->id) ? $user->getFirstMedia('avatar') : null;

        return self::identity($user) + [
            'avatar' => $avatar
                ? route('family.avatar', ['family' => $current->family, 'member' => $user->id, 'v' => $avatar->id], false)
                : null,
        ];
    }

    /** @return array<string, mixed> */
    public static function self(User $user): array
    {
        $avatar = $user->getFirstMedia('avatar');

        return self::identity($user) + [
            'avatar' => $avatar ? route('account.avatar', ['v' => $avatar->id], false) : null,
        ];
    }

    /** @return array<string, mixed> */
    private static function identity(User $user): array
    {
        return [
            'id' => $user->id,
            'name' => $user->name,
            'first_name' => $user->first_name,
            'initials' => mb_strtoupper(mb_substr($user->first_name, 0, 1).mb_substr($user->last_name, 0, 1)),
            'palette' => self::palette($user),
        ];
    }

    /** @return array<int, array<string, mixed>> */
    public static function photos(HasMedia $model, CurrentFamily $current): array
    {
        return $model->getMedia('photos')->map(function (Media $media) use ($current): array {
            $url = fn (string $size): string => route('family.media', [
                'family' => $current->family, 'media' => $media->id, 'size' => $size,
            ], false);
            $gif = (bool) $media->getCustomProperty('gif');

            return [
                'id' => $media->id,
                'url' => $url('original'),
                // Die Vorschau eines GIFs wäre ein Standbild.
                'thumb' => $gif ? $url('original') : $url('thumb'),
                'width' => (int) $media->getCustomProperty('width', 1),
                'height' => (int) $media->getCustomProperty('height', 1),
                'gif' => $gif,
            ];
        })->values()->all();
    }

    /** @return array<string, mixed> */
    public static function feedMessage(FeedMessage $message, CurrentFamily $current): array
    {
        return [
            'kind' => 'message',
            'id' => $message->id,
            'body' => $message->body,
            'photos' => self::photos($message, $current),
            'author' => self::person($message->user, $current),
            'created_at' => $message->created_at->toIso8601String(),
            'likes' => (int) $message->likes_count,
            'liked' => (bool) $message->liked,
        ];
    }

    /** @return array<string, mixed> */
    public static function privateMessage(PrivateMessage $message, CurrentFamily $current): array
    {
        return [
            'kind' => 'message',
            'id' => $message->id,
            'body' => $message->body,
            'photos' => self::photos($message, $current),
            'author' => self::person($message->user, $current),
            'created_at' => $message->created_at->toIso8601String(),
        ];
    }

    /** @return array<string, mixed> */
    public static function notice(SystemNotification $notice): array
    {
        return [
            'kind' => 'notice',
            'id' => $notice->id,
            'shared' => $notice->type === SystemNotification::JOINED,
            'body' => $notice->body,
            'created_at' => $notice->created_at->toIso8601String(),
        ];
    }

    /** @return array<string, mixed> */
    public static function report(Report $report): array
    {
        return [
            'id' => $report->id,
            'type' => $report->type,
            'status' => $report->status,
            'body' => $report->body,
            'created_at' => $report->created_at->toIso8601String(),
        ];
    }

    /** @return array<string, mixed> */
    public static function event(CalendarEvent $event, ?User $viewer = null): array
    {
        $format = fn ($date): string => $event->all_day ? $date->format('Y-m-d') : $date->toIso8601String();

        return [
            'id' => $event->id,
            'title' => $event->title,
            'description' => $event->description,
            'location' => $event->location,
            'all_day' => $event->all_day,
            'starts_at' => $format($event->starts_at),
            'ends_at' => $format($event->ends_at),
            'creator' => $event->creator?->first_name,
            'can_edit' => $viewer?->can('update', $event) ?? false,
        ];
    }

    /**
     * Erwartet photos_count und cover.media.
     *
     * @return array<string, mixed>
     */
    public static function album(GalleryAlbum $album, CurrentFamily $current, User $viewer): array
    {
        return [
            'id' => $album->id,
            'name' => $album->name,
            'count' => (int) $album->photos_count,
            'cover' => $album->cover ? (self::photos($album->cover, $current)[0]['thumb'] ?? null) : null,
            'can_edit' => $viewer->can('update', $album),
        ];
    }

    /** @return array<string, mixed> */
    public static function galleryPhoto(GalleryPhoto $photo, CurrentFamily $current, User $viewer): array
    {
        return [
            'id' => $photo->id,
            'caption' => $photo->caption,
            'photo' => self::photos($photo, $current)[0] ?? null,
            'author' => $photo->user->first_name,
            'created_at' => $photo->created_at->toIso8601String(),
            'can_edit' => $viewer->can('update', $photo),
        ];
    }
}
