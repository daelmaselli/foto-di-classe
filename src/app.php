<?php

declare(strict_types=1);

/*
 * Variant configuration for generated WebP images.
 * - max_width/max_height define the bounding box (image keeps aspect ratio)
 * - quality is the WebP compression quality (0-100)
 */
const IMAGE_VARIANTS = [
    'thumb' => [
        'max_width' => 480,
        'max_height' => 480,
        'quality' => 72,
    ],
    'display' => [
        'max_width' => 2048,
        'max_height' => 2048,
        'quality' => 82,
    ],
];

const IMAGE_VARIANT_DEFAULT = 'original';

function env_value(string $key, ?string $default = null): ?string
{
    $value = getenv($key);
    return ($value === false || $value === '') ? $default : $value;
}

function get_config(): array
{
    $root = dirname(__DIR__);
    $dataDir = env_value('DATA_DIR', $root . '/storage/data') ?? ($root . '/storage/data');
    $legacySqlitePath = env_value('SQLITE_PATH', $dataDir . '/app.sqlite');
    $eventsDir = env_value('EVENTS_DIR', $root . '/storage/events');
    $imageCacheBaseDir = env_value('IMAGE_CACHE_DIR', $dataDir . '/image-cache') ?? ($dataDir . '/image-cache');
    if (!is_dir($dataDir)) {
        mkdir($dataDir, 0775, true);
    }

    if (!is_dir($imageCacheBaseDir)) {
        mkdir($imageCacheBaseDir, 0775, true);
    }

    if (!is_dir($eventsDir)) {
        mkdir($eventsDir, 0775, true);
    }

    $cfg = [
        'timezone' => env_value('APP_TIMEZONE', 'Europe/Rome'),
        'data_dir' => $dataDir,
        'image_cache_base_dir' => $imageCacheBaseDir,
        'legacy_sqlite_path' => $legacySqlitePath,
        'events_dir' => $eventsDir,
        'global_admin_pin' => trim((string) env_value('GLOBAL_ADMIN_PIN', '')),
        'schema_file' => $root . '/db/schema.sql',
    ];

    if (!is_dir($cfg['data_dir'])) {
        mkdir($cfg['data_dir'], 0775, true);
    }

    return $cfg;
}

function resolve_path_relative_to(string $baseDir, string $path): string
{
    if ($path === '') {
        return $baseDir;
    }

    if ($path[0] === '/' || preg_match('/^[A-Za-z]:[\\\\\/]/', $path) === 1) {
        return $path;
    }

    return rtrim($baseDir, '/\\') . '/' . ltrim($path, '/\\');
}

function load_json_file(string $filePath): array
{
    if (!is_file($filePath)) {
        return [];
    }

    $raw = file_get_contents($filePath);
    if ($raw === false || trim($raw) === '') {
        return [];
    }

    $json = json_decode($raw, true);
    return is_array($json) ? $json : [];
}

function normalize_event_definition(array $cfg, string $eventKey, string $eventDir, array $json): ?array
{
    $userPin = trim((string) ($json['user_pin'] ?? $json['pin'] ?? ''));
    $adminPin = trim((string) ($json['admin_pin'] ?? ''));

    if ($userPin === '' || $adminPin === '') {
        return null;
    }

    $configDir = rtrim($eventDir, '/\\') . '/config';
    $childrenFile = (string) ($json['children_file'] ?? ($configDir . '/children.txt'));
    $photosDir = (string) ($json['photos_dir'] ?? ($eventDir . '/photos'));
    $thumbnailsDir = (string) ($json['thumbnails_dir'] ?? ($eventDir . '/thumbnails'));

    $childrenFile = resolve_path_relative_to($eventDir, $childrenFile);
    $photosDir = resolve_path_relative_to($eventDir, $photosDir);
    $thumbnailsDir = resolve_path_relative_to($eventDir, $thumbnailsDir);

    if (is_dir($photosDir) === false) {
        mkdir($photosDir, 0775, true);
    }

    if (!is_dir(dirname($childrenFile))) {
        mkdir(dirname($childrenFile), 0775, true);
    }

    if (!file_exists($childrenFile)) {
        file_put_contents($childrenFile, "");
    }

    return [
        'key' => $eventKey,
        'title' => trim((string) ($json['title'] ?? $eventKey)) ?: $eventKey,
        'user_pin' => $userPin,
        'admin_pin' => $adminPin,
        'open' => array_key_exists('open', $json) ? (bool) $json['open'] : true,
        'deadline' => (string) ($json['deadline'] ?? ''),
        'config_file' => rtrim($eventDir, '/\\') . '/config/event.json',
        'event_dir' => $eventDir,
        'children_file' => $childrenFile,
        'photos_dir' => $photosDir,
        'thumbnails_dir' => $thumbnailsDir,
        'sqlite_path' => get_event_sqlite_path($cfg, $eventKey),
        'image_cache_dir' => get_event_image_cache_dir($cfg, $eventKey),
    ];
}

function sanitize_event_key_for_filename(string $eventKey): string
{
    $safe = preg_replace('/[^A-Za-z0-9._-]+/', '_', $eventKey);
    if (!is_string($safe) || trim($safe, '._-') === '') {
        return 'event';
    }

    return $safe;
}

function get_event_sqlite_path(array $cfg, string $eventKey): string
{
    $safeEventKey = sanitize_event_key_for_filename($eventKey);
    return rtrim((string) $cfg['data_dir'], '/\\') . '/' . $safeEventKey . '.sqlite';
}

function get_event_image_cache_dir(array $cfg, string $eventKey): string
{
    $safeEventKey = sanitize_event_key_for_filename($eventKey);
    return rtrim((string) ($cfg['image_cache_base_dir'] ?? ''), '/\\') . '/' . $safeEventKey;
}

function discover_events(array $cfg): array
{
    $events = [];
    if (is_dir($cfg['events_dir'])) {
        $dirs = glob($cfg['events_dir'] . '/*/config/event.json') ?: [];
        foreach ($dirs as $configFile) {
            $eventDir = dirname(dirname($configFile));
            $eventKey = basename($eventDir);
            $json = load_json_file($configFile);
            $event = normalize_event_definition($cfg, $eventKey, $eventDir, $json);
            if ($event !== null) {
                $events[$eventKey] = $event;
            }
        }
    }

    ksort($events);
    return $events;
}

