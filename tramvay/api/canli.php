<?php
/**
 * GET api/canli.php?hat=1
 * Hattaki yoldaki araçlar (iki durak arası konum) ve her durağa sıradaki varışlar.
 * Tüm zamanlar unix saniye; istemci geri sayımı kendisi yapar.
 */
require __DIR__ . '/_ortak.php';

$hat = $depo->hat((int) ($_GET['hat'] ?? 0));
if (!$hat) {
    json_cevap(['hata' => 'Hat bulunamadı'], 404);
}
$v  = $depo->hatVerisi((int) $hat['id'], $gunBasi);
$yd = $v['yonDuraklari'];
$unix = fn (int $sn) => $gunBasi + $sn;
$durakOzet = fn (array $d) => ['id' => $d['durak_id'], 'ad' => $d['ad'], 'enlem' => $d['enlem'], 'boylam' => $d['boylam']];

$yonler = [0 => yon_adi($yd, 0), 1 => yon_adi($yd, 1)];

// Yoldaki araçlar
$araclar = [];
foreach (Tahmin::aktifAraclar($yd, $v['kalkislar'], $v['gecikmeler'], $simdiSn) as $a) {
    $d = $yd[$a['yon']];
    $araclar[] = [
        'id'         => $hat['kod'] . '-' . $a['yon'] . '-' . Tahmin::snSaat($a['kalkis_sn']),
        'yon'        => $a['yon'],
        'yon_ad'     => $yonler[$a['yon']],
        'kalkis'     => Tahmin::snSaat($a['kalkis_sn']),
        'gecikme_sn' => $a['gecikme_sn'],
        'onceki'     => $durakOzet($d[$a['onceki']]),
        'sonraki'    => $durakOzet($d[$a['sonraki']]),
        'seg_bas'    => $unix($a['seg_bas_sn']),
        'seg_bit'    => $unix($a['seg_bit_sn']),
        // Kalktığı saatten son durağa varacağı saate kadar tüm çizelge
        'cizelge'    => array_map(fn ($c) => [
            'durak_id' => $c['durak_id'],
            'plan'     => $unix($c['plan_sn']),
            'tahmin'   => $unix($c['tahmin_sn']),
        ], Tahmin::seferCizelgesi($d, $a['kalkis_sn'], $a['gecikme_sn'])),
    ];
}

// Her durağa iki yönde sıradaki varışlar
$duraklar = [];
foreach ($v['duraklar'] as $d) {
    $varislar = [];
    foreach ([0, 1] as $yon) {
        $idx = array_search($d['durak_id'], array_column($yd[$yon], 'durak_id'), true);
        // Son durak o yön için "varış" değil, atla (ilk durakta ise kalkış saatidir)
        if ($idx === count($yd[$yon]) - 1) {
            $varislar[$yon] = [];
            continue;
        }
        $varislar[$yon] = array_map(fn ($x) => [
            'zaman'      => $unix($x['varis_sn']),
            'kalkis'     => Tahmin::snSaat($x['kalkis_sn']),
            'gecikme_sn' => $x['gecikme_sn'],
        ], Tahmin::siradakiVarislar($yd[$yon], $idx, $v['kalkislar'][$yon], $v['gecikmeler'], $yon, $simdiSn));
    }
    $duraklar[] = $durakOzet($d) + ['sira' => $d['sira'], 'varislar' => $varislar];
}

json_cevap([
    'sunucu_zamani' => $simdi,
    'hat'      => ['id' => (int) $hat['id'], 'kod' => $hat['kod'], 'ad' => $hat['ad'], 'renk' => $hat['renk']],
    'yonler'   => $yonler,
    'duraklar' => $duraklar,
    'araclar'  => $araclar,
]);
