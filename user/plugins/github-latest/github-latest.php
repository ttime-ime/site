<?php
namespace Grav\Plugin;

use Grav\Common\Plugin;

/**
 * Twig function `latest_release()`: the newest non-draft release of the
 * configured repository (release candidates included unless
 * include_prereleases is false), with download URLs for known asset names.
 *
 * Result (empty array when GitHub cannot be reached and nothing is cached):
 *   tag, name, url, date (ISO), prerelease (bool), assets (alias => url)
 *
 * Asset aliases are matched by file name, so a platform with no file in the
 * release simply has no entry; the template decides what to show.
 */
class GithubLatestPlugin extends Plugin
{
    public static function getSubscribedEvents()
    {
        return ['onPluginsInitialized' => ['onPluginsInitialized', 0]];
    }

    public function onPluginsInitialized()
    {
        if ($this->isAdmin()) {
            return;
        }
        $this->enable(['onTwigInitialized' => ['onTwigInitialized', 0]]);
    }

    public function onTwigInitialized()
    {
        $this->grav['twig']->twig()->addFunction(
            new \Twig\TwigFunction('latest_release', [$this, 'latestRelease'])
        );
    }

    /** alias => regex on the asset's file name */
    protected function rules(): array
    {
        return [
            'macos'       => '/-macos\.pkg$/i',
            'windows-x64' => '/-windows-(x64|x86_64)\.msi$/i',
            'windows-arm64' => '/-windows-arm64\.msi$/i',
            // IBus packages keep the plain names; the Fcitx5 ones and the RPM and Arch
            // files have their own, so a release with all of them links the right file.
            'linux-amd64' => '/^ibus-ttime_.*_amd64\.deb$/i',
            'linux-arm64' => '/^ibus-ttime_.*_arm64\.deb$/i',
            'fcitx5-amd64' => '/^fcitx5-ttime_.*_amd64\.deb$/i',
            'fcitx5-arm64' => '/^fcitx5-ttime_.*_arm64\.deb$/i',
            'sha256sums'  => '/^SHA256SUMS$/',
        ];
    }

    public function latestRelease(): array
    {
        static $memo;
        if (is_array($memo)) {
            return $memo;
        }

        $repo = (string) $this->config->get('plugins.github-latest.repo', 'ttime-ime/ttime');
        $ttl = (int) $this->config->get('plugins.github-latest.cache_seconds', 3600);
        $pre = (bool) $this->config->get('plugins.github-latest.include_prereleases', true);

        $dir = $this->grav['locator']->findResource('cache://github-latest', true, true);
        if (!is_dir($dir)) {
            @mkdir($dir, 0775, true);
        }
        $file = $dir . '/' . preg_replace('/[^a-z0-9_-]+/i', '-', $repo) . '.json';

        $cached = is_file($file) ? json_decode((string) file_get_contents($file), true) : null;
        if (is_array($cached) && !empty($cached['tag']) && (time() - filemtime($file)) < $ttl) {
            return $memo = $cached;
        }

        $fresh = $this->fetch($repo, $pre);
        if ($fresh !== []) {
            @file_put_contents($file, json_encode($fresh));
            return $memo = $fresh;
        }
        // GitHub unreachable or rate-limited: a stale copy beats nothing.
        return $memo = (is_array($cached) && !empty($cached['tag'])) ? $cached : [];
    }

    protected function fetch(string $repo, bool $includePre): array
    {
        $releases = $this->getJson('https://api.github.com/repos/' . $repo . '/releases?per_page=15');
        if (!is_array($releases) || isset($releases['message'])) {
            return [];
        }
        foreach ($releases as $r) {
            if (!empty($r['draft'])) {
                continue;
            }
            if (!$includePre && !empty($r['prerelease'])) {
                continue;
            }
            $assets = [];
            foreach ($this->rules() as $alias => $regex) {
                foreach ($r['assets'] ?? [] as $a) {
                    if (preg_match($regex, $a['name'] ?? '')) {
                        $assets[$alias] = $a['browser_download_url'] ?? '';
                        break;
                    }
                }
            }
            return [
                'tag' => $r['tag_name'] ?? '',
                'name' => $r['name'] ?? ($r['tag_name'] ?? ''),
                'url' => $r['html_url'] ?? '',
                'date' => $r['published_at'] ?? '',
                'prerelease' => !empty($r['prerelease']),
                'assets' => $assets,
            ];
        }
        return [];
    }

    protected function getJson(string $url)
    {
        $headers = ['User-Agent: ttime-site', 'Accept: application/vnd.github+json'];
        $token = getenv('GITHUB_TOKEN') ?: getenv('GH_TOKEN');
        if (is_string($token) && $token !== '') {
            $headers[] = 'Authorization: Bearer ' . $token;
        }
        $body = false;
        if (function_exists('curl_init')) {
            $ch = curl_init($url);
            curl_setopt_array($ch, [
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_FOLLOWLOCATION => true,
                CURLOPT_HTTPHEADER => $headers,
                CURLOPT_CONNECTTIMEOUT => 3,
                CURLOPT_TIMEOUT => 8,
            ]);
            $body = curl_exec($ch);
            $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
            curl_close($ch);
            if ($code < 200 || $code >= 300) {
                $body = false;
            }
        } else {
            $ctx = stream_context_create(['http' => ['header' => implode("\r\n", $headers), 'timeout' => 8]]);
            $body = @file_get_contents($url, false, $ctx);
        }
        $data = is_string($body) ? json_decode($body, true) : null;
        return is_array($data) ? $data : [];
    }
}