function get_event_by_key(array $cfg, string $eventKey): ?array
{
    $events = discover_events($cfg);
    return $events[$eventKey] ?? null;
}

function find_event_by_pin(array $cfg, string $pin): ?array
{
    foreach (discover_events($cfg) as $event) {
        if (hash_equals((string) $event['user_pin'], $pin)) {
            $event['role'] = 'family';
            return $event;
        }

        if (hash_equals((string) $event['admin_pin'], $pin)) {
            $event['role'] = 'admin';
            return $event;
        }
    }

    return null;
}

function get_session_event(array $cfg): ?array
{
    $eventKey = (string) ($_SESSION['event_key'] ?? '');
    if ($eventKey === '') {
        return null;
    }

    $event = get_event_by_key($cfg, $eventKey);
    if ($event === null) {
        return null;
    }

    $event['role'] = (string) ($_SESSION['role'] ?? 'family');
    return $event;
}

function event_is_open(array $event): bool
{
    if (!($event['open'] ?? true)) {
        return false;
    }

    $deadline = trim((string) ($event['deadline'] ?? ''));
    if ($deadline === '') {
        return true;
    }

    $deadlineTs = strtotime($deadline);
    if ($deadlineTs === false) {
        return true;
    }

    return time() <= $deadlineTs;
}

function save_event_settings(array $event, array $settings): void
{
    if (!is_file($event['config_file'])) {
        return;
    }

    $json = load_json_file($event['config_file']);
    $json['title'] = (string) ($settings['title'] ?? ($json['title'] ?? $event['title']));
    $json['user_pin'] = (string) $event['user_pin'];
    $json['admin_pin'] = (string) $event['admin_pin'];
    $json['open'] = (bool) ($settings['open'] ?? ($json['open'] ?? true));
    $json['deadline'] = (string) ($settings['deadline'] ?? ($json['deadline'] ?? ''));
    if (!array_key_exists('children_file', $json)) {
        $json['children_file'] = 'config/children.txt';
    }
    if (!array_key_exists('photos_dir', $json)) {
        $json['photos_dir'] = 'photos';
    }
    if (!array_key_exists('thumbnails_dir', $json)) {
        $json['thumbnails_dir'] = 'thumbnails';
    }

    file_put_contents($event['config_file'], json_encode($json, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));
}

function load_event_children(array $event): array
{
    $raw = file_get_contents($event['children_file']);
    if ($raw === false) {
        return [];
    }

    return normalize_child_lines($raw);
}

function load_event_photos(array $event): array
{
    if (!is_dir($event['photos_dir'])) {
        return [];
    }

    $allowed = ['jpg', 'jpeg', 'png', 'webp'];
    $files = scandir($event['photos_dir']);
    if ($files === false) {
        return [];
    }

    $photos = [];
    foreach ($files as $file) {
        if ($file === '.' || $file === '..') {
            continue;
        }

        $full = $event['photos_dir'] . '/' . $file;
        if (!is_file($full)) {
            continue;
        }

        $ext = mb_strtolower(pathinfo($file, PATHINFO_EXTENSION));
        if (!in_array($ext, $allowed, true)) {
            continue;
        }

        $thumbPath = rtrim((string) ($event['thumbnails_dir'] ?? ''), '/\\') . '/' . $file;
        $hasThumbnail = $thumbPath !== '/' && is_file($thumbPath);

        $photos[] = [
            'filename' => $file,
            'url' => 'api/photo?file=' . rawurlencode($file),
            'thumbnail_url' => 'api/photo?file=' . rawurlencode($file) . '&variant=thumb',
            'display_url' => 'api/photo?file=' . rawurlencode($file) . '&variant=display',
            'has_thumbnail' => $hasThumbnail,
            'mtime' => filemtime($full) ?: 0,
            'size' => filesize($full) ?: 0,
        ];
    }

    usort($photos, static fn(array $a, array $b): int => strnatcasecmp($a['filename'], $b['filename']));

    return $photos;
}

function sanitize_cache_component(string $value): string
{
    $safe = preg_replace('/[^A-Za-z0-9._-]+/', '_', $value);
    if (!is_string($safe) || $safe === '') {
        return 'x';
    }

    return trim($safe, '._-') === '' ? 'x' : $safe;
}

function variant_cache_dir_name(string $variant, array $variantConfig): string
{
    $maxWidth = max(1, (int) ($variantConfig['max_width'] ?? 1));
    $maxHeight = max(1, (int) ($variantConfig['max_height'] ?? 1));
    $quality = max(0, min(100, (int) ($variantConfig['quality'] ?? 80)));

    return sprintf('%s_w%dh%d_q%d_webp', sanitize_cache_component($variant), $maxWidth, $maxHeight, $quality);
}

function get_variant_cache_path(array $event, string $file, string $variant, array $variantConfig): string
{
    $cacheBase = rtrim((string) ($event['image_cache_dir'] ?? ''), '/\\');
    if ($cacheBase === '') {
        $cacheBase = sys_get_temp_dir() . '/foto-di-classe-cache';
    }
    $variantDir = $cacheBase . '/' . variant_cache_dir_name($variant, $variantConfig);
    if (!is_dir($variantDir)) {
        mkdir($variantDir, 0775, true);
    }

    return $variantDir . '/' . basename($file) . '.webp';
}

function image_size_from_bounding_box(int $sourceWidth, int $sourceHeight, int $maxWidth, int $maxHeight): array
{
    if ($sourceWidth <= 0 || $sourceHeight <= 0) {
        return [0, 0];
    }

    $ratio = min($maxWidth / $sourceWidth, $maxHeight / $sourceHeight, 1.0);
    $targetWidth = max(1, (int) floor($sourceWidth * $ratio));
    $targetHeight = max(1, (int) floor($sourceHeight * $ratio));

    return [$targetWidth, $targetHeight];
}

