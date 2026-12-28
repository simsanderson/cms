<?php

namespace App\Http\Controllers;

use App\Models\Sermon;
use App\Support\Bible;
use App\Support\Search;
use App\Support\SermonSection;
use App\Support\VideoLink;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

/** Sermons on the site: a list to filter, and one to hear, watch or read. */
class SermonController extends Controller
{
    /** What can be chosen by name; book and year are worked out. */
    private const NAMED = ['speaker', 'series', 'service'];

    public function index(Request $request)
    {
        // A renamed section keeps old links working.
        if ($request->segment(1) !== SermonSection::path()) {
            return redirect()->to(SermonSection::url().($request->getQueryString() ? '?'.$request->getQueryString() : ''));
        }

        $chosen = collect(['search', 'book', 'year', ...self::NAMED])
            ->mapWithKeys(fn (string $name) => [$name => is_string($value = $request->query($name)) ? trim($value) : ''])->all();

        // A field the site does without filters nothing.
        foreach (['service' => 'service', 'passage' => 'book'] as $field => $filter) {
            if (! SermonSection::shows($field)) {
                $chosen[$filter] = '';
            }
        }

        $sermons = $this->shown()->with('image')
            ->when($chosen['search'] !== '', fn ($query) => $query->where(fn ($query) => Search::orContains($query, 'search_text', Str::lower(Str::ascii($chosen['search'])))))
            ->when($chosen['book'] !== '', fn ($query) => $query->where('book', (int) $chosen['book']))
            ->when(ctype_digit($chosen['year']), fn ($query) => $query->whereYear('preached_on', (int) $chosen['year']))
            ->tap(function ($query) use ($chosen) {
                foreach (self::NAMED as $name) {
                    $query->when($chosen[$name] !== '', fn ($query) => $query->where($name, $chosen[$name]));
                }
            })
            ->latest('preached_on')->latest('id')->paginate(20)->withQueryString();

        // Only what has a sermon to show is offered.
        $known = fn (string $column) => $this->shown()->whereNotNull($column)->distinct()->orderBy($column)->pluck($column);

        return view('sermons.index', [
            'sermons' => $sermons, 'chosen' => $chosen,
            'books' => SermonSection::shows('passage') ? array_intersect_key(Bible::books(), $known('book')->flip()->all()) : [],
            'years' => $known('preached_on')->map(fn ($date) => (int) substr((string) $date, 0, 4))->unique()->sortDesc()->values(),
            'named' => collect(self::NAMED)->mapWithKeys(fn (string $name) => [$name => $name === 'service' && ! SermonSection::shows('service') ? collect() : $known($name)]),
        ]);
    }

    /** The same page at the address the site chose. */
    public function under(Request $request, string $section, string $slug)
    {
        abort_unless($section === SermonSection::path(), 404);

        return $this->show($request, $slug);
    }

    public function show(Request $request, string $slug)
    {
        if ($request->segment(1) !== SermonSection::path()) {
            return redirect()->to(SermonSection::url('/'.rawurlencode($slug)));
        }

        $sermon = $this->shown()->with(['image', 'audio', 'video', 'pdf'])->where('slug', $slug)->firstOrFail();

        return view('sermons.show', ['sermon' => $sermon, 'embed' => VideoLink::embed($sermon->video_url)]);
    }

    private function shown()
    {
        return Sermon::query()->when(! auth()->user()?->role->editsContent(), fn ($query) => $query->where('published', true));
    }
}
