<?php
require_once __DIR__ . '/../lib/Depo.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

function json_cevap(array $veri, int $kod = 200): never
{
    http_response_code($kod);
    echo json_encode($veri, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

set_exception_handler(function (Throwable $e) {
    error_log('[tramvay] ' . $e);
    json_cevap(['hata' => 'Sunucu hatası'], 500);
});

$depo   = new Depo(Veritabani::baglan());
$simdi  = time();
$gunBasi = Depo::gunBasi($simdi);
$simdiSn = $simdi - $gunBasi;

/** Yön adı: gidilen son durak */
function yon_adi(array $yonDuraklari, int $yon): string
{
    $d = $yonDuraklari[$yon];
    return $d[count($d) - 1]['ad'] . ' yönü';
}
