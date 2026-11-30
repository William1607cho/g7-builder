<?php

return [
    'draft_saved' => 'Draft saved.',
    'direct_saved' => 'Saved. Visitors see it right away.',
    'copied_to_draft' => 'The template layout was copied to the draft.',
    'no_published' => 'Nothing is published yet, so nothing was copied.',
    'draft_discarded' => 'Draft discarded.',
    'published' => 'Published.',
    'restored' => 'History restored to the draft. Review it, then publish.',
    'invalid' => 'The layout has errors and was not saved.',
    'too_large' => 'The layout is too large (limit 1 MiB).',
    'no_draft' => 'There is no saved draft. Save a draft first.',
    'invalid_draft' => 'The saved draft is invalid and was not published.',
    'stale_changed' => 'The template was edited directly in the meantime. Check again, then publish.',
    'history_not_found' => 'History entry not found.',
    'invalid_history' => 'The history entry is invalid and was not restored.',
    // 1d-2 presets
    'preset_applied' => 'The preset was applied to the draft. The previous layout was backed up in the history.',
    'invalid_preset' => 'Unknown preset.',
    'bundle_not_found' => 'Template not found.',
    'rename_not_allowed' => 'A template name cannot be changed after it is created. Only the display name can be changed.',
    'invalid_label' => 'Enter a display name of 1 to 50 characters (no line breaks or control characters).',
    'label_saved' => 'Display name saved.',
    'invalid_name' => 'Use 1-32 lowercase letters, digits and single hyphens for the name (no leading, trailing or double hyphens).',
    'bundle_exists' => 'A template with this name already exists.',
    'bundle_limit' => 'You can create up to 50 templates.',
    'bundle_created' => 'Template created.',
    'bundle_deleted' => 'Template deleted.',
    'bundle_write_failed' => 'Could not save. Try again in a moment.',
    // 0.8.0: home display name in the admin template list
    'home_label' => 'Home',
    'embed_missing' => 'The builder bundle ":name" does not exist or is not published.',
    // 1c blocks — default titles when the title is empty, empty-list text (same wording as g7-home-widgets 0.5.0)
    'blocks' => [
        'titles' => [
            'recent' => 'Recent Posts',
            'popular' => 'Popular Posts',
            'ticker' => 'Notice',
            'gallery' => 'Gallery',
            'webzine' => 'Webzine',
            'html' => 'Board',
        ],
        'empty' => [
            'recent' => 'No posts yet.',
            'popular' => 'No popular posts',
            'ticker' => '',
            'gallery' => 'No posts yet.',
            'webzine' => 'No posts yet.',
            'html' => '',
        ],
        'periods' => [
            'week' => 'This Week',
            'month' => 'This Month',
            'year' => '1 Year',
        ],
    ],
];
