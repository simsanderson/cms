{{-- Keeps where someone is in a video. In a lesson it also holds them to what has been watched: going back is free,
     going forward only as far as they have been. The library passes $hold false, and nothing is held. --}}
<script>
(() => {
    const at = @json($at), save = @json($save), token = @json(csrf_token()), sent = {}, hold = @json($hold ?? true);
    const finish = document.getElementById('finish');

    function report(source, seconds, ended) {
        if (!save) return;
        sent[source] = seconds;
        fetch(save, { method: 'POST', keepalive: true, headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': token }, body: JSON.stringify({ source, seconds: Math.floor(seconds), ended }) })
            .then((answer) => answer.ok ? answer.json() : null)
            .then((answer) => {
                if (answer && answer.watched && finish) {
                    finish.disabled = false;
                    document.getElementById('watch-first')?.remove();
                    document.getElementById('video-watched')?.removeAttribute('hidden');
                }
            });
    }

    // Kept every so often, so leaving half way does not mean starting again.
    const keep = (source, seconds) => { if (Math.abs(seconds - (sent[source] ?? at[source] ?? 0)) >= 15) report(source, seconds, false); };

    const video = document.querySelector('video[data-watch]');
    if (video) {
        let far = at.file ?? 0;
        const back = () => { if (hold && video.currentTime > far + 1) video.currentTime = far; };
        const resume = () => { if (far > 0 && far < video.duration - 5) video.currentTime = far; };
        video.readyState >= 1 ? resume() : video.addEventListener('loadedmetadata', resume, { once: true });
        video.addEventListener('seeking', back);
        video.addEventListener('timeupdate', () => {
            if (video.seeking) return;
            if (hold && video.currentTime > far + 5) return back();
            far = hold ? Math.max(far, video.currentTime) : video.currentTime;
            keep('file', far);
        });
        video.addEventListener('pause', () => report('file', far, false));
        addEventListener('pagehide', () => report('file', far, false));
        video.addEventListener('ended', () => { ! hold || far >= video.duration - 5 ? report('file', far, true) : back(); });
    }

    const frame = document.querySelector('iframe[data-watch]');
    if (!frame) return;
    let far = at.link ?? 0;
    addEventListener('pagehide', () => { if (far > 0) report('link', far, false); });
    const load = (src, ready) => { const script = document.createElement('script'); script.src = src; script.onload = ready; document.head.append(script); };

    if (frame.src.includes('vimeo.com')) {
        load('https://player.vimeo.com/api/player.js', () => {
            const player = new Vimeo.Player(frame);
            const back = () => player.setCurrentTime(far);
            if (far > 0) back();
            player.on('seeked', (now) => { if (hold && now.seconds > far + 1) back(); });
            player.on('timeupdate', (now) => {
                if (hold && now.seconds > far + 5) return back();
                far = hold ? Math.max(far, now.seconds) : now.seconds;
                keep('link', far);
            });
            player.on('pause', () => report('link', far, false));
            player.on('ended', () => player.getDuration().then((all) => { ! hold || far >= all - 5 ? report('link', far, true) : back(); }));
        });

        return;
    }

    window.onYouTubeIframeAPIReady = () => {
        let last = Date.now();
        const player = new YT.Player(frame, { events: {
            onReady: () => {
                if (far > 0) { player.seekTo(far, true); player.pauseVideo(); }
                setInterval(() => {
                    const now = player.getCurrentTime(), playing = player.getPlayerState() === 1;
                    // As far as it could have played since the last look, and no further.
                    const could = far + (playing ? (Date.now() - last) / 1000 * player.getPlaybackRate() : 0) + 3;
                    last = Date.now();
                    if (hold && now > could) return player.seekTo(far, true);
                    far = hold ? Math.max(far, now) : (now || far);
                    keep('link', far);
                }, 500);
            },
            onStateChange: (change) => {
                if (change.data === 2) report('link', far, false);
                if (change.data === 0) { ! hold || far >= player.getDuration() - 5 ? report('link', far, true) : player.seekTo(far, true); }
            },
        } });
    };
    load('https://www.youtube.com/iframe_api');
})();
</script>
