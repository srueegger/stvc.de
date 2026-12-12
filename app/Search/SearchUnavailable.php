<?php

namespace App\Search;

use RuntimeException;

/**
 * The search engine (Meilisearch) failed or cannot be reached. Already logged by
 * GroupedSearch; callers show a hint instead of an error page.
 */
class SearchUnavailable extends RuntimeException {}
