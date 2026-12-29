<?php

namespace App\Services;

use App\Blocks\Blocks;
use App\Blocks\Templates;
use App\Models\ConnectedSite;
use App\Models\Template;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Throwable;
use ZipArchive;

/**
 * How a site looks, carried somewhere else: its theme, style, own colours and fonts, and its
 * headers, footers and page layouts. It holds no code, and it arrives as drafts only, so nothing
 * a visitor sees changes until the owner there publishes it.
 */
class ThemePackage
{
    private const FILE = '~/uploads/([A-Za-z0-9_-]+\.[A-Za-z0-9]+)~';

    public function __construct(private SiteConnector $connector, private ContentSharing $content, private MediaLibrary $library) {}

    /** @return array<string, mixed> */
    public function make(): array
    {
        $saved = Template::pluck('blocks', 'type');
        $templates = [];

        foreach (Templates::TYPES as $type) {
            $live = Design::live("template:$type");
            $blocks = $saved->has($type) ? $live['blocks'] : null;
            // Addresses of our own files are written without the site, so they can be followed there.
            $templates[$type] = ['blocks' => Blocks::rewrite($blocks, fn (string $value) => str_replace(url('/uploads').'/', '/uploads/', $value))]
                + ($type === 'header' ? ['sticky' => $live['sticky']] : []);
        }

        return ['format' => 'cms-theme', 'version' => 1, 'name' => config('app.name'), 'look' => Design::live('look'), 'templates' => $templates];
    }

    /** @return string a zip of the package and the files its layouts show, for downloading */
    public function export(): string
    {
        $package = $this->make();
        $path = tempnam(sys_get_temp_dir(), 'theme');
        $zip = new ZipArchive;
        $zip->open($path, ZipArchive::OVERWRITE);
        $zip->addFromString('theme.json', json_encode($package, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));
        preg_match_all(self::FILE, json_encode($package['templates'], JSON_UNESCAPED_SLASHES), $found);

        foreach (array_unique($found[1]) as $name) {
            if (Storage::disk('uploads')->exists($name)) {
                $zip->addFromString("files/$name", Storage::disk('uploads')->get($name));
            }
        }

        $zip->close();

        return $path;
    }

    /** Reads a downloaded file and keeps it as drafts. */
    public function import(UploadedFile $file): void
    {
        $zip = new ZipArchive;
        $refuse = fn () => throw ValidationException::withMessages(['file' => __('This is not a theme file from a site like this one.')]);

        if ($zip->open($file->getRealPath()) !== true) {
            $refuse();
        }

        $listed = $zip->statName('theme.json');
        $package = $listed && $listed['size'] <= 2_000_000 ? json_decode((string) $zip->getFromName('theme.json'), true) : null;

        if (! is_array($package) || ($package['format'] ?? null) !== 'cms-theme') {
            $refuse();
        }

        $had = [];
        $copy = function (string $name) use ($zip, &$had): ?string {
            if (array_key_exists($name, $had)) {
                return $had[$name];
            }

            $entry = $zip->statName("files/$name");

            if (! $entry || $entry['size'] > MediaLibrary::MAX_KILOBYTES * 1024 || count($had) >= 100) {
                return $had[$name] = null;
            }

            $temp = tempnam(sys_get_temp_dir(), 'cms');
            file_put_contents($temp, $zip->getFromName("files/$name"));

            try {
                $upload = new UploadedFile($temp, $name, null, null, true);

                return $had[$name] = isset(MediaLibrary::TYPES[(string) $upload->getMimeType()]) ? $this->library->add($upload)->url : null;
            } catch (Throwable $e) {
                report($e);

                return $had[$name] = null;
            } finally {
                @unlink($temp);
            }
        };

        $this->keep($package, fn (array $blocks) => Blocks::rewrite($blocks, fn (string $value) => preg_replace_callback(
            '~(?<![\w.])/uploads/([A-Za-z0-9_-]+\.[A-Za-z0-9]+)~', fn (array $found) => $copy($found[1]) ?? $found[0], $value)));
        $zip->close();
    }

    /** From a connected site: its files are fetched from it. */
    public function receive(ConnectedSite $from, array $package): void
    {
        $this->keep($package, fn (array $blocks) => $this->content->bringBlockFiles($from, $blocks));
    }

    /** @return int what that site answered; 0 if it did not */
    public function send(ConnectedSite $site): int
    {
        try {
            return $this->connector->to($site)->timeout(120)->post('/api/theme', $this->make())->status();
        } catch (Throwable $e) {
            report($e);

            return 0;
        }
    }

    /** Publishes every draft of the look, and lets it be seen at once. */
    public function publish(): void
    {
        foreach (Design::drafts() as $piece => $data) {
            Design::publish($piece, $data);
            Design::discard($piece);
        }
    }

    public function discard(): void
    {
        foreach (array_keys(Design::drafts()) as $piece) {
            Design::discard($piece);
        }
    }

    /** @param array<string, mixed> $package */
    private function keep(array $package, callable $files): void
    {
        $look = is_array($package['look'] ?? null) ? $package['look'] : [];
        $theme = is_string($look['theme'] ?? null) && isset(Theme::themes()[$look['theme']]) ? $look['theme'] : Theme::BASE;
        $style = is_string($look['style'] ?? null) && isset(Theme::styles($theme)[$look['style']]) ? $look['style'] : Theme::BASE;
        $this->draft('look', ['theme' => $theme, 'style' => $style, 'design' => Theme::clean($look['design'] ?? [])]);

        foreach (Templates::TYPES as $type) {
            $one = $package['templates'][$type] ?? null;

            if (! is_array($one)) {
                continue;
            }

            $blocks = is_array($one['blocks'] ?? null) ? Blocks::clean($files(Blocks::clean($one['blocks']))) : null;
            $this->draft("template:$type", ['blocks' => $blocks] + ($type === 'header' ? ['sticky' => (bool) ($one['sticky'] ?? false)] : []));
        }
    }

    /** One that would change nothing is no draft at all. */
    private function draft(string $piece, array $data): void
    {
        $data == Design::live($piece) ? Design::discard($piece) : Design::saveDraft($piece, $data);
    }
}
