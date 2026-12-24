<?php

namespace App\Services;

use App\Models\Lesson;
use App\Models\LmsPackage;
use DOMDocument;
use DOMElement;
use DOMXPath;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;
use RuntimeException;
use Throwable;
use ZipArchive;

class LmsPackageService
{
    /**
     * Package file extensions that must never be served as package runtime assets.
     *
     * @var array<int, string>
     */
    protected const SERVER_SIDE_EXTENSIONS = [
        'php', 'php3', 'php4', 'php5', 'php7', 'php8', 'phtml', 'phar',
        'asp', 'aspx', 'jsp', 'jspx', 'cgi', 'pl', 'py', 'rb',
        'sh', 'bash', 'bat', 'cmd', 'com', 'exe', 'dll', 'msi', 'ps1', 'vbs',
    ];

    public function __construct(protected UploadService $uploads) {}

    /**
     * Validate, extract and register a SCORM or H5P package against a lesson.
     */
    public function install(Lesson $lesson, UploadedFile $file, string $packageType, ?int $uploadedBy = null): LmsPackage
    {
        if (! in_array($packageType, LmsPackage::TYPES, true)) {
            throw ValidationException::withMessages(['package_type' => 'Choose a supported package type (SCORM or H5P).']);
        }

        $profile = $packageType === 'h5p' ? 'h5p_package' : 'scorm_package';

        try {
            $stored = $this->uploads->store($file, $profile, 'lms/packages/originals');
        } catch (InvalidArgumentException $exception) {
            throw ValidationException::withMessages(['package_file' => $exception->getMessage()]);
        }

        $absolute = Storage::disk('local')->path($stored['path']);
        $extractPath = 'lms/packages/extracted/'.Str::uuid()->toString();

        try {
            $inspected = $packageType === 'h5p'
                ? $this->inspectH5p($absolute, $stored['original_name'])
                : $this->inspectScorm($absolute, $stored['original_name']);

            $this->extract($absolute, $extractPath);
        } catch (Throwable $exception) {
            Storage::disk('local')->delete($stored['path']);
            Storage::disk('local')->deleteDirectory($extractPath);

            if ($exception instanceof ValidationException) {
                throw $exception;
            }

            report($exception);

            throw ValidationException::withMessages([
                'package_file' => 'The learning package could not be installed. Check the archive and try again.',
            ]);
        }

        $existing = LmsPackage::withoutGlobalScopes()->where('lesson_id', $lesson->id)->first();
        $package = null;

        try {
            $package = DB::transaction(function () use ($lesson, $packageType, $stored, $extractPath, $inspected, $uploadedBy, $existing): LmsPackage {
                if ($existing) {
                    $existing->delete();
                }

                return LmsPackage::withoutGlobalScopes()->create([
                    'school_id' => $lesson->school_id,
                    'course_id' => $lesson->course_id,
                    'lesson_id' => $lesson->id,
                    'package_type' => $packageType,
                    'original_name' => $stored['original_name'],
                    'file_path' => $stored['path'],
                    'extract_path' => $extractPath,
                    'entry_point' => $inspected['entry_point'],
                    'manifest_version' => $inspected['manifest_version'],
                    'metadata' => $inspected['metadata'],
                    'size_bytes' => $stored['size_bytes'],
                    'uploaded_by' => $uploadedBy,
                ]);
            });
        } catch (Throwable $exception) {
            Storage::disk('local')->delete($stored['path']);
            Storage::disk('local')->deleteDirectory($extractPath);

            report($exception);

            throw ValidationException::withMessages([
                'package_file' => 'The learning package could not be saved. Please try again.',
            ]);
        }

        if ($existing) {
            $this->deleteFiles($existing);
        }

        return $package;
    }

    /**
     * Remove the package record and its stored files.
     */
    public function delete(LmsPackage $package): void
    {
        $this->deleteFiles($package);
        $package->delete();
    }

    /**
     * Delete only the stored original and extracted files for a package.
     */
    public function deleteFiles(LmsPackage $package): void
    {
        if ($package->file_path && str_starts_with($package->file_path, 'lms/packages/originals/')) {
            Storage::disk('local')->delete($package->file_path);
        }

        if ($package->extract_path && str_starts_with($package->extract_path, 'lms/packages/extracted/')) {
            Storage::disk('local')->deleteDirectory($package->extract_path);
        }
    }

