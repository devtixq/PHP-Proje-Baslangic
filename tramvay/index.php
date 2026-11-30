<!doctype html>
<html lang="tr">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Tramvay Takip</title>
    <link rel="stylesheet" href="assets/leaflet/leaflet.css">
    <link rel="stylesheet" href="assets/stil.css">
</head>
<body>
<div class="uygulama">
    <aside class="panel">
        <header class="panel-baslik">
            <h1>Tramvay Takip</h1>
            <span id="saat" class="saat">--:--:--</span>
        </header>

        <nav id="hatlar" class="hat-sekmeleri" aria-label="Hatlar"></nav>
        <div id="yonler" class="yon-secici" role="tablist"></div>

        <section id="secili-arac" class="arac-detay" hidden></section>

        <ol id="durak-listesi" class="durak-listesi"></ol>
        <p class="not">Süreler sefer planı ve araçlardan gelen varış bildirimlerine göre tahmindir.</p>
    </aside>
    <main id="harita" class="harita" aria-label="Harita"></main>
</div>

<script src="assets/leaflet/leaflet.js"></script>
<script src="assets/harita.js"></script>
</body>
</html>
