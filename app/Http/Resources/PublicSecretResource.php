<?php

namespace App\Http\Resources;

use App\Models\Secret;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * A secret as its recipient's browser gets it: what it needs to decrypt, never the key.
 *
 * @mixin Secret
 */
class PublicSecretResource extends JsonResource
{
    /** The viewer reads the fields at the top level, as before the resource existed. */
    public static $wrap = null;

    private ?int $previousFetches = null;

    /** Adds the text ciphertext and how many times it had already been fetched before this request. */
    public function withCiphertext(int $previousFetches): static
    {
        $this->previousFetches = $previousFetches;

        return $this;
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $data = [
            'type' => $this->type->value,
            'cipher_meta' => $this->cipher_meta,
            'will_be_destroyed' => $this->max_views !== null && $this->read_count + 1 >= $this->max_views,
            'single_use' => $this->max_views === 1,
        ];

        if ($this->previousFetches === null) {
            return $data;
        }

        return [
            ...$data,
            'previous_fetches' => $this->previousFetches,
            'ciphertext' => $this->ciphertext,
        ];
    }
}
