<?php
defined('ABSPATH') || exit;

function pera_suite_dictionary()
{
    if (get_option('pera_office_language','en')!=='tr') return [];
    return [
        'Workspace'=>'Çalışma alanı','Insights'=>'Analiz','Administration'=>'Yönetim','Compact menu'=>'Dar menü','Print'=>'Yazdır','Dark mode'=>'Karanlık mod',
        'Team overview'=>'Ekip özeti','My day'=>'Günüm','Clients'=>'Müşteriler','Pipeline'=>'Satış süreci',
        'Schedule'=>'Ajanda','Reports'=>'Raporlar','Inventory'=>'Stok','Buildings'=>'Bloklar','Developments'=>'Projeler',
        'Unassigned buildings'=>'Atanmamış bloklar','No published developments yet.'=>'Henüz yayınlanmış proje yok.',
        'No published buildings yet.'=>'Henüz yayınlanmış blok yok.','Open viewer →'=>'Görüntüleyiciyi aç →',
        '1 building'=>'1 blok','{count} buildings'=>'{count} blok','Back to developments'=>'Projelere dön','Calendar'=>'Takvim',
        'Task rules'=>'Görev kuralları','Agencies'=>'Acenteler','Communications'=>'İletişim','Reception'=>'Resepsiyon',
        'Contracts'=>'Sözleşmeler','Performance'=>'Performans','Presentation'=>'Sunum','Setup'=>'Kurulum',
        'Manage stock'=>'Stok yönetimi','Payment plans'=>'Ödeme planları','Reservations'=>'Rezervasyonlar',
        'Lead routing'=>'Talep dağıtımı','Response queue'=>'Yanıt bekleyenler','Staff accounts'=>'Personel hesapları',
        'Project settings'=>'Proje ayarları','Reset password'=>'Şifre yenile','Sign out'=>'Çıkış yap','Sign in'=>'Giriş yap',
        'Sales office'=>'Satış ofisi','Forgot your password?'=>'Şifrenizi mi unuttunuz?','Menu'=>'Menü',
        'New lead'=>'Yeni talep','Find clients'=>'Müşteri ara','Find leads'=>'Talep ara','Advisor'=>'Danışman','Name'=>'Ad soyad',
        'Phone with country code'=>'Ülke kodu ile telefon','Email'=>'E-posta','Stage'=>'Aşama','Lead source'=>'Talep kaynağı',
        'Campaign'=>'Kampanya','Edit client'=>'Müşteriyi düzenle','Create lead'=>'Talep oluştur','Save changes'=>'Değişiklikleri kaydet',
        'Edit'=>'Düzenle','Back'=>'Geri','Cancel'=>'İptal','Close'=>'Kapat','Apply changes'=>'Uygula','Building'=>'Blok',
        'Floor'=>'Kat','Development'=>'Proje','New building'=>'Yeni blok','New development'=>'Yeni proje','New floor'=>'Yeni kat',
        'Danger zone'=>'Tehlikeli işlemler','Delete development'=>'Projeyi sil','Move to Trash'=>'Çöp kutusuna taşı',
        'Move “{name}” to WordPress Trash?'=>'“{name}” projesi WordPress çöp kutusuna taşınsın mı?',
        'Type the development name to confirm'=>'Onaylamak için proje adını yazın',
        'Enter the current development name exactly to confirm.'=>'Onay için mevcut proje adını aynen yazın.',
        'No buildings, apartments, media, quotes or reservations will be deleted. Only an empty development can be removed.'=>'Bloklar, daireler, medya, teklifler veya rezervasyonlar silinmez. Yalnızca boş projeler silinebilir.',
        'Linked buildings: {count}. All buildings, including drafts and trashed buildings, must be reassigned or resolved first.'=>'Bağlı bloklar: {count}. Taslak ve çöp kutusundakiler dahil tüm bloklar önce başka bir projeye atanmalı veya durumları çözülmelidir.',
        'This development is empty. Deletion moves it to WordPress Trash and leaves all other records untouched.'=>'Bu proje boş. Silme işlemi projeyi WordPress çöp kutusuna taşır; diğer kayıtlara dokunmaz.',
        'WordPress Trash must be enabled before deleting a development.'=>'Proje silmek için WordPress çöp kutusu etkin olmalıdır.',
        'Development moved to Trash'=>'Proje çöp kutusuna taşındı','Select a development'=>'Proje seçin',
        'Select a development to manage stock.'=>'Stok yönetimi için bir proje seçin.',
        'New apartment'=>'Yeni daire','Apartment'=>'Daire','Availability'=>'Müsaitlik','Status'=>'Durum','Search apartments'=>'Daire ara',
        'Search units'=>'Birim ara','Save activity'=>'Kaydet','Activity'=>'Etkinlik','Description'=>'Açıklama','Start viewing'=>'Sunuma başla',
        'Today'=>'Bugün','Next'=>'İleri','Previous'=>'Geri','Refresh'=>'Yenile','Complete'=>'Tamamla','Move to'=>'Aşamaya taşı',
        'Full screen'=>'Tam ekran','View'=>'Görüntüle','From'=>'Başlangıç','Through'=>'Bitiş','History'=>'Geçmiş','View drawing'=>'Planı aç',
        'Customer'=>'Müşteri','Apartment requirements'=>'Daire tercihleri','Purchase'=>'Satın alma','Attribution and consent'=>'Kaynak ve izin',
        'Nationality'=>'Uyruk','Preferred language'=>'Tercih edilen dil','Apartment type'=>'Daire tipi','Country of residence'=>'İkamet ülkesi',
        'Minimum budget'=>'En düşük bütçe','Maximum budget'=>'En yüksek bütçe','Currency'=>'Para birimi','Enquiry message'=>'Talep mesajı',
        'Lead temperature'=>'İlgi düzeyi','Preferred block'=>'Tercih edilen blok','Minimum floor'=>'En düşük kat','Maximum floor'=>'En yüksek kat',
        'Client or advisor'=>'Müşteri veya danışman','Approve'=>'Onayla','Reject'=>'Reddet','Release'=>'Serbest bırak','Reason'=>'Gerekçe',
        'Sales office name'=>'Satış ofisi adı','Save branding'=>'Kaydet','Save plans'=>'Planları kaydet','Add plan'=>'Plan ekle',
    ];
}