    /**
     * Issue a short-lived package runtime token bound to the package, school and user.
     */
    public function issueAccessToken(LmsPackage $package, int $userId, int $ttlSeconds = 7200): string
    {
        $expires = now()->timestamp + max(60, $ttlSeconds);
        $signature = hash_hmac(
            'sha256',
            implode('|', [$package->id, $package->school_id, $userId, $expires]),
            (string) config('app.key'),
        );

        return $expires.'.'.$userId.'.'.$signature;
    }

    /**
     * Verify a package runtime token against the package and school.
     *
     * @return array{user_id: int, expires: int}|null
     */
    public function verifyAccessToken(LmsPackage $package, string $token): ?array
    {
        $parts = explode('.', $token);

        if (count($parts) !== 3 || ! ctype_digit($parts[0]) || ! ctype_digit($parts[1])) {
            return null;
        }

        [$expires, $userId, $signature] = $parts;

        if ((int) $expires < now()->timestamp) {
            return null;
        }

        $expected = hash_hmac(
            'sha256',
            implode('|', [$package->id, $package->school_id, $userId, $expires]),
            (string) config('app.key'),
        );

        if (! hash_equals($expected, $signature)) {
            return null;
        }

        return [
            'user_id' => (int) $userId,
            'expires' => (int) $expires,
        ];
    }

    /**
     * Build the runtime URL for a package asset path.
     */
    public function runtimeUrl(LmsPackage $package, string $token, ?string $path = null): string
    {
        $base = route('lms.packages.runtime', ['package' => $package->id, 'token' => $token]);

        if ($path === null || $path === '') {
            return $base;
        }

        $encoded = implode('/', array_map('rawurlencode', explode('/', ltrim($path, '/'))));

        return $base.'/'.$encoded;
    }

    /**
     * Resolve a requested relative package asset path to an extracted file.
     *
     * @return array{absolute: string, relative: string}|null
     */
    public function resolveAssetPath(LmsPackage $package, string $requestedPath): ?array
    {
        $decoded = rawurldecode($requestedPath);
        $decoded = str_replace('\\', '/', $decoded);

        if ($decoded === '' || str_contains($decoded, "\0") || str_starts_with($decoded, '/')) {
            return null;
        }

        $segments = explode('/', $decoded);

        foreach ($segments as $segment) {
            if ($segment === '' || $segment === '.' || $segment === '..' || str_starts_with($segment, '.')) {
                return null;
            }

            if (preg_match('/[\x00-\x1F\x7F]/', $segment) === 1) {
                return null;
            }
        }

        $relative = implode('/', $segments);
        $extension = strtolower(pathinfo($relative, PATHINFO_EXTENSION));

        if ($extension !== '' && in_array($extension, self::SERVER_SIDE_EXTENSIONS, true)) {
            return null;
        }

        $rootPath = Storage::disk('local')->path($package->extract_path);
        $root = realpath($rootPath);
        $absolute = realpath(Storage::disk('local')->path($package->extract_path.'/'.$relative));

        if ($root === false || $absolute === false) {
            return null;
        }

        $rootPrefix = rtrim($root, DIRECTORY_SEPARATOR).DIRECTORY_SEPARATOR;

        if (! str_starts_with(strtolower($absolute), strtolower($rootPrefix))) {
            return null;
        }

        if (! is_file($absolute)) {
            return null;
        }

        return ['absolute' => $absolute, 'relative' => $relative];
    }

    /**
     * Return the MIME type for a package asset.
     */
    public function mimeType(string $relativePath): string
    {
        $extension = strtolower(pathinfo($relativePath, PATHINFO_EXTENSION));

        return match ($extension) {
            'html', 'htm' => 'text/html; charset=UTF-8',
            'js', 'mjs' => 'text/javascript; charset=UTF-8',
            'css' => 'text/css; charset=UTF-8',
            'json' => 'application/json; charset=UTF-8',
            'xml' => 'application/xml; charset=UTF-8',
            'txt' => 'text/plain; charset=UTF-8',
            'csv' => 'text/csv; charset=UTF-8',
            'svg' => 'image/svg+xml',
            'png' => 'image/png',
            'jpg', 'jpeg' => 'image/jpeg',
            'gif' => 'image/gif',
            'webp' => 'image/webp',
            'ico' => 'image/x-icon',
            'woff' => 'font/woff',
            'woff2' => 'font/woff2',
            'ttf' => 'font/ttf',
            'otf' => 'font/otf',
            'eot' => 'application/vnd.ms-fontobject',
            'mp3' => 'audio/mpeg',
            'mp4' => 'video/mp4',
            'webm' => 'video/webm',
            'ogg' => 'audio/ogg',
            'wav' => 'audio/wav',
            'pdf' => 'application/pdf',
            default => 'application/octet-stream',
        };
    }

