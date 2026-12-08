# Sayfa analizi, fırsatlar ve mobil raporlar

Domain → **Sayfalar → Sayfa analizi** üzerinden açılır. Ana sayfa sitemap
olmadan analiz edilebilir. Eski Lighthouse ve on-page raporları korunur.

## Dört bölüm

1. **Sayfa analizi:** ana sayfa/makale/ürün/genel bağlamı, öncelikli üç
   düzeltme, güvenli metin olarak HTML kanıtları, başlık ağacı ve JSON-LD.
   Öneri ve inceleme adayları kesin teknik hatalardan ayrılır. Statik HTML
   kullanılır; JavaScript render edilmez. İlk analiz başlangıç kaydıdır.
2. **Search Console fırsatları:** bitişi üç gün geride olan tamamlanmış
   28 günlük dönem, önceki 28 günle karşılaştırılır (Search Console/Pasifik
   tarihleri). Her sorgu en fazla 25.000 satır alır; API kapsamı eksik
   olabilir. Eksik satırlar sıfır trafik sayılmaz. Geliştirme, düşük CTR,
   trafik kaybı ve birden fazla URL ile eşleşen sorgular gösterilir.
3. **Site grupları:** ana sayfa + en fazla 100 aktif sitemap URL’si,
   en fazla 500 benzersiz iç bağlantı hedefi, en fazla beş yönlendirme.
   Sitemap URL’leri önce yol derinliğine, sonra adrese göre seçilir.
   404/410 kırık bağlantıdır; erişim engeli, kota veya ağ hatası kontrol
   edilemeyen hedef olarak gösterilir. Kısmi tarama yetim sayfayı kanıtlamaz.
4. **Değişiklikler:** aynı URL ve analiz sürümündeki başarılı sonuçlar
   karşılaştırılır. Yeni/çözülen bulgular ve başlık/canonical/robots
   değişiklikleri web, mobil değişiklik akışı ve mevcut haftalık rapora girer.
   Yeniden ortaya çıkan bulgu tekrar yeni olarak görünür. Tarama hatası
   çözülme sayılmaz. E-posta alıcı ve gönderim tercihleri değişmez.

## Kurulum ve işletim

- PHP migration: `php artisan migrate`.
- Mevcut kuyruk işçisini yeniden başlatın: `php artisan queue:restart`.
  Üretimde `database` veya `redis` gibi asenkron kuyruk gerekir. Sayfa ve
  bağlantı işleri bir hedef işler, sonraki işi `REQUEST_DELAY_MS` aralığıyla
  kuyruğa verir. İş zaman aşımı 60, GSC işi 80 saniyedir; `retry_after`
  bunlardan büyük olmalıdır (mevcut database varsayılanı 360 saniye).
- Scheduler günlük 06:00’da (uygulamanın zaman diliminde)
  `insights:refresh` çalıştırır. Komut GSC işlerini kuyruğa verir; başarılı
  sonuçlar 20 saatten sık tekrar alınmaz. Google bağlantısı domain sahibine
  aittir; sonuçlar sadece o domainin mevcut yetkileriyle paylaşılır.
- Sayfa analizi kullanıcı tarafından başlatılır; günlük komut otomatik
  site taraması başlatmaz. Yeni bir analiz, değişiklik karşılaştırmasını
  tetikler. Aynı domainde devam eden analiz tekrar başlatılmaz.
- Analiz geçmişi, olaylar ve GSC kayıtları 90 gün tutulur. Her URL’nin son
  başarılı sonucunu içeren analizler, son deneme ve son GSC kaydı korunur.
- Raporda `queued`, `running`, `complete`, `partial`, `failed` durumları,
  sayfa/bağlantı kapsamı ve tekil hatalar görünür. İşçi düzeyindeki hatalar
  Laravel `failed_jobs` üzerinden izlenir. 12 saatten eski takılmış analiz,
  sonraki başlatmada başarısız işaretlenir.
- Tarayıcı cURL gerektirir. Yalnızca aynı hosttaki public HTTP(S) adresleri
  taranır; özel IP, farklı hosta yönlendirme, standart dışı port, 2 MB üzeri
  yanıt ve yönlendirme sınırı hataya dönüşür. DNS her adımda kontrol edilir
  ve bağlantı çözümlenen IP’ye sabitlenir. IPv4 DNS çözümü kullanılır.

## Mobil uyumluluk

Mobil proje: `/Users/bmericc/AndroidProjects/seo-checker`.

`GET /api/v1/domains/{domain}/screen?tab=pages` mevcut `notice`, `issues`
ve `table` bölümleriyle analiz özeti döndürür. Sitemap olmasa da sekme
vardır. `tab=opportunities` ilk beş fırsatı ve rapor bağlantısını döndürür.
Kanıt HTML’i API’ye eklenmez. `GET /api/v1/changes` satırlarına isteğe bağlı
`web_url` eklenir. Yeni uygulama bu bağlantıyı oturumlu WebView’da açar;
eski sürüm domain ekranına gitmeye devam eder. Sunucu önce yayınlanabilir.

Yeni native modül ve push izni yoktur. Mobil projede `npm run lint`,
`npm run typecheck` ve Expo iOS/Android export kontrolleri kullanılabilir.
Mağaza yayını, imzalama ve gerçek cihaz oturum/geri dönüş kontrolleri ayrı
sürüm doğrulama adımlarıdır.
