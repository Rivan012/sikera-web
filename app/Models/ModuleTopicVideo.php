<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ModuleTopicVideo extends Model
{
    public const YOUTUBE_ID_PATTERN = '/\A[A-Za-z0-9_-]{11}\z/';

    public const MAX_PER_TOPIC = 10;

    protected $fillable = [
        'module_topic_id',
        'youtube_video_id',
        'position',
        'description',
        'order_index',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'order_index' => 'integer',
        ];
    }

    /**
     * @return BelongsTo<ModuleTopic, $this>
     */
    public function topic(): BelongsTo
    {
        return $this->belongsTo(ModuleTopic::class, 'module_topic_id');
    }

    public function embedUrl(): string
    {
        return "https://www.youtube.com/embed/{$this->youtube_video_id}";
    }

    public static function extractYoutubeId(string $input): ?string
    {
        $url = parse_url($input);
        if (! in_array(strtolower($url['scheme'] ?? ''), ['https', 'http'], true)) {
            return null;
        }

        $host = strtolower($url['host'] ?? '');
        $path = $url['path'] ?? '';

        if ($host === 'youtu.be') {
            return trim($path, '/');
        }

        if (! in_array($host, ['youtube.com', 'www.youtube.com', 'm.youtube.com'], true)) {
            return null;
        }

        if ($path === '/watch') {
            parse_str($url['query'] ?? '', $query);

            return is_string($query['v'] ?? null) ? $query['v'] : null;
        }

        return preg_match('~\A/(?:embed|shorts|live)/([^/]+)/?\z~', $path, $matches) === 1 ? $matches[1] : null;
    }

    public static function normalizeYoutubeInput(string $input): ?string
    {
        $trimmed = trim($input);
        if ($trimmed === '') {
            return null;
        }

        $id = self::extractYoutubeId($trimmed);
        if ($id !== null && preg_match(self::YOUTUBE_ID_PATTERN, $id) === 1) {
            return $id;
        }

        return $trimmed;
    }
}
