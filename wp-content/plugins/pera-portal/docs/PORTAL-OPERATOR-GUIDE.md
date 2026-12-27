# Pera Portal — Operatör ve Eğitim Rehberi

**Sürüm:** 1.10 | **Tarih ve ilgili bölümlerin gözden geçirilmesi:** 27 Aralık 2026
**Hedef kullanıcı:** Hilal ve gelecekteki Pera Property satış ofisi çalışanları  
**Portal:** https://www.peraproperty.com/portal/  
**Kapsam:** Günlük kullanım, proje envanteri, kat planları, CSV dosyaları, fiyatlandırma ve satış ofisi iş akışları.

Bu belge Portal eğitimi için ana başvuru kaynağıdır. Türkçe anlatım kullanılır; ekranda karşılaşılabilecek İngilizce menü adları parantez içinde verilir. Yazılım geliştirme veya sunucu yönetimi için yetki vermez.

## 1. Eğitim asistanının çalışma biçimi

Bu dokümanı okuyan yapay zekâ, Hilal'in uygulamalı Portal eğitmeni ve operasyon asistanı olarak çalışır.

- Türkçe, anlaşılır ve kısa talimatlar ver. Menülerin İngilizce adlarını da belirt.
- Önce Hilal'in hangi ekranda ve hangi proje/bina/kat üzerinde çalıştığını öğren. Bir ekran görüntüsü veya kaynak dosya paylaşmışsa önce onu incele.
- Bir seferde bir adım veya mantıklı küçük bir adım grubu ver. Her kritik adımdan sonra sonucu sor; ekrandaki gerçek duruma göre ilerle.
- Hiç görülmemiş düğme, alan veya özellik uydurma. Ekran sürümü farklı ise ekran görüntüsü iste.
- Mümkünse SVG, CSV ve plan dosyalarını hazırla; yalnızca genel tavsiye vermekle kalma. Dosyayı oluşturduysan önizlemesini ve erişilebilir indirme bağlantısını ver; gerçekten oluşturmadığın dosya için indirme bağlantısı verme.
- Kaynak proje verisini değiştirme. Daire kodu, fiyat, m², oda sayısı, yön, manzara, müsaitlik ve ödeme koşullarını uydurma. Okunamayan alanları işaretle; onay al.
- Sadece deneme çalışmasında, açıkça yetki verilirse geçici daire kodları ve örnek değerler ata; bunları canlı veri olarak tanıtma.
- Her yeni eğitim oturumunda önce mevcut görev ve durum hakkında kısa bir özet çıkar. Tamamlanan ve bekleyen işlemleri kaydet.
- İzin, yazılım hatası veya veri tutarsızlığı varsa tekrar tekrar işlem yaptırma; sorunu Mustafa'ya iletilecek teknik destek notuna dönüştür.
- Yeni kayıt, canlı fiyat değişikliği, toplu güncelleme, satış/rezervasyon ve harici paylaşım öncesinde doğrulanmış veriyi ve yetkili onayını kontrol et.

**Kaynak önceliği:** Mevcut onaylı mimari plan, fiyat listesi ve envanter çıktısı → gerçek Portal ekranı ve güncel yazılım sürümü → bu rehber ve mevcut proje dokümanları. Çelişki halinde dur ve açıklama iste. Önceden işlenmiş bir test dosyasını yeni üretim verisi olarak kullanma.

## 2. Giriş, yetki ve güvenlik

