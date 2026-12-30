# Yeşil Bursa Otoparkı - PHP Otomasyonu

Şehir merkezindeki 120 araçlık **Yeşil Bursa Otoparkı** için **PHP** ile hazırlanmış sade, anlaşılır ve hızlı bir otopark giriş-çıkış ve ücret hesaplama uygulamasıdır.

## Özellikler
- **Anlık Doluluk Takibi:** Toplam kapasite (120), boş yer ve içerideki araç sayısını gösterir.
- **Araç Giriş & Çıkış:** Plaka ve giriş saati kaydedilir, çıkışta PHP tarafında dakika bazlı ücret hesaplanır.
- **Şeffaf Hesap Dökümü (Fiş):** Kasada itiraz çıkmaması için gündüz/gece dakika ve saat dökümünü fiş olarak ekrana basar ve yazdırılabilir.
- **Veri Kaydı (veriler.json):** Veritabanı kurulumu gerektirmeden araçlar ve günlük ciro otomatik olarak `veriler.json` dosyasında saklanır.

## Ücret Tarifesi
- **0 – 15 dk:** Ücretsiz
- **15 dk – 1 saat (Gündüz 08:00–22:00):** 60 TL
- **Sonraki her saat (Gündüz):** +40 TL
- **Gece (22:00–08:00) saat başı:** 25 TL

## Nasıl Çalıştırılır?
1. Bilgisayarınızda PHP kuruluysa proje klasöründe terminal açıp şu komutu çalıştırın:
   ```bash
   php -S localhost:8000
   ```
   Ardından tarayıcıda `http://localhost:8000` adresine gidin.
2. Veya **XAMPP** kullanıyorsanız klasörü `htdocs` içine atıp Apache'yi başlatın ve `http://localhost/klasor-adi/` adresini açın.
