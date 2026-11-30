<?php
/**
 * Tramvay takip modülü ayarları.
 *
 * Varsayılan olarak SQLite kullanılır (kurulum gerektirmez, dosya otomatik oluşur).
 * Projenin geri kalanı gibi MySQL kullanmak için 'surucu' => 'mysql' yapıp
 * bağlantı bilgilerini doldurun, ardından: php tramvay/kurulum.php
 */
return [
    'surucu'    => 'sqlite',                       // 'sqlite' veya 'mysql'
    'sqlite'    => __DIR__ . '/veri/tramvay.sqlite',
    'mysql'     => [
        'host'  => 'localhost',
        'db'    => 'tramvay',
        'user'  => 'root',
        'pass'  => '',
    ],
    'saat_dilimi' => 'Europe/Istanbul',

    // Araç / sürücü uygulamasının "durağa vardım" bildirimi gönderirken kullanacağı anahtar.
    // CANLIYA ALMADAN ÖNCE MUTLAKA DEĞİŞTİRİN.
    'bildirim_anahtari' => 'degistir-beni',
];
