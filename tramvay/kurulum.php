<?php
/**
 * Elle kurulum (özellikle MySQL için):  php tramvay/kurulum.php
 * SQLite kullanıyorsanız gerek yok; ilk istekte otomatik kurulur.
 */
require_once __DIR__ . '/lib/Veritabani.php';

$pdo = Veritabani::baglan();
Kurulum::calistir($pdo, Veritabani::ayarlar()['surucu']);
echo "Tramvay tabloları hazır.\n";