    /**
     * Inject the SCORM 1.2 API shim and initial state into a package HTML document.
     *
     * @param  array<string, mixed>  $state
     */
    public function injectScormShim(string $html, array $state, string $nonce): string
    {
        $config = json_encode(
            ['state' => $state],
            JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE
        );
        $shimUrl = htmlspecialchars(asset('assets/scorm-api.js'), ENT_QUOTES);
        $safeNonce = htmlspecialchars($nonce, ENT_QUOTES);

        $injection = '<script nonce="'.$safeNonce.'">window.IEMS_SCORM_STATE = '.$config.';</script>'
            .'<script src="'.$shimUrl.'" nonce="'.$safeNonce.'"></script>';

        $headClose = stripos($html, '</head>');

        if ($headClose !== false) {
            return substr_replace($html, $injection, $headClose, 0);
        }

        $bodyOpen = stripos($html, '<body');

        if ($bodyOpen !== false) {
            return substr_replace($html, $injection, $bodyOpen, 0);
        }

        return $injection.$html;
    }

    /**
     * Inspect a SCORM 1.2 package archive and return launch metadata.
     *
     * @return array{entry_point: string, manifest_version: string|null, metadata: array<string, mixed>}
     */
    protected function inspectScorm(string $path, string $originalName): array
    {
        $zip = new ZipArchive;

        if ($zip->open($path) !== true) {
            throw ValidationException::withMessages(['package_file' => 'The SCORM package is not a valid ZIP archive.']);
        }

        try {
            $manifestXml = $zip->getFromName('imsmanifest.xml');

            if ($manifestXml === false) {
                throw ValidationException::withMessages(['package_file' => 'The SCORM package is missing imsmanifest.xml at its root.']);
            }

            if (stripos($manifestXml, '<!DOCTYPE') !== false || stripos($manifestXml, '<!ENTITY') !== false) {
                throw ValidationException::withMessages(['package_file' => 'The SCORM manifest contains unsupported XML declarations.']);
            }

            $previous = libxml_use_internal_errors(true);
            $dom = new DOMDocument;

            try {
                $loaded = $dom->loadXML($manifestXml, LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING);
            } finally {
                libxml_clear_errors();
                libxml_use_internal_errors($previous);
            }

            if (! $loaded || ! $dom->documentElement instanceof DOMElement) {
                throw ValidationException::withMessages(['package_file' => 'The SCORM manifest is not valid XML.']);
            }

            $manifest = $dom->documentElement;

            if (strtolower((string) ($manifest->localName ?: $manifest->nodeName)) !== 'manifest') {
                throw ValidationException::withMessages(['package_file' => 'The SCORM manifest root element is not <manifest>.']);
            }

            $xpath = new DOMXPath($dom);
            $version = trim((string) $manifest->getAttribute('version'));
            $schemaNode = $xpath->query('//*[local-name()="metadata"]/*[local-name()="schema"]')->item(0);
            $schema = $schemaNode ? trim((string) $schemaNode->textContent) : '';
            $manifestIdentity = strtolower($version.' '.$schema);

            if (str_contains($manifestIdentity, '2004') || str_contains($manifestIdentity, 'imsss') || str_contains($manifestIdentity, 'v1p3')) {
                throw ValidationException::withMessages(['package_file' => 'Only SCORM 1.2 packages are supported.']);
            }

            if ($version !== '' && ! str_contains($version, '1.2')) {
                throw ValidationException::withMessages(['package_file' => 'Only SCORM 1.2 packages are supported.']);
            }

            $organizations = $xpath->query('//*[local-name()="organizations"]')->item(0);
            $defaultOrganization = $organizations instanceof DOMElement
                ? trim($organizations->getAttribute('default'))
                : '';
            $organizationNodes = $xpath->query('//*[local-name()="organizations"]/*[local-name()="organization"]');
            $chosenOrganization = null;

            foreach ($organizationNodes as $organization) {
                if (! $organization instanceof DOMElement) {
                    continue;
                }

                if ($chosenOrganization === null || ($defaultOrganization !== '' && $organization->getAttribute('identifier') === $defaultOrganization)) {
                    $chosenOrganization = $organization;
                }
            }

            $title = '';
            $identifierref = null;

            if ($chosenOrganization instanceof DOMElement) {
                $titleNode = $xpath->query('./*[local-name()="title"]', $chosenOrganization)->item(0);
                $title = $titleNode ? trim((string) $titleNode->textContent) : '';

                $itemNode = $xpath->query('.//*[local-name()="item"][@identifierref]', $chosenOrganization)->item(0);

                if ($itemNode instanceof DOMElement) {
                    $identifierref = trim($itemNode->getAttribute('identifierref'));

                    if ($title === '') {
                        $itemTitleNode = $xpath->query('./*[local-name()="title"]', $itemNode)->item(0);
                        $title = $itemTitleNode ? trim((string) $itemTitleNode->textContent) : '';
                    }
                }
            }

            $resourceNodes = $xpath->query('//*[local-name()="resources"]/*[local-name()="resource"]');
            $resource = null;

            if ($identifierref !== null && $identifierref !== '') {
                foreach ($resourceNodes as $node) {
                    if ($node instanceof DOMElement && $node->getAttribute('identifier') === $identifierref) {
                        $resource = $node;
                        break;
                    }
                }
            }

            if (! $resource instanceof DOMElement) {
                foreach ($resourceNodes as $node) {
                    if ($node instanceof DOMElement && trim($node->getAttribute('href')) !== '') {
                        $resource = $node;
                        $identifierref = trim($node->getAttribute('identifier'));
                        break;
                    }
                }
            }

            if (! $resource instanceof DOMElement) {
                throw ValidationException::withMessages(['package_file' => 'The SCORM manifest does not contain a launchable resource with an href.']);
            }

            $href = trim((string) $resource->getAttribute('href'));

            if ($href === '') {
                throw ValidationException::withMessages(['package_file' => 'The SCORM launch resource has no launch file.']);
            }

            $entryCandidates = [];

            foreach ([$href, rawurldecode($href)] as $candidate) {
                $candidate = preg_replace('/[?#].*$/', '', $candidate) ?? $candidate;
                $candidate = str_replace('\\', '/', $candidate);

                while (str_starts_with($candidate, './')) {
                    $candidate = substr($candidate, 2);
                }

                $candidate = ltrim($candidate, '/');
                $valid = $candidate !== '';

                foreach (explode('/', $candidate) as $segment) {
                    if ($segment === '' || $segment === '.' || $segment === '..' || str_starts_with($segment, '.')) {
                        $valid = false;
                        break;
                    }
                }

                if ($valid) {
                    $entryCandidates[] = $candidate;
                }
            }

            $entryPoint = null;

            foreach (array_unique($entryCandidates) as $candidate) {
                if ($zip->locateName($candidate) !== false) {
                    $entryPoint = $candidate;
                    break;
                }
            }

            if ($entryPoint === null) {
                throw ValidationException::withMessages(['package_file' => 'The SCORM launch file referenced by imsmanifest.xml is missing from the archive.']);
            }

            if ($title === '') {
                $title = pathinfo($originalName, PATHINFO_FILENAME);
            }

            return [
                'entry_point' => $entryPoint,
                'manifest_version' => '1.2',
                'metadata' => [
                    'title' => $title,
                    'resource_identifier' => trim((string) $resource->getAttribute('identifier')),
                    'organization_identifier' => $chosenOrganization instanceof DOMElement ? trim((string) $chosenOrganization->getAttribute('identifier')) : null,
                ],
            ];
        } finally {
            $zip->close();
        }
    }

