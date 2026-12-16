#!/usr/bin/env php
<?php

/**
 * Checks content/manifest.json against what Proclaim 11 accepts, and builds
 * the release archive.
 *
 * Usage:
 *   php build/build-archive.php --check            check the content only
 *   php build/build-archive.php 1.0.0              check, then build dist/proclaim-demo-content-1.0.0.zip
 *   php build/build-archive.php 1.0.0 --draft      the same, allowing placeholder media (never for a release)
 *
 * The rules mirror Cwmcontentimporter and Cwmdemocontentfetcher on
 * Proclaim's 11.0.0-dev branch, so a payload that passes here is one the
 * site will accept, apart from the checks only a live site can make: a title,
 * alias or server name that already exists there, and a topic it lacks.
 *
 * The archive is built the same way every time (sorted entries, fixed
 * timestamps and permissions), so rebuilding a tag with the same PHP and
 * libzip gives the same sha256 as the published asset.
 *
 * @package    ProclaimDemoContent
 * @copyright  (C) 2026 CWM Team All rights reserved
 * @license    GNU General Public License version 2 or later; see LICENSE
 */

declare(strict_types=1);

const ROOT = __DIR__ . '/..';

// Cwmcontentimporter::ALLOWED_SECTIONS.
const SECTIONS = ['servers', 'teachers', 'series', 'locations', 'messages', 'mediafiles', 'files'];

// Cwmcontentimporter::ALIAS_PATTERN.
const ALIAS_PATTERN = '/^[a-z0-9]+(?:-[a-z0-9]+)*$/';

// Cwmdemocontentfetcher::IMAGE_ENTRY_PATTERN: the only archive entries, besides manifest.json, it extracts.
const IMAGE_ENTRY_PATTERN = '#^images/[A-Za-z0-9._-]+\.(?:jpe?g|png|webp|gif)$#i';

// Cwmthumbnail::ALLOWED_PATHS: where a files[] entry may be copied to.
const DEST_PREFIXES = ['images/biblestudy/studies/', 'images/biblestudy/teachers/', 'images/biblestudy/series/'];

// Cwmcontentimporter::ALLOWED_SERVER_TYPES and SERVER_KEYS: the payload brings its own servers,
// with no params, and its media files use only those.
const SERVER_TYPES = ['youtube', 'direct'];
const SERVER_KEYS  = ['id', 'server_name', 'type'];

// Cwmcontentimporter::MEDIA_PARAM_ALLOWLIST.
const MEDIA_PARAMS = [
    'filename', 'size', 'mime_type', 'media_hours', 'media_minutes', 'media_seconds',
    'link_type', 'player', 'popup', 'media_image', 'mediacode', 'playerwidth', 'playerheight',
    'autostart', 'special', 'credit', 'credit_url',
];

// CwmmediaCredit::MAX_TEXT and MAX_URL.
const CREDIT_MAX_TEXT = 255;
const CREDIT_MAX_URL  = 2048;

// What the setup wizard's own sample content creates. A site that has both would refuse the import.
const RESERVED_TITLES  = ['Sample Series', 'Welcome to Proclaim'];
const RESERVED_ALIASES = ['sample-series', 'welcome-to-proclaim'];

// Unpublished, published, archived.
const STATES = [0, 1, 2];

/**
 * Collects every problem rather than stopping at the first.
 */
final class Problems
{
    /** @var list<string> */
    public array $list = [];

    public function add(string $message): void
    {
        $this->list[] = $message;
    }
}

/**
 * Checks the payload, and returns the image files it ships.
 *
 * @param   array<string, mixed>  $payload  The decoded manifest.json
 * @param   bool                  $draft    Whether placeholder media is allowed
 * @param   Problems              $problems Collects what is wrong
 *
 * @return  list<string>  The files[].source paths, relative to content/
 */
