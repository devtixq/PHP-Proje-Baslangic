<?php
/**
 * Tabloları oluşturur ve örnek hat / durak / sefer planı verisini yükler.
 *
 * Veri modeli (GTFS'e benzer, sadeleştirilmiş):
 *   hatlar            : T1, T2 ...
 *   duraklar          : durak adı + koordinat
 *   hat_duraklari     : hattın durakları sırasıyla + önceki duraktan bu durağa yolculuk süresi (sn)
 *   sefer_planlari    : "06:00 - 23:30 arası her 8 dakikada bir" gibi kalkış planı (yön bazında)
 *   sefer_bildirimleri: aracın bir durağa gerçekte vardığı an (gecikme hesabı için)
 */
final class Kurulum
{
    public static function calistir(PDO $pdo, string $surucu): void
    {
        $ai   = $surucu === 'mysql' ? 'INT AUTO_INCREMENT PRIMARY KEY' : 'INTEGER PRIMARY KEY AUTOINCREMENT';
        $son  = $surucu === 'mysql' ? ' ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_turkish_ci' : '';

        $pdo->exec("CREATE TABLE IF NOT EXISTS hatlar (
            id $ai,
            kod VARCHAR(10) NOT NULL,
            ad VARCHAR(100) NOT NULL,
            renk VARCHAR(7) NOT NULL DEFAULT '#d32f2f'
        )$son");

        $pdo->exec("CREATE TABLE IF NOT EXISTS duraklar (
            id $ai,
            ad VARCHAR(100) NOT NULL,
            enlem DECIMAL(9,6) NOT NULL,
            boylam DECIMAL(9,6) NOT NULL
        )$son");

        $pdo->exec("CREATE TABLE IF NOT EXISTS hat_duraklari (
            id $ai,
            hat_id INT NOT NULL,
            durak_id INT NOT NULL,
            sira INT NOT NULL,
            sure_sn INT NOT NULL DEFAULT 0
        )$son");

        $pdo->exec("CREATE TABLE IF NOT EXISTS sefer_planlari (
            id $ai,
            hat_id INT NOT NULL,
            yon TINYINT NOT NULL,
            baslangic CHAR(5) NOT NULL,
            bitis CHAR(5) NOT NULL,
            aralik_dk INT NOT NULL
        )$son");

        $pdo->exec("CREATE TABLE IF NOT EXISTS sefer_bildirimleri (
            id $ai,
            hat_id INT NOT NULL,
            yon TINYINT NOT NULL,
            kalkis_sn INT NOT NULL,
            durak_id INT NOT NULL,
            zaman INT NOT NULL
        )$son");

        if ((int) $pdo->query('SELECT COUNT(*) FROM hatlar')->fetchColumn() === 0) {
            self::ornekVeri($pdo);
        }
    }

    /** Örnek veri: koordinatlar temsilidir, kendi şehrinizin duraklarıyla değiştirin. */
    private static function ornekVeri(PDO $pdo): void
    {
        $hatlar = [
            ['T1', 'Otogar - Kampüs', '#d32f2f', [
                // [durak adı, enlem, boylam, önceki duraktan süre (sn)]
                ['Otogar',      39.779000, 30.490000,   0],
                ['Sanayi',      39.778500, 30.499000, 120],
                ['Stadyum',     39.777800, 30.508000, 110],
                ['Hastane',     39.777200, 30.515000, 100],
                ['Çarşı',       39.776700, 30.520600,  90],
                ['Belediye',    39.776000, 30.528000, 100],
                ['Park',        39.775200, 30.536000, 110],
                ['Gar',         39.774500, 30.544000, 110],
                ['Üniversite',  39.773800, 30.553000, 130],
                ['Kampüs',      39.773000, 30.562000, 120],
            ], [[0, '06:00', '23:30', 8], [1, '06:04', '23:30', 8]]],
            ['T2', 'Kuzey Terminal - Güney Kavşak', '#1565c0', [
                ['Kuzey Terminal', 39.793000, 30.518000,   0],
                ['Fuar Alanı',     39.788000, 30.519000, 120],
                ['Adliye',         39.782000, 30.520000, 120],
                ['Çarşı',          39.776700, 30.520600, 110],   // T1 ile ortak aktarma durağı
                ['Lise',           39.771000, 30.521500, 110],
                ['Spor Salonu',    39.765000, 30.522500, 120],
                ['Güney Kavşak',   39.759000, 30.523500, 120],
            ], [[0, '06:15', '23:00', 12], [1, '06:20', '23:00', 12]]],
        ];

        $durakId = [];
        $pdo->beginTransaction();
        foreach ($hatlar as [$kod, $ad, $renk, $duraklar, $planlar]) {
            $pdo->prepare('INSERT INTO hatlar (kod, ad, renk) VALUES (?, ?, ?)')->execute([$kod, $ad, $renk]);
            $hatId = (int) $pdo->lastInsertId();

            foreach ($duraklar as $sira => [$dAd, $enlem, $boylam, $sure]) {
                if (!isset($durakId[$dAd])) {
                    $pdo->prepare('INSERT INTO duraklar (ad, enlem, boylam) VALUES (?, ?, ?)')->execute([$dAd, $enlem, $boylam]);
                    $durakId[$dAd] = (int) $pdo->lastInsertId();
                }
                $pdo->prepare('INSERT INTO hat_duraklari (hat_id, durak_id, sira, sure_sn) VALUES (?, ?, ?, ?)')
                    ->execute([$hatId, $durakId[$dAd], $sira + 1, $sure]);
            }
            foreach ($planlar as [$yon, $bas, $bit, $aralik]) {
                $pdo->prepare('INSERT INTO sefer_planlari (hat_id, yon, baslangic, bitis, aralik_dk) VALUES (?, ?, ?, ?, ?)')
                    ->execute([$hatId, $yon, $bas, $bit, $aralik]);
            }
        }
        $pdo->commit();
    }
}
