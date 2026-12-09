<?php
declare(strict_types=1);

/**
 * File uploads. Files are checked by content (not by name), renamed to a
 * random name and kept under storage/, which the web server never serves
 * directly. Files are shown through file.php after a permission check.
 */
final class Upload
{
    public const IMAGES = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'];
    public const DOCUMENTS = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp', 'application/pdf' => 'pdf'];
    public const MAX_IMAGE = 5 * 1024 * 1024;
    public const MAX_DOCUMENT = 8 * 1024 * 1024;

    /**
     * Stores an uploaded file.
     * Returns ['path' => ?string (relative to storage), 'error' => ?string (translation key)].
     * When no file was chosen: ['path' => null, 'error' => null].
     */
    public static function store(string $field, string $folder, array $allowed, int $maxBytes): array
    {
        $check = self::check($field, $maxBytes);
        if ($check['error'] !== null || $check['tmp'] === null) {
            return ['path' => null, 'error' => $check['error']];
        }
        $tmp = $check['tmp'];
        $mime = self::mime($tmp);
        if (!isset($allowed[$mime])) {
            return ['path' => null, 'error' => 'upload.wrong_type'];
        }
        if (str_starts_with($mime, 'image/')) {
            $info = @getimagesize($tmp);
            if ($info === false || $info[0] < 1 || $info[1] < 1 || $info[0] > 12000 || $info[1] > 12000) {
                return ['path' => null, 'error' => 'upload.wrong_type'];
            }
        } elseif ($mime === 'application/pdf') {
            $head = (string) file_get_contents($tmp, false, null, 0, 5);
            if ($head !== '%PDF-') {
                return ['path' => null, 'error' => 'upload.wrong_type'];
            }
        }
        $folder = trim(preg_replace('/[^a-z0-9_\/-]+/', '', strtolower($folder)) ?? 'misc', '/');
        $relative = 'uploads/' . ($folder !== '' ? $folder : 'misc') . '/' . date('Y/m') . '/' . bin2hex(random_bytes(16)) . '.' . $allowed[$mime];
        $target = STORAGE . '/' . $relative;
        if (!is_dir(dirname($target)) && !mkdir(dirname($target), 0775, true) && !is_dir(dirname($target))) {
            return ['path' => null, 'error' => 'upload.failed'];
        }
        $moved = IS_CLI ? @rename($tmp, $target) : @move_uploaded_file($tmp, $target);
        if (!$moved) {
            return ['path' => null, 'error' => 'upload.failed'];
        }
        @chmod($target, 0644);
        return ['path' => $relative, 'error' => null];
    }

    /**
     * Validates an uploaded spreadsheet (.xlsx or .csv) and returns its
     * temporary path and extension without storing it.
     */
    public static function spreadsheet(string $field, int $maxBytes = 5 * 1024 * 1024): array
    {
        $check = self::check($field, $maxBytes);
        if ($check['error'] !== null) {
            return ['tmp' => null, 'ext' => null, 'error' => $check['error']];
        }
        if ($check['tmp'] === null) {
            return ['tmp' => null, 'ext' => null, 'error' => 'upload.required'];
        }
        $tmp = $check['tmp'];
        $name = strtolower((string) ($_FILES[$field]['name'] ?? ''));
        $ext = pathinfo($name, PATHINFO_EXTENSION);
        $head = (string) file_get_contents($tmp, false, null, 0, 4);
        if ($ext === 'xlsx' && $head === "PK\x03\x04") {
            return ['tmp' => $tmp, 'ext' => 'xlsx', 'error' => null];
        }
        if ($ext === 'csv') {
            $sample = (string) file_get_contents($tmp, false, null, 0, 4096);
            if (!str_contains($sample, "\0")) {
                return ['tmp' => $tmp, 'ext' => 'csv', 'error' => null];
            }
        }
        return ['tmp' => null, 'ext' => null, 'error' => 'upload.wrong_sheet'];
    }