function check(array $payload, bool $draft, Problems $problems): array
{
    foreach (array_diff(array_keys($payload), SECTIONS) as $unknown) {
        $problems->add("Unknown section \"$unknown\": the importer refuses the whole payload.");
    }

    foreach (SECTIONS as $section) {
        if (isset($payload[$section]) && (!is_array($payload[$section]) || !array_is_list($payload[$section]))) {
            $problems->add("\"$section\" must be a list.");
            $payload[$section] = [];
        }
    }

    $servers   = servers($payload['servers'] ?? [], $problems);
    $teachers  = entries($payload['teachers'] ?? [], 'teachers', 'teachername', $problems);
    $series    = entries($payload['series'] ?? [], 'series', 'series_text', $problems);
    $messages  = entries($payload['messages'] ?? [], 'messages', 'studytitle', $problems);
    $locations = [];

    foreach ($payload['locations'] ?? [] as $i => $location) {
        $id   = $location['id'] ?? null;
        $text = trim((string) ($location['location_text'] ?? ''));

        if (!is_int($id) || $id <= 0 || isset($locations[$id])) {
            $problems->add("locations[$i] needs a positive, unique integer id.");
        } else {
            $locations[$id] = true;
        }

        if ($text === '') {
            $problems->add("locations[$i] is missing location_text.");
        }
    }

    if (count(array_unique(array_map(static fn ($l) => trim((string) ($l['location_text'] ?? '')), $payload['locations'] ?? [])))
        !== count($payload['locations'] ?? [])
    ) {
        $problems->add('Two locations share a location_text.');
    }

    foreach ($payload['series'] ?? [] as $i => $serie) {
        if (isset($serie['teacher_id']) && (!is_int($serie['teacher_id']) || !isset($teachers[$serie['teacher_id']]))) {
            $problems->add("series[$i].teacher_id does not match a teachers[].id.");
        }
    }

    foreach ($payload['messages'] ?? [] as $i => $message) {
        foreach (['series_id' => $series, 'location_id' => $locations] as $field => $known) {
            if (isset($message[$field]) && (!is_int($message[$field]) || !isset($known[$message[$field]]))) {
                $problems->add("messages[$i].$field does not match an entry in the same payload.");
            }
        }

        foreach ((array) ($message['teacher_ids'] ?? []) as $teacherId) {
            if (!is_int($teacherId) || !isset($teachers[$teacherId])) {
                $problems->add("messages[$i].teacher_ids names an unknown teacher.");
            }
        }

        foreach ((array) ($message['topics'] ?? []) as $topic) {
            if (!is_string($topic) || preg_match('/^JBS_TOP_[A-Z_]+$/', $topic) !== 1) {
                $problems->add("messages[$i].topics: \"$topic\" is not a seeded topic key (JBS_TOP_…).");
            }
        }

        foreach ((array) ($message['scriptures'] ?? []) as $j => $scripture) {
            if (trim((string) ($scripture['reference_text'] ?? '')) === '' || trim((string) ($scripture['bible_version'] ?? '')) === '') {
                $problems->add("messages[$i].scriptures[$j] needs reference_text and bible_version.");
            }
        }

        if (!in_array($message['published'] ?? 1, STATES, true)) {
            $problems->add("messages[$i].published must be 0, 1 or 2.");
        }

        if (isset($message['studydate']) && !preg_match('/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}$/', (string) $message['studydate'])) {
            $problems->add("messages[$i].studydate must be YYYY-MM-DD HH:MM:SS.");
        }
    }

    foreach ($payload['mediafiles'] ?? [] as $i => $media) {
        if (!is_int($media['study_id'] ?? null) || !isset($messages[$media['study_id']])) {
            $problems->add("mediafiles[$i].study_id does not match a messages[].id.");
        }

        $serverType = is_int($media['server_id'] ?? null) ? ($servers[$media['server_id']] ?? null) : null;

        if ($serverType === null) {
            $problems->add("mediafiles[$i].server_id does not match a servers[].id.");
        }

        $params = $media['params'] ?? null;

        if (!is_array($params) || array_is_list($params) && $params !== []) {
            $problems->add("mediafiles[$i].params must be an object.");
            continue;
        }

        foreach (array_diff(array_keys($params), MEDIA_PARAMS) as $key) {
            $problems->add("mediafiles[$i].params.$key is not a key the importer accepts.");
        }

        creditProblems($params, "mediafiles[$i]", $problems);

        $url = (string) ($params['filename'] ?? '');

        if (!$draft && (str_contains($url, 'TODO') || !preg_match('#^https://#', $url))) {
            $problems->add("mediafiles[$i].params.filename is a placeholder or not an https URL. Use --draft to build anyway.");
        }

        if ($serverType === 'youtube' && !$draft
            && !preg_match('#^https://(www\.)?(youtube\.com/watch\?v=|youtu\.be/)[A-Za-z0-9_-]{11}#', $url)
        ) {
            $problems->add("mediafiles[$i] is on a YouTube server, so its filename must be a YouTube video URL.");
        }
    }

    // Cwmcontentimporter::validateImages(): an image must be the dest of one of this payload's files[].
    $placed = [];

    foreach ($payload['files'] ?? [] as $file) {
        $placed[(string) ($file['dest'] ?? '')] = true;
    }

    foreach (['teachers', 'series', 'messages'] as $section) {
        foreach ($payload[$section] ?? [] as $i => $entry) {
            if (!array_key_exists('image', $entry) || $entry['image'] === '' || $entry['image'] === null) {
                continue;
            }

            if (!is_string($entry['image']) || !isset($placed[$entry['image']])) {
                $problems->add("{$section}[$i].image must be the dest of one of this payload's files[].");
            }
        }
    }

    $sources = [];
    $dests   = [];

    foreach ($payload['files'] ?? [] as $i => $file) {
        $source = (string) ($file['source'] ?? '');
        $dest   = (string) ($file['dest'] ?? '');

        if (preg_match(IMAGE_ENTRY_PATTERN, $source) !== 1) {
            $problems->add("files[$i].source \"$source\" must be images/<name>.<jpg|png|webp|gif>, which is all the fetcher extracts.");
        } elseif (!is_file(ROOT . '/content/' . $source)) {
            $problems->add("files[$i].source \"$source\" does not exist under content/.");
        }

        $allowed = false;

        foreach (DEST_PREFIXES as $prefix) {
            $allowed = $allowed || (str_starts_with($dest, $prefix) && !str_contains($dest, '..'));
        }

        if (!$allowed) {
            $problems->add("files[$i].dest \"$dest\" must be under " . implode(', ', DEST_PREFIXES) . '.');
        }

        if (strtolower(pathinfo($source, PATHINFO_EXTENSION)) !== strtolower(pathinfo($dest, PATHINFO_EXTENSION))) {
            $problems->add("files[$i]: source and dest extensions differ.");
        }

        if (isset($dests[$dest])) {
            $problems->add("files[$i].dest \"$dest\" is claimed twice.");
        }

        $dests[$dest] = true;
        $sources[]    = $source;
    }

    // An image in content/images that no files[] entry copies would ship and never be used.
    foreach (glob(ROOT . '/content/images/*') ?: [] as $path) {
        if (!in_array('images/' . basename($path), $sources, true)) {
            $problems->add('content/images/' . basename($path) . ' is not used by any files[] entry.');
        }
    }

    return array_values(array_unique($sources));
}