function create_image_resource_from_file(string $path): GdImage|false
{
    $mime = mime_content_type($path) ?: '';

    if ($mime === 'image/jpeg') {
        return imagecreatefromjpeg($path);
    }

    if ($mime === 'image/png') {
        return imagecreatefrompng($path);
    }

    if ($mime === 'image/webp' && function_exists('imagecreatefromwebp')) {
        return imagecreatefromwebp($path);
    }

    return false;
}

function generate_cached_variant(string $sourcePath, string $targetPath, array $variantConfig): bool
{
    if (!function_exists('imagecreatetruecolor') || !function_exists('imagewebp')) {
        return false;
    }

    $sourceImage = create_image_resource_from_file($sourcePath);
    if ($sourceImage === false) {
        return false;
    }

    $sourceWidth = imagesx($sourceImage);
    $sourceHeight = imagesy($sourceImage);
    $maxWidth = max(1, (int) ($variantConfig['max_width'] ?? 1));
    $maxHeight = max(1, (int) ($variantConfig['max_height'] ?? 1));
    $quality = max(0, min(100, (int) ($variantConfig['quality'] ?? 80)));

    [$targetWidth, $targetHeight] = image_size_from_bounding_box($sourceWidth, $sourceHeight, $maxWidth, $maxHeight);
    if ($targetWidth <= 0 || $targetHeight <= 0) {
        imagedestroy($sourceImage);
        return false;
    }

    $targetImage = imagecreatetruecolor($targetWidth, $targetHeight);
    if ($targetImage === false) {
        imagedestroy($sourceImage);
        return false;
    }

    imagealphablending($targetImage, true);
    imagesavealpha($targetImage, true);

    $ok = imagecopyresampled(
        $targetImage,
        $sourceImage,
        0,
        0,
        0,
        0,
        $targetWidth,
        $targetHeight,
        $sourceWidth,
        $sourceHeight
    );

    if (!$ok) {
        imagedestroy($targetImage);
        imagedestroy($sourceImage);
        return false;
    }

    $encoded = imagewebp($targetImage, $targetPath, $quality);
    imagedestroy($targetImage);
    imagedestroy($sourceImage);

    return $encoded && is_file($targetPath);
}

function resolve_photo_path_for_variant(array $event, string $file, string $variant): string
{
    $fullPath = rtrim((string) $event['photos_dir'], '/\\') . '/' . $file;

    if ($variant === IMAGE_VARIANT_DEFAULT || $variant === 'full') {
        return $fullPath;
    }

    if ($variant === 'thumb') {
        $thumbPath = rtrim((string) ($event['thumbnails_dir'] ?? ''), '/\\') . '/' . $file;
        if ($thumbPath !== '/' && is_file($thumbPath)) {
            $fullPath = $thumbPath;
        }
    }

    $variantConfig = IMAGE_VARIANTS[$variant] ?? null;
    if ($variantConfig === null) {
        return $fullPath;
    }

    $cachePath = get_variant_cache_path($event, $file, $variant, $variantConfig);
    $sourceMTime = filemtime($fullPath) ?: 0;
    $cacheMTime = is_file($cachePath) ? (filemtime($cachePath) ?: 0) : 0;

    if (!is_file($cachePath) || $cacheMTime < $sourceMTime) {
        $generated = generate_cached_variant($fullPath, $cachePath, $variantConfig);
        if (!$generated) {
            return $fullPath;
        }
    }

    return $cachePath;
}

function get_event_payload(array $event): array
{
    return [
        'key' => $event['key'],
        'title' => $event['title'],
        'role' => $event['role'] ?? 'family',
        'open' => event_is_open($event),
        'deadline' => (string) ($event['deadline'] ?? ''),
    ];
}

function get_session_role(): string
{
    return (string) ($_SESSION['role'] ?? '');
}

function require_global_admin_auth(): bool
{
    return get_session_role() === 'global_admin';
}

function can_return_global_admin(): bool
{
    return !empty($_SESSION['global_admin_return']);
}

function resolve_admin_event_scope(array $cfg, string $requestedEventKey = ''): ?array
{
    if (require_global_admin_auth()) {
        $eventKey = trim($requestedEventKey);
        if ($eventKey === '') {
            return null;
        }

        $event = get_event_by_key($cfg, $eventKey);
        if ($event === null) {
            return null;
        }

        $event['role'] = 'admin';
        return $event;
    }

    if (!require_admin_auth()) {
        return null;
    }

    return require_event_auth($cfg);
}

function get_event_order_summary(array $cfg, array $event): array
{
    $pdo = get_event_pdo($cfg, $event);
    $stmt = $pdo->prepare('SELECT child_name, photo_filename, quantity FROM selections WHERE event_key = :event_key AND quantity > 0 ORDER BY child_name, photo_filename');
    $stmt->execute([':event_key' => $event['key']]);
    $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

    $totalsByChild = [];
    $uniquePhotos = [];
    $totalCopies = 0;
    foreach ($rows as $row) {
        $childName = (string) ($row['child_name'] ?? '');
        $photoFilename = (string) ($row['photo_filename'] ?? '');
        $quantity = (int) ($row['quantity'] ?? 0);

        if ($childName !== '') {
            $totalsByChild[$childName] = ($totalsByChild[$childName] ?? 0) + $quantity;
        }

        if ($photoFilename !== '') {
            $uniquePhotos[$photoFilename] = true;
        }

        $totalCopies += $quantity;
    }

    ksort($totalsByChild, SORT_NATURAL | SORT_FLAG_CASE);

    return [
        'event' => get_event_payload(['key' => $event['key'], 'title' => $event['title'], 'role' => 'admin', 'open' => $event['open'], 'deadline' => $event['deadline']]),
        'total_copies' => $totalCopies,
        'ordered_photos_count' => count($uniquePhotos),
        'children' => array_map(
            static fn(string $childName): array => [
                'child_name' => $childName,
                'quantity' => (int) $totalsByChild[$childName],
            ],
            array_keys($totalsByChild)
        ),
    ];
}

function require_event_auth(array $cfg): ?array
{
    if (!require_family_auth()) {
        return null;
    }

    return get_session_event($cfg);
}

