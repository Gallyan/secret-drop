<?php

namespace App\Actions;

use App\Exceptions\StorageQuotaExceededException;
use App\Exceptions\UploadBudgetExceededException;
use App\Http\Requests\StoreSecretRequest;
use App\Models\MagicLink;
use App\Models\Secret;
use App\Services\SecretStorageService;
use App\Services\StatsCollectorService;
use App\Services\TokenService;
use App\Services\UploadBudgetService;
use App\Support\StatsMetrics;
use Carbon\Carbon;

use function Illuminate\Support\defer;

use Illuminate\Support\Facades\Config;
use Throwable;

/**
 * Stores a new encrypted secret, text or file, from a validated creation request.
 *
 * Checks the global quota, charges the bytes to the per-IP upload budget (refunded if the secret
 * cannot be stored), stores the blob or ciphertext, then records the creation stats after the response.
 */
class CreateSecret
{
    public function __construct(
        private TokenService $tokenService,
        private SecretStorageService $storage,
        private StatsCollectorService $stats,
        private UploadBudgetService $uploadBudget,
    ) {
    }

    /**
     * The returned secret always has its expire_at set: the column is nullable, but never at creation.
     *
     * @throws StorageQuotaExceededException
     * @throws UploadBudgetExceededException
     */
    public function handle(StoreSecretRequest $request): Secret
    {
        // The global storage quota covers blobs and text ciphertexts alike, so both types are refused
        if ($this->storage->isQuotaExceeded()) {
            throw new StorageQuotaExceededException();
        }

        $type = $request->secretType();
        $fileSize = $type->isFile() ? (int) $request->file('encrypted_file')->getSize() : 0;
        $ciphertext = $type->isText() ? $request->ciphertext() : '';

        // Text secrets weigh on the same per-IP budget as files: their ciphertext is stored too
        $storedBytes = $type->isFile() ? $fileSize : strlen($ciphertext);

        $ip = (string) $request->ip();
        $bucket = $this->uploadBudget->reserve($ip, $request->expiration(), $storedBytes);

        if ($bucket === null) {
            throw new UploadBudgetExceededException();
        }

        $creatorEmailHash = $this->creatorEmailHash($request);

        // Read before the insert, or the new secret would count itself; null without an email
        $isReturningCreator = $creatorEmailHash === null
            ? null
            : Secret::where('creator_email_hash', $creatorEmailHash)->exists();

        try {
            $secret = $this->store($request, $ciphertext, $creatorEmailHash);
        } catch (Throwable $exception) {
            $this->uploadBudget->release($ip, $bucket, $storedBytes);

            throw $exception;
        }

        $hasPassphrase = $request->hasPassphrase();
        $splitMode = $request->isSplitMode();

        defer(fn () => $this->trackCreationStats(
            $secret,
            $hasPassphrase,
            $splitMode,
            $fileSize ?: null,
            $isReturningCreator,
        ));

        return $secret;
    }

    /** Writes the blob of a file secret, then the row; the caller refunds the upload budget if either fails. */
    private function store(StoreSecretRequest $request, string $ciphertext, ?string $creatorEmailHash): Secret
    {
        $type = $request->secretType();
        $token = $this->tokenService->generatePublicToken();

        return Secret::create([
            'token' => $token,
            'type' => $type,
            'cipher_meta' => $request->cipherMeta(),
            'max_views' => $request->maxViews(),
            'expire_at' => $this->calculateExpireAt($request->expiration()),
            'creator_email_hash' => $creatorEmailHash,
            ...($type->isText()
                ? ['ciphertext' => $ciphertext]
                : ['file_path' => $this->storage->store($token, $request->file('encrypted_file'))]),
        ]);
    }

    private function creatorEmailHash(StoreSecretRequest $request): ?string
    {
        $creatorEmail = $request->creatorEmail();

        return $creatorEmail ? MagicLink::hashEmail($creatorEmail) : null;
    }

    private function trackCreationStats(
        Secret $secret,
        bool $hasPassphrase,
        bool $splitMode,
        ?int $fileSize = null,
        ?bool $isReturningCreator = null,
    ): void {
        if ($secret->type->isText()) {
            $this->stats->increment(StatsMetrics::SECRETS_CREATED_TEXT);

            $textSize = strlen((string) $secret->ciphertext);
            if ($textSize > 0) {
                $this->stats->increment(StatsMetrics::TOTAL_TEXT_SIZE_BYTES, $textSize);
            }
        } else {
            $this->stats->increment(StatsMetrics::SECRETS_CREATED_FILE);
            if ($fileSize !== null && $fileSize > 0) {
                $this->stats->increment(StatsMetrics::TOTAL_FILE_SIZE_BYTES, $fileSize);
            }
        }

        if ($hasPassphrase) {
            $this->stats->increment(StatsMetrics::SECRETS_WITH_PASSPHRASE);
        }

        if ($secret->max_views !== null) {
            $this->stats->increment(StatsMetrics::SECRETS_WITH_MAX_VIEWS);
        }

        if ($splitMode) {
            $this->stats->increment(StatsMetrics::SECRETS_SPLIT_MODE);
        }

        if ($isReturningCreator !== null) {
            $this->stats->increment($isReturningCreator ? StatsMetrics::CREATORS_RETURNING : StatsMetrics::CREATORS_NEW);
        }

        $this->stats->incrementHeatmap(StatsMetrics::HEATMAP_SECRETS_CREATED);
    }

    private function calculateExpireAt(string $expiration): Carbon
    {
        $hours = Config::integer(
            'secrets.expirations.'.$expiration,
            Config::integer('secrets.expirations.'.Config::string('secrets.default_expiration'))
        );

        return now()->addHours($hours);
    }
}