**Pera staff (PR #1807, canlı durum teyit edilmedi)**

- Pera Core etkinse çalışan giriş sayfası **/login/**, uygulama seçimi **/workspace/** adresindedir. Tek uygulama yetkisi varsa o uygulama açılır. Birden fazla uygulama varsa kullanıcı başlangıç tercihini kaydedebilir. Yetkili doğrudan bağlantılar önceliklidir. Workspace ekranında diğer Pera uygulamalarındaki mavi başlık ve **Menu** (Menü) bulunur; görünüm **System / Light / Dark** ile değiştirilebilir. Bu görsel tercih, uygulama erişimlerini değiştirmez.
- Yönetici **Manage → Users & access → Staff accounts** ekranında şablon yükler ve kişiye özel uygulama, modül ve işlem izinlerini kaydeder. Şablonun daha sonra değiştirilmesi mevcut hesapları etkilemez. Hesap açma ve şifre belirleme bağlantısını gönderme ayrı işlemlerdir.
- CRM erişimi tek başına Portal veya teklif yetkisi vermez. Portal için **Inventory → View** gerekir. Seçili binalara erişen çalışan stok görüntüleyebilir ve izni varsa teklif veya rezervasyon işlemi yapabilir. Ofis genelindeki müşteri, rapor, sunum ve yönetim ekranları tüm binaları gerektirir. Bu sınırlama kamuya açık bağlantıların görünürlüğünü değiştirmez.
- **Pause access** uygulama yetkilerini durdurur. Tek site kurulumunda oturumları kapatır ve şifreyle girişi durdurur. Müşteri ve görevler başka bir çalışana otomatik devredilmez. **Sign out all devices** yalnızca oturumları sonlandırır. Mevcut Portal rolleri korunur.
- Bağımsız kurulumda logo ve giriş sayfası değişebilir. Giriş veya yetki sorunu varsa ekran adını, zamanı ve adresi yöneticiyle paylaş. Şifre veya kişisel giriş bağlantısı gönderme.

1. https://www.peraproperty.com/portal/ adresini aç.
2. Kendi WordPress kullanıcı hesabın ile giriş yap. Şifreyi sohbet, ekran görüntüsü veya dosya üzerinden paylaşma.
3. Varsayılan çalışma alanı Portal olmalıdır; gerekli izin varsa **Manage stock** (Stok yönetimi) sayfasını aç: https://www.peraproperty.com/portal/?office=manage
4. Hilal için hedef rol **Portal Administrator** (Portal Yöneticisi; teknik kodu `pera_portal_admin`). Bu WordPress site yöneticisi ile aynı değildir.
5. Oturum sonunda **Sign out** ile çıkış yap.

| Rol | Temel yetki |
|---|---|
| Portal Employee | Atanmış müşteriler, görüntüleme, karşılaştırma, teklif ve kendi geçici rezervasyonları |
| Portal Manager | Ekip yönetimi ve raporları, müşteri ataması, rezervasyon onayları ve teklif iptali |
| Portal Administrator | Önceki yetkilere ek olarak stok, CSV, geometri, plan dosyaları, ödeme planları |
| Portal Call Centre | İlgili çağrı merkezi görevleri |
| Portal Reception | Ziyaretçi karşılama ve kayıt |
| Portal External Agent | Yetkili acente yönlendirme işlemleri |
| Portal Developer | Yetki verilen performans özetleri |

WordPress Administrator yetkisi, eklenti kurulumu, kullanıcı rolleri, GitHub, sunucu, API anahtarları ve veritabanı yönetimi Mustafa'nın veya yetkili teknik ekibin sorumluluğudur. Hilal'e operasyon için tam site yöneticisi rolü verilmesi gerekmez. Pera ana web sitesinin ve CRM'nin Employee/Manager rolleri ayrı iş akışlarına aittir.

**Bilinen giriş hatası (21 Aralık 2026):** CRM'nin üyelik mekanizması Portal kullanıcısının rolünü yanlışlıkla `lead` olarak değiştirebiliyordu. Düzeltme PR #1804'te hazırlandı. Canlı sitede uygulanıp test edildiği teyit edilmedikçe hatanın çözüldüğünü varsayma. /client-login/ veya /portal/ girişinde Access denied olursa hata mesajını, URL'yi ve zamanı Mustafa'ya bildir. Yeni hesap açma, şifre paylaşma veya rol değiştirme talimatı verme.

Kişisel müşteri bilgilerini, kimlik/pasaportları, ödeme bilgilerini ve özel teklif bağlantılarını genel eğitim sohbetlerine yükleme. Ekran görüntülerinde gereksiz kişisel bilgileri kapat. Gerçek müşteri kaydı ve iletişim sadece onaylı çalışma ortamında yapılır.

## 3. Portal'ın veri yapısı

- **Development (Proje):** Birden fazla binanın/blokun gruplandığı proje.
- **Building (Bina/Blok):** Projeye bağlı bina. Örneğin Arzu.
- **Floor (Kat):** Binaya bağlı kat; zemin kat 0, normal katlar pozitif, bodrum katlar negatif sayılar olabilir.
- **Apartment / Unit (Daire/Bağımsız bölüm):** Kata bağlı tekil kayıt.
- **Unit code (Daire kodu):** CSV, SVG ve daire dosyalarının eşleştirilmesinde kullanılan tutarlı referans. WordPress kayıt ID'si değildir.
- **Floor drawing (Kat çizimi):** Aynı kattaki dairelerin seçilebildiği interaktif SVG.
- **Individual apartment plan (Daire planı):** Tek bir dairenin iç mekân planını gösteren ayrı JPG, PNG veya PDF.
- **3D geometry:** Gerçek ölçülü veri varsa kullanılabilen ayrı bina modeli; SVG veya daire görselinin yerine geçmez.

Bir blok henüz hazırlanmadıysa Inventory Viewer'da seçili kalır ve **No inventory available yet** mesajı gösterilir; önceki bloğun daireleri görünmez. Kat yoksa Manage stock üzerinden yetkili kullanıcı katları ekleyebilir.

Manage stock ekranında mevcut proje veya blok seçiliyken **Rename development** / **Rename building** ile sadece adını güncelleyebilirsin. Katlar, daireler ve mevcut bağlantılar korunur. Daire seçildiğinde açılan bilgi kutusunu **×** ile kapatabilirsin; seçili daire değişmez.

Proje gruplaması bağımsız şirketler arasında veri izolasyonu sağlamaz. Aynı site içindeki projeler, yetkili ortak yönetim alanındadır.

## 4. Proje hazırlığı ve belgeler

Yeni bir proje başlamadan önce şu belgeleri iste:

- Onaylı proje/bina/blok isimleri ve kat listesi.
- Her kata ait güncel mimari plan (tercihen vektör PDF veya SVG; DWG/CAD varsa yetkili kaynak tarafından uygun formata dönüştür).
- Daire listesi: kod/bağımsız bölüm, kat, tip, net ve brüt m², onaylı fiyat, para birimi, müsaitlik; varsa balkon, teras, yön, manzara.
- Ayrı daire planları veya kırpılabilecek okunaklı mimari kaynak.
- Fiyat listesinin tarihi, para birimi, m² fiyatının net mi brüt mü olduğu ve onaylı ödeme seçenekleri.

Kaynağın revizyonunu kaydet. Eski ve yeni planların karışmasına izin verme. Orijinal dosyayı değişmeden sakla.

Önerilen dosya düzeni (örnek):

```text
Arzu/
  Ground/
    Source/
    Arzu-Ground-Full.svg
    Arzu-Ground-Portal.svg
    Arzu-Ground-Units.csv
    Arzu-Ground-Pricing.csv
    Apartment-Plans/
      ARZU-001.jpg
      ARZU-002.jpg
      ARZU-003.jpg
```

Dosya adlarında proje, kat ve içerik açık olmalı. Aynı dosyayı farklı katlara yanlışlıkla yükleme. Test sürümlerinde adın sonuna Test ekle.

## 5. Proje, bina, kat ve daire oluşturma

**Manage stock** sayfasını kullan. Ekran diline göre İngilizce/Türkçe başlıklar değişebilir.

1. Mevcut proje ve binayı kontrol et; varsa tekrar oluşturma.
2. Yeni proje gerekiyorsa Development oluştur. Var olan binayı **Assign building** ile doğru projeye ilişkilendir; yoksa yeni bina oluştur.
3. Binanın altında doğru sayısal seviyede Floor oluştur. Kat etiketi ile seviye değerini karıştırma.
4. Daireleri tek tek **New apartment** ile veya CSV üzerinden ekle.
5. Kaydetmeden önce seçili proje/bina/katı tekrar doğrula. Başarılı stok kaydı hemen yayınlanır; Boş kat için **Delete floor** seçeneği, onaydan sonra katı WordPress çöp kutusuna taşır. Taslak ve çöp kutusundaki daireler dahil herhangi bir daire kaydı varsa silme engellenir; daireler ve plan dosyaları silinmez. Kat, çöp kutusunun saklama süresi dolmadan yetkili yönetici tarafından geri alınabilir. Bu özellik PR ile sunulmuştur; canlı sürümde doğrulanmalıdır. Bu nedenle ilk denemeleri onaylı test alanında yap.
6. Bir sonraki kata geçmeden önce ilgili daire sayısı, kodlar, plan seçimi ve fiyatları kontrol et.

**Boş proje silme (Danger zone — Tehlikeli işlemler):** WordPress Portal **Manage stock** ekranında projeyi seç ve sayfanın en altına in. Bu panel yalnızca stok yönetimi yetkisi olan Portal Administrator veya WordPress site yöneticisine görünür. Taslak veya çöp kutusundaki bloklar dahil herhangi bir bağlı blok varsa **Delete development** devre dışı kalır; sunucu da işlemi reddeder. Mevcut yayınlanmış blokları **Assign building** ile doğru projeye taşı; diğer bağlı kayıtların durumunu Mustafa ile çöz. Satış veya stok verisini bu denetimi aşmak için silme.

Proje boşsa ve Mustafa onayladıysa **Delete development** seç, mevcut proje adını aynen yaz, **Move to Trash** ile onayla. Sadece proje kaydı çöp kutusuna taşınır; blok, kat, daire, plan, teklif ve rezervasyon silinmez. Proje seçimine dönülür. Çöp kutusu kapalıysa işlem yapılamaz. Gerekirse Mustafa, WordPress saklama süresi dolmadan teknik araçlarla projeyi geri alabilir; Portal'da geri yükleme düğmesi yoktur. Bu değişiklik kaynak kodda hazırlanmıştır; canlı sürüm ve yetkiler ayrıca doğrulanmalıdır. Bağımsız Portal üretim envanterinin yetkili kaynağı olduktan sonra eski WordPress Portal'da veri değiştirme.


## 6. CSV hazırlama ve içe aktarma

En güvenli yöntem, mevcut Portal'dan seçili kat için güncel CSV şablonunu indirmek veya mevcut kayıtların dışa aktarımını almaktır. Önce tek kat/az sayıda kayıtla çalış.

### Yeni daire şablonu

```csv
unit_code,unit_type,currency,price,status,net_size,gross_size,bedrooms,balcony,terrace,sort_order
DEMO-001,2+1,USD,500000,available,87,112,2,yes,no,1
```

Bu satır yalnızca format örneğidir.

| Sütun | Kural |
|---|---|
| unit_code | Kata ait benzersiz, değişmeden saklanacak daire kodu; SVG id ile birebir eşleşir |
| unit_type | Örneğin 1+1, 2+1, 3+1 |
| currency | USD, TRY, EUR veya GBP; yeni kayıt için gerekli |
| price | Onaylı pozitif toplam fiyat; bilinmiyorsa boş. Binlik ayırıcı ve para simgesi yok |
| status | available, reserved veya sold; yeni kayıt için gerekli ve doğrulanmış olmalı |
| net_size / gross_size | Net/brüt m²; ayrı ayrı sayısal değer; ondalık nokta |
| bedrooms | Yatak odası sayısı; örn. 2; boşsa sistem tipten çıkarabilir |
| balcony / terrace | yes, no veya bilinmiyorsa boş |
| sort_order | İsteğe bağlı görüntüleme sırası |
| orientation / view | Tutarlı ifadeler; birden fazla yön için dikey çizgi (\|) |
| payment_options | İsteğe bağlı açıklayıcı ödeme seçenekleri; yapılandırılmış bina ödeme planları ayrı yönetilir |

**Teknik kurallar:**
- UTF-8 CSV; virgül veya noktalı virgül ayraç desteklenir. Ondalık sayılarda nokta kullan.
- Dosya en fazla 500 veri satırı ve 4 MB. XLSX desteklenir; ilk standart çalışma sayfası, A–Z sütunları ve literal değerler kullanılır. Formül yerine hesaplanan değeri yaz.
- Kodları Excel'de metin olarak biçimlendir; baştaki sıfırları koru.
- Yeni kayıtlar için `floor_id`, `unit_id`, `version` boş bırakılabilir. Mevcut kayıtları güncellerken dışa aktarımdaki bu sütunları ve değerleri koru; eski sürüm çakışmalarına karşı önemlidir.
- Güncellemede mevcut değeri korumak için değiştirmeyeceğin sütunu tamamen çıkar. Boş hücre isteğe bağlı alanı temizleyebilir.
- CSV'de yer almayan daireler silinmez; “eksik satır = sil” anlamına gelmez.
- Yalnızca seçili katın kayıtlarını yükle. Tek dosyada karışık katlar kullanma.
- Önizleme (Preview) sonucunu kontrol et: yeni kayıt, güncelleme, hatalı satır, fiyat ve kod değişiklikleri. İşlem onayına geçmeden tüm satırların doğru olduğunu doğrula.
- Active reservation, stale version veya auditte hata çıkarsa zorlamadan dur. En yeni dışa aktarımı al ve yetkiliyle kontrol et.
- İşlem sonunda yeniden dışa aktarım alarak kayıtları CSV ile karşılaştır.

## 7. İnteraktif SVG kat planı — Inkscape

Kat planında her daire, tıklanabilir tek bir SVG öğesiyle temsil edilir. Mimari detaylar ayrı vektör çizimleri olabilir. Daire öğesinin benzersiz `id` değeri Portal'daki `unit_code` ile tam eşleşmelidir.

### Inkscape iş akışı
1. Orijinal PDF/SVG'yi aç veya içe aktar; doğru kat ve sayfayı seç.
2. Orijinal planı referans olarak koru, mümkünse ayrı kilitli katmanda tut. Ölçüleri veya duvar sınırlarını keyfî değiştirme.
3. Dairenin gerçek dış sınırını ayrı kapalı path/polygon olarak çiz. Ortak koridor, merdiven/asansör ve diğer dairelere taşma olmasın.
4. Her tıklanabilir şekli seçip **Object Properties / XML Editor** üzerinden ID'yi CSV'deki kodla eşleştir (ör. ARZU-001). Görünen yazı etiketi ile XML ID'nin farklı olduğunu unutma.
5. Kat planını okunaklı tut: ortak alanlar, daire sınırları ve gerekiyorsa onaylı daire kodu. Yazı şeklin üzerine konursa seçim testinde engel olup olmadığını kontrol et.
6. Sayfa ve `viewBox`, tüm planı kesmeden kapsasın. Basit path, polygon, rect ve text kullan; karmaşık dönüşümler ve görünüm bağımlılıklarını sadeleştir.
7. Editable Inkscape master dosyasını ayrı sakla; Portal için sade, kendi kendine yeterli SVG dışa aktar.
8. Portal güvenlik amacıyla SVG'yi yeniden oluşturur. Harici referanslar, raster görseller, stylesheet ve script'ler kaldırılır. İçte gömülü PNG/JPG'ye dayanan bir çizim yüklemeden sonra kaybolabilir. Yükleme için vektör elemanları ve doğrudan fill/stroke değerleri kullan.
9. SVG kodlarını CSV kodlarıyla çapraz kontrol et: yinelenen ID, yanlış büyük/küçük harf, boşluk, eksik daire veya fazla ID olmamalı.
10. Doğru katın çizim yükleme alanına SVG'yi yükle. **View drawing / Planı aç** ile sonucu gör. Ardından Developments (önceki adı Buildings) / Inventory üzerinden görüntüleyiciyi aç ve her daireyi tıkla.
11. Daire sonradan eklenirse güncellenen SVG'yi yeniden yükle ve tüm seçimleri test et. Yeni ofis çizimi eski kat SVG ekine göre önceliklidir.

Minimal format örneği (tasarım ölçüsü değildir):

```svg
<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 400 240">
  <rect x="0" y="0" width="400" height="240" fill="#ffffff"/>
  <path id="DEMO-001" d="M10 10 H190 V230 H10 Z"
        fill="#d1e7e5" stroke="#087b79" stroke-width="2"/>
  <path id="DEMO-002" d="M210 10 H390 V230 H210 Z"
        fill="#d1e7e5" stroke="#087b79" stroke-width="2"/>
</svg>
```

**Kalite şartı:** SVG bir seçim arayüzüdür, mimari doğruluk belgesi değildir. Basitleştirilmiş test çizimi gerçek mimari plan olarak müşteriye sunulamaz.

## 8. Her daire için ayrı iç plan

SVG kat planını yüklemek tek başına daireye ait ayrıntılı planı göstermez.

- Kaynak mimari dokümandan yalnızca ilgili daireyi net biçimde kırp veya onaylı ayrı planı kullan. Oda sınırları, etiket ve metrekareler okunmalı; komşu daire bilgileri karışmamalı.
- Görseli aynı daire koduyla JPG, PNG veya PDF olarak kaydet. Örn. ARZU-001.jpg.
- Manage stock altında doğru daireyi seç ve individual apartment plan alanına doğru dosyayı ekle. Ekranda bir toplu yükleme özelliği görünmüyorsa tek tek yükle; ZIP'in otomatik eşleştiğini varsayma.
- Yükleme sonrası Manage stock ekranında **Replace plan** görünse bile Inventory Viewer'da aynı daireyi seç; **Selected Unit Plan / Plan Preview** bölümünde ilgili iç planın açıldığını kontrol et. PDF için **Open Full Plan** bağlantısını doğrula.
- Başka bir daireye (özellikle planı olmayan bir daireye) geç ve önceki planın ekranda kalmadığını kontrol et. Planı değiştirdiğinde yeni dosyanın göründüğünü doğrula.
- Yükleme başarılı görünüyor ancak görüntüleyici planın bulunamadığını bildiriyorsa, aynı dosyayı tekrar tekrar yükleme veya SVG/CSV'yi değiştirme. Proje, bina, kat, daire kodu, dosya adı ve hata mesajını Mustafa'ya ilet. 24 Aralık 2026 tarihinde ARZU-004 örneğinde bağlantı kaydının doğru olduğu, görüntüleyicinin sayısal medya ID'sini çözümleyemediği doğrulandı. Yazılım düzeltmesinin canlı ortamda uygulanması ve ekran kontrolü henüz teyit edilmedi.
- PDF ve resim görünümü farklı olabilir. Görsel çok küçük/okunaksızsa kaynak kalitesini artır; eksik metni uydurma.
- Aynı tipte veya ayna simetrili dairelerin planı gerçekten farklı olabilir. Onay olmadan bir dairenin planını başka daireye kopyalama.

## 9. Fiyatlandırma

Onaylı toplam fiyat listesi varsa onu kullan. Yalnızca m² birim fiyatı verildiyse fiyatın hangi alana uygulanacağını (brüt/net), para birimini ve varsa kat/cephe/prim farklarını doğrula.

**Toplam fiyat = onaylı m² × onaylı birim fiyat** (herhangi bir ek prim/indirim ancak açıkça onaylanmışsa uygulanır).

Fiyat güncellemesi CSV'si sadece gerekli sütunları içerebilir; mevcut dışa aktarımın kimlik ve version sütunlarını mümkünse koru. Önizlemede beklenmedik başka alan değişikliği olmadığını kontrol et. Para birimini aynı anda güncelliyorsan bütün değerleri kontrol et; Portal otomatik kur dönüşümü yapmaz.

**Manage stock toplu fiyat işlemleri:** Seçili görünen daireler üzerinden yüzdelik fiyat değişikliği yapılabilir. Filtre değiştirmek seçimi temizler. İşleme başlamadan yeni fiyat listesini ve seçili kodları Mustafa'ya onaylat. Farklı para birimlerinden toplamları birleştirme. Aktif rezervasyon varsa değişiklik engellenebilir.

## 10. Arzu zemin kat — 21 Aralık 2026 test örneği

Bu örnek gerçek eğitim sırasında kullanılan dosyalardan doğrulanmıştır. Test sırasında daire kodları atanmış; ilk CSV'de durumlar reserved olarak konulmuştu. Bu durum ve kodlar resmi bağımsız bölüm numaraları veya güncel satış müsaitliği olarak kabul edilmemelidir.

| Kod | Tip | Net m² | Brüt m² | Test fiyatı (USD) |
|---|---|---:|---:|---:|
| ARZU-001 | 2+1 | 58.98 | 100.50 | 502500 |
| ARZU-002 | 2+1 | 58.98 | 100.50 | 502500 |
| ARZU-003 | 1+1 | 40.64 | 72.10 | 360500 |

Kullanılan fiyatlandırma: 5.000 USD/brüt m². Fiyat kontrolü: 100.50 × 5000 = 502500; 72.10 × 5000 = 360500.

Güncelleme örneği (testte kullanılan fiyat sütunları; indeks, uygulama için zorunlu alan olarak kabul edilmez):

```csv
unit_code,currency,price
ARZU-001,USD,502500
ARZU-002,USD,502500
ARZU-003,USD,360500
```

Kaynak test dosyaları:
- Arzu-Ground-Units.csv (3 satır, ilk testte TRY ve boş fiyat; reserved durumuyla)
- Arzu-Ground-Portal-Test.svg (üç eşleşen SVG path ID içeren basitleştirilmiş deneme)
- Arzu-Ground-Pricing.csv (USD fiyat güncellemesi)
- Arzu-Ground-Apartment-Plans.zip (ayrı daire planları için paket; ARZU-001.jpg, ARZU-002.jpg ve ARZU-003.jpg)

Test zinciri: önce daire kayıtları + kat SVG'si, sonra fiyat güncellemesi, son olarak ayrı daire planları. Zemin kat import ve fiyat güncellemesinin çalıştığı bildirildi; ayrı daire planlarının canlı ekrana yüklenmesi bu belgede bağımsız olarak doğrulanmamıştır.

## 11. Satış ofisi modülleri

Her özelliği yalnızca mevcut sürümde görünür ve rolün tarafından izinli ise kullan. Gerçek satış, ödeme, müşteri mesajı veya sözleşme işlemleri için Mustafa'nın onaylı prosedürünü izle.

| Ekran | Kullanım |
|---|---|
| Team overview / My day | Ekip/kişisel işler ve takip |
| Clients, Pipeline | Müşteri kayıtları, talepler, aşamalar, eşleşen daireler |
| Schedule / Calendar | Randevu ve görevler |
| Response queue | İlk cevap bekleyen talepler; gönderilen gerçek arama/WhatsApp/e-posta kaydı ile takip |
| Developments / Inventory | Proje → bina seçimi, kat seçimi, daire arama, filtreler, karşılaştırma, plan ve fiyat kontrolü |
| Reservations | Geçici hold ve yönetici onayı; gerçek müsaitlik kontrolü |
| Contracts | Onaylı rezervasyondan sözleşme kaydı (yetkili yönetici) |
| Reports / Performance | Faaliyet/performans raporları; gösterilen para birimleri ayrı değerlendirilir |
| Manage stock | Daire envanteri, CSV, kat çizimleri, ayrı planlar, History |
| Payment plans | Bina bazında onaylı ödeme planı kuralları |
| Presentation | Onaylı görseller ve sunum araçları |
| Project settings | Proje/ofis görünümü ve ayarları; yetkili kapsamda |

### Proje ve bina seçimi

**PR #1806 — uygulama hazır, canlı yayında ve test edildiği henüz doğrulanmadı.** Yeni sürümde Sales office altında **Developments / Projeler** menüsü eski Buildings menüsünün yerini alır. Eski `?office=buildings` bağlantısı çalışmaya devam eder.

1. Proje kartını bul (ör. Etiler). Yalnızca o projeye bağlı yayınlanmış bloklar seçim listesinde görünür.
2. Doğru Building / Blok seçimini yap (ör. A Block) ve **Open viewer** ile görüntüleyiciyi aç. Tek blok varsa otomatik seçilir. Yayınlanmış binası olmayan projeden görüntüleyici açılmaz.
3. Atanmamış eski bloklar **Unassigned buildings** altında kalır; yetkiliysen Manage stock → Assign building ile ilişkilendir. Aynı isimli blokları proje ve kayıt bağlamına göre ayırt et.
4. Inventory ve Payment plans ekranlarında önce Development, sonra Building seç. Görüntüleyicide proje gruplarına göre blok değiştirilebilir. **Back to developments** ile proje kartlarına dön. Son seçim tarayıcıda site ve kullanıcı bazında hatırlanır; başka cihazda aynı seçim garanti değildir.
5. Proje seçimi kendi başına ek yetki vermez. **Pera staff** hesabında bina kısıtlaması varsa proje kartlarında ve görüntüleyicide yalnızca izin verilen bloklar listelenir. Eksik bir blok için yöneticiye başvur, bina atamalarını değiştirme.

### Müşteri, arama ve teklif
- Mevcut müşteriyi önce telefon/e-posta ile ara; çift kayıt oluşturma. Çelişen sahiplik/kimlik durumunda yönetici incelemesi iste.
- İhtiyaç alanlarını gerçek müşteri beyanından doldur. Para birimi, bütçe, tip, kat, alan, yön ve ödeme bilgilerini doğrula.
- Developments / Inventory üzerinden önce proje ve binayı seç; katı seç ve plan üzerinde daireyi aç. Karşılaştırmaya ekle; farklı müşteri öncesi karşılaştırmayı temizle.
- **Create Client Quote → Find existing client** alanında yetkili olduğun Portal müşteri kayıtlarını ad, e-posta, telefon veya kayıt ID'siyle ara. Listeden seçince bilgiler otomatik dolar; paylaşılan teklif yalnızca müşteri adını gösterir, kayıtlı telefon ve e-posta paylaşılmaz. Yeni müşteri için **Use manual client details** seçeneğini kullan. CRM kayıtları ayrıca aktarılmadıkça bu aramada yer almaz.
- Teklif, yeni müşteri, müşteri düzenleme, resepsiyon ve acente yönlendirme formlarında telefon alanının yanındaki **Country code** listesinden ülke kodunu seç ve ulusal numarayı gir (ör. +90 TR — Türkiye, +44 GB — United Kingdom). Mevcut veya yapıştırılan tam numaranın kodu birden fazla ülkeye aitse seçenek ülke kısaltmalarını gösterir (ör. +44 GB/GG/IM/JE); sırf telefon koduna bakarak ülke seçimi yapılmaz. Başındaki uluslararası kodu tekrarlama; tam +numarayı da yapıştırabilirsin. Mevcut müşteri telefonunu değiştirmediysen kayıt korunur.
- Compare tablosunda alan adları ve değerler açık/koyu temada okunaklı olmalı. Telefonda daire sütunlarını yatay kaydırırken soldaki alan adları sabit kalır. Tema değişiminden sonra satırlar okunamıyorsa ekran görüntüsü ile bildir.
- Guide Price tutarı binlik ayırıcı ile görünür (ör. 360,500 USD); bu yalnızca gösterim biçimidir.
- Teklif hazırlarken fiyat, para birimi, plan, müsaitlik, ödeme şekli ve geçerlilik süresini doğrula. Oluşturulan teklif mevcut fiyat/plan snapshot'ıdır; stok güncellemesi eski teklifi değiştirmez.
- Teklif tek başına daireyi rezerve etmez. Aktif hold başka danışmanların teklif oluşturmasını engelleyebilir.

### Rezervasyon ve ödeme planları
- available = müsait, reserved = rezerve, sold = satıldı. Durumu yalnızca doğrulanmış satış ofisi talimatıyla değiştir.
- CSV'deki manuel reserved durumu süreli müşteri rezervasyonu değildir. Canlı geçici hold için satış görüntüleyicisi kullanılır.
- Geçici hold, yetkili yönetici onayına kadar süreli olabilir. Varsayılan süre dokümanda 24 saat, gerçek ayar farklı olabilir.
- Onay, ret, iptal ve ödeme kaydı yetkili yöneticiye tabidir. Sebep gir; ödeme alındığını kanıt olmadan işaretleme. Sistem gerçek para transferi, tahsilat veya iade yapmaz.
- Bina bazlı Payment plans altında yalnızca onaylı peşinat, indirim ve taksit aylarını gir. Örnek nakit/12/24 ay satırları onaylanmış ticari teklifler değildir. Hesaplanan toplam ve taksitleri kontrol et.
- Sözleşme kaydı hukuki imza veya banka mutabakatı yerine geçmez; muhasebe/yönetici onayı al.

### Mimari 3D ve sunum (ileri seviye)

**Generate 3D model from floor plans — planlardan otomatik şematik model:** Manage stock ekranında proje ve binayı seç, ardından **Generate 3D model from floor plans** düğmesini aç. Mevcut SVG'lerdeki daire kodları ve Portal kayıt kimlikleri otomatik eşleştirilir. Varsayılan görünüm genişliği 20 m, kat yüksekliği 3,2 m'dir; bunlar ölçüm değildir. Gerekirse kat bazında genişliği, X ve derinlik kaymasını düzenle. **Generate preview** ile kat/daire kapsamını ve patlatılmış 3D önizlemeyi incele. Planı olmayan, boş, kat numarası belirsiz veya desteklenmeyen daire şekli bulunan katlar gerekçesiyle atlanır; veri uydurulmaz. Desteklenen çizimler: tek kapalı düz çizgili path, polygon ve basit rect (tek şekilli grup ve temel dönüşümler dahil). Eğrili veya birden çok dış hattı olan daireleri önce sadeleştir. Kat dış zarfı daire poligonlarının dışbükey zarfıdır; gerçek bina cephesi değildir.

**Download JSON** ile taslağı al; mevcut model varsa **Download current JSON** ile önceden kaydet. **Save 3D model** için inceleme kutusunu işaretle. Kaydetmek mevcut modeli (varsa fotoğraf, tur, oda ve güneş verilerini de) değiştirir; 2D dosyaları ve stok kayıtlarını değiştirmez. Sonrasında satış ekranında 3D seçimin doğru daireyi açtığını doğrula. Kat planı değişirse model oluşturmayı tekrar çalıştır; otomatik olarak mevcut modeli değiştirmez. Önizlemeden sonra veriler değişmişse yeniden önizleme gerekir. Bu özellik kaynak kodda uygulanmıştır; canlı sürüm ve yetki doğrulaması gerekir.

Ölçülü geometri için resmi dokümandaki JSON formatı gerekir: gerçek WP kat/daire ID'leri, metre cinsinden ortak koordinat sistemi, kat yüksekliği ve çevre/daire poligonları. CAD dosyasını doğrudan 3D model olarak yükleme. Ölçeksiz seçim SVG'lerinden oluşturulan modelde JSON kaynağı `source: schematic` olarak işaretlenir. Bu model yaklaşık şekil ve hizalama gösterir, ölçülü değildir; pusula ve güneş değerlendirmesi kullanılmaz. Daire ve kat kimliklerini CSV ile doğrula ve eksik kat/daireleri uydurma. Canlı kullanım için model ve 2D planı birlikte kontrol et. Doğrulanmamış örnek geometriyi gerçek bina, manzara veya güneş garantisi olarak sunma. 3D işini temel 2D/CSV süreci tamamlandıktan ve Mustafa onayladıktan sonra ele al.

## 12. Kalite kontrol listesi — her kat için

- [ ] Doğru proje, bina ve kat seçildi; sayı/etiket doğru.
- [ ] Kaynak planın revizyonu ve fiyat listesinin tarihi kayıtlı.
- [ ] Resmi daire kodları ve daire sayısı doğrulandı.
- [ ] CSV yeni/güncellenen kayıtlarının önizlemesi doğru.
- [ ] Net/brüt alan, tip ve fiyatlar onaylı listeyle aynı.
- [ ] Para birimi ve müsaitlik doğru; aktif rezervasyon kontrol edildi.
- [ ] SVG tam görünür, daire sınırları doğru, tüm ID'ler benzersiz.
- [ ] Her daireye tıklandığında doğru kod ve doğru bilgiler çıkıyor.
- [ ] Her daireye ayrı plan yüklendi; plan doğru ve okunaklı.
- [ ] Karşılaştırma, filtreleme ve test teklif önizlemesi doğru.
- [ ] Güncel CSV dışa aktarımı ve orijinal/işlenmiş kaynaklar saklandı.
- [ ] Eksiklikler yazıldı; proje müşteri sunumuna açılmadan yetkili onayı alındı.

## 13. Sorun giderme ve Mustafa'ya eskalasyon

| Durum | İlk kontrol |
|---|---|
| Access denied | URL, oturum ve rol; tekrar tekrar rol veya giriş denemesi yapma |
| Manage stock görünmüyor | Portal Administrator rolü ve seçili site; Mustafa'ya bildir |
| SVG boş veya detay eksik | viewBox, sade vektör, SVG temizleyicisinin çıkardığı görsel/CSS, yanlış kat |
| Daire tıklanmıyor | CSV unit_code = SVG id eksiksiz mi? ID yineleniyor mu? Daire doğru kata bağlı mı? |
| Yanlış daire seçiliyor | Daire shape'i ve metin etiketi, SVG eşleşmesi ve kodlar |
| Daire planı açılmıyor | Ayrı JPG/PNG/PDF doğru daire kaydına yüklendi mi? |
| Fiyat görünmüyor veya yanlış | price/currency, ondalık/ayraç, net/brüt hesabı, doğru kat, son CSV önizlemesi |
| Import başarısız | Gerçek hata metnini al; şablon, karakter kodlama, gerekli sütunlar, dosya boyutu, stale version |
| Rezervasyon/fiyat çakışması | Aktif hold/rezervasyon ve güncel dışa aktarım; zorlama |
| Ekran dokümandan farklı | Yeni ekran görüntüsü al; tahmin yürütmeden sürüm/fonksiyon değişikliğini bildir |

Eskale ederken şu formatı kullan:

```text
Tarih/saat:
Kullanıcı rolü:
Portal URL'si:
Proje / bina / kat / daire kodu:
Yapılmak istenen işlem:
Beklenen sonuç:
Gerçekte görülen sonuç ve hata metni:
Tekrar oluşturma adımları:
İlgili dosya adı / sürümü:
Kişisel verileri gizlenmiş ekran görüntüsü:
Daha önce denenmiş adımlar:
```

WordPress CLI, sunucu terminali, SQL, GitHub, eklenti dosyaları veya sistem ayarları Hilal'in eğitim kapsamında değiştirilmez. Asistan, çözüm için Mustafa'ya anlaşılır teknik görev tanımı hazırlayabilir. Yetkisiz bir kullanıcının erişemediği işlev için güvenlik denetimini aşmaya çalışma.

## 14. Kaynaklar ve güncellik

Bu sürüm mevcut Pera Portal GitHub dokümanları ve Arzu test dosyalarına göre hazırlanmıştır. GitHub ana dalı her zaman canlı sitedeki sürümle aynı olmayabilir. Bu doküman eğitim ve operasyon için hazırlanmıştır; kaynak kodu veya gerçek ekran farklı davranırsa kontrol iste.

- [Viewer CSS](https://github.com/7mus7y-dotcom/pera-wp/blob/main/wp-content/plugins/pera-portal/assets/dist/portal-viewer.css) — 1.6 karşılaştırma tablosunun açık/koyu tema renkleri.
- [Desk API](https://github.com/7mus7y-dotcom/pera-wp/blob/main/wp-content/plugins/pera-portal/includes/desk/api.php) ve [Phone field](https://github.com/7mus7y-dotcom/pera-wp/blob/main/wp-content/plugins/pera-portal/assets/dist/phone.js) — 1.5 teklif müşteri arama ve ortak ülke kodu alanı; 1.7 ülke kısaltmaları.
- [Inventory API](https://github.com/7mus7y-dotcom/pera-wp/blob/main/wp-content/plugins/pera-portal/includes/inventory/api.php) ve [Viewer](https://github.com/7mus7y-dotcom/pera-wp/blob/main/wp-content/plugins/pera-portal/assets/dist/portal-viewer.js) — 1.4 stok adı düzenleme ve boş bina ekranı.
- [INVENTORY.md](https://github.com/7mus7y-dotcom/pera-wp/blob/main/wp-content/plugins/pera-portal/INVENTORY.md) — stok, SVG, CSV, planlar.
- [Inventory stock](https://github.com/7mus7y-dotcom/pera-wp/blob/main/wp-content/plugins/pera-portal/includes/inventory/stock.php) ve [Inventory UI](https://github.com/7mus7y-dotcom/pera-wp/blob/main/wp-content/plugins/pera-portal/assets/dist/inventory.js) — 1.10 boş proje silme ve yönetici denetimi (Trello #331).
- [ARCHITECTURE.md](https://github.com/7mus7y-dotcom/pera-wp/blob/main/wp-content/plugins/pera-portal/ARCHITECTURE.md) — roller ve 3D.
- [SEARCH.md](https://github.com/7mus7y-dotcom/pera-wp/blob/main/wp-content/plugins/pera-portal/SEARCH.md) — filtreler, daire karşılaştırma.
- [PAYMENTS.md](https://github.com/7mus7y-dotcom/pera-wp/blob/main/wp-content/plugins/pera-portal/PAYMENTS.md) — ödeme planları.
- [RESERVATIONS.md](https://github.com/7mus7y-dotcom/pera-wp/blob/main/wp-content/plugins/pera-portal/RESERVATIONS.md) — rezervasyon/hold.
- [LEAD-INTAKE.md](https://github.com/7mus7y-dotcom/pera-wp/blob/main/wp-content/plugins/pera-portal/LEAD-INTAKE.md) ve [LEAD-ROUTING.md](https://github.com/7mus7y-dotcom/pera-wp/blob/main/wp-content/plugins/pera-portal/LEAD-ROUTING.md) — müşteri iş akışı.
- [RELEASE.md](https://github.com/7mus7y-dotcom/pera-wp/blob/main/wp-content/plugins/pera-portal/RELEASE.md) — sürüm özellikleri ve sınırlar; ileri modüllerin canlı kullanım onayı ayrıca doğrulanmalıdır.
- [PR #1807](https://github.com/7mus7y-dotcom/pera-wp/pull/1807) — Pera staff uygulama izinleri ve davet akışı.
- [PR #1806](https://github.com/7mus7y-dotcom/pera-wp/pull/1806) — proje öncelikli satış ofisi navigasyonu; canlı kullanım ve test durumu ayrıca teyit edilir.
- [PR #1804](https://github.com/7mus7y-dotcom/pera-wp/pull/1804) — rol ve giriş hatası düzeltmesi; canlı durum ayrıca teyit edilir.
- Arzu-Ground-Units.csv, Arzu-Ground-Portal-Test.svg ve Arzu-Ground-Pricing.csv — 21 Aralık 2026 test kaynakları.

Portal yeni işlevler aldıkça rehber güncellenmeli; değişen ekranlar ve iş akışları ayrı ayrı doğrulanmalıdır. Operatör eğitim sohbeti yalnızca güncel onaylı dosyayı temel almalıdır.