function boot(): array
{
    $cfg = get_config();
    date_default_timezone_set($cfg['timezone']);

    if (session_status() === PHP_SESSION_NONE) {
        session_start();
    }

    return [$cfg];
}

function get_event_pdo(array $cfg, array $event): PDO
{
    $sqlitePath = (string) ($event['sqlite_path'] ?? '');
    if ($sqlitePath === '') {
        $sqlitePath = get_event_sqlite_path($cfg, (string) ($event['key'] ?? 'event'));
    }

    if (!is_dir(dirname($sqlitePath))) {
        mkdir(dirname($sqlitePath), 0775, true);
    }

    $pdo = new PDO('sqlite:' . $sqlitePath);
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

    $schema = file_get_contents($cfg['schema_file']);
    if ($schema === false) {
        throw new RuntimeException('Impossibile leggere schema SQL');
    }
    $pdo->exec($schema);
    migrate_selection_schema($pdo);

    return $pdo;
}

function migrate_selection_schema(PDO $pdo): void
{
    $columns = $pdo->query('PRAGMA table_info(selections)')->fetchAll(PDO::FETCH_ASSOC);
    if (empty($columns)) {
        return;
    }

    $columnNames = array_map(static fn(array $column): string => (string) $column['name'], $columns);
    if (in_array('event_key', $columnNames, true)) {
        return;
    }

    $pdo->exec('ALTER TABLE selections RENAME TO selections_legacy');
    $pdo->exec("CREATE TABLE IF NOT EXISTS selections (
      id INTEGER PRIMARY KEY AUTOINCREMENT,
            event_key TEXT NOT NULL,
      child_name TEXT NOT NULL,
      photo_filename TEXT NOT NULL,
      quantity INTEGER NOT NULL DEFAULT 0,
      updated_at TEXT NOT NULL,
      UNIQUE(event_key, child_name, photo_filename)
    )");
    $pdo->exec("INSERT INTO selections (event_key, child_name, photo_filename, quantity, updated_at)
            SELECT 'default', child_name, photo_filename, quantity, updated_at FROM selections_legacy");
    $pdo->exec('DROP TABLE selections_legacy');
    $pdo->exec('CREATE INDEX IF NOT EXISTS idx_selections_event_key ON selections(event_key)');
    $pdo->exec('CREATE INDEX IF NOT EXISTS idx_selections_child_name ON selections(child_name)');
    $pdo->exec('CREATE INDEX IF NOT EXISTS idx_selections_photo_filename ON selections(photo_filename)');
}

function json_response(int $status, array $payload): void
{
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
}

function db_failure_response(Throwable $error, string $context): void
{
    error_log('[DB] ' . $context . ': ' . $error->getMessage());
    json_response(503, [
        'success' => false,
        'error' => 'Errore database durante ' . $context . '. Riprova tra poco.',
        'code' => 'DB_UNAVAILABLE',
    ]);
}

function read_json_body(): array
{
    $raw = file_get_contents('php://input');
    if ($raw === false || trim($raw) === '') {
        return [];
    }

    $data = json_decode($raw, true);
    return is_array($data) ? $data : [];
}

function require_family_auth(): bool
{
    return !empty($_SESSION['auth']);
}

function require_admin_auth(): bool
{
    return (string) ($_SESSION['role'] ?? '') === 'admin';
}

function normalize_child_lines(string $content): array
{
    $rows = preg_split('/\r\n|\r|\n/', $content) ?: [];
    $unique = [];
    foreach ($rows as $row) {
        $value = trim($row);
        if ($value === '') {
            continue;
        }
        $key = mb_strtolower($value);
        if (!isset($unique[$key])) {
            $unique[$key] = $value;
        }
    }

    return array_values($unique);
}

function load_children(array $event): array
{
    return load_event_children($event);
}

function load_photos(array $event): array
{
    return load_event_photos($event);
}

function order_is_open(array $event): bool
{
    return event_is_open($event);
}

function child_exists(array $children, string $childName): bool
{
    foreach ($children as $child) {
        if ($child === $childName) {
            return true;
        }
    }
    return false;
}

function photo_exists(array $photos, string $filename): bool
{
    foreach ($photos as $photo) {
        if ($photo['filename'] === $filename) {
            return true;
        }
    }
    return false;
}

function sanitize_export_name_part(string $value, string $fallback = 'x'): string
{
    $value = trim($value);
    if ($value === '') {
        return $fallback;
    }

    $ascii = $value;
    if (function_exists('iconv')) {
        $converted = iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $value);
        if (is_string($converted) && $converted !== '') {
            $ascii = $converted;
        }
    }

    $ascii = mb_strtolower($ascii);
    $ascii = preg_replace('/[^a-z0-9._-]+/', '_', $ascii) ?? '';
    $ascii = trim($ascii, '._-');

    return $ascii !== '' ? $ascii : $fallback;
}

function build_child_short_codes(array $rows): array
{
    $children = [];
    foreach ($rows as $row) {
        $childName = (string) ($row['child_name'] ?? '');
        $quantity = max(0, (int) ($row['quantity'] ?? 0));
        if ($childName === '' || $quantity <= 0) {
            continue;
        }

        if (!isset($children[$childName])) {
            $children[$childName] = sanitize_export_name_part($childName, 'nominativo');
        }
    }

    if (empty($children)) {
        return [];
    }

    // Find one global minimum prefix length that disambiguates all child names.
    $maxSanitizedLen = 1;
    foreach ($children as $sanitized) {
        $maxSanitizedLen = max($maxSanitizedLen, strlen($sanitized));
    }

    $globalLen = $maxSanitizedLen;
    for ($len = 1; $len <= $maxSanitizedLen; $len += 1) {
        $seen = [];
        $isUnique = true;
        foreach ($children as $sanitized) {
            $prefix = substr($sanitized, 0, $len);
            $prefix = str_pad($prefix, $len, '_');
            if (isset($seen[$prefix])) {
                $isUnique = false;
                break;
            }
            $seen[$prefix] = true;
        }

        if ($isUnique) {
            $globalLen = $len;
            break;
        }
    }

    $codes = [];
    $usedCodes = [];
    foreach ($children as $childName => $sanitized) {
        $picked = substr($sanitized, 0, $globalLen);
        $picked = str_pad($picked, $globalLen, '_');

        $baseCode = $picked;
        $index = 2;
        while (isset($usedCodes[$picked])) {
            $picked = $baseCode . '_' . $index;
            $index += 1;
        }

        $usedCodes[$picked] = true;
        $codes[$childName] = $picked;
    }

    return $codes;
}

