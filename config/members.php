<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Member code
    |--------------------------------------------------------------------------
    |
    | Client-confirmed: an admin-settable prefix followed by a plain sequential
    | number.
    |
    | Client-confirmed 2026-08-19: the prefix is DPRS and numbering starts at
    | 101, so the first member is DPRS101, then DPRS102, and so on. This
    | replaced the earlier RS1, RS2, RS3.
    |
    | The sequence is stored separately from the formatted code (see the
    | `sequence_number` column). Changing the prefix therefore continues the
    | numbering rather than restarting it, and never collides with codes that
    | were already issued under the old prefix.
    |
    | Codes already issued are NOT rewritten when the prefix changes — an issued
    | member code is a permanent identifier that staff have already written down.
    |
    | `pad` left-pads the number with zeros. 0 means no padding (plain numbers).
    |
    | The Settings screen that exposes these to an admin in the UI arrives in
    | Phase 16; until then they are set here or in .env.
    |
    */

    'code' => [
        'prefix' => env('MEMBER_CODE_PREFIX', 'DPRS'),
        'pad' => (int) env('MEMBER_CODE_PAD', 0),
        'start_at' => (int) env('MEMBER_CODE_START_AT', 101),
    ],

    /*
    |--------------------------------------------------------------------------
    | Sponsor rules
    |--------------------------------------------------------------------------
    |
    | Client-confirmed:
    |   - a member may have no sponsor; multiple independent roots are allowed
    |   - a sponsor may be changed ONLY while the member has no sales
    |   - self-sponsorship and circular relationships are always rejected
    |     (docs/06_TESTING_AND_ACCEPTANCE.md)
    |
    | `max_depth_guard` is a safety valve for the ancestor walk, not a business
    | rule. The upline reward limit of 5 levels is a separate concern and lives
    | in config/rewards.php.
    |
    */

    'sponsor' => [
        'allow_root_members' => true,
        'max_depth_guard' => 100,
    ],

    /*
    |--------------------------------------------------------------------------
    | Profile and KYC
    |--------------------------------------------------------------------------
    |
    | Client-confirmed 2026-09-02: every field in this group is OPTIONAL. A
    | member is registered at a field event with a name and a mobile number and
    | the paperwork follows; a mandatory Aadhaar number would either block that
    | registration or be filled with a placeholder, and a placeholder KYC
    | number is worse than an empty one.
    |
    */

    'profile' => [

        /*
        | Bounds on a manually entered age, and on a nominee's.
        |
        | `min_age` is not a business rule about who may join — it is a typo
        | guard. An operator who types 4 instead of 40 should be stopped at the
        | form, not discovered when a welcome letter goes to a child.
        */
        'min_age' => 18,
        'max_age' => 120,

        /*
        | A nominee MAY be a minor — naming a child as nominee is the ordinary
        | case, not an exception — so this floor is only a sanity check.
        */
        'nominee_min_age' => 1,
        'nominee_max_age' => 120,
    ],

    'uploads' => [

        /*
        | The passport photo is cropped in the browser to this ratio before it
        | is uploaded, so what the operator approves on screen is exactly what
        | is stored. 35x45mm is the Indian passport/ID standard, which is what
        | the printed ID card is laid out for.
        */
        'photo' => [
            'aspect' => [35, 45],
            'output_width' => 700,
            'mimes' => ['jpg', 'jpeg', 'png', 'webp'],
            'max_kb' => 4096,
        ],

        /*
        | KYC scans. Client-confirmed 2026-09-02: IMAGES ONLY — a PDF cannot be
        | previewed in the widget, and an operator who cannot see what they
        | attached finds out weeks later that it was the wrong page.
        |
        | The document is NOT cropped. A scan is evidence, and trimming evidence
        | is not the operator's call; it is only re-encoded (see `store` below).
        */
        'document' => [
            'mimes' => ['jpg', 'jpeg', 'png', 'webp'],
            'max_kb' => 8192,
        ],

        /*
        | How every accepted image is written to disk.
        |
        | Client-confirmed 2026-09-02: everything is converted to WebP. One
        | format on disk means one decoder to trust, it strips whatever metadata
        | (including GPS) rode along on a phone photo, and it is roughly a third
        | the size of the JPEG an operator uploads.
        |
        | `max_dimension` caps the longest edge. A 12-megapixel photograph of an
        | Aadhaar card is not more readable than a 2000px one, it is just 8 MB
        | of somebody's identity document sitting on the server.
        |
        | Filenames are RANDOM, not derived from the member or the original
        | upload. The private disk and the authenticated route are what actually
        | protect these files; an unguessable name is the second lock, and it
        | also means an operator's "aadhaar copy FINAL (2).jpg" never becomes a
        | path on the server.
        */
        'store' => [
            'format' => 'webp',
            'quality' => 82,
            'max_dimension' => 2000,
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | Listing
    |--------------------------------------------------------------------------
    */

    'per_page' => 20,
    'search_limit' => 15,

];
