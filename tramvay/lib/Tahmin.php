<?php
/**
 * Tramvay konum ve varış süresi hesabı (saf fonksiyonlar, veritabanından bağımsız).
 *
 * Mantık:
 *  - Her durak için "ilk duraktan kalkıştan itibaren kaç saniyede varılır" (ofset) hesaplanır.
 *  - Bir seferin kalkış saati + ofset = o durağa planlanan varış.
 *  - Araçtan gelen son "durağa vardım" bildirimi varsa, plan ile fark (gecikme) sonraki durakların
 *    tahminine eklenir.
 *  - Şu anki zamana göre aracın hangi iki durak arasında olduğu bulunur; harita bu iki durak
 *    arasında aracı doğrusal olarak hareket ettirir.
 *
 * Zamanlar "günün başlangıcından itibaren saniye" (gun_sn) olarak tutulur.
 */
final class Tahmin
{
    /**
     * Hattın duraklarını verilen yöne göre sıralar ve her durağa ofset ekler.
     *
     * @param array $duraklar  sira'ya göre sıralı: [['durak_id','ad','enlem','boylam','sure_sn'], ...]
     *                         sure_sn = ileri yönde önceki duraktan bu durağa süre
     * @param int   $yon       0 = ileri (sira artan), 1 = geri
     */
    public static function yonDuraklari(array $duraklar, int $yon): array
    {
        $duraklar = array_values($duraklar);
        $sonuc = [];
        if ($yon === 0) {
            $ofset = 0;
            foreach ($duraklar as $i => $d) {
                $ofset += $i === 0 ? 0 : (int) $d['sure_sn'];
                $sonuc[] = $d + ['ofset' => $ofset];
            }
            return $sonuc;
        }
        // Geri yön: aynı segmentler ters sırada. r[k-1] ile r[k] arasındaki süre = r[k-1]['sure_sn']
        $ters = array_reverse($duraklar);
        $ofset = 0;
        foreach ($ters as $k => $d) {
            $ofset += $k === 0 ? 0 : (int) $ters[$k - 1]['sure_sn'];
            $sonuc[] = $d + ['ofset' => $ofset];
        }
        return $sonuc;
    }

    /** "HH:MM" -> günün saniyesi */
    public static function saatSn(string $saat): int
    {
        [$s, $d] = array_map('intval', explode(':', $saat));
        return $s * 3600 + $d * 60;
    }

    /** günün saniyesi -> "HH:MM" */
    public static function snSaat(int $sn): string
    {
        $sn = (($sn % 86400) + 86400) % 86400;
        return sprintf('%02d:%02d', intdiv($sn, 3600), intdiv($sn % 3600, 60));
    }

    /**
     * Sefer planlarından o yöndeki tüm kalkış saatlerini (gun_sn) üretir.
     * @param array $planlar [['yon','baslangic','bitis','aralik_dk'], ...]
     */
    public static function kalkislar(array $planlar, int $yon): array
    {
        $liste = [];
        foreach ($planlar as $p) {
            if ((int) $p['yon'] !== $yon || (int) $p['aralik_dk'] <= 0) {
                continue;
            }
            $bit = self::saatSn($p['bitis']);
            for ($t = self::saatSn($p['baslangic']); $t <= $bit; $t += (int) $p['aralik_dk'] * 60) {
                $liste[$t] = $t;
            }
        }
        sort($liste);
        return array_values($liste);
    }

