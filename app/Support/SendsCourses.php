<?php

namespace App\Support;

use App\Models\Course;
use App\Models\Program;
use App\Services\CourseSharing;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;

/** "Send to sites" on the course and program lists. */
trait SendsCourses
{
    /** @return ?array<string, mixed> */
    private function sendAction(Model $one, string $path): ?array
    {
        $sites = auth()->user()->can('sites') ? auth()->user()->reachableSites()->orderBy('name')->pluck('name', 'id')->all() : [];

        return $sites ? Act::form(__('Send to sites'), "$path/{$one->id}/send", [
            Field::make('about', __('What happens'), 'note', help: __('A new copy arrives as a draft for that site to publish. Sending again brings its words, lessons and files up to date, and leaves its price and students alone.')),
            Field::make('sites', __('Sites'), 'multiselect', $sites),
        ], ['sites' => []], submit: __('Send')) : null;
    }

    private function sendToSites(Request $request, Course|Program $what, CourseSharing $sharing)
    {
        $data = $request->validate(['sites' => ['required', 'array'], 'sites.*' => ['integer']]);
        $sent = $refused = $unpriced = [];
        set_time_limit(900);

        foreach ($request->user()->reachableSites()->whereKey($data['sites'])->get() as $site) {
            $status = $sharing->send($site, $what);

            if ($status >= 200 && $status < 300 && $status !== CourseSharing::PARTLY) {
                $sent[] = $site->name;
                $status === CourseSharing::UNPRICED && $unpriced[] = $site->name;

                continue;
            }

            $refused[] = $site->name.': '.match ($status) {
                CourseSharing::PARTLY => __('a file or picture did not arrive; send it again'),
                403 => __('it has to allow this one to send pages and posts (Connected Sites, Edit there)'),
                0 => __('it did not answer'),
                default => __('it answered with error :code', ['code' => $status]),
            };
        }

        if ($refused) {
            Notice::error(__('Not sent'), implode('; ', $refused));
        }

        if ($unpriced) {
            Notice::stay(__('No price was set'), __(':names uses other money. Set the price there before publishing.', ['names' => implode(', ', $unpriced)]));
        }

        if ($sent) {
            Notice::success(__('Sent to :names', ['names' => implode(', ', $sent)]));
        }

        return back();
    }
}
