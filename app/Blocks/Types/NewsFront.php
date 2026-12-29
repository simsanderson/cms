<?php

namespace App\Blocks\Types;

use App\Blocks\Block;
use App\Models\Post;
use App\Models\Section;

/** A paper's front page: the newest story large, then a column for each section. */
class NewsFront extends Block
{
    public function key(): string
    {
        return 'news-front';
    }

    public function label(): string
    {
        return __('News front page');
    }

    public function group(): string
    {
        return __('From your site');
    }

    public function fields(): array
    {
        return [$this->choice('count', __('Stories in each section'), ['3' => '3', '4' => '4', '6' => '6'])];
    }

    public function isEmpty(array $props): bool
    {
        return false;
    }

    public function data(array $props): array
    {
        $user = auth()->user();
        $newest = fn () => Post::for($user)->with(['image', 'byline', 'section'])->latest('published_at')->latest('id');
        $lead = $newest()->first();
        $count = min(6, max(1, (int) ($props['count'] ?? 3)));

        return [
            'lead' => $lead,
            'sections' => Section::orderBy('position')->orderBy('name')->get()
                ->map(fn (Section $section) => (object) ['section' => $section, 'posts' => $newest()->where('section_id', $section->id)->whereKeyNot($lead?->id ?? 0)->limit($count)->get()])
                ->filter(fn (object $one) => $one->posts->isNotEmpty()),
            // With no sections yet, the newest after the lead.
            'rest' => $newest()->whereKeyNot($lead?->id ?? 0)->limit($count * 2)->get(),
        ];
    }
}