function build_order_script_lines(array $rows): array
{
    $lines = [];
    $usedNames = [];
    $childCodes = build_child_short_codes($rows);

    foreach ($rows as $row) {
        $childName = (string) ($row['child_name'] ?? '');
        $sourceFile = basename((string) ($row['photo_filename'] ?? ''));
        $quantity = max(0, (int) ($row['quantity'] ?? 0));
        if ($sourceFile === '' || $quantity <= 0) {
            continue;
        }

        $childPart = $childCodes[$childName] ?? sanitize_export_name_part($childName, 'nominativo');
        $originalBase = pathinfo($sourceFile, PATHINFO_FILENAME);
        $originalExt = mb_strtolower((string) pathinfo($sourceFile, PATHINFO_EXTENSION));
        $basePart = sanitize_export_name_part($originalBase, 'foto');
        $extPart = sanitize_export_name_part($originalExt, '');

        for ($copy = 1; $copy <= $quantity; $copy += 1) {
            $targetBase = $childPart . '_' . $basePart . '_' . $copy;
            $targetName = $extPart !== '' ? $targetBase . '.' . $extPart : $targetBase;
            $targetName = strtoupper($targetName);

            if (isset($usedNames[$targetName])) {
                $usedNames[$targetName] += 1;
                $suffix = '_dup' . $usedNames[$targetName];
                $targetName = $extPart !== '' ? $targetBase . $suffix . '.' . $extPart : $targetBase . $suffix;
                $targetName = strtoupper($targetName);
            } else {
                $usedNames[$targetName] = 1;
            }

            $lines[] = "SRC_FILE=\"\$SOURCE_DIR/{$sourceFile}\"";
            $lines[] = "DST_FILE=\"\$OUTPUT_DIR/{$targetName}\"";
            $lines[] = 'if [[ ! -f "$SRC_FILE" ]]; then';
            $lines[] = "  echo \"WARN: file non trovato: \$SRC_FILE\" >&2";
            $lines[] = '  continue';
            $lines[] = 'fi';
            $lines[] = 'if ln "$SRC_FILE" "$DST_FILE" 2>/dev/null; then';
            $lines[] = "  echo \"OK  link  -> \$DST_FILE\"";
            $lines[] = 'else';
            $lines[] = '  cp -p "$SRC_FILE" "$DST_FILE"';
            $lines[] = "  echo \"OK  copy  -> \$DST_FILE\"";
            $lines[] = 'fi';
            $lines[] = '';
        }
    }

    return $lines;
}

function build_order_export_script(array $event, array $rows): string
{
    $eventKey = sanitize_event_key_for_filename((string) ($event['key'] ?? 'event'));
    $timestamp = date('Ymd-His');

    $header = [
        '#!/usr/bin/env bash',
        'set -euo pipefail',
        '',
        '# Script generato da Foto di Classe: export ordine stampe',
        '# Uso: esegui dalla root progetto oppure imposta SOURCE_DIR/OUTPUT_DIR via env.',
        "EVENT_KEY='" . $eventKey . "'",
        "RUN_TAG='" . $timestamp . "'",
        'SOURCE_DIR="${SOURCE_DIR:-storage/events/$EVENT_KEY/photos}"',
        'OUTPUT_DIR="${OUTPUT_DIR:-storage/data/order-exports/$EVENT_KEY/$RUN_TAG}"',
        '',
        'mkdir -p "$OUTPUT_DIR"',
        'echo "Sorgente: $SOURCE_DIR"',
        'echo "Output:   $OUTPUT_DIR"',
        '',
    ];

    $body = build_order_script_lines($rows);
    if (empty($body)) {
        $body = [
            'echo "Nessuna selezione con quantita > 0."',
            'exit 0',
        ];
    }

    $footer = [
        'echo "Completato."',
    ];

    return implode("\n", [...$header, ...$body, ...$footer]) . "\n";
}

function build_child_compact_export_rows(array $rows): array
{
    $byChild = [];

    foreach ($rows as $row) {
        $childName = trim((string) ($row['child_name'] ?? ''));
        $photoFilename = basename((string) ($row['photo_filename'] ?? ''));
        $quantity = max(0, (int) ($row['quantity'] ?? 0));

        if ($childName === '' || $photoFilename === '' || $quantity <= 0) {
            continue;
        }

        if (!isset($byChild[$childName])) {
            $byChild[$childName] = [
                'photos' => [],
                'total_quantity' => 0,
            ];
        }

        $byChild[$childName]['photos'][$photoFilename] = ($byChild[$childName]['photos'][$photoFilename] ?? 0) + $quantity;
        $byChild[$childName]['total_quantity'] += $quantity;
    }

    if (empty($byChild)) {
        return [];
    }

    ksort($byChild, SORT_NATURAL | SORT_FLAG_CASE);

    $result = [];
    foreach ($byChild as $childName => $payload) {
        $photos = $payload['photos'];
        ksort($photos, SORT_NATURAL | SORT_FLAG_CASE);

        $parts = [];
        foreach ($photos as $photoFilename => $quantity) {
            $parts[] = $quantity . ' x ' . $photoFilename;
        }

        $result[] = [
            'child_name' => $childName,
            'photos_summary' => implode("\n", $parts),
            'total_quantity' => (int) $payload['total_quantity'],
        ];
    }

    return $result;
}

