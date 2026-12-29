<?php

namespace App\Services;

use App\Models\Announcement;
use App\Models\Course;
use App\Models\Form;
use App\Models\Media;
use App\Models\MenuItem;
use App\Models\Page;
use App\Models\Post;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\MemberLevel;
use App\Models\Setting;
use App\Models\Sermon;
use App\Models\Video;
use App\Support\SermonSection;
use App\Models\Work;
use App\Support\Shipping;
use App\Support\Tax;
use App\Models\Template;
use App\Blocks\Blocks;
use App\Models\Translation;
use App\Support\Registration;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\File;

/**
 * Every string the site can show: our own (found by reading the PHP and the screens for __()),
 * the ones the framework ships, and any added by hand.
 */
class StringCatalog
{
    /** @return array<string, array{english: string, source: string}> keyed by translation key */
    public function all(): array
    {
        $strings = [];

        $files = [new \SplFileInfo(base_path('bootstrap/app.php'))];

        foreach ([app_path(), resource_path('views'), resource_path('js'), base_path('routes')] as $folder) {
            array_push($files, ...File::allFiles($folder));
        }

        foreach ($files as $file) {
            preg_match_all('/(?:(?<![\w>])__|@lang)\(\s*(\'(?:\\\\.|[^\'\\\\])*\'|"(?:\\\\.|[^"\\\\$])*")/s', file_get_contents($file->getPathname()), $found);

            foreach ($found[1] as $literal) {
                $text = stripcslashes(substr($literal, 1, -1));

                if (! str_contains($text, '::')) {
                    $strings[$text] = ['english' => $text, 'source' => 'site'];
                }
            }
        }

        foreach ($this->shipped() as $prefix => $folder) {
            foreach (File::isDirectory("$folder/en") ? File::allFiles("$folder/en") : [] as $file) {
                $group = str_replace('\\', '/', substr($file->getRelativePathname(), 0, -4));

                foreach (Arr::dot(require $file->getPathname()) as $item => $text) {
                    if (is_string($text) && $text !== '' && ! str_starts_with($item, 'custom.')) {
                        $strings["$prefix$group.$item"] = ['english' => $text, 'source' => 'software'];
                    }
                }
            }
        }

        foreach ($this->written() as $text) {
            $strings[$text] ??= ['english' => $text, 'source' => 'content'];
        }

        foreach (Translation::where('locale', 'en')->pluck('value', 'key') as $key => $value) {
            $strings[$key] = ['english' => $value, 'source' => $strings[$key]['source'] ?? 'added'];
        }

        return $strings;
    }

    /** @return list<string> the site's own short wording, which visitors see */
    private function written(): array
    {
        $questions = Registration::questions();
        $texts = array_values(Registration::settings()['messages'] ?? []);

        foreach (Template::all() as $one) {
            array_push($texts, ...array_values(Blocks::words($one->blocks)));
        }

        // What is said about a product in the shop besides its own words.
        array_push($texts, ...Course::whereNotNull('category')->distinct()->pluck('category')->all(), ...Product::whereNotNull('category')->distinct()->pluck('category')->all(), ...ProductVariant::distinct()->pluck('name')->all());

        array_push($texts, Tax::name(), ...array_column(Shipping::methods(), 'name'));

        $certificate = Setting::group('certificate');
        array_push($texts, $certificate['organization'] ?? null, $certificate['heading'] ?? null, $certificate['statement'] ?? null, $certificate['signer_title'] ?? null);

        foreach (MenuItem::pluck('label') as $label) {
            $texts[] = $label;
        }

        foreach (Announcement::all() as $one) {
            array_push($texts, $one->message, $one->link_label);
        }

        // Only the pictures that head a page or post.
        $heads = Page::whereNotNull('image_id')->pluck('image_id')->merge(Post::whereNotNull('image_id')->pluck('image_id'))
            ->merge(Product::whereNotNull('image_id')->pluck('image_id'))->merge(Product::whereNotNull('pictures')->pluck('pictures')->flatten());
        array_push($texts, ...Media::whereIn('id', $heads)->pluck('alt')->all());

        foreach (Form::all() as $form) {
            array_push($texts, $form->name, $form->button, $form->thanks, $form->payment['description'] ?? null,
                $form->automations['reply']['subject'] ?? null, $form->automations['reply']['message'] ?? null);
            array_push($questions, ...$form->fields);
        }

        foreach (MemberLevel::all() as $level) {
            array_push($texts, $level->name, $level->about);
        }

        array_push($texts, Setting::group('library')['intro'] ?? null, ...Video::whereNotNull('topic')->distinct()->pluck('topic')->all());

        // What the site calls its sermons and their fields, where it has its own words.
        array_push($texts, ...array_values(array_intersect_key(Setting::group('sermons'), array_flip(SermonSection::LABELS))));

        array_push($texts, ...\App\Models\Section::pluck('name')->all());
        array_push($texts, ...\App\Models\Blog::pluck('name')->all(), ...\App\Models\Blog::whereNotNull('about')->pluck('about')->all());

        foreach (['series', 'service'] as $column) {
            array_push($texts, ...Sermon::whereNotNull($column)->distinct()->pluck($column)->all());
        }

        // What tests ask, and the answers to choose from.
        foreach (Work::whereNotNull('questions')->get() as $work) {
            foreach ($work->questions as $one) {
                array_push($texts, $one['q'], ...($one['options'] ?? []));
            }
        }

        foreach ($questions as $question) {
            array_push($texts, $question['label'], ...($question['options'] ?? []));
        }

        return array_values(array_unique(array_filter($texts, fn ($text) => filled($text))));
    }

    /**
     * Each string with its wording in one language, and whether that wording is missing,
     * or was made from older English.
     *
     * @return array<string, array{english: string, source: string, value: ?string, status: string}>
     */
    public function in(string $locale): array
    {
        $rows = Translation::where('locale', $locale)->get()->keyBy('key');
        $files = app('translation.loader')->files();
        // The wording shipped with the system is one flat file per language, framework messages included.
        $shipped = $files->load($locale, '*', '*');
        $groups = [];
        $strings = $this->all();

        foreach ($strings as $key => &$string) {
            $row = $rows->get($key);
            $value = $row?->value;

            $value ??= $shipped[$key] ?? null;

            if ($value === null) {
                [$namespace, $group, $item] = $this->parse($key);
                $lines = $groups["$namespace|$group"] ??= $files->load($locale, $group, $namespace);
                $value = $group === '*' ? ($lines[$key] ?? null) : Arr::get($lines, $item);
            }

            $string['value'] = is_string($value) ? $value : null;
            $string['status'] = match (true) {
                $locale === 'en' => 'done',
                $string['value'] === null => 'missing',
                $row?->source_hash !== null && $row->source_hash !== sha1($string['english']) => 'outdated',
                default => 'done',
            };
        }

        return $strings;
    }

    /** @return array{0: string, 1: string, 2: ?string} namespace, group, item */
    private function parse(string $key): array
    {
        if (preg_match('/^([\w-]+)::([\w\/-]+)\.(.+)$/', $key, $m)) {
            return [$m[1], $m[2], $m[3]];
        }

        if (preg_match('/^(auth|pagination|passwords|validation)\.(\S+)$/', $key, $m)) {
            return ['*', $m[1], $m[2]];
        }

        return ['*', '*', null];
    }

    /** @return array<string, string> key prefix => language folder */
    private function shipped(): array
    {
        $folders = ['' => base_path('vendor/laravel/framework/src/Illuminate/Translation/lang')];

        return $folders;
    }
}
