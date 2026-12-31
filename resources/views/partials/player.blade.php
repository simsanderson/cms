{{-- The sound player in the site's own colours. Without the script the browser's own one stays. --}}
@once
    <style>
        .player { display: flex; align-items: center; gap: var(--space-3); padding: var(--space-2) var(--space-3); border: 1px solid var(--color-line); border-radius: var(--corner-small); background: var(--color-tint); color: var(--color-text); }
        .player button { flex: none; display: grid; place-items: center; width: 2.5rem; height: 2.5rem; padding: 0; border: 0; border-radius: 50%; background: var(--color-accent); color: var(--color-on-accent); cursor: pointer; }
        .player button svg { width: 1rem; height: 1rem; fill: currentColor; }
        .player input { flex: 1; min-width: 0; margin: 0; accent-color: var(--color-accent); }
        .player .time { flex: none; font-size: var(--text-tiny); font-variant-numeric: tabular-nums; }
    </style>
    <script>
        addEventListener('DOMContentLoaded', () => document.querySelectorAll('audio[data-player]').forEach((sound) => {
            const words = @json(['play' => __('Play'), 'pause' => __('Pause'), 'place' => __('Place in the recording')]);
            const icon = (path) => `<svg viewBox="0 0 16 16" aria-hidden="true"><path d="${path}"/></svg>`;
            const clock = (seconds) => Number.isFinite(seconds) ? `${Math.floor(seconds / 60)}:${String(Math.floor(seconds % 60)).padStart(2, '0')}` : '0:00';
            const box = document.createElement('div');
            box.className = 'player';
            box.innerHTML = '<button type="button"></button><input type="range" min="0" max="1000" value="0"><span class="time"></span>';
            const [button, bar, time] = box.children;
            bar.setAttribute('aria-label', words.place);
            const show = () => {
                button.innerHTML = icon(sound.paused ? 'M4 2l10 6-10 6z' : 'M3 2h4v12H3zM9 2h4v12H9z');
                button.setAttribute('aria-label', sound.paused ? words.play : words.pause);
                bar.value = sound.duration ? Math.round(sound.currentTime / sound.duration * 1000) : 0;
                time.textContent = clock(sound.currentTime) + (Number.isFinite(sound.duration) ? ' / ' + clock(sound.duration) : '');
            };
            button.addEventListener('click', () => {
                if (!sound.paused) return sound.pause();
                // One recording at a time.
                document.querySelectorAll('audio').forEach((other) => other.pause());
                sound.play();
            });
            bar.addEventListener('input', () => { if (sound.duration) sound.currentTime = bar.value / 1000 * sound.duration; });
            ['play', 'pause', 'ended', 'timeupdate', 'durationchange'].forEach((type) => sound.addEventListener(type, show));
            sound.controls = false;
            sound.after(box);
            show();
        }));
    </script>
@endonce
