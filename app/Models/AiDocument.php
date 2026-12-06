<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

class AiDocument extends Model
{
    use HasFactory;

    protected $table = 'ai_documents';

    private const SHARED_INDEX_TYPES = [
        'frontend' => 'frontend.resource',
        'member' => 'member.navigation',
        'documentation' => 'documentation.resource',
    ];

    public function isSafeForSharedIndex(): bool
    {
        return isset(self::SHARED_INDEX_TYPES[$this->section])
            && self::SHARED_INDEX_TYPES[$this->section] === $this->type;
    }

    public function scopeSafeForSharedIndex(Builder $query): Builder
    {
        return $query->where(function (Builder $allowed) {
            foreach (self::SHARED_INDEX_TYPES as $section => $type) {
                $allowed->orWhere(fn (Builder $pair) => $pair->where('section', $section)->where('type', $type));
            }
        });
    }

    public function scopeVisibleInSearch(Builder $query, ?string $section, ?User $user): Builder
    {
        $query->where('is_active', true);

        if (in_array($section, ['admin', 'documentation'], true)) {
            // Match the access boundary of the administration Documentation page.
            if (! $user?->is_active || (! $user->hasRole('super_admin') && ! $user->can('access_admin'))) {
                return $query->whereRaw('1 = 0');
            }

            return $query->where('section', 'documentation')->where('type', 'documentation.resource');
        }

        if ($section === 'member') {
            if (! $user?->is_active || ! $user->can('view_member_section')) {
                return $query->whereRaw('1 = 0');
            }

            if (! $user->can('manage_teams')) {
                $query->where('source', '!=', 'member.teams.index');
            }

            return $query->where('section', 'member')->where('type', 'member.navigation');
        }

        if ($section !== null && $section !== 'frontend') {
            return $query->whereRaw('1 = 0');
        }

        return $query->where('section', 'frontend')->where('type', 'frontend.resource');
    }

    public function scopeMatchingText(Builder $query, string $text, array $fields = ['title', 'content', 'keywords', 'summary']): Builder
    {
        $connection = $query->getConnection();
        $grammar = $connection->getQueryGrammar();
        $isMySql = in_array($connection->getDriverName(), ['mysql', 'mariadb'], true);
        $pattern = '%'.Str::lower($text).'%';

        return $query->where(function (Builder $matches) use ($fields, $grammar, $isMySql, $pattern) {
            foreach ($fields as $field) {
                $column = $grammar->wrap($field);
                // Native JSON is compared as binary text by default on MySQL.
                $value = $isMySql ? "CAST({$column} AS CHAR CHARACTER SET utf8mb4)" : $column;
                $matches->orWhereRaw("LOWER({$value}) LIKE ?", [$pattern]);
            }
        });
    }

    protected $fillable = [
        'section',
        'type',
        'source',
        'source_type',
        'source_id',
        'title',
        'summary',
        'url',
        'locale',
        'content',
        'keywords',
        'metadata',
        'checksum',
        'content_hash',
        'is_active',
        'last_indexed_at',
    ];

    protected $casts = [
        'keywords' => 'json',
        'metadata' => 'json',
        'is_active' => 'boolean',
        'last_indexed_at' => 'datetime',
    ];

    protected function title(): Attribute
    {
        return $this->indexedText();
    }

    protected function summary(): Attribute
    {
        return $this->indexedText();
    }

    protected function content(): Attribute
    {
        return $this->indexedText();
    }

    private function indexedText(): Attribute
    {
        return Attribute::make(
            get: static function (?string $value): string|array|null {
                if ($value === null) {
                    return null;
                }

                $decoded = json_decode($value, true);

                return is_array($decoded) || is_string($decoded) ? $decoded : $value;
            },
            set: static fn (string|array|null $value): ?string => $value === null
                ? null
                : json_encode($value, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
        );
    }

    /**
     * Získá lokalizovanou hodnotu z atributu, který může být string nebo JSON pole.
     */
    public function getLocalizedValue(string $attribute): string
    {
        $value = $this->getAttribute($attribute);

        if (is_array($value)) {
            $locale = app()->getLocale();

            return $value[$locale] ?? $value['cs'] ?? array_values($value)[0] ?? '';
        }

        if (is_string($value)) {
            if (str_starts_with($value, '{') || str_starts_with($value, '[')) {
                $decoded = json_decode($value, true);
                if (json_last_error() === JSON_ERROR_NONE && is_array($decoded)) {
                    $locale = app()->getLocale();

                    return $decoded[$locale] ?? $decoded['cs'] ?? array_values($decoded)[0] ?? '';
                }
            }

            return $value;
        }

        return (string) ($value ?? '');
    }

    public function chunks()
    {
        return $this->hasMany(AiChunk::class);
    }
}
