<?php
require_once __DIR__ . '/Veritabani.php';
require_once __DIR__ . '/Tahmin.php';

/** Veritabanından hat verisini okuyup Tahmin sınıfına hazırlar. */
final class Depo
{
    public function __construct(private PDO $pdo) {}

    /** Bugünün 00:00'ı (unix) — gun_sn <-> unix dönüşümü için */
    public static function gunBasi(?int $an = null): int
    {
        return (int) (new DateTimeImmutable('@' . ($an ?? time())))
            ->setTimezone(new DateTimeZone(date_default_timezone_get()))
            ->setTime(0, 0)->getTimestamp();
    }

    public function hatlar(): array
    {
        return $this->pdo->query('SELECT id, kod, ad, renk FROM hatlar ORDER BY kod')->fetchAll();
    }

    public function hat(int $id): ?array
    {
        $s = $this->pdo->prepare('SELECT id, kod, ad, renk FROM hatlar WHERE id = ?');
        $s->execute([$id]);
        return $s->fetch() ?: null;
    }

    public function hatDuraklari(int $hatId): array
    {
        $s = $this->pdo->prepare(
            'SELECT d.id AS durak_id, d.ad, d.enlem, d.boylam, hd.sira, hd.sure_sn
               FROM hat_duraklari hd JOIN duraklar d ON d.id = hd.durak_id
              WHERE hd.hat_id = ? ORDER BY hd.sira'
        );
        $s->execute([$hatId]);
        return array_map(fn ($d) => [
            'durak_id' => (int) $d['durak_id'],
            'ad'       => $d['ad'],
            'enlem'    => (float) $d['enlem'],
            'boylam'   => (float) $d['boylam'],
            'sira'     => (int) $d['sira'],
            'sure_sn'  => (int) $d['sure_sn'],
        ], $s->fetchAll());
    }

    public function planlar(int $hatId): array
    {
        $s = $this->pdo->prepare('SELECT yon, baslangic, bitis, aralik_dk FROM sefer_planlari WHERE hat_id = ?');
        $s->execute([$hatId]);
        return $s->fetchAll();
    }

    /** Bugünkü bildirimler (zaman_sn = gun_sn) */
    public function bildirimler(int $hatId, int $gunBasi): array
    {
        $s = $this->pdo->prepare(
            'SELECT yon, kalkis_sn, durak_id, zaman FROM sefer_bildirimleri WHERE hat_id = ? AND zaman >= ? AND zaman < ?'
        );
        $s->execute([$hatId, $gunBasi, $gunBasi + 86400]);
        return array_map(fn ($b) => $b + ['zaman_sn' => (int) $b['zaman'] - $gunBasi], $s->fetchAll());
    }

    public function bildirimEkle(int $hatId, int $yon, int $kalkisSn, int $durakId, int $zaman): void
    {
        $this->pdo->prepare('INSERT INTO sefer_bildirimleri (hat_id, yon, kalkis_sn, durak_id, zaman) VALUES (?, ?, ?, ?, ?)')
            ->execute([$hatId, $yon, $kalkisSn, $durakId, $zaman]);
    }

    /** Bir hattın hesaplamaya hazır tüm verisi */
    public function hatVerisi(int $hatId, int $gunBasi): array
    {
        $duraklar = $this->hatDuraklari($hatId);
        $planlar  = $this->planlar($hatId);
        $yd = [0 => Tahmin::yonDuraklari($duraklar, 0), 1 => Tahmin::yonDuraklari($duraklar, 1)];
        return [
            'duraklar'     => $duraklar,
            'yonDuraklari' => $yd,
            'kalkislar'    => [0 => Tahmin::kalkislar($planlar, 0), 1 => Tahmin::kalkislar($planlar, 1)],
            'gecikmeler'   => Tahmin::gecikmeler($this->bildirimler($hatId, $gunBasi), $yd),
        ];
    }

    /** Durağın geçtiği hatlar */
    public function duragaUgrayanHatlar(int $durakId): array
    {
        $s = $this->pdo->prepare('SELECT DISTINCT hat_id FROM hat_duraklari WHERE durak_id = ?');
        $s->execute([$durakId]);
        return array_map('intval', $s->fetchAll(PDO::FETCH_COLUMN));
    }

    public function durak(int $id): ?array
    {
        $s = $this->pdo->prepare('SELECT id, ad, enlem, boylam FROM duraklar WHERE id = ?');
        $s->execute([$id]);
        return $s->fetch() ?: null;
    }
}