/**
 * Checks a media file's credit the way Cwmcontentimporter does: plain text that
 * CwmmediaCredit::cleanText() would leave unchanged, and an https link only
 * beside a credit.
 *
 * @param   array<string, mixed>  $params    The media file's params
 * @param   string                $where     Names the media file in a problem
 * @param   Problems              $problems  Collects what is wrong
 *
 * @return  void
 */
function creditProblems(array $params, string $where, Problems $problems): void
{
    if (array_key_exists('credit', $params)) {
        $credit = $params['credit'];

        $clean = is_string($credit)
            && $credit !== ''
            && mb_strlen($credit) <= CREDIT_MAX_TEXT
            && $credit === trim($credit)
            && preg_match('/(?<!<)<++[a-zA-Z\/!?]/', $credit) !== 1
            && preg_match('/[\p{Cc}]|\s{2,}|[^\S ]/u', $credit) !== 1;

        if (!$clean) {
            $problems->add("$where.params.credit must be non-empty plain text of at most " . CREDIT_MAX_TEXT
                . ' characters, with no markup, control characters, runs of whitespace or surrounding spaces.');
        }
    }

    if (array_key_exists('credit_url', $params)) {
        if (!array_key_exists('credit', $params)) {
            $problems->add("$where.params.credit_url needs a credit: the link is shown on the credit text.");
        }

        $url   = $params['credit_url'];
        $parts = is_string($url) ? parse_url($url) : false;
        $valid = is_string($url)
            && $url !== ''
            && strlen($url) <= CREDIT_MAX_URL
            && preg_match('/[\s\x00-\x1F\x7F"\'<>`\\\\]/', $url) !== 1
            && filter_var($url, FILTER_VALIDATE_URL) !== false
            && is_array($parts)
            && strtolower($parts['scheme'] ?? '') === 'https'
            && ($parts['host'] ?? '') !== ''
            && !isset($parts['user'])
            && !isset($parts['pass']);

        if (!$valid) {
            $problems->add("$where.params.credit_url must be an https URL with a host, of at most " . CREDIT_MAX_URL . ' characters.');
        }
    }
}

