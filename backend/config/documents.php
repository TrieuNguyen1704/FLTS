<?php

// Teaching-document upload settings (Session S7). DOCUMENT_MAX_MB is the single source: the API
// container writes PHP's upload_max_filesize/post_max_size from it at start-up, the web container
// writes Nginx's client_max_body_size from it, and the SPA reads the value from /api/settings/documents.
$maxMb = max(1, (int) env('DOCUMENT_MAX_MB', 50));

return [
    'max_mb' => $maxMb,
    'max_kb' => $maxMb * 1024,
    'extensions' => ['pdf', 'doc', 'docx'],
    // Above this many pages, whole-document generation is slow and makes many AI calls, so the SPA
    // warns before it starts. The two current textbooks have about 105 pages and ~260 hierarchical
    // chunks each; 300 pages is roughly three of them.
    'large_document_pages' => max(1, (int) env('DOCUMENT_LARGE_PAGES', 300)),
];
