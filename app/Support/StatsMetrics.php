<?php

namespace App\Support;

/**
 * Names of the counters kept in stats_daily and stats_heatmap.
 *
 * Plain string constants rather than an enum: a heatmap metric may share its
 * name with a daily one, and HTTP error counters are built from the status code.
 */
final class StatsMetrics
{
    public const SECRETS_CREATED_TEXT = 'secrets_created_text';

    public const SECRETS_CREATED_FILE = 'secrets_created_file';

    public const SECRETS_WITH_PASSPHRASE = 'secrets_with_passphrase';

    public const SECRETS_WITH_MAX_VIEWS = 'secrets_with_max_views';

    public const SECRETS_SPLIT_MODE = 'secrets_split_mode';

    /** Secret created with an email that had no live secret: nothing is kept about it beyond this counter. */
    public const CREATORS_NEW = 'creators_new';

    /** Secret created with an email that still had a live secret. */
    public const CREATORS_RETURNING = 'creators_returning';

    public const TOTAL_FILE_SIZE_BYTES = 'total_file_size_bytes';

    public const TOTAL_TEXT_SIZE_BYTES = 'total_text_size_bytes';

    public const SECRETS_READ = 'secrets_read';

    public const SECRETS_EXPIRED_UNREAD = 'secrets_expired_unread';

    public const SECRETS_REVOKED = 'secrets_revoked';

    public const SECRETS_MAX_VIEWS_REACHED = 'secrets_max_views_reached';

    public const MAGIC_LINKS_REQUESTED = 'magic_links_requested';

    public const MAGIC_LINKS_USED = 'magic_links_used';

    public const SECRETS_EXTENDED = 'secrets_extended';

    public const FIRST_READ_DELAY_TOTAL = 'first_read_delay_total';

    public const FIRST_READ_DELAY_COUNT = 'first_read_delay_count';

    public const HEATMAP_SECRETS_CREATED = 'secrets_created';

    public const HEATMAP_SECRETS_READ = 'secrets_read';

    public const HONEYPOT_HITS = 'honeypot_hits';

    public const HTTP_ERRORS_4XX = 'http_errors_4xx';

    public const HTTP_ERRORS_5XX = 'http_errors_5xx';

    public const HTTP_ERRORS_404 = 'http_errors_404';

    public const HTTP_ERRORS_422 = 'http_errors_422';

    public const HTTP_ERRORS_429 = 'http_errors_429';

    public const HTTP_ERRORS_500 = 'http_errors_500';
}