/**
 * Checks the servers the payload brings: Cwmcontentimporter::validateServers().
 *
 * @param   list<mixed>  $servers   The servers section
 * @param   Problems     $problems  Collects what is wrong
 *
 * @return  array<int, string>  Each valid id, with its type
 */
function servers(array $servers, Problems $problems): array
{
    $types = [];
    $ids   = [];
    $names = [];

    foreach ($servers as $i => $server) {
        if (!is_array($server)) {
            $problems->add("servers[$i] must be an object.");
            continue;
        }

        foreach (array_diff(array_keys($server), SERVER_KEYS) as $key) {
            $problems->add("servers[$i].$key is not a key the importer accepts: a server is created with no params.");
        }

        $id   = $server['id'] ?? null;
        $name = $server['server_name'] ?? null;
        $type = $server['type'] ?? null;

        if (!is_int($id) || $id <= 0 || isset($ids[$id])) {
            $problems->add("servers[$i] needs a positive, unique integer id.");
            $id = null;
        } else {
            $ids[$id] = true;
        }

        $plain = is_string($name)
            && $name !== ''
            && mb_strlen($name) <= 250
            && $name === trim($name)
            && preg_match('/(?<!<)<++[a-zA-Z\/!?]/', $name) !== 1
            && preg_match('/[\p{Cc}]|\s{2,}|[^\S ]/u', $name) !== 1
            && preg_match('/javascript:|on\w+\s*=/i', $name) !== 1;

        if (!$plain) {
            $problems->add("servers[$i].server_name must be non-empty plain text of at most 250 characters.");
        } elseif (isset($names[$name])) {
            $problems->add("servers[$i] reuses server_name \"$name\".");
        } else {
            $names[$name] = true;
        }

        if (!in_array($type, SERVER_TYPES, true)) {
            $problems->add("servers[$i].type must be one of: " . implode(', ', SERVER_TYPES) . '.');
        } elseif ($id !== null) {
            $types[$id] = $type;
        }
    }

    return $types;
}

/**
 * Checks ids, titles and aliases of teachers, series or messages.
 *
 * @param   list<mixed>  $entries   The section's entries
 * @param   string       $section   The section's name
 * @param   string       $titleKey  Its title field
 * @param   Problems     $problems  Collects what is wrong
 *
 * @return  array<int, true>  The ids seen
 */
function entries(array $entries, string $section, string $titleKey, Problems $problems): array
{
    $ids     = [];
    $titles  = [];
    $aliases = [];

    foreach ($entries as $i => $entry) {
        if (!is_array($entry)) {
            $problems->add("{$section}[$i] must be an object.");
            continue;
        }

        $id    = $entry['id'] ?? null;
        $title = trim((string) ($entry[$titleKey] ?? ''));
        $alias = (string) ($entry['alias'] ?? '');

        if (!is_int($id) || $id <= 0 || isset($ids[$id])) {
            $problems->add("{$section}[$i] needs a positive, unique integer id.");
        } else {
            $ids[$id] = true;
        }

        if ($title === '' || isset($titles[$title]) || in_array($title, RESERVED_TITLES, true)) {
            $problems->add("{$section}[$i].$titleKey \"$title\" is empty, repeated, or one the setup wizard's sample uses.");
        }

        if (preg_match(ALIAS_PATTERN, $alias) !== 1 || isset($aliases[$alias]) || in_array($alias, RESERVED_ALIASES, true)) {
            $problems->add("{$section}[$i].alias \"$alias\" is malformed, repeated, or one the setup wizard's sample uses.");
        }

        $titles[$title]  = true;
        $aliases[$alias] = true;
    }

    return $ids;
}