function route_api(array $cfg): bool
{
    $path = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/';
    if (strpos($path, '/api/') !== 0 && $path !== '/api') {
        return false;
    }

    $method = $_SERVER['REQUEST_METHOD'] ?? 'GET';

    if ($method === 'GET' && $path === '/api/health') {
        json_response(200, ['success' => true, 'data' => ['ok' => true]]);
        return true;
    }

    if ($method === 'GET' && $path === '/api/config') {
        if (require_global_admin_auth()) {
            json_response(200, [
                'success' => true,
                'data' => [
                    'event' => null,
                    'role' => 'global_admin',
                    'can_return_global_admin' => false,
                ],
            ]);
            return true;
        }

        $event = get_session_event($cfg);
        if ($event === null) {
            json_response(401, ['success' => false, 'error' => 'Accesso richiesto']);
            return true;
        }

        json_response(200, [
            'success' => true,
            'data' => [
                'event' => get_event_payload($event),
                'role' => get_session_role(),
                'can_return_global_admin' => can_return_global_admin(),
            ],
        ]);
        return true;
    }

    if ($method === 'POST' && $path === '/api/login') {
        $body = read_json_body();
        $pin = (string) ($body['pin'] ?? '');
        $globalAdminPin = (string) ($cfg['global_admin_pin'] ?? '');

        if ($globalAdminPin !== '' && hash_equals($globalAdminPin, $pin)) {
            session_regenerate_id(true);
            $_SESSION['auth'] = true;
            unset($_SESSION['event_key']);
            unset($_SESSION['global_admin_return']);
            $_SESSION['role'] = 'global_admin';

            json_response(200, [
                'success' => true,
                'data' => [
                    'logged' => true,
                    'role' => 'global_admin',
                    'event' => null,
                ],
            ]);
            return true;
        }

        $event = find_event_by_pin($cfg, $pin);

        if ($event === null) {
            json_response(401, ['success' => false, 'error' => 'PIN non valido']);
            return true;
        }

        session_regenerate_id(true);
        $_SESSION['auth'] = true;
        $_SESSION['event_key'] = $event['key'];
        $_SESSION['role'] = $event['role'];
        unset($_SESSION['global_admin_return']);

        json_response(200, [
            'success' => true,
            'data' => [
                'logged' => true,
                'role' => $event['role'],
                'event' => get_event_payload($event),
            ],
        ]);
        return true;
    }

    if ($method === 'POST' && $path === '/api/logout') {
        unset($_SESSION['auth'], $_SESSION['event_key'], $_SESSION['role'], $_SESSION['global_admin_return']);
        session_regenerate_id(true);
        json_response(200, ['success' => true, 'data' => ['logged' => false]]);
        return true;
    }

    if ($method === 'GET' && $path === '/api/children') {
        $event = require_event_auth($cfg);
        if ($event === null) {
            json_response(401, ['success' => false, 'error' => 'Accesso negato']);
            return true;
        }

        json_response(200, ['success' => true, 'data' => ['children' => load_children($event)]]);
        return true;
    }

    if ($method === 'GET' && $path === '/api/photos') {
        $event = require_event_auth($cfg);
        if ($event === null) {
            json_response(401, ['success' => false, 'error' => 'Accesso negato']);
            return true;
        }

        json_response(200, ['success' => true, 'data' => ['photos' => load_photos($event)]]);
        return true;
    }

    if ($method === 'GET' && $path === '/api/photo') {
        $event = require_event_auth($cfg);
        if ($event === null) {
            http_response_code(401);
            echo 'Accesso negato';
            return true;
        }

        $file = basename((string) ($_GET['file'] ?? ''));
        $variant = trim((string) ($_GET['variant'] ?? IMAGE_VARIANT_DEFAULT));
        $fullPath = rtrim((string) $event['photos_dir'], '/\\') . '/' . $file;

        if ($file === '' || !is_file($fullPath)) {
            http_response_code(404);
            echo 'Foto non trovata';
            return true;
        }

        $pathToServe = resolve_photo_path_for_variant($event, $file, $variant);
        if (!is_file($pathToServe)) {
            http_response_code(404);
            echo 'Foto non trovata';
            return true;
        }

        $mime = mime_content_type($pathToServe) ?: 'application/octet-stream';
        header('Content-Type: ' . $mime);
        header('Content-Length: ' . (string) filesize($pathToServe));
        readfile($pathToServe);
        return true;
    }

    if ($method === 'GET' && $path === '/api/selections') {
        $event = require_event_auth($cfg);
        if ($event === null) {
            json_response(401, ['success' => false, 'error' => 'Accesso negato']);
            return true;
        }

        try {
            $pdo = get_event_pdo($cfg, $event);

            $childName = trim((string) ($_GET['child_name'] ?? ''));
            if ($childName === '') {
                json_response(400, ['success' => false, 'error' => 'Nome mancante']);
                return true;
            }

            $stmt = $pdo->prepare('SELECT photo_filename, quantity, updated_at FROM selections WHERE event_key = :event_key AND child_name = :child_name');
            $stmt->execute([':event_key' => $event['key'], ':child_name' => $childName]);
            $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

            json_response(200, ['success' => true, 'data' => ['selections' => $rows]]);
        } catch (Throwable $e) {
            db_failure_response($e, 'lettura selezioni');
        }
        return true;
    }

    if ($method === 'POST' && $path === '/api/selections') {
        $event = require_event_auth($cfg);
        if ($event === null) {
            json_response(401, ['success' => false, 'error' => 'Accesso negato']);
            return true;
        }

        try {
            $pdo = get_event_pdo($cfg, $event);

            if (!order_is_open($event)) {
                json_response(403, ['success' => false, 'error' => 'Ordini chiusi']);
                return true;
            }

            $children = load_children($event);
            $photos = load_photos($event);

            $body = read_json_body();
            $childName = trim((string) ($body['child_name'] ?? ''));
            $photoFilename = basename(trim((string) ($body['photo_filename'] ?? '')));
            $quantity = (int) ($body['quantity'] ?? 0);

            if ($childName === '' || $photoFilename === '') {
                json_response(400, ['success' => false, 'error' => 'Dati mancanti']);
                return true;
            }

            if (!child_exists($children, $childName)) {
                json_response(400, ['success' => false, 'error' => 'Nominativo non valido']);
                return true;
            }

            if (!photo_exists($photos, $photoFilename)) {
                json_response(400, ['success' => false, 'error' => 'Foto non valida']);
                return true;
            }

            if ($quantity < 0 || $quantity > 99) {
                json_response(400, ['success' => false, 'error' => 'Quantita fuori range']);
                return true;
            }

            if ($quantity === 0) {
                $stmt = $pdo->prepare('DELETE FROM selections WHERE event_key = :event_key AND child_name = :child_name AND photo_filename = :photo_filename');
                $stmt->execute([
                    ':event_key' => $event['key'],
                    ':child_name' => $childName,
                    ':photo_filename' => $photoFilename,
                ]);

                json_response(200, ['success' => true, 'data' => ['saved' => true]]);
                return true;
            }

            $stmt = $pdo->prepare(
                'INSERT INTO selections (event_key, child_name, photo_filename, quantity, updated_at)
                 VALUES (:event_key, :child_name, :photo_filename, :quantity, :updated_at)
                 ON CONFLICT(event_key, child_name, photo_filename)
                 DO UPDATE SET quantity = excluded.quantity, updated_at = excluded.updated_at'
            );

            $stmt->execute([
                ':event_key' => $event['key'],
                ':child_name' => $childName,
                ':photo_filename' => $photoFilename,
                ':quantity' => $quantity,
                ':updated_at' => date('c'),
            ]);

            json_response(200, ['success' => true, 'data' => ['saved' => true]]);
        } catch (Throwable $e) {
            db_failure_response($e, 'salvataggio selezioni');
        }
        return true;
    }

    if ($method === 'GET' && $path === '/api/summary') {
        $event = require_event_auth($cfg);
        if ($event === null) {
            json_response(401, ['success' => false, 'error' => 'Accesso negato']);
            return true;
        }

        try {
            $pdo = get_event_pdo($cfg, $event);

            $childName = trim((string) ($_GET['child_name'] ?? ''));
            if ($childName === '') {
                json_response(400, ['success' => false, 'error' => 'Nome mancante']);
                return true;
            }

            $stmt = $pdo->prepare('SELECT photo_filename, quantity, updated_at FROM selections WHERE event_key = :event_key AND child_name = :child_name ORDER BY photo_filename');
            $stmt->execute([':event_key' => $event['key'], ':child_name' => $childName]);
            $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
            $total = 0;
            foreach ($rows as $row) {
                $total += (int) $row['quantity'];
            }

            json_response(200, ['success' => true, 'data' => ['child_name' => $childName, 'items' => $rows, 'total_prints' => $total]]);
        } catch (Throwable $e) {
            db_failure_response($e, 'riepilogo selezioni');
        }
        return true;
    }

    if ($method === 'POST' && $path === '/api/admin/login') {
        $body = read_json_body();
        $pin = (string) ($body['pin'] ?? '');
        $event = find_event_by_pin($cfg, $pin);

        if ($event === null || ($event['role'] ?? '') !== 'admin') {
            json_response(401, ['success' => false, 'error' => 'PIN admin non valido']);
            return true;
        }

        session_regenerate_id(true);
        $_SESSION['auth'] = true;
        $_SESSION['event_key'] = $event['key'];
        $_SESSION['role'] = 'admin';
        unset($_SESSION['global_admin_return']);
        json_response(200, ['success' => true, 'data' => ['logged' => true, 'event' => get_event_payload($event)]]);
        return true;
    }

    if ($method === 'POST' && $path === '/api/admin/logout') {
        unset($_SESSION['auth'], $_SESSION['event_key'], $_SESSION['role'], $_SESSION['global_admin_return']);
        session_regenerate_id(true);
        json_response(200, ['success' => true, 'data' => ['logged' => false]]);
        return true;
    }

    if ($method === 'GET' && $path === '/api/admin/session') {
        $event = get_session_event($cfg);
        json_response(200, ['success' => true, 'data' => ['logged' => require_admin_auth() || require_global_admin_auth(), 'role' => get_session_role(), 'event' => $event ? get_event_payload($event) : null]]);
        return true;
    }

    if ($method === 'GET' && $path === '/api/admin/global-summary') {
        if (!require_global_admin_auth()) {
            json_response(401, ['success' => false, 'error' => 'Accesso admin generale negato']);
            return true;
        }

        try {
            $events = [];
            foreach (discover_events($cfg) as $event) {
                $events[] = get_event_order_summary($cfg, $event);
            }

            json_response(200, ['success' => true, 'data' => ['events' => $events]]);
        } catch (Throwable $e) {
            db_failure_response($e, 'riepilogo admin generale');
        }
        return true;
    }

    if ($method === 'POST' && $path === '/api/admin/open-event') {
        if (!require_global_admin_auth()) {
            json_response(401, ['success' => false, 'error' => 'Accesso admin generale negato']);
            return true;
        }

        $body = read_json_body();
        $eventKey = trim((string) ($body['event_key'] ?? ''));
        $event = $eventKey === '' ? null : get_event_by_key($cfg, $eventKey);
        if ($event === null) {
            json_response(404, ['success' => false, 'error' => 'Evento non trovato']);
            return true;
        }

        session_regenerate_id(true);
        $_SESSION['auth'] = true;
        $_SESSION['event_key'] = $event['key'];
        $_SESSION['role'] = 'admin';
        $_SESSION['global_admin_return'] = true;
        $event['role'] = 'admin';

        json_response(200, [
            'success' => true,
            'data' => [
                'logged' => true,
                'role' => 'admin',
                'event' => get_event_payload($event),
                'can_return_global_admin' => true,
            ],
        ]);
        return true;
    }

    if ($method === 'POST' && $path === '/api/admin/return-global') {
        if (!require_admin_auth() || !can_return_global_admin()) {
            json_response(401, ['success' => false, 'error' => 'Ritorno ad admin globale non disponibile']);
            return true;
        }

        session_regenerate_id(true);
        $_SESSION['auth'] = true;
        unset($_SESSION['event_key']);
        unset($_SESSION['global_admin_return']);
        $_SESSION['role'] = 'global_admin';

        json_response(200, [
            'success' => true,
            'data' => [
                'logged' => true,
                'role' => 'global_admin',
                'event' => null,
                'can_return_global_admin' => false,
            ],
        ]);
        return true;
    }

    if ($method === 'GET' && $path === '/api/admin/children') {
        $event = require_event_auth($cfg);
        if ($event === null || !require_admin_auth()) {
            json_response(401, ['success' => false, 'error' => 'Accesso admin negato']);
            return true;
        }

        $raw = file_get_contents($event['children_file']) ?: '';
        json_response(200, ['success' => true, 'data' => ['content' => $raw, 'children' => load_children($event)]]);
        return true;
    }

    if ($method === 'POST' && $path === '/api/admin/children') {
        $event = require_event_auth($cfg);
        if ($event === null || !require_admin_auth()) {
            json_response(401, ['success' => false, 'error' => 'Accesso admin negato']);
            return true;
        }

        $body = read_json_body();
        $content = (string) ($body['content'] ?? '');
        $children = normalize_child_lines($content);

        if (count($children) === 0) {
            json_response(400, ['success' => false, 'error' => 'Inserisci almeno un nominativo']);
            return true;
        }

        $normalized = implode("\n", $children) . "\n";
        file_put_contents($event['children_file'], $normalized);

        json_response(200, ['success' => true, 'data' => ['saved' => true, 'count' => count($children)]]);
        return true;
    }

    if ($method === 'GET' && $path === '/api/admin/photos') {
        $event = require_event_auth($cfg);
        if ($event === null || !require_admin_auth()) {
            json_response(401, ['success' => false, 'error' => 'Accesso admin negato']);
            return true;
        }

        $photos = load_photos($event);
        json_response(200, ['success' => true, 'data' => ['photos' => $photos, 'count' => count($photos)]]);
        return true;
    }

    if ($method === 'GET' && $path === '/api/admin/settings') {
        $event = require_event_auth($cfg);
        if ($event === null || !require_admin_auth()) {
            json_response(401, ['success' => false, 'error' => 'Accesso admin negato']);
            return true;
        }

        json_response(200, ['success' => true, 'data' => ['open' => (bool) $event['open'], 'deadline' => (string) $event['deadline'], 'title' => (string) $event['title']]]);
        return true;
    }

    if ($method === 'POST' && $path === '/api/admin/settings') {
        $event = require_event_auth($cfg);
        if ($event === null || !require_admin_auth()) {
            json_response(401, ['success' => false, 'error' => 'Accesso admin negato']);
            return true;
        }

        $body = read_json_body();
        $event['open'] = array_key_exists('open', $body) ? (bool) $body['open'] : (bool) $event['open'];
        $event['deadline'] = array_key_exists('deadline', $body) ? trim((string) $body['deadline']) : (string) $event['deadline'];
        if (array_key_exists('title', $body)) {
            $event['title'] = trim((string) $body['title']) ?: (string) $event['title'];
        }

        save_event_settings($event, $event);
        json_response(200, ['success' => true, 'data' => ['saved' => true]]);
        return true;
    }

    if ($method === 'GET' && $path === '/api/admin/export') {
        $requestedEventKey = trim((string) ($_GET['event_key'] ?? ''));
        $event = resolve_admin_event_scope($cfg, $requestedEventKey);
        if ($event === null) {
            json_response(401, ['success' => false, 'error' => 'Accesso admin negato']);
            return true;
        }

        try {
            $pdo = get_event_pdo($cfg, $event);

            $format = (string) ($_GET['format'] ?? 'csv');

            $stmt = $pdo->prepare('SELECT child_name, photo_filename, quantity, updated_at FROM selections WHERE event_key = :event_key AND quantity > 0 ORDER BY photo_filename, child_name');
            $stmt->execute([':event_key' => $event['key']]);
            $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

            if ($format === 'json') {
                json_response(200, ['success' => true, 'data' => ['rows' => $rows]]);
                return true;
            }

            if ($format === 'child_csv' || $format === 'by_child_csv') {
                $eventPart = sanitize_event_key_for_filename((string) ($event['key'] ?? 'event'));
                header('Content-Type: text/csv; charset=utf-8');
                header('Content-Disposition: attachment; filename="export-selezioni-per-nominativo-' . $eventPart . '.csv"');

                $out = fopen('php://output', 'wb');
                fputcsv($out, ['child_name', 'photos_summary', 'total_quantity']);

                $rowsByChild = build_child_compact_export_rows($rows);
                foreach ($rowsByChild as $row) {
                    fputcsv($out, [$row['child_name'], $row['photos_summary'], $row['total_quantity']]);
                }

                fclose($out);
                return true;
            }

            if ($format === 'script') {
                $eventPart = sanitize_event_key_for_filename((string) ($event['key'] ?? 'event'));
                $scriptName = 'export-ordine-' . $eventPart . '-' . date('Ymd-His') . '.sh';
                header('Content-Type: text/x-shellscript; charset=utf-8');
                header('Content-Disposition: attachment; filename="' . $scriptName . '"');
                echo build_order_export_script($event, $rows);
                return true;
            }

            header('Content-Type: text/csv; charset=utf-8');
            header('Content-Disposition: attachment; filename="export-selezioni.csv"');

            $out = fopen('php://output', 'wb');
            fputcsv($out, ['photo_filename', 'child_name', 'quantity', 'updated_at']);
            foreach ($rows as $row) {
                fputcsv($out, [$row['photo_filename'], $row['child_name'], $row['quantity'], $row['updated_at']]);
            }

            $totals = [];
            foreach ($rows as $row) {
                $file = (string) $row['photo_filename'];
                $totals[$file] = ($totals[$file] ?? 0) + (int) $row['quantity'];
            }

            fputcsv($out, []);
            fputcsv($out, ['TOTALI PER FOTO']);
            fputcsv($out, ['photo_filename', 'total_quantity']);
            foreach ($totals as $file => $qty) {
                fputcsv($out, [$file, $qty]);
            }

            fclose($out);
        } catch (Throwable $e) {
            db_failure_response($e, 'export selezioni');
        }
        return true;
    }

    json_response(404, ['success' => false, 'error' => 'Endpoint non trovato']);
    return true;
}