    /**
     * Bildirimlerden sefer başına gecikme (sn) hesaplar. Her seferin en son bildirimi geçerlidir.
     *
     * @param array $bildirimler [['yon','kalkis_sn','durak_id','zaman_sn'], ...] (zaman_sn = gun_sn)
     * @param array $yonDuraklari [0 => yonDuraklari(..,0), 1 => yonDuraklari(..,1)]
     * @return array ["yon:kalkis_sn" => gecikme_sn]
     */
    public static function gecikmeler(array $bildirimler, array $yonDuraklari): array
    {
        $son = [];
        foreach ($bildirimler as $b) {
            $yon = (int) $b['yon'];
            $ofset = null;
            foreach ($yonDuraklari[$yon] ?? [] as $d) {
                if ((int) $d['durak_id'] === (int) $b['durak_id']) {
                    $ofset = $d['ofset'];
                    break;
                }
            }
            if ($ofset === null) {
                continue;
            }
            $anahtar = $yon . ':' . (int) $b['kalkis_sn'];
            if (!isset($son[$anahtar]) || $b['zaman_sn'] >= $son[$anahtar]['zaman_sn']) {
                $son[$anahtar] = [
                    'zaman_sn' => (int) $b['zaman_sn'],
                    'gecikme'  => (int) $b['zaman_sn'] - ((int) $b['kalkis_sn'] + $ofset),
                ];
            }
        }
        return array_map(fn ($x) => $x['gecikme'], $son);
    }

    /**
     * Şu an yolda olan araçlar ve bulundukları segment.
     *
     * @return array [['yon','kalkis_sn','gecikme_sn','onceki'=>idx,'sonraki'=>idx,'seg_bas_sn','seg_bit_sn'], ...]
     */
    public static function aktifAraclar(array $yonDuraklari, array $kalkislar, array $gecikmeler, int $simdi): array
    {
        $araclar = [];
        foreach ([0, 1] as $yon) {
            $duraklar = $yonDuraklari[$yon] ?? [];
            $n = count($duraklar);
            if ($n < 2) {
                continue;
            }
            $toplam = $duraklar[$n - 1]['ofset'];
            foreach ($kalkislar[$yon] ?? [] as $kalkis) {
                $g = $gecikmeler[$yon . ':' . $kalkis] ?? 0;
                $bas = $kalkis + $g;
                $gecen = $simdi - $bas;
                if ($gecen < 0 || $gecen >= $toplam) {
                    continue;
                }
                for ($i = 0; $i < $n - 1; $i++) {
                    if ($gecen >= $duraklar[$i]['ofset'] && $gecen < $duraklar[$i + 1]['ofset']) {
                        break;
                    }
                }
                $araclar[] = [
                    'yon'        => $yon,
                    'kalkis_sn'  => $kalkis,
                    'gecikme_sn' => $g,
                    'onceki'     => $i,
                    'sonraki'    => $i + 1,
                    'seg_bas_sn' => $bas + $duraklar[$i]['ofset'],
                    'seg_bit_sn' => $bas + $duraklar[$i + 1]['ofset'],
                ];
            }
        }
        return $araclar;
    }

    /**
     * Bir durağa (yön içindeki sıra indeksine) sıradaki varışlar.
     * @return array [['kalkis_sn','varis_sn','gecikme_sn'], ...] varis_sn > simdi olanlardan ilk $adet tanesi
     */
    public static function siradakiVarislar(array $duraklar, int $idx, array $kalkislar, array $gecikmeler, int $yon, int $simdi, int $adet = 3): array
    {
        $sonuc = [];
        $ofset = $duraklar[$idx]['ofset'];
        foreach ($kalkislar as $kalkis) {
            $g = $gecikmeler[$yon . ':' . $kalkis] ?? 0;
            $varis = $kalkis + $g + $ofset;
            if ($varis < $simdi) {
                continue;
            }
            $sonuc[] = ['kalkis_sn' => $kalkis, 'varis_sn' => $varis, 'gecikme_sn' => $g];
        }
        usort($sonuc, fn ($a, $b) => $a['varis_sn'] <=> $b['varis_sn']);
        return array_slice($sonuc, 0, $adet);
    }

    /** Bir seferin tüm durak saatleri: kalktığı saatten son durağa vardığı saate kadar. */
    public static function seferCizelgesi(array $duraklar, int $kalkis, int $gecikme): array
    {
        return array_map(fn ($d) => [
            'durak_id' => (int) $d['durak_id'],
            'plan_sn'  => $kalkis + $d['ofset'],
            'tahmin_sn'=> $kalkis + $gecikme + $d['ofset'],
        ], $duraklar);
    }
}
