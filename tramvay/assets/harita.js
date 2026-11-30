/* Tramvay Takip — harita ve geri sayım
 * Sunucudan 15 sn'de bir veri çekilir; araçlar arada her saniye iki durak arasında
 * doğrusal olarak ilerletilir, kalan süreler istemcide geri sayılır.
 */
(function () {
    'use strict';

    const YENILEME_MS = 15000;
    const durum = {
        hatlar: [],          // api/hatlar.php
        seciliHat: null,     // hat id
        yon: 0,
        veri: null,          // api/canli.php cevabı
        saatFarki: 0,        // sunucu - istemci (sn)
        saatDilimi: 'Europe/Istanbul',
        seciliArac: null,    // araç id
        aracIsaretleri: {},  // id -> L.marker
        hatCizgileri: {},    // hat id -> L.polyline
        durakIsaretleri: [],
    };

    const $ = (id) => document.getElementById(id);
    const kacis = (s) => String(s).replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
    const simdi = () => Date.now() / 1000 + durum.saatFarki;
    const saatYaz = (unix) => new Date(unix * 1000).toLocaleTimeString('tr-TR', { hour: '2-digit', minute: '2-digit', timeZone: durum.saatDilimi });

    function kalanYaz(unix) {
        const sn = Math.round(unix - simdi());
        if (sn <= 45) return '<b class="yaklasiyor">Yaklaşıyor</b>';
        return '<b>' + Math.ceil(sn / 60) + ' dk</b>';
    }
    function gecikmeYaz(sn) {
        if (Math.abs(sn) < 60) return '';
        const dk = Math.round(sn / 60);
        return ' <span class="gecikme">' + (dk > 0 ? '+' + dk + ' dk gecikme' : Math.abs(dk) + ' dk erken') + '</span>';
    }

    // ---------- Harita ----------
    const harita = L.map('harita', { zoomControl: true });
    L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', {
        maxZoom: 19,
        attribution: '&copy; OpenStreetMap katkıcıları',
    }).addTo(harita);

    function hatlariCiz() {
        const tumNoktalar = [];
        durum.hatlar.forEach((h) => {
            const noktalar = h.duraklar.map((d) => [d.enlem, d.boylam]);
            tumNoktalar.push(...noktalar);
            durum.hatCizgileri[h.id] = L.polyline(noktalar, { color: h.renk, weight: 5, opacity: 0.35 }).addTo(harita);
        });

        const eklenen = new Set();
        durum.hatlar.forEach((h) => h.duraklar.forEach((d) => {
            if (eklenen.has(d.id)) return;
            eklenen.add(d.id);
            const m = L.circleMarker([d.enlem, d.boylam], {
                radius: 6, color: '#333', weight: 2, fillColor: '#fff', fillOpacity: 1,
            }).addTo(harita).bindTooltip(kacis(d.ad));
            m.on('click', () => durakPopup(d.id, m));
            durum.durakIsaretleri.push(m);
        }));
        harita.fitBounds(tumNoktalar, { padding: [30, 30] });
    }

    async function durakPopup(durakId, isaret) {
        isaret.bindPopup('Yükleniyor…').openPopup();
        try {
            const v = await (await fetch('api/durak.php?id=' + durakId)).json();
            const satirlar = v.gelenler.length
                ? v.gelenler.map((g) => '<li><span><span class="rozet" style="background:' + kacis(g.renk) + '">' +
                    kacis(g.hat_kod) + '</span> ' + kacis(g.yon_ad) + '</span><span>' + kalanYaz(g.zaman) +
                    ' <small>(' + saatYaz(g.zaman) + ')</small></span></li>').join('')
                : '<li>Bugün başka sefer yok</li>';
            isaret.setPopupContent('<strong>' + kacis(v.durak.ad) + '</strong><ul>' + satirlar + '</ul>');
        } catch (e) {
            isaret.setPopupContent('Bilgi alınamadı');
        }
    }

    function aracIkonu(arac) {
        const secili = arac.id === durum.seciliArac ? ' secili' : '';
        return L.divIcon({
            className: '',
            html: '<div class="tramvay-ikon' + secili + '" style="--r:' + kacis(durum.veri.hat.renk) +
                ';width:34px;height:22px">' + kacis(durum.veri.hat.kod) + '</div>',
            iconSize: [34, 22],
            iconAnchor: [17, 11],
        });
    }

    function aracKonumu(a) {
        const sure = Math.max(1, a.seg_bit - a.seg_bas);
        const t = Math.min(1, Math.max(0, (simdi() - a.seg_bas) / sure));
        return [
            a.onceki.enlem + (a.sonraki.enlem - a.onceki.enlem) * t,
            a.onceki.boylam + (a.sonraki.boylam - a.onceki.boylam) * t,
        ];
    }

    function araclariCiz() {
        const kalan = new Set(Object.keys(durum.aracIsaretleri));
        durum.veri.araclar.forEach((a) => {
            kalan.delete(a.id);
            let m = durum.aracIsaretleri[a.id];
            if (!m) {
                m = L.marker(aracKonumu(a), { icon: aracIkonu(a), zIndexOffset: 1000 }).addTo(harita);
                m.on('click', () => aracSec(a.id));
                durum.aracIsaretleri[a.id] = m;
            }
            m.setIcon(aracIkonu(a));
            m.bindTooltip(kacis(a.yon_ad) + ' · ' + kacis(a.kalkis) + ' kalkışlı');
        });
        kalan.forEach((id) => { harita.removeLayer(durum.aracIsaretleri[id]); delete durum.aracIsaretleri[id]; });
    }

    function araclariIlerlet() {
        if (!durum.veri) return;
        durum.veri.araclar.forEach((a) => {
            const m = durum.aracIsaretleri[a.id];
            if (m) m.setLatLng(aracKonumu(a));
        });
    }

    // ---------- Panel ----------
    function hatSekmeleri() {
        $('hatlar').innerHTML = durum.hatlar.map((h) =>
            '<button type="button" data-hat="' + h.id + '" style="--renk:' + kacis(h.renk) + '" aria-pressed="' +
            (h.id === durum.seciliHat) + '">' + kacis(h.kod) + ' <small>' + kacis(h.ad) + '</small></button>'
        ).join('');
    }

    function yonSecici() {
        const y = durum.veri.yonler;
        $('yonler').innerHTML = [0, 1].map((i) =>
            '<button type="button" role="tab" data-yon="' + i + '" aria-selected="' + (i === durum.yon) + '">→ ' +
            kacis(y[i]) + '</button>').join('');
    }

    function durakListesi() {
        const v = durum.veri;
        const liste = durum.yon === 0 ? v.duraklar : v.duraklar.slice().reverse();
        const araclar = v.araclar.filter((a) => a.yon === durum.yon);
        $('durak-listesi').style.setProperty('--hat-renk', v.hat.renk);

        let html = '';
        liste.forEach((d, i) => {
            const varis = d.varislar[durum.yon] || [];
            let sure = '<small>Son durak</small>';
            if (varis.length) {
                const kalan = i === 0 ? kalanYaz(varis[0].zaman).replace('Yaklaşıyor', 'Kalkıyor') : kalanYaz(varis[0].zaman);
                sure = kalan + gecikmeYaz(varis[0].gecikme_sn) +
                    '<small>' + (i === 0 ? 'kalkış ' : '') + saatYaz(varis[0].zaman) +
                    (varis[1] ? ' · sonraki ' + saatYaz(varis[1].zaman) : '') + '</small>';
            }
            html += '<li class="durak" data-durak="' + d.id + '"><span class="durak-ad">' + kacis(d.ad) +
                '</span><span class="durak-sure">' + sure + '</span></li>';

            araclar.filter((a) => a.onceki.id === d.id).forEach((a) => {
                html += '<li class="arac-satiri" data-arac="' + kacis(a.id) + '" style="--hat-renk:' + kacis(v.hat.renk) +
                    '"><span class="ikon">' + kacis(v.hat.kod) + '</span>' + kacis(a.kalkis) + ' seferi → ' +
                    kacis(a.sonraki.ad) + ' (' + kalanYaz(a.seg_bit).replace(/<\/?b[^>]*>/g, '') + ')</li>';
            });
        });
        $('durak-listesi').innerHTML = html;
    }

    function aracDetay() {
        const kutu = $('secili-arac');
        const a = durum.veri && durum.veri.araclar.find((x) => x.id === durum.seciliArac);
        if (!a) { kutu.hidden = true; return; }

        const adlar = Object.fromEntries(durum.veri.duraklar.map((d) => [d.id, d.ad]));
        const ilk = a.cizelge[0], son = a.cizelge[a.cizelge.length - 1];
        const satirlar = a.cizelge.map((c) => {
            const gecti = c.tahmin <= simdi();
            const sinif = gecti ? 'gecti' : (c.durak_id === a.sonraki.id ? 'sonraki' : '');
            return '<tr class="' + sinif + '"><td>' + kacis(adlar[c.durak_id]) + '</td><td>' + saatYaz(c.plan) +
                '</td><td>' + (gecti ? '✓' : saatYaz(c.tahmin)) + '</td><td>' + (gecti ? '' : kalanYaz(c.tahmin)) + '</td></tr>';
        }).join('');

        kutu.hidden = false;
        kutu.innerHTML = '<button class="kapat" type="button" data-kapat aria-label="Kapat">×</button>' +
            '<h2>' + kacis(durum.veri.hat.kod) + ' · ' + kacis(a.yon_ad) + '</h2>' +
            '<div>' + saatYaz(ilk.plan) + ' kalkış → ' + saatYaz(son.tahmin) + ' varış (' +
            Math.round((son.tahmin - ilk.tahmin) / 60) + ' dk yolculuk)' + gecikmeYaz(a.gecikme_sn) + '</div>' +
            '<table><thead><tr><th>Durak</th><th>Plan</th><th>Tahmin</th><th>Kalan</th></tr></thead><tbody>' +
            satirlar + '</tbody></table>';
    }

    function aracSec(id) {
        durum.seciliArac = id;
        const a = durum.veri.araclar.find((x) => x.id === id);
        if (a && a.yon !== durum.yon) { durum.yon = a.yon; yonSecici(); }
        araclariCiz();
        panelGuncelle();
        const m = durum.aracIsaretleri[id];
        if (m) harita.panTo(m.getLatLng());
    }

    function panelGuncelle() {
        if (!durum.veri) return;
        durakListesi();
        aracDetay();
    }

    // ---------- Veri ----------
    async function hatYukle() {
        try {
            const yanit = await fetch('api/canli.php?hat=' + durum.seciliHat);
            const v = await yanit.json();
            if (!yanit.ok) throw new Error(v.hata || yanit.status);
            durum.saatFarki = v.sunucu_zamani - Date.now() / 1000;
            durum.veri = v;
            Object.entries(durum.hatCizgileri).forEach(([id, c]) =>
                c.setStyle({ opacity: Number(id) === v.hat.id ? 0.9 : 0.25 }));
            yonSecici();
            araclariCiz();
            panelGuncelle();
        } catch (e) {
            $('durak-listesi').innerHTML = '<li class="not">Veri alınamadı: ' + kacis(e.message) + '</li>';
        }
    }

    function hatSec(id) {
        if (id === durum.seciliHat) return;
        durum.seciliHat = id;
        durum.seciliArac = null;
        Object.values(durum.aracIsaretleri).forEach((m) => harita.removeLayer(m));
        durum.aracIsaretleri = {};
        hatSekmeleri();
        hatYukle();
    }

    // ---------- Olaylar ----------
    $('hatlar').addEventListener('click', (e) => {
        const b = e.target.closest('[data-hat]');
        if (b) hatSec(Number(b.dataset.hat));
    });
    $('yonler').addEventListener('click', (e) => {
        const b = e.target.closest('[data-yon]');
        if (!b) return;
        durum.yon = Number(b.dataset.yon);
        yonSecici();
        panelGuncelle();
    });
    $('durak-listesi').addEventListener('click', (e) => {
        const arac = e.target.closest('[data-arac]');
        if (arac) return aracSec(arac.dataset.arac);
        const durak = e.target.closest('[data-durak]');
        if (!durak) return;
        const d = durum.veri.duraklar.find((x) => x.id === Number(durak.dataset.durak));
        const m = durum.durakIsaretleri.find((x) => {
            const p = x.getLatLng();
            return p.lat === d.enlem && p.lng === d.boylam;
        });
        if (m) { harita.setView(m.getLatLng(), Math.max(harita.getZoom(), 15)); durakPopup(d.id, m); }
    });
    $('secili-arac').addEventListener('click', (e) => {
        if (e.target.closest('[data-kapat]')) { durum.seciliArac = null; araclariCiz(); aracDetay(); }
    });

    setInterval(() => {
        $('saat').textContent = new Date(simdi() * 1000).toLocaleTimeString('tr-TR', { timeZone: durum.saatDilimi });
        araclariIlerlet();
        panelGuncelle();
    }, 1000);
    setInterval(() => { if (durum.seciliHat) hatYukle(); }, YENILEME_MS);

    (async function baslat() {
        const v = await (await fetch('api/hatlar.php')).json();
        durum.hatlar = v.hatlar;
        durum.saatDilimi = v.saat_dilimi || durum.saatDilimi;
        hatlariCiz();
        if (durum.hatlar.length) hatSec(durum.hatlar[0].id);
    })();
})();
