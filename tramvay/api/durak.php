<?php
/** GET api/durak.php?id=5 — durağa uğrayan tüm hatlardan sıradaki tramvaylar */
require __DIR__ . '/_ortak.php';

$durak = $depo->durak((int) ($_GET['id'] ?? 0));
if (!$durak) {
    json_cevap(['hata' => 'Durak bulunamadı'], 404);
}

$gelenler = [];
foreach ($depo->duragaUgrayanHatlar((int) $durak['id']) as $hatId) {
    $hat = $depo->hat($hatId);
    $v   = $depo->hatVerisi($hatId, $gunBasi);
    $yd  = $v['yonDuraklari'];
    foreach ([0, 1] as $yon) {
        $idx = array_search((int) $durak['id'], array_column($yd[$yon], 'durak_id'), true);
        if ($idx === false || $idx === count($yd[$yon]) - 1) {
            continue;
        }
        foreach (Tahmin::siradakiVarislar($yd[$yon], $idx, $v['kalkislar'][$yon], $v['gecikmeler'], $yon, $simdiSn) as $x) {
            $gelenler[] = [
                'hat_kod'    => $hat['kod'],
                'renk'       => $hat['renk'],
                'yon_ad'     => yon_adi($yd, $yon),
                'zaman'      => $gunBasi + $x['varis_sn'],
                'gecikme_sn' => $x['gecikme_sn'],
            ];
        }
    }
}
usort($gelenler, fn ($a, $b) => $a['zaman'] <=> $b['zaman']);

json_cevap([
    'sunucu_zamani' => $simdi,
    'durak'    => ['id' => (int) $durak['id'], 'ad' => $durak['ad']],
    'gelenler' => array_slice($gelenler, 0, 8),
]);