/**
 * Writes the archive: manifest.json and the images files[] uses, in a
 * fixed order with fixed timestamps and permissions.
 *
 * @param   string        $zipPath  Where to write it
 * @param   list<string>  $images   The files[].source paths
 *
 * @return  void
 */
function build(string $zipPath, array $images): void
{
    $entries = ['manifest.json' => ROOT . '/content/manifest.json'];

    sort($images);

    foreach ($images as $image) {
        $entries[$image] = ROOT . '/content/' . $image;
    }

    @unlink($zipPath);

    $zip = new ZipArchive();

    if ($zip->open($zipPath, ZipArchive::CREATE | ZipArchive::EXCL) !== true) {
        throw new RuntimeException("Cannot create $zipPath.");
    }

    $index = 0;

    foreach ($entries as $name => $path) {
        $zip->addFile($path, $name);
        $zip->setMtimeIndex($index, mktime(0, 0, 0, 1, 1, 2020));
        $zip->setCompressionIndex($index, ZipArchive::CM_DEFLATE, 9);
        $zip->setExternalAttributesIndex($index, ZipArchive::OPSYS_UNIX, 0100644 << 16);
        $index++;
    }

    $zip->close();

    // Read it back as the fetcher will: manifest.json plus flat images, nothing else.
    $zip->open($zipPath);

    for ($i = 0; $i < $zip->numFiles; $i++) {
        $name = (string) $zip->getNameIndex($i);

        if ($name !== 'manifest.json' && preg_match(IMAGE_ENTRY_PATTERN, $name) !== 1) {
            throw new RuntimeException("The archive holds \"$name\", which the fetcher would refuse.");
        }
    }

    $zip->close();
}

$args    = array_slice($argv, 1);
$draft   = in_array('--draft', $args, true);
$version = array_values(array_filter($args, static fn (string $a): bool => !str_starts_with($a, '--')))[0] ?? null;

if ($version === null && !in_array('--check', $args, true)) {
    fwrite(STDERR, "Usage: php build/build-archive.php <version> [--draft] | --check [--draft]\n");
    exit(2);
}

if ($version !== null && preg_match('/^\d+\.\d+\.\d+(-[0-9A-Za-z.]+)?$/', $version) !== 1) {
    fwrite(STDERR, "Version \"$version\" is not semver.\n");
    exit(2);
}

try {
    $payload = json_decode((string) file_get_contents(ROOT . '/content/manifest.json'), true, 512, JSON_THROW_ON_ERROR);
} catch (JsonException $e) {
    fwrite(STDERR, 'content/manifest.json is not valid JSON: ' . $e->getMessage() . "\n");
    exit(1);
}

$problems = new Problems();
$images   = is_array($payload) ? check($payload, $draft, $problems) : [];

if (!is_array($payload)) {
    $problems->add('content/manifest.json must hold an object.');
}

if ($problems->list !== []) {
    fwrite(STDERR, "content/manifest.json has problems:\n  - " . implode("\n  - ", $problems->list) . "\n");
    exit(1);
}

$counts = implode(', ', array_map(static fn (string $s): string => count($payload[$s]) . " $s", array_keys($payload)));
echo "content/manifest.json passes: $counts.\n";

if ($version === null) {
    exit(0);
}

@mkdir(ROOT . '/dist');
$zipPath = ROOT . "/dist/proclaim-demo-content-$version.zip";
build($zipPath, $images);

$sha256 = hash_file('sha256', $zipPath);

echo "Built dist/proclaim-demo-content-$version.zip (" . filesize($zipPath) . " bytes).\n";
echo "sha256: $sha256\n";

if (!$draft) {
    echo "\nPin it in Proclaim's Cwmdemocontentfetcher::PINNED_RELEASE:\n";
    echo "    'url'    => 'https://github.com/Joomla-Bible-Study/proclaim-demo-content/releases/download/v$version/proclaim-demo-content-$version.zip',\n";
    echo "    'sha256' => '$sha256',\n";
}
