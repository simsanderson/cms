@php([$accent, $onAccent] = [\App\Services\Theme::color('accent'), \App\Services\Theme::color('on-accent')])
/* One plain card with nothing behind it, so there is no page colour to be repainted. Inlined into each email. */
body { margin: 0; padding: 0; width: 100%; font-family: -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, Helvetica, Arial, sans-serif; -webkit-text-size-adjust: none; }
.wrapper { width: 100%; padding: 16px 12px; }
.card { max-width: 480px; margin: 0 auto; background-color: #ffffff; border: 1px solid #e4e4e7; border-top: 4px solid {{ $accent }}; border-radius: 10px; text-align: left; }
.content-cell { padding: 24px; }
.header { margin: 0 0 18px; }
.brand { color: {{ $accent }}; font-size: 14px; font-weight: bold; text-decoration: none; }
h1 { margin: 0 0 10px; color: #18181b; font-size: 20px; line-height: 1.3; }
p { margin: 0 0 14px; color: #3f3f46; font-size: 16px; line-height: 1.55; }
a { color: {{ $accent }}; }
.action { margin: 8px 0 4px; }
.button-cell { border-radius: 8px; background-color: {{ $accent }}; }
.button { display: inline-block; padding: 12px 28px; color: {{ $onAccent }}; font-size: 16px; font-weight: bold; text-decoration: none; }
.subcopy { margin-top: 22px; border-top: 1px solid #e4e4e7; }
.subcopy p { margin: 14px 0 0; color: #71717a; font-size: 13px; line-height: 1.5; word-break: break-word; }
.footer { max-width: 480px; margin: 0 auto; }
.footer p { margin: 14px 0 0; color: #71717a; font-size: 13px; }
.footer a { color: #71717a; text-decoration: none; }
.break-all { word-break: break-all; }
.table table { width: 100%; margin: 20px 0; border-collapse: collapse; }
.table th, .table td { padding: 8px 0; text-align: left; border-bottom: 1px solid #e4e4e7; }
.panel { margin: 16px 0; border-left: 4px solid {{ $accent }}; }
.panel-content { padding: 12px 16px; }