    /**
     * Inspect an H5P package archive and return library/launch metadata.
     *
     * @return array{entry_point: string, manifest_version: string|null, metadata: array<string, mixed>}
     */
    protected function inspectH5p(string $path, string $originalName): array
    {
        $zip = new ZipArchive;

        if ($zip->open($path) !== true) {
            throw ValidationException::withMessages(['package_file' => 'The H5P package is not a valid ZIP archive.']);
        }

        try {
            $h5pJson = $zip->getFromName('h5p.json');
            $contentJson = $zip->getFromName('content/content.json');

            if ($h5pJson === false || $contentJson === false) {
                throw ValidationException::withMessages(['package_file' => 'The H5P package must contain h5p.json and content/content.json at its root.']);
            }

            try {
                $manifest = json_decode($h5pJson, true, 64, JSON_THROW_ON_ERROR);
                $content = json_decode($contentJson, true, 64, JSON_THROW_ON_ERROR);
            } catch (Throwable) {
                throw ValidationException::withMessages(['package_file' => 'The H5P package contains invalid JSON.']);
            }

            if (! is_array($manifest) || ! is_array($content)) {
                throw ValidationException::withMessages(['package_file' => 'The H5P package content is not valid.']);
            }

            $title = trim((string) ($manifest['title'] ?? ''));
            $mainLibrary = trim((string) ($manifest['mainLibrary'] ?? ''));
            $dependencies = $manifest['preloadedDependencies'] ?? null;

            if ($title === '' || $mainLibrary === '' || ! is_array($dependencies) || $dependencies === []) {
                throw ValidationException::withMessages(['package_file' => 'The H5P manifest must define a title, mainLibrary and preloadedDependencies.']);
            }

            $mainDependencies = [];
            $queue = [];

            foreach ($dependencies as $dependency) {
                $normalized = $this->normalizeH5pDependency($dependency);

                if ($normalized === null) {
                    throw ValidationException::withMessages(['package_file' => 'The H5P manifest has an incomplete dependency entry.']);
                }

                $mainDependencies[] = $normalized;
                $queue[] = $normalized;
            }

            $mainLibraryVersion = null;
            $libraries = [];
            $visited = [];

            while ($queue !== []) {
                $dependency = array_shift($queue);
                $folder = $this->h5pFolderName($dependency);

                if ($dependency['machineName'] === $mainLibrary && $mainLibraryVersion === null) {
                    $mainLibraryVersion = $dependency['majorVersion'].'.'.$dependency['minorVersion'];
                }

                if (isset($visited[$folder])) {
                    continue;
                }

                $visited[$folder] = true;
                $libraryJson = $zip->getFromName($folder.'/library.json');

                if ($libraryJson === false) {
                    throw ValidationException::withMessages(['package_file' => "The H5P package is missing library folder {$folder}."]);
                }

                try {
                    $library = json_decode($libraryJson, true, 64, JSON_THROW_ON_ERROR);
                } catch (Throwable) {
                    throw ValidationException::withMessages(['package_file' => "The H5P library {$folder} has an invalid library.json."]);
                }

                if (! is_array($library) || trim((string) ($library['machineName'] ?? '')) !== $dependency['machineName']) {
                    throw ValidationException::withMessages(['package_file' => "The H5P library {$folder} does not match its machine name."]);
                }

                $subDependencies = [];

                foreach ((array) ($library['preloadedDependencies'] ?? []) as $subDependency) {
                    $normalized = $this->normalizeH5pDependency($subDependency);

                    if ($normalized === null) {
                        throw ValidationException::withMessages(['package_file' => "The H5P library {$folder} has an incomplete dependency entry."]);
                    }

                    $subFolder = $this->h5pFolderName($normalized);
                    $subDependencies[] = $subFolder;

                    if (! isset($visited[$subFolder])) {
                        $queue[] = $normalized;
                    }
                }

                $libraries[$folder] = [
                    'folder' => $folder,
                    'machineName' => $dependency['machineName'],
                    'majorVersion' => $dependency['majorVersion'],
                    'minorVersion' => $dependency['minorVersion'],
                    'preloadedJs' => $this->h5pLibraryAssets($zip, $folder, $library['preloadedJs'] ?? [], 'preloadedJs'),
                    'preloadedCss' => $this->h5pLibraryAssets($zip, $folder, $library['preloadedCss'] ?? [], 'preloadedCss'),
                    'dependencies' => $subDependencies,
                ];
            }

            if (! in_array($mainLibrary, array_column($mainDependencies, 'machineName'), true)) {
                throw ValidationException::withMessages(['package_file' => 'The H5P mainLibrary is not listed in preloadedDependencies.']);
            }

            $ordered = $this->sortH5pLibraries($libraries);
            $styles = [];
            $scripts = [];

            foreach ($ordered as $folder) {
                foreach ($libraries[$folder]['preloadedCss'] as $style) {
                    $styles[] = $style;
                }

                foreach ($libraries[$folder]['preloadedJs'] as $script) {
                    $scripts[] = $script;
                }
            }

            return [
                'entry_point' => 'h5p.json',
                'manifest_version' => null,
                'metadata' => [
                    'title' => $title,
                    'mainLibrary' => $mainLibrary,
                    'mainLibraryVersion' => $mainLibraryVersion,
                    'license' => is_string($manifest['license'] ?? null) ? $manifest['license'] : 'U',
                    'preloadedDependencies' => $mainDependencies,
                    'libraries' => array_values($libraries),
                    'styles' => $styles,
                    'scripts' => $scripts,
                ],
            ];
        } finally {
            $zip->close();
        }
    }

