<?php
/**
 * POST api/bildirim.php — araç/sürücü uygulaması "şu durağa vardım" der.
 * Gövde (form veya JSON):
 *   anahtar   : config.php'deki bildirim_anahtari
 *   hat_id    : 1
 *   yon       : 0 | 1
 *   kalkis    : "08:24"  (seferin ilk duraktan kalkış saati)
 *   durak_id  : 5
 *   zaman     : (isteğe bağlı) unix saniye, verilmezse şimdi
 * Plan ile gerçek varış arasındaki fark, o seferin sonraki duraklarına gecikme olarak yansır.
 */
require __DIR__ . '/_ortak.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    json_cevap(['hata' => 'POST kullanın'], 405);
}
$g = $_POST ?: (json_decode(file_get_contents('php://input'), true) ?: []);

if (!hash_equals(Veritabani::ayarlar()['bildirim_anahtari'], (string) ($g['anahtar'] ?? ''))) {
    json_cevap(['hata' => 'Yetkisiz'], 401);
}
$hatId  = (int) ($g['hat_id'] ?? 0);
$yon    = (int) ($g['yon'] ?? -1);
$durakId = (int) ($g['durak_id'] ?? 0);
$kalkis = (string) ($g['kalkis'] ?? '');
$zaman  = isset($g['zaman']) ? (int) $g['zaman'] : $simdi;

if (!$depo->hat($hatId) || !in_array($yon, [0, 1], true) || !preg_match('/^\d{2}:\d{2}$/', $kalkis)
    || !in_array($durakId, array_column($depo->hatDuraklari($hatId), 'durak_id'), true)) {
    json_cevap(['hata' => 'Geçersiz hat, yön, kalkış veya durak'], 422);
}
if (abs($zaman - $simdi) > 6 * 3600) {
    json_cevap(['hata' => 'Zaman geçersiz'], 422);
}
$kalkisSn = Tahmin::saatSn($kalkis);
if (!in_array($kalkisSn, Tahmin::kalkislar($depo->planlar($hatId), $yon), true)) {
    json_cevap(['hata' => 'Bu yönde böyle bir kalkış yok'], 422);
}

$depo->bildirimEkle($hatId, $yon, $kalkisSn, $durakId, $zaman);
$gecikme = $depo->hatVerisi($hatId, $gunBasi)['gecikmeler']["$yon:$kalkisSn"] ?? 0;
json_cevap(['tamam' => true, 'gecikme_sn' => $gecikme]);
