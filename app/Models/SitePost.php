<?php

namespace App\Models;

use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Storage;

/** A news item or article on a Builder site. No publish time means a draft; a future one waits until then. */
#[Fillable(['title', 'summary', 'body', 'image_path', 'published_at'])]
class SitePost extends Model
{
    private const KEY_ALPHABET = 'abcdefghjkmnpqrstuvwxyz23456789';
    private const THAI_MONTHS = ['ม.ค.', 'ก.พ.', 'มี.ค.', 'เม.ย.', 'พ.ค.', 'มิ.ย.', 'ก.ค.', 'ส.ค.', 'ก.ย.', 'ต.ค.', 'พ.ย.', 'ธ.ค.'];

    protected function casts(): array
    {
        return ['published_at' => 'immutable_datetime'];
    }

    protected static function booted(): void
    {
        static::creating(function (SitePost $post): void {
            if (filled($post->key)) return;
            do {
                $key = '';
                for ($i = 0; $i < 8; $i++) $key .= self::KEY_ALPHABET[random_int(0, strlen(self::KEY_ALPHABET) - 1)];
            } while (self::query()->where('lab_project_id', $post->lab_project_id)->where('key', $key)->exists());
            $post->key = $key;
        });
    }

    public function project(): BelongsTo
    {
        return $this->belongsTo(LabProject::class, 'lab_project_id');
    }

    /** @param  Builder<SitePost>  $query */
    public function scopeLive(Builder $query): void
    {
        $query->whereNotNull('published_at')->where('published_at', '<=', now());
    }

    public function imageUrl(): ?string
    {
        return $this->image_path ? Storage::disk('public')->url($this->image_path) : null;
    }

    /** "28 ธ.ค. 2569", the Thai way, in the site's time zone. */
    public function dateLabel(string $timezone): ?string
    {
        $at = $this->published_at?->setTimezone($timezone);

        return $at instanceof CarbonInterface ? $at->day.' '.self::THAI_MONTHS[$at->month - 1].' '.($at->year + 543) : null;
    }

    public function publicView(string $timezone, bool $withBody = false): array
    {
        return [
            'key' => $this->key,
            'title' => $this->title,
            'summary' => $this->summary,
            'image' => $this->imageUrl(),
            'published_at' => $this->published_at?->toIso8601String(),
            'date' => $this->dateLabel($timezone),
            ...($withBody ? ['body' => $this->body] : []),
        ];
    }
}