    /**
     * Normalize an H5P dependency entry.
     *
     * @return array{machineName: string, majorVersion: int, minorVersion: int}|null
     */
    protected function normalizeH5pDependency(mixed $dependency): ?array
    {
        if (! is_array($dependency)) {
            return null;
        }

        $machine = trim((string) ($dependency['machineName'] ?? ''));
        $major = $dependency['majorVersion'] ?? null;
        $minor = $dependency['minorVersion'] ?? null;

        if ($machine === '' || ! is_numeric($major) || ! is_numeric($minor)) {
            return null;
        }

        return [
            'machineName' => $machine,
            'majorVersion' => (int) $major,
            'minorVersion' => (int) $minor,
        ];
    }

    /**
     * @param  array{machineName: string, majorVersion: int, minorVersion: int}  $dependency
     */
    protected function h5pFolderName(array $dependency): string
    {
        return $dependency['machineName'].'-'.$dependency['majorVersion'].'.'.$dependency['minorVersion'];
    }

    /**
     * Validate and resolve preloaded library assets to archive-relative paths.
     *
     * @return array<int, string>
     */
    protected function h5pLibraryAssets(ZipArchive $zip, string $folder, mixed $assets, string $field): array
    {
        if (! is_array($assets)) {
            return [];
        }

        $resolved = [];

        foreach ($assets as $asset) {
            if (! is_array($asset) || ! is_string($asset['path'] ?? null)) {
                throw ValidationException::withMessages(['package_file' => "The H5P library {$folder} has an invalid {$field} entry."]);
            }

            $assetPath = $this->validatedArchivePath((string) $asset['path']);
            $relative = $folder.'/'.$assetPath;

            if ($zip->locateName($relative) === false) {
                throw ValidationException::withMessages(['package_file' => "The H5P library {$folder} references a missing file: {$assetPath}."]);
            }

            $resolved[] = $relative;
        }

        return $resolved;
    }