    /** Common checks. Returns ['tmp' => ?string, 'error' => ?string]. */
    private static function check(string $field, int $maxBytes): array
    {
        $file = $_FILES[$field] ?? null;
        if (!is_array($file) || !isset($file['error']) || is_array($file['error'])) {
            return ['tmp' => null, 'error' => null];
        }
        $error = (int) $file['error'];
        if ($error === UPLOAD_ERR_NO_FILE) {
            return ['tmp' => null, 'error' => null];
        }
        if ($error === UPLOAD_ERR_INI_SIZE || $error === UPLOAD_ERR_FORM_SIZE) {
            return ['tmp' => null, 'error' => 'upload.too_big'];
        }
        if ($error !== UPLOAD_ERR_OK) {
            return ['tmp' => null, 'error' => 'upload.failed'];
        }
        $tmp = (string) ($file['tmp_name'] ?? '');
        if ($tmp === '' || (!IS_CLI && !is_uploaded_file($tmp)) || !is_file($tmp)) {
            return ['tmp' => null, 'error' => 'upload.failed'];
        }
        $size = (int) filesize($tmp);
        if ($size <= 0) {
            return ['tmp' => null, 'error' => 'upload.failed'];
        }
        if ($size > $maxBytes) {
            return ['tmp' => null, 'error' => 'upload.too_big'];
        }
        return ['tmp' => $tmp, 'error' => null];
    }

    private static function mime(string $path): string
    {
        if (class_exists('finfo')) {
            $finfo = new finfo(FILEINFO_MIME_TYPE);
            $mime = $finfo->file($path);
            if (is_string($mime) && $mime !== '') {
                return strtolower($mime);
            }
        }
        $info = @getimagesize($path);
        return is_array($info) && isset($info['mime']) ? strtolower((string) $info['mime']) : 'application/octet-stream';
    }

    /** Absolute path of a stored file, or null when the path is not safe or missing. */
    public static function absolute(?string $relative): ?string
    {
        if ($relative === null || $relative === '' || str_contains($relative, '..') || str_contains($relative, "\0")) {
            return null;
        }
        $base = realpath(STORAGE);
        $path = realpath(STORAGE . '/' . ltrim($relative, '/'));
        if ($base === false || $path === false || !is_file($path)) {
            return null;
        }
        $base = rtrim(str_replace('\\', '/', $base), '/') . '/';
        if (!str_starts_with(str_replace('\\', '/', $path), $base)) {
            return null;
        }
        return $path;
    }

    public static function delete(?string $relative): void
    {
        $path = self::absolute($relative);
        if ($path !== null) {
            @unlink($path);
        }
    }

    /** Sends a stored file to the browser. */
    public static function send(string $relative, string $downloadName, bool $inline = true): void
    {
        $path = self::absolute($relative);
        if ($path === null) {
            abort(404);
        }
        $ext = strtolower(pathinfo($path, PATHINFO_EXTENSION));
        $types = ['jpg' => 'image/jpeg', 'jpeg' => 'image/jpeg', 'png' => 'image/png', 'webp' => 'image/webp', 'pdf' => 'application/pdf', 'xlsx' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', 'zip' => 'application/zip'];
        $type = $types[$ext] ?? 'application/octet-stream';
        $safe = preg_replace('/[^A-Za-z0-9._-]+/', '-', $downloadName) ?: 'file';
        if (!headers_sent()) {
            header('Content-Type: ' . $type);
            header('Content-Length: ' . (string) filesize($path));
            header('Content-Disposition: ' . ($inline && $type !== 'application/octet-stream' ? 'inline' : 'attachment') . '; filename="' . $safe . '"');
            header('Cache-Control: private, max-age=300');
            if ($type === 'application/pdf') {
                // Browsers refuse to show PDFs in a sandboxed document
                header("Content-Security-Policy: default-src 'none'; object-src 'self'; frame-ancestors 'self'");
            } else {
                header("Content-Security-Policy: default-src 'none'; img-src 'self'; style-src 'unsafe-inline'; sandbox");
            }
        }
        readfile($path);
        exit;
    }
}
