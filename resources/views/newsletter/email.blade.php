@php
    // The service reads these as its own codes.
    $safe = fn (?string $text): string => str_replace(['[[', '[#', '${', '<@'], ['[ [', '[ #', '$ {', '< @'], e((string) $text));
    $ad = $newsletter->ad && $newsletter->ad->image ? $newsletter->ad : null;
@endphp
<!doctype html>
<html>
<body style="margin:0;padding:0;background:#f4f4f4;font-family:Arial,Helvetica,sans-serif;color:#222">
[[trackingImage]]
<table role="presentation" width="100%" cellpadding="0" cellspacing="0"><tr><td align="center">
<table role="presentation" width="600" cellpadding="0" cellspacing="0" style="max-width:600px;width:100%;background:#fff">
<tr><td style="padding:24px">
    <h1 style="margin:0 0 16px;font-size:26px">{!! $safe(config('app.name')) !!}</h1>
    @if ($newsletter->intro)<p style="line-height:1.5">{!! nl2br($safe($newsletter->intro)) !!}</p>@endif
    @foreach ($posts as $post)
        @if ($post->image && $post->image->disk !== 'local')<p><a href="{{ \App\Support\SiteUrl::own(url('blog/'.$post->slug)) }}"><img src="{{ \App\Support\SiteUrl::own(url($post->image->url)) }}" alt="" width="552" style="max-width:100%;height:auto;border:0"></a></p>@endif
        <h2 style="margin:24px 0 4px;font-size:20px"><a href="{{ \App\Support\SiteUrl::own(url('blog/'.$post->slug)) }}" style="color:#222">{!! $safe($post->title) !!}</a></h2>
        @if ($post->byline)<p style="margin:0;color:#666;font-size:13px">{!! $safe(__('By :name', ['name' => $post->byline->name])) !!}</p>@endif
        @if ($post->excerpt)<p style="line-height:1.5">{!! $safe($post->excerpt) !!}</p>@endif
        <p><a href="{{ \App\Support\SiteUrl::own(url('blog/'.$post->slug)) }}">{{ __('Read more') }}</a></p>
        @if ($ad && $loop->first)
            <p style="text-align:center;font-size:12px;color:#666">{{ __('Advertisement') }}<br><a href="{{ \App\Support\SiteUrl::own(url('ad/'.$ad->id)) }}"><img src="{{ \App\Support\SiteUrl::own(url($ad->image->url)) }}" alt="{!! $safe($ad->name) !!}" style="max-width:100%;height:auto;border:0"></a></p>
        @endif
    @endforeach
</td></tr>
</table>
</td></tr></table>
</body>
</html>
