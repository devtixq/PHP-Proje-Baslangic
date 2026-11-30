<?php
/** GET api/hatlar.php — tüm hatlar ve durakları (haritada hatları çizmek için) */
require __DIR__ . '/_ortak.php';

$sonuc = [];
foreach ($depo->hatlar() as $h) {
    $h['id'] = (int) $h['id'];
    $h['duraklar'] = array_map(fn ($d) => [
        'id' => $d['durak_id'], 'ad' => $d['ad'], 'enlem' => $d['enlem'], 'boylam' => $d['boylam'], 'sira' => $d['sira'],
    ], $depo->hatDuraklari($h['id']));
    $sonuc[] = $h;
}
json_cevap(['saat_dilimi' => date_default_timezone_get(), 'hatlar' => $sonuc]);
