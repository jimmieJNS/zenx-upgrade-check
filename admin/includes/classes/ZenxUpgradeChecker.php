<?php
/**
 * Compares a store's files with the original Zen Cart release lists.
 * Read only. @license GNU General Public License V2.0
 */
class ZenxUpgradeChecker
{
    private const SKIP = '#^(includes/local/|admin/includes/local/)|(^|/)(dist-)?configure[^/]*\.php$#';

    public function __construct(private string $root, private string $adminDir, private string $manifestDir)
    {
        $this->root = rtrim($root, '/') . '/';
        $this->adminDir = trim($adminDir, '/');
    }

    /** Releases we hold a file list for, oldest first. */
    public function versions(): array
    {
        $out = [];
        foreach (glob($this->manifestDir . '/*.txt') ?: [] as $file) {
            $out[] = basename($file, '.txt');
        }
        usort($out, 'version_compare');
        return $out;
    }

    private function manifest(string $version): array
    {
        $out = [];
        if (!in_array($version, $this->versions(), true)) {
            return $out;
        }
        foreach (file($this->manifestDir . '/' . $version . '.txt', FILE_IGNORE_NEW_LINES) as $line) {
            [$hash, $path] = explode(' ', $line, 2);
            $out[$path] = $hash;
        }
        return $out;
    }

    private function hash(string $content): string
    {
        return substr(sha1('blob ' . strlen($content) . "\0" . $content), 0, 20);
    }

    private function realPath(string $path): string
    {
        return str_starts_with($path, 'admin/') ? $this->adminDir . substr($path, 5) : $path;
    }

    /** Store files to check, keyed by their release-list name. */
    private function storeFiles(): array
    {
        $out = [];
        foreach (glob($this->root . '*.php') ?: [] as $file) {
            $out[basename($file)] = $file;
        }
        foreach (['includes' => 'includes', $this->adminDir => 'admin'] as $folder => $alias) {
            if ($folder === '' || !is_dir($this->root . $folder)) {
                continue;
            }
            $walk = new RecursiveIteratorIterator(
                new RecursiveDirectoryIterator($this->root . $folder, FilesystemIterator::SKIP_DOTS),
                RecursiveIteratorIterator::LEAVES_ONLY, RecursiveIteratorIterator::CATCH_GET_CHILD);
            foreach ($walk as $file) {
                if (!preg_match('/\.(php|js|css|html)$/', $file->getFilename()) || $file->getFilename() === 'index.html') {
                    continue;
                }
                $name = $alias . substr($file->getPathname(), strlen($this->root . $folder));
                if (!preg_match(self::SKIP, $name)) {
                    $out[$name] = $file->getPathname();
                }
            }
        }
        return $out;
    }

    /** The core file an added file is a template copy of, or ''. */
    private function originalOf(string $path, array $core): string
    {
        $parts = explode('/', $path);
        for ($i = count($parts) - 2; $i > 0; $i--) {
            foreach ([['template_default'], []] as $swap) {
                $try = $parts;
                array_splice($try, $i, 1, $swap);
                $candidate = implode('/', $try);
                if ($candidate !== $path && isset($core[$candidate])) {
                    return $candidate;
                }
            }
        }
        return '';
    }

    public function scan(string $current, string $target): array
    {
        $old = $this->manifest($current);
        $new = $this->manifest($target);
        $result = ['edited' => [], 'overrides' => [], 'added' => [], 'clash' => [], 'missing' => [],
            'unreadable' => [], 'checked' => 0];
        if ($old === [] || $new === []) {
            return $result;
        }
        $files = $this->storeFiles();
        foreach ($files as $name => $file) {
            $content = is_readable($file) ? file_get_contents($file) : false;
            if ($content === false) {
                $result['unreadable'][] = $this->realPath($name);
                continue;
            }
            $result['checked']++;
            $hashes = [$this->hash($content), $this->hash(str_replace("\r\n", "\n", $content))];
            if (isset($old[$name])) {
                if (in_array($old[$name], $hashes, true)) {
                    continue;
                }
                if (isset($new[$name]) && in_array($new[$name], $hashes, true)) {
                    continue; // already the newer file
                }
                $state = !isset($new[$name]) ? 'removed' : ($new[$name] !== $old[$name] ? 'changed' : 'same');
                $result['edited'][$this->realPath($name)] = $state;
            } elseif (isset($new[$name])) {
                if (!in_array($new[$name], $hashes, true)) {
                    $result['clash'][] = $this->realPath($name);
                }
            } else {
                $original = $this->originalOf($name, $old);
                if ($original !== '' && ($new[$original] ?? '') !== $old[$original]) {
                    $result['overrides'][$this->realPath($name)] = [
                        'original' => $this->realPath($original),
                        'state' => isset($new[$original]) ? 'changed' : 'removed',
                    ];
                } else {
                    $result['added'][] = $this->realPath($name);
                }
            }
        }
        foreach (array_keys(array_diff_key($old, $files)) as $name) {
            if (!str_ends_with($name, 'index.html') && !preg_match(self::SKIP, $name)) {
                $result['missing'][] = $this->realPath($name);
            }
        }
        ksort($result['edited']);
        ksort($result['overrides']);
        sort($result['added']);
        sort($result['clash']);
        sort($result['missing']);
        return $result;
    }

    private function digits($version): string
    {
        return preg_replace('/[^0-9]/', '', (string)$version);
    }

    /** Encapsulated plugins on disk and the Zen Cart versions each one lists. */
    public function plugins(string $target, array $installed): array
    {
        $out = [];
        foreach ($installed as $key => $version) {
            $file = $this->root . 'zc_plugins/' . $key . '/' . $version . '/manifest.php';
            $listed = [];
            if (is_file($file)) {
                $data = include $file;
                // Plugins write "v223" or "v2.2.3"; compare digits only.
                $listed = array_map([$this, 'digits'], (array)($data['zcVersions'] ?? []));
            }
            $state = $listed === [] ? 'unsaid' : (in_array($this->digits($target), $listed, true) ? 'yes' : 'no');
            $out[$key] = ['version' => $version, 'state' => $state];
        }
        ksort($out);
        return $out;
    }
}