    /**
     * Topologically order H5P libraries so dependencies load before dependents.
     *
     * @param  array<string, array<string, mixed>>  $libraries
     * @return array<int, string>
     */
    protected function sortH5pLibraries(array $libraries): array
    {
        $state = [];
        $ordered = [];

        $visit = function (string $folder) use (&$visit, &$state, &$ordered, $libraries): void {
            $current = $state[$folder] ?? 0;

            if ($current === 1) {
                throw ValidationException::withMessages(['package_file' => 'The H5P package contains a cyclic library dependency.']);
            }

            if ($current === 2) {
                return;
            }

            if (! isset($libraries[$folder])) {
                throw ValidationException::withMessages(['package_file' => "The H5P package is missing library folder {$folder}."]);
            }

            $state[$folder] = 1;

            foreach ($libraries[$folder]['dependencies'] as $dependency) {
                $visit($dependency);
            }

            $state[$folder] = 2;
            $ordered[] = $folder;
        };

        foreach (array_keys($libraries) as $folder) {
            $visit($folder);
        }

        return $ordered;
    }

    /**
     * Build the H5PIntegration configuration consumed by the vendored H5P core.
     *
     * @return array<string, mixed>
     */
    public function buildH5pIntegration(LmsPackage $package, string $token, ?string $suspendData = null): array
    {
        $metadata = $package->metadata ?? [];
        $contentAsset = $this->resolveAssetPath($package, 'content/content.json');

        if ($contentAsset === null) {
            throw new RuntimeException('The installed H5P package is missing content/content.json.');
        }

        try {
            $content = json_decode((string) file_get_contents($contentAsset['absolute']), true, 64, JSON_THROW_ON_ERROR);
        } catch (Throwable $exception) {
            throw new RuntimeException('The installed H5P content could not be read.', 0, $exception);
        }

        $base = $this->runtimeUrl($package, $token);
        $styles = array_map(
            fn (string $path): string => $this->runtimeUrl($package, $token, $path),
            (array) ($metadata['styles'] ?? []),
        );
        $scripts = array_map(
            fn (string $path): string => $this->runtimeUrl($package, $token, $path),
            (array) ($metadata['scripts'] ?? []),
        );
        $title = (string) ($metadata['title'] ?? '');
        $library = trim(($metadata['mainLibrary'] ?? '').' '.($metadata['mainLibraryVersion'] ?? ''));

        $contents = [
            'library' => $library,
            'title' => $title,
            'url' => $base,
            'contentUrl' => $base.'/content',
            'jsonContent' => json_encode($content, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR),
            'styles' => $styles,
            'scripts' => $scripts,
            'fullScreen' => false,
            'displayOptions' => [
                'copyright' => false,
                'embed' => false,
                'export' => false,
                'frame' => false,
                'icon' => false,
                'copy' => false,
            ],
            'contentUserData' => is_string($suspendData) && $suspendData !== ''
                ? [0 => ['state' => $suspendData]]
                : null,
            'metadata' => [
                'title' => $title,
                'license' => (string) ($metadata['license'] ?? 'U'),
            ],
        ];

        return [
            'baseUrl' => url('/'),
            'siteUrl' => url('/'),
            'url' => $base,
            'urlLibraries' => $base,
            'contents' => ['cid-0' => $contents],
            'saveFreq' => false,
            'postUserStatistics' => false,
            'ajax' => ['setFinished' => '', 'contentUserData' => ''],
            'l10n' => ['H5P' => $this->defaultH5pL10n()],
            'core' => [
                'styles' => [asset('vendor/h5p-standalone/styles/h5p.css')],
                'scripts' => [asset('vendor/h5p-standalone/frame.bundle.js')],
            ],
            'fullscreenDisabled' => true,
        ];
    }

