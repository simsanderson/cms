{{-- The theme's colours, fonts and sizes as CSS variables. Every value is checked before it is printed. --}}
<style>{!! \App\Services\Theme::css(\App\Services\Theme::current($design ?? null)) !!}</style>
