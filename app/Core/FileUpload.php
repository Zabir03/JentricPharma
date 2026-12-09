<?php
namespace App\Core;

use RuntimeException;

/**
 * FileUpload — secure handling of user-uploaded prescription files.
 *
 * File uploads are a classic attack vector, so this class is deliberately
 * strict:
 *   - Verifies the REAL content type with finfo (never trusts the browser
 *     -supplied type or the filename extension).
 *   - Allows only a fixed whitelist (JPEG, PNG, PDF).
 *   - Enforces a maximum size.
 *   - Generates a random storage filename (never uses the user's name on
 *     disk) to prevent path traversal and overwrite attacks.
 *   - Stores files OUTSIDE the web root so they can't be executed or
 *     fetched directly; downloads go through an authenticated route.
 */
class FileUpload
{
    public const MAX_BYTES = 8 * 1024 * 1024; // 8 MB

    /** real mime => safe extension */
    public const ALLOWED = [
        'image/jpeg' => 'jpg',
        'image/png'  => 'png',
        'application/pdf' => 'pdf',
    ];

    /**
     * Validate and store an uploaded file.
     *
     * @param array  $file    one entry from $_FILES
     * @param string $destDir absolute path to storage dir (outside web root)
     * @return array{stored_name:string, original_name:string, mime_type:string, size:int}
     * @throws RuntimeException on any validation failure
     */
    public static function store(array $file, string $destDir): array
    {
        // 1. Basic upload sanity
        if (!isset($file['error']) || is_array($file['error'])) {
            throw new RuntimeException('Invalid upload.');
        }
        switch ($file['error']) {
            case UPLOAD_ERR_OK: break;
            case UPLOAD_ERR_NO_FILE:
                throw new RuntimeException('No file was uploaded.');
            case UPLOAD_ERR_INI_SIZE:
            case UPLOAD_ERR_FORM_SIZE:
                throw new RuntimeException('File is too large.');
            default:
                throw new RuntimeException('Upload failed. Please try again.');
        }

        // 2. Size limit
        if ($file['size'] > self::MAX_BYTES) {
            throw new RuntimeException('File exceeds the ' . (self::MAX_BYTES / 1024 / 1024) . ' MB limit.');
        }
        if ($file['size'] <= 0) {
            throw new RuntimeException('File is empty.');
        }

        // 3. Confirm it was a real HTTP upload (not a planted local path)
        if (!is_uploaded_file($file['tmp_name'])) {
            // In CLI tests is_uploaded_file is false; allow an explicit test flag.
            if (empty($GLOBALS['__ALLOW_TEST_UPLOAD'])) {
                throw new RuntimeException('Invalid upload source.');
            }
        }

        // 4. Verify REAL content type with finfo (ignore browser/type/ext)
        $finfo = new \finfo(FILEINFO_MIME_TYPE);
        $mime = $finfo->file($file['tmp_name']);
        if ($mime === false || !isset(self::ALLOWED[$mime])) {
            throw new RuntimeException('Only JPG, PNG, or PDF files are allowed.');
        }
        $ext = self::ALLOWED[$mime];

        // 5. Ensure destination exists and is writable
        if (!is_dir($destDir)) {
            if (!@mkdir($destDir, 0750, true) && !is_dir($destDir)) {
                throw new RuntimeException('Storage directory is not available.');
            }
        }

        // 6. Random, unguessable storage name (never the user's filename)
        $storedName = bin2hex(random_bytes(16)) . '.' . $ext;
        $destPath = rtrim($destDir, '/') . '/' . $storedName;

        // 7. Move it into place
        $moved = is_uploaded_file($file['tmp_name'])
            ? move_uploaded_file($file['tmp_name'], $destPath)
            : rename($file['tmp_name'], $destPath); // test path
        if (!$moved) {
            throw new RuntimeException('Could not save the uploaded file.');
        }
        @chmod($destPath, 0640);

        return [
            'stored_name'   => $storedName,
            'original_name' => self::sanitizeName($file['name'] ?? 'file'),
            'mime_type'     => $mime,
            'size'          => (int)$file['size'],
        ];
    }

    /** Keep a readable but safe original name for display only. */
    private static function sanitizeName(string $name): string
    {
        $name = basename($name);                       // strip any path
        $name = preg_replace('/[^\w.\- ]+/u', '_', $name); // safe chars only
        return substr($name, 0, 200);
    }
}
