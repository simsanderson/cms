{{-- Holds a video to what has been watched: going back is free, going forward only as far as they have been. --}}
<script>
(() => {
    const at = @json($at), save = @json($save), token = @json(csrf_token()), sent = {};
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
                }
            });
    }

    // Kept every so often, so leaving half way does not mean starting again.
    const keep = (source, seconds) => { if (Math.abs(seconds - (sent[source] ?? at[source] ?? 0)) >= 15) report(source, seconds, false); };

    const video = document.querySelector('video[data-watch]');
    if (video) {
        let far = at.file ?? 0;
        const back = () => { if (video.currentTime > far + 1) video.currentTime = far; };
        const resume = () => { if (far > 0 && far < video.duration - 5) video.currentTime = far; };
        video.readyState >= 1 ? resume() : video.addEventListener('loadedmetadata', resume, { once: true });
        video.addEventListener('seeking', back);
        video.addEventListener('timeupdate', () => {
            if (video.seeking) return;
            if (video.currentTime > far + 5) return back();
            far = Math.max(far, video.currentTime);
            keep('file', far);
        });
        video.addEventListener('pause', () => report('file', far, false));
        addEventListener('pagehide', () => report('file', far, false));
        video.addEventListener('ended', () => { far >= video.duration - 5 ? report('file', far, true) : back(); });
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
            player.on('seeked', (now) => { if (now.seconds > far + 1) back(); });
            player.on('timeupdate', (now) => {
                if (now.seconds > far + 5) return back();
                far = Math.max(far, now.seconds);
                keep('link', far);
            });
            player.on('pause', () => report('link', far, false));
            player.on('ended', () => player.getDuration().then((all) => { far >= all - 5 ? report('link', far, true) : back(); }));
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
                    if (now > could) return player.seekTo(far, true);
                    far = Math.max(far, now);
                    keep('link', far);
                }, 500);
            },
            onStateChange: (change) => {
                if (change.data === 2) report('link', far, false);
                if (change.data === 0) { far >= player.getDuration() - 5 ? report('link', far, true) : player.seekTo(far, true); }
            },
        } });
    };
    load('https://www.youtube.com/iframe_api');
})();
</script>
