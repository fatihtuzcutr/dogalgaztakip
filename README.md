# 🔥 Doğal Gaz Tüketim & Kademeli Fatura Takip

İlk ve son sayaç endeksini girerek doğal gaz tüketiminizi (`m³` / `kWh`), kademeli fatura tutarınızı ve günlük ortalama sınırınızı takip edebileceğiniz mobil uyumlu, PWA destekli PHP uygulaması.

## Özellikler

- **Kademeli Fatura Hesaplama:** İlk Endeks ve Son Endeks girildiğinde toplam tüketimi hesaplar. Belirlenen kademe sınırını (varsayılan `200 m³`) aşan kısım otomatik olarak 2. kademeden hesaplanır.
- **Günlük Ortalama & Dönem Takibi:** Ayarlanan fatura kesim gününe (varsayılan ayın `4`'ü) göre aktif fatura dönemindeki günlük ortalama tüketimi hesaplar, kademe sınırının günlük ortalamasıyla karşılaştırır ve dönem sonu tahmini verir.
- **Tüketim Geçmişi:** Kayıtları sunucu tarafında `data.json` dosyasında saklar.
  - Masaüstünde tablo üzerinden **Sil** butonu ile silme.
  - Mobilde kartı **sola sürükleyerek silme**.
  - Son kaydın ilk endeksini tek tıkla aktarma (**İlk Endeksi Aktar**).
- **Tarife & Birim Fiyat Ayarları:** Sağ üstteki **⚙️** ikonu ile açılan modal üzerinden düzeltme katsayısı, enerji çarpanı (`kWh/m³`), 1. ve 2. kademe birim fiyatları, KDV oranı, kademe sınırı ve fatura kesim günü güncellenebilir.
- **PWA Desteği:** `manifest.json`, `sw.js` ve `offline.html` ile mobil ve masaüstü cihazlara uygulama olarak yüklenebilir.

## Dosya Yapısı

- `index.php` — Ana uygulama, hesaplama motoru, arayüz ve JSON kayıt yönetimi
- `data.json` — İlk kayıt veya ayar güncellemesinde otomatik oluşturulan veri dosyası
- `manifest.json` — PWA uygulama manifesti
- `sw.js` — Service Worker (Network-First stratejisi ve çevrimdışı yönlendirme)
- `offline.html` — İnternet bağlantısı olmadığında gösterilen sayfa

## Kurulum ve Kullanım

1. Proje dosyalarını PHP destekli bir sunucu dizinine (ör. Laragon `www/inbox`) yerleştirin.
2. Tarayıcıdan `http://localhost/inbox` adresini açın.
3. Sağ üstteki **⚙️** butonundan tarife ve fatura kesim günü ayarlarınızı kontrol edin.
4. **İlk Endeks** ve **Son Endeks** değerlerini girip **Hesapla** veya **Hesapla & Kaydet** butonuna basın.