    /**
     * English UI strings expected by the H5P core runtime.
     *
     * @return array<string, string>
     */
    protected function defaultH5pL10n(): array
    {
        return [
            'fullscreen' => 'Fullscreen',
            'disableFullscreen' => 'Disable fullscreen',
            'download' => 'Download',
            'copyrights' => 'Rights of use',
            'embed' => 'Embed',
            'size' => 'Size',
            'showAdvanced' => 'Show advanced',
            'hideAdvanced' => 'Hide advanced',
            'advancedHelp' => 'Include this script on your website if you want dynamic sizing of the embedded content:',
            'copyrightInformation' => 'Rights of use',
            'close' => 'Close',
            'title' => 'Title',
            'author' => 'Author',
            'year' => 'Year',
            'source' => 'Source',
            'license' => 'License',
            'thumbnail' => 'Thumbnail',
            'noCopyrights' => 'No copyright information available for this content.',
            'reuse' => 'Reuse',
            'reuseContent' => 'Reuse Content',
            'reuseDescription' => 'Reuse this content.',
            'downloadDescription' => 'Download this content as a H5P file.',
            'copyrightsDescription' => 'View copyright information for this content.',
            'embedDescription' => 'View the embed code for this content.',
            'h5pDescription' => 'Visit H5P.org to check out more cool content.',
            'contentChanged' => 'This content has changed since you last used it.',
            'startingOver' => "You'll be starting over.",
            'by' => 'by',
            'showMore' => 'Show more',
            'showLess' => 'Show less',
            'subLevel' => 'Sublevel',
            'confirmDialogHeader' => 'Confirm action',
            'confirmDialogBody' => 'Please confirm that you wish to proceed. This action is not reversible.',
            'cancelLabel' => 'Cancel',
            'confirmLabel' => 'Confirm',
            'licenseU' => 'Undisclosed',
            'licenseCCBY' => 'Attribution',
            'licenseCCBYSA' => 'Attribution-ShareAlike',
            'licenseCCBYND' => 'Attribution-NoDerivs',
            'licenseCCBYNC' => 'Attribution-NonCommercial',
            'licenseCCBYNCSA' => 'Attribution-NonCommercial-ShareAlike',
            'licenseCCBYNCND' => 'Attribution-NonCommercial-NoDerivs',
            'licenseCC40' => '4.0 International',
            'licenseCC30' => '3.0 Unported',
            'licenseCC25' => '2.5 Generic',
            'licenseCC20' => '2.0 Generic',
            'licenseCC10' => '1.0 Generic',
            'licenseGPL' => 'General Public License',
            'licenseV3' => 'Version 3',
            'licenseV2' => 'Version 2',
            'licenseV1' => 'Version 1',
            'licensePD' => 'Public Domain',
            'licenseCC010' => 'CC0 1.0 Universal (CC0 1.0) Public Domain Dedication',
            'licensePDM' => 'Public Domain Mark',
            'licenseC' => 'Copyright',
            'contentType' => 'Content Type',
            'licenseExtras' => 'License Extras',
            'changes' => 'Changelog',
            'contentCopied' => 'Content is copied to the clipboard',
            'connectionLost' => 'Connection lost. Results will be stored and sent when you regain connection.',
            'connectionReestablished' => 'Connection reestablished.',
            'resubmitScores' => 'Attempting to submit stored results.',
            'offlineDialogHeader' => 'Your connection to the server was lost',
            'offlineDialogBody' => 'We were unable to send information about your completion of this task. Please check your internet connection.',
            'offlineDialogRetryMessage' => 'Retrying in :num....',
            'offlineDialogRetryButtonLabel' => 'Retry now',
            'offlineSuccessfulSubmit' => 'Successfully submitted results.',
        ];
    }

