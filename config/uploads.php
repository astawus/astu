<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Upload type catalogue
    |--------------------------------------------------------------------------
    |
    | Each extension maps to the content inspection kind, the canonical MIME
    | type stored in the database and, for Office Open XML files, the archive
    | entry that must exist inside the uploaded ZIP container.
    |
    */

    'types' => [
        'pdf' => ['kind' => 'pdf', 'mime' => 'application/pdf'],
        'doc' => ['kind' => 'legacy_office', 'mime' => 'application/msword'],
        'docx' => ['kind' => 'zip_office', 'mime' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document', 'entry' => 'word/document.xml'],
        'ppt' => ['kind' => 'legacy_office', 'mime' => 'application/vnd.ms-powerpoint'],
        'pptx' => ['kind' => 'zip_office', 'mime' => 'application/vnd.openxmlformats-officedocument.presentationml.presentation', 'entry' => 'ppt/presentation.xml'],
        'xls' => ['kind' => 'legacy_office', 'mime' => 'application/vnd.ms-excel'],
        'xlsx' => ['kind' => 'zip_office', 'mime' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', 'entry' => 'xl/workbook.xml'],
        'zip' => ['kind' => 'zip', 'mime' => 'application/zip'],
        'h5p' => ['kind' => 'zip', 'mime' => 'application/zip'],
        'jpg' => ['kind' => 'image', 'mime' => 'image/jpeg'],
        'jpeg' => ['kind' => 'image', 'mime' => 'image/jpeg'],
        'png' => ['kind' => 'image', 'mime' => 'image/png'],
        'webp' => ['kind' => 'image', 'mime' => 'image/webp'],
        'mp4' => ['kind' => 'mp4', 'mime' => 'video/mp4'],
        'csv' => ['kind' => 'text', 'mime' => 'text/csv'],
        'txt' => ['kind' => 'text', 'mime' => 'text/plain'],
    ],

    /*
    |--------------------------------------------------------------------------
    | Upload profiles
    |--------------------------------------------------------------------------
    |
    | Every upload surface picks a profile. Validation and storage both read
    | from here, so controller limits and content rules cannot drift apart.
    |
    */

    'profiles' => [
        'student_photo' => [
            'label' => 'Student photo',
            'extensions' => ['jpg', 'jpeg', 'png', 'webp'],
            'max_kb' => 2048,
            'disk' => 'local',
        ],
        'school_logo' => [
            'label' => 'School logo',
            'extensions' => ['jpg', 'jpeg', 'png', 'webp'],
            'max_kb' => 2048,
            'disk' => 'public',
        ],
        'library_material' => [
            'label' => 'Library material',
            'extensions' => ['pdf', 'doc', 'docx', 'ppt', 'pptx', 'xls', 'xlsx', 'zip', 'jpg', 'jpeg', 'png', 'mp4'],
            'max_kb' => 51200,
            'disk' => 'local',
        ],
        'lesson_material' => [
            'label' => 'Lesson file',
            'extensions' => ['pdf', 'doc', 'docx', 'ppt', 'pptx', 'mp4', 'jpg', 'jpeg', 'png'],
            'max_kb' => 51200,
            'disk' => 'local',
        ],
        'assignment_attachment' => [
            'label' => 'Assignment attachment',
            'extensions' => ['pdf', 'doc', 'docx', 'ppt', 'pptx', 'zip', 'jpg', 'jpeg', 'png'],
            'max_kb' => 20480,
            'disk' => 'local',
        ],
        'assignment_submission' => [
            'label' => 'Assignment submission',
            'extensions' => ['pdf', 'doc', 'docx', 'ppt', 'pptx', 'zip', 'jpg', 'jpeg', 'png'],
            'max_kb' => 20480,
            'disk' => 'local',
        ],
        'student_csv' => [
            'label' => 'Student import file',
            'extensions' => ['csv', 'txt', 'xlsx'],
            'max_kb' => 4096,
            'disk' => 'local',
        ],
        'exam_paper' => [
            'label' => 'Exam paper',
            'extensions' => ['pdf', 'doc', 'docx'],
            'max_kb' => 20480,
            'disk' => 'local',
        ],
        'exam_aiken' => [
            'label' => 'Aiken text file',
            'extensions' => ['txt'],
            'max_kb' => 1024,
            'disk' => 'local',
        ],
        'scorm_package' => [
            'label' => 'SCORM package',
            'extensions' => ['zip'],
            'max_kb' => 51200,
            'disk' => 'local',
            'allow_active_content' => true,
        ],
        'h5p_package' => [
            'label' => 'H5P package',
            'extensions' => ['h5p'],
            'max_kb' => 51200,
            'disk' => 'local',
            'allow_active_content' => true,
        ],
    ],

    'limits' => [
        'max_filename_length' => 180,
        'max_image_pixels' => 40000000,
        'max_archive_entries' => 1000,
        'max_archive_uncompressed_kb' => 102400,
    ],

    /*
    | Script/executable-looking segments before the final extension are rejected
    | (for example notes.php.pdf) even when the final extension is allowed.
    */

    'blocked_name_segments' => [
        'php', 'php3', 'php4', 'php5', 'php7', 'php8', 'phtml', 'phar',
        'asp', 'aspx', 'jsp', 'jspx', 'cgi', 'pl', 'py', 'rb',
        'sh', 'bash', 'bat', 'cmd', 'com', 'exe', 'dll', 'msi', 'ps1', 'vbs',
        'js', 'mjs', 'cjs', 'html', 'htm', 'xhtml', 'svg',
    ],

    /*
    |--------------------------------------------------------------------------
    | Malware scanner
    |--------------------------------------------------------------------------
    |
    | Built-in signature checks (including the EICAR test pattern and embedded
    | server script tags) always run. ZIP and Office Open XML entries are
    | inspected after decompression (blocked extensions, unsafe paths, nested
    | archives and expansion limits max_archive_entries /
    | max_archive_uncompressed_kb). Set UPLOAD_SCANNER_COMMAND to an external
    | engine such as ClamAV (use {file} as the placeholder for the file path);
    | any non-zero exit or execution error rejects the upload (fail closed).
    |
    */

    'scanner' => [
        'command' => env('UPLOAD_SCANNER_COMMAND'),
        'timeout' => (int) env('UPLOAD_SCANNER_TIMEOUT', 30),
    ],

];