function pera_suite_label($label)
{
    return pera_suite_dictionary()[$label] ?? $label;
}

pera_suite_module('setup','Setup',static function () {
    return current_user_can('manage_options') && pera_portal_current_user_can_access();
},static function ($data,$write) {
    if ($write) {
        $language=$data['language'] ?? '';
        pera_suite_require(in_array($language,['en','tr'],true),'Choose a supported language.');
        $result=pera_office_api_settings(new class($data) {
            private $input;
            public function __construct($data) { $this->input=$data; }
            public function get_json_params() { return $this->input; }
        });
        if (is_wp_error($result)) return $result;
        update_option('pera_office_language',$language);
        return ['saved'=>true];
    }
    $checks=[
        'HTTPS'=>is_ssl(),'Pretty permalinks'=>(bool)get_option('permalink_structure'),
        'Dedicated Portal access'=>PERA_PORTAL_ACCESS_MODE==='dedicated_cap',
        'PHP DOM'=>class_exists('DOMDocument'),'PHP ZIP'=>class_exists('ZipArchive'),
        'Reservation storage'=>get_option('pera_portal_reservation_schema')==='1',
        'Lead storage'=>get_option('pera_desk_leads_schema')==='1',
        'Response storage'=>get_option('pera_response_schema')==='1',
        'Office storage'=>get_option('pera_office_records_version')==='1',
        'Response job scheduled'=>(bool)wp_next_scheduled('pera_response_tick'),
        'Weekly report scheduled'=>(bool)wp_next_scheduled('pera_weekly_report'),
        'Published buildings'=>(int)wp_count_posts('pera_building')->publish>0,
        'Published apartments'=>(int)wp_count_posts('pera_unit')->publish>0,
    ];
    return ['checks'=>$checks,'language'=>get_option('pera_office_language','en'),'brand'=>pera_office_brand(),'timezone'=>wp_timezone()->getName()];
});
