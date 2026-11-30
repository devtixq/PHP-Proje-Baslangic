<?php
require_once __DIR__ . '/Kurulum.php';

final class Veritabani
{
    private static ?PDO $pdo = null;

    public static function ayarlar(): array
    {
        static $ayar = null;
        return $ayar ??= require __DIR__ . '/../config.php';
    }

    public static function baglan(): PDO
    {
        if (self::$pdo) {
            return self::$pdo;
        }
        $a = self::ayarlar();
        date_default_timezone_set($a['saat_dilimi']);

        if ($a['surucu'] === 'mysql') {
            $m   = $a['mysql'];
            $pdo = new PDO("mysql:host={$m['host']};dbname={$m['db']};charset=utf8mb4", $m['user'], $m['pass']);
        } else {
            $ilkKurulum = !file_exists($a['sqlite']);
            $pdo = new PDO('sqlite:' . $a['sqlite']);
        }
        $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        $pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);

        // SQLite dosyası yoksa tabloları ve örnek veriyi otomatik oluştur
        if (!empty($ilkKurulum)) {
            Kurulum::calistir($pdo, 'sqlite');
        }
        return self::$pdo = $pdo;
    }
}