    /**
     * Safely extract an archive into a private storage directory.
     */
    protected function extract(string $zipPath, string $extractPath): void
    {
        $zip = new ZipArchive;

        if ($zip->open($zipPath) !== true) {
            throw ValidationException::withMessages(['package_file' => 'The package archive could not be opened.']);
        }

        $maxEntries = max(1, (int) config('uploads.limits.max_archive_entries', 1000));
        $maxBytes = max(1, (int) config('uploads.limits.max_archive_uncompressed_kb', 102400)) * 1024;
        $totalBytes = 0;

        try {
            if ($zip->numFiles > $maxEntries) {
                throw ValidationException::withMessages(['package_file' => 'The package archive contains too many files.']);
            }

            Storage::disk('local')->makeDirectory($extractPath);

            for ($index = 0; $index < $zip->numFiles; $index++) {
                $stat = $zip->statIndex($index);

                if (! is_array($stat) || ! isset($stat['name'])) {
                    throw ValidationException::withMessages(['package_file' => 'The package archive contains an unreadable entry.']);
                }

                $name = (string) $stat['name'];

                if (! str_ends_with($name, '/')) {
                    $relative = $this->validatedArchivePath($name);
                    $mode = ((int) ($stat['external_attributes'] ?? 0)) >> 16;

                    if (($mode & 0170000) === 0120000) {
                        throw ValidationException::withMessages(['package_file' => 'The package archive contains symbolic links, which are not allowed.']);
                    }

                    $declared = (int) ($stat['size'] ?? 0);

                    if ($declared < 0 || $totalBytes + $declared > $maxBytes) {
                        throw ValidationException::withMessages(['package_file' => 'The package expands beyond the allowed size.']);
                    }

                    $stream = $zip->getStreamIndex($index);

                    if ($stream === false) {
                        throw ValidationException::withMessages(['package_file' => 'The package contains an entry that could not be extracted.']);
                    }

                    $destinationRelative = $extractPath.'/'.$relative;
                    Storage::disk('local')->makeDirectory(dirname($destinationRelative));
                    $destination = Storage::disk('local')->path($destinationRelative);
                    $output = @fopen($destination, 'wb');

                    if ($output === false) {
                        fclose($stream);

                        throw ValidationException::withMessages(['package_file' => 'The package files could not be extracted.']);
                    }

                    $written = 0;

                    try {
                        while (! feof($stream)) {
                            $chunk = fread($stream, 65536);

                            if ($chunk === false) {
                                throw ValidationException::withMessages(['package_file' => 'The package contains an entry that could not be extracted.']);
                            }

                            $written += strlen($chunk);

                            if ($totalBytes + $written > $maxBytes) {
                                throw ValidationException::withMessages(['package_file' => 'The package expands beyond the allowed size.']);
                            }

                            if (fwrite($output, $chunk) === false) {
                                throw ValidationException::withMessages(['package_file' => 'The package files could not be extracted.']);
                            }
                        }
                    } finally {
                        fclose($output);
                        fclose($stream);
                    }

                    $totalBytes += $written;
                } else {
                    $directory = rtrim($name, '/');

                    if ($directory !== '') {
                        $relative = $this->validatedArchivePath($directory);
                        Storage::disk('local')->makeDirectory($extractPath.'/'.$relative);
                    }
                }
            }
        } catch (Throwable $exception) {
            Storage::disk('local')->deleteDirectory($extractPath);

            if ($exception instanceof ValidationException) {
                throw $exception;
            }

            report($exception);

            throw ValidationException::withMessages(['package_file' => 'The package files could not be extracted.']);
        } finally {
            $zip->close();
        }
    }

    /**
     * Validate that an archive entry path is safe to extract.
     */
    protected function validatedArchivePath(string $name): string
    {
        $name = str_replace('\\', '/', $name);

        if ($name === '' || str_contains($name, "\0") || str_starts_with($name, '/') || preg_match('/^[A-Za-z]:/', $name) === 1) {
            throw ValidationException::withMessages(['package_file' => 'The package archive contains an unsafe file path.']);
        }

        foreach (explode('/', rtrim($name, '/')) as $segment) {
            if ($segment === '' || $segment === '.' || $segment === '..' || str_starts_with($segment, '.') || preg_match('/[\x00-\x1F\x7F]/', $segment) === 1) {
                throw ValidationException::withMessages(['package_file' => 'The package archive contains an unsafe file path.']);
            }
        }

        return rtrim($name, '/');
    }
}
