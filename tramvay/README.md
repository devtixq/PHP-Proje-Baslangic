# Tramvay Takip

Şehir içi tramvayları haritada gösteren modül. Duraklar arası yolculuğu takip eder:
"Tramvay Çarşı durağına **4 dk** sonra varır", "08:12'de kalktı, son durağa 08:28'de varacak" gibi.

## Çalıştırma

```bash
php -S localhost:8000 -t .      # proje kök dizininde
# tarayıcıda: http://localhost:8000/tramvay/
```

İlk açılışta SQLite veritabanı (`tramvay/veri/tramvay.sqlite`) örnek veriyle otomatik oluşur.
MySQL kullanmak için `config.php` içinde `'surucu' => 'mysql'` yapıp bağlantı bilgilerini girin,
sonra `php tramvay/kurulum.php` çalıştırın.

Testler: `php tramvay/testler/TahminTest.php`

## Kullanılan teknolojiler

| Katman | Teknoloji | Neden |
|---|---|---|
| Sunucu | PHP 8 + PDO | Projenin geri kalanıyla aynı yapı |
| Veritabanı | SQLite (geliştirme) / MySQL (canlı) | Aynı kod iki sürücüyle de çalışır |
| Harita | Leaflet 1.9.4 + OpenStreetMap | Ücretsiz, API anahtarı gerekmez (Leaflet `assets/leaflet` içinde) |
| Canlı güncelleme | 15 sn'de bir JSON çekme + tarayıcıda saniyelik animasyon | Kurulumu en basit yöntem; ileride WebSocket'e geçilebilir |

## Varış süresi nasıl hesaplanıyor?

1. **Hat tanımı:** Her hattın durakları sırasıyla ve her durak için "önceki duraktan buraya kaç saniye" (`hat_duraklari.sure_sn`) tutulur.
2. **Sefer planı:** "06:00–23:30 arası her 8 dakikada bir" (`sefer_planlari`). Her yön (gidiş / dönüş) ayrı tanımlanır.
3. **Plan saati:** `kalkış saati + ilk duraktan o durağa toplam süre` = o durağa planlanan varış.
4. **Gecikme düzeltmesi:** Araç bir durağa vardığında `api/bildirim.php`'ye haber verir. Gerçek varış ile plan arasındaki fark
   (örn. +3 dk), o seferin sonraki durakların tahminine eklenir.
5. **Haritadaki konum:** Şu anki saate göre aracın hangi iki durak arasında olduğu bulunur ve iki durak arasında
   geçen süre oranında ilerletilir.

## API

| Uç nokta | Açıklama |
|---|---|
| `GET api/hatlar.php` | Hatlar ve durakları |
| `GET api/canli.php?hat=1` | Yoldaki araçlar, her durağa sıradaki varışlar, seçilen seferin tam çizelgesi |
| `GET api/durak.php?id=5` | O durağa uğrayan tüm hatlardan sıradaki tramvaylar |
| `POST api/bildirim.php` | Araç "durağa vardım" bildirimi (anahtar korumalı) |

Bildirim örneği (sürücü uygulaması / araç cihazı):

```bash
curl -X POST http://localhost:8000/tramvay/api/bildirim.php \
  -d anahtar=degistir-beni -d hat_id=1 -d yon=0 -d kalkis=08:24 -d durak_id=5
```

> Canlıya almadan önce `config.php` içindeki `bildirim_anahtari` değerini değiştirin.

## Kendi şehrinizin verisini girmek

Örnek veri (T1, T2 hatları) temsilidir; koordinatlar gerçek durakları göstermez.
`lib/Kurulum.php` içindeki `ornekVeri()` listesini kendi duraklarınızla değiştirip
`veri/tramvay.sqlite` dosyasını silin, ilk istekte yeniden oluşur.

Belediyeniz **GTFS** (toplu taşıma veri standardı) yayınlıyorsa `stops.txt`, `stop_times.txt`, `trips.txt`
dosyalarından bu tablolara aktarım yapılabilir. **GTFS-Realtime** yayını varsa `bildirim.php` yerine doğrudan
o akıştan gerçek araç konumu alınabilir.

## Sonraki adımlar

- Araçlardan GPS konumu alma (telefon uygulaması veya araç cihazı) ve konumu hat üzerine oturtma
- Duraklar arası gerçek ray güzergâhını (`sekil` noktaları) çizme; şu an duraklar düz çizgiyle bağlanıyor
- Hat / durak / sefer planını yönetim panelinden düzenleme
- Gece yarısını geçen seferler (şu an servis günü 00:00'da başlıyor)
