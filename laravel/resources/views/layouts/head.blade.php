<script>window.APP_BASE = @json(request()->getBasePath());</script>
<script src="@v('assets/csrf.js')"></script>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<meta name="theme-color" content="#10638b">
<meta name="mobile-web-app-capable" content="yes">
<meta name="apple-mobile-web-app-capable" content="yes">
<link rel="manifest" href="{{ request()->getBasePath() }}/manifest.webmanifest">
<link rel="apple-touch-icon" href="{{ request()->getBasePath() }}/icons/icon-192.png">
