<?php

namespace App\Models;

use App\Enums\SecretType;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/**
 * @property string $id
 * @property string $token
 * @property SecretType $type
 * @property array<string, mixed> $cipher_meta
 * @property string|null $ciphertext
 * @property string|null $file_path
 * @property int|null $max_views
 * @property int $read_count
 * @property int $fetch_count
 * @property Carbon|null $first_read_at
 * @property Carbon|null $last_read_at
 * @property Carbon|null $expire_at
 * @property Carbon|null $revoked_at
 * @property string|null $creator_email_hash
 * @property Carbon $created_at
 * @property Carbon $updated_at
 */
class Secret extends Model
{
    /** @use HasFactory<\Database\Factories\SecretFactory> */
    use HasFactory;
    use HasUuids;

    protected $fillable = [
        'token',
        'type',
        'cipher_meta',
        'ciphertext',
        'file_path',
        'max_views',
        'read_count',
        'expire_at',
        'revoked_at',
        'creator_email_hash',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'type' => SecretType::class,
            'cipher_meta' => 'array',
            'first_read_at' => 'datetime',
            'last_read_at' => 'datetime',
            'expire_at' => 'datetime',
            'revoked_at' => 'datetime',
        ];
    }

    public function isExpired(): bool
    {
        return $this->expire_at !== null && $this->expire_at->isPast();
    }

    public function isRevoked(): bool
    {
        return $this->revoked_at !== null;
    }

    public function hasReachedMaxViews(): bool
    {
        return $this->max_views !== null && $this->read_count >= $this->max_views;
    }

    public function isAccessible(): bool
    {
        return ! $this->isExpired()
            && ! $this->isRevoked()
            && ! $this->hasReachedMaxViews();
    }

    public function incrementReadCount(): void
    {
        $now = now();

        $this->read_count++;
        $this->last_read_at = $now;

        if ($this->first_read_at === null) {
            $this->first_read_at = $now;
        }

        $this->save();
    }

    public function recordFetch(): void
    {
        self::withoutTimestamps(fn () => $this->increment('fetch_count'));
    }

    public function shouldBeDestroyed(): bool
    {
        return $this->hasReachedMaxViews();
    }

    public function destroyContent(): void
    {
        if ($this->type->isText()) {
            $this->ciphertext = null;
        } else {
            $this->file_path = null;
        }

        $this->save();
    }

    /**
     * Secrets created by the owner of this email hash, the only ones their admin session may see or act on.
     *
     * @param  Builder<self>  $query
     */
    #[Scope]
    protected function ownedBy(Builder $query, string $emailHash): void
    {
        $query->where('creator_email_hash', $emailHash);
    }

    public function hasCreatorEmail(): bool
    {
        return $this->creator_email_hash !== null;
    }

    public function verifyCreatorEmail(#[\SensitiveParameter] string $email): bool
    {
        if ($this->creator_email_hash === null) {
            return false;
        }

        return hash_equals(
            $this->creator_email_hash,
            MagicLink::hashEmail($email)
        );
    }
}
