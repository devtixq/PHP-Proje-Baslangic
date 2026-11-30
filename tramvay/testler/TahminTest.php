<?php
/** Çalıştır: php tramvay/testler/TahminTest.php */
require_once __DIR__ . '/../lib/Tahmin.php';

$hata = 0;
function esit($beklenen, $gercek, string $ad): void
{
    global $hata;
    if ($beklenen === $gercek) {
        echo "✓ $ad\n";
    } else {
        $hata++;
        echo "✗ $ad\n  beklenen: " . var_export($beklenen, true) . "\n  gelen:    " . var_export($gercek, true) . "\n";
    }
}

$duraklar = [
    ['durak_id' => 1, 'ad' => 'A', 'enlem' => 0.0, 'boylam' => 0.0, 'sure_sn' => 0],
    ['durak_id' => 2, 'ad' => 'B', 'enlem' => 0.0, 'boylam' => 1.0, 'sure_sn' => 120],
    ['durak_id' => 3, 'ad' => 'C', 'enlem' => 0.0, 'boylam' => 2.0, 'sure_sn' => 300],
];
$ileri = Tahmin::yonDuraklari($duraklar, 0);
$geri  = Tahmin::yonDuraklari($duraklar, 1);
esit([0, 120, 420], array_column($ileri, 'ofset'), 'ileri yön ofsetleri');
esit([3, 2, 1], array_column($geri, 'durak_id'), 'geri yön durak sırası');
esit([0, 300, 420], array_column($geri, 'ofset'), 'geri yön ofsetleri (segmentler ters)');

esit(8 * 3600 + 5 * 60, Tahmin::saatSn('08:05'), 'saatSn');
esit('08:05', Tahmin::snSaat(29100), 'snSaat');

$planlar = [['yon' => 0, 'baslangic' => '08:00', 'bitis' => '08:30', 'aralik_dk' => 10]];
$kalkislar = Tahmin::kalkislar($planlar, 0);
esit([28800, 29400, 30000, 30600], $kalkislar, 'kalkış listesi');
esit([], Tahmin::kalkislar($planlar, 1), 'diğer yönde kalkış yok');

$yd = [0 => $ileri, 1 => $geri];
$k = [0 => $kalkislar, 1 => []];

// 08:01:00 -> 08:00 seferi A-B arasında, 60 sn geçmiş
$a = Tahmin::aktifAraclar($yd, $k, [], 28800 + 60);
esit(1, count($a), 'tek aktif araç');
esit([0, 1, 28800, 28920], [$a[0]['onceki'], $a[0]['sonraki'], $a[0]['seg_bas_sn'], $a[0]['seg_bit_sn']], 'araç A-B segmentinde');

// 08:03 -> B-C arasında
$a = Tahmin::aktifAraclar($yd, $k, [], 28800 + 180);
esit([1, 2], [$a[0]['onceki'], $a[0]['sonraki']], 'araç B-C segmentinde');

// C durağına 08:01'de sıradaki varış: 08:07 (kalkış 08:00 + 420 sn)
$v = Tahmin::siradakiVarislar($ileri, 2, $kalkislar, [], 0, 28800 + 60, 2);
esit([28800 + 420, 29400 + 420], array_column($v, 'varis_sn'), 'C durağına sıradaki varışlar');

// Gecikme: 08:00 seferi B'ye 08:04:00'te vardı (plan 08:02) -> +120 sn
$g = Tahmin::gecikmeler([['yon' => 0, 'kalkis_sn' => 28800, 'durak_id' => 2, 'zaman_sn' => 28800 + 240]], $yd);
esit(['0:28800' => 120], $g, 'gecikme hesabı');
$v = Tahmin::siradakiVarislar($ileri, 2, $kalkislar, $g, 0, 28800 + 60, 1);
esit(28800 + 420 + 120, $v[0]['varis_sn'], 'gecikme sonraki durak tahminine yansır');

// Gecikmeli araç 08:07'de hâlâ yolda (planlı olsa varmış olurdu)
esit(1, count(Tahmin::aktifAraclar($yd, $k, $g, 28800 + 430)), 'gecikmeli araç hâlâ yolda');

$c = Tahmin::seferCizelgesi($ileri, 28800, 120);
esit([28800, 28920, 29220], array_column($c, 'plan_sn'), 'sefer çizelgesi plan');
esit([28920, 29040, 29340], array_column($c, 'tahmin_sn'), 'sefer çizelgesi tahmin');

echo $hata ? "\n$hata test başarısız\n" : "\nTüm testler geçti\n";
exit($hata ? 1 : 0);
