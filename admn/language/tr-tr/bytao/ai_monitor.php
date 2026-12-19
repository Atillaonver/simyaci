<?php
// Heading
$_['heading_title']    = 'Yapay Zekâ Yönetimi';

// Text
$_['text_success']     = 'Başarılı: Yapay zeka ayarları güncellendi!';
$_['text_edit']        = 'Ayarları Düzenle';

// Entry
$_['entry_api_key']    = 'API Anahtarı';
$_['entry_model']      = 'Model';
$_['entry_status']     = 'Durum';

// Help
$_['help_api_key']     = 'Boş bırakılırsa sistem API çağrısı yapmadan varsayılan durum metnini döndürür.';
$_['help_model']       = 'Örnek: gemini-2.5-flash';

// Error
$_['error_permission'] = 'Uyarı: Bu ayarları düzenleme yetkiniz yok!';

$_['prompt_note'] = 'İzleme notu';
$_['prompt_meta_title'] = 'Meta başlık';
$_['prompt_meta_description'] = 'Meta açıklama';
$_['prompt_meta_keyword'] = 'Anahtar kelimeler';
$_['prompt_seo_url'] = 'SEO URL';
$_['prompt_meta_bundle'] = 'Toplu SEO · JSON';
$_['prompt_editor_product'] = 'Ürün';
$_['prompt_editor_category'] = 'Kategori';
$_['prompt_editor_blog'] = 'Blog';
$_['prompt_editor_news'] = 'Haber';
$_['prompt_editor_information'] = 'Bilgi sayfası';
$_['prompt_editor_page'] = 'Sayfa';
$_['prompt_editor_general'] = 'Genel içerik';
$_['prompt_keyword_density'] = 'Kelime yoğunluğu';
$_['prompt_keyword_optimization'] = 'Kelime optimizasyonu';
$_['prompt_title_optimization'] = 'Başlık optimizasyonu';
$_['text_library']='Prompt kütüphanesi';
$_['text_install']='Tabloları oluştur ve başlangıç şablonlarını yükle';
$_['text_save']='Yeni sürümü etkinleştir';
$_['text_history']='Sürüm geçmişi';
$_['text_default']='Başlangıç şablonu';
$_['text_help']='Son kayıt hemen kullanılır. Kaynak metin ayrı gönderilir. {language} çıktı dilini belirtir. Toplu SEO için dört JSON anahtarını, editör için HTML biçimini koruyun.';
$_['text_usage']='Kullanım ve tahmini maliyet';
$_['text_days']='gün';
$_['text_rates']='Model tarifesi · 1 milyon token başına USD';
$_['text_price_help']='Geçmiş çağrılar son kaydedilen tarifeyle hesaplanır. Çıkış ücretine düşünme tokenları dahildir. Önbellek fiyatı bilinmiyorsa boş bırakın.';
$_['text_input']='Giriş';
$_['text_cached']='Önbellek';
$_['text_output']='Çıkış';
$_['text_thought']='Düşünme';
$_['text_calls']='Çağrı';
$_['text_version']='Sürüm';
$_['text_missing']='Eksik veri';
$_['text_total']='Toplam USD';
$_['text_average']='USD / çağrı';
$_['text_empty']='Seçilen dönemde bu prompt için kayıt bulunamadı.';
$_['text_unknown']='Hesaplanamadı';
$_['error_rates']='Model adını ve birim fiyatları kontrol edin.';
$_['error_result']='Prompt yanıtı alınamadı. Türü, metni ve AI ayarlarını kontrol edin.';

$_['error_access']='Erişim izniniz yok.';
$_['error_body']='Şablon boş olamaz ve 48.000 baytı aşamaz.';
$_['text_upgrade']='Değerlendirme tablosunu oluştur';
$_['text_compare']='Sürüm karşılaştırması';
$_['text_review']='Yanıtı değerlendir';
$_['text_accuracy']='Doğruluk';
$_['text_quality']='İçerik kalitesi';
$_['text_cost_score']='Maliyet puanı';
$_['text_overall']='Genel puan';
$_['text_rated']='Değerlendirilen';
$_['text_source']='Kaynak metin';
$_['text_answer']='Gemini yanıtı';
$_['text_method']='Genel puan 100 üzerinden hesaplanır. Doğruluk %50, içerik kalitesi %30 ve maliyet %20 ağırlıktadır. Aynı model ve işlem için seçilen dönemin en düşük ortalama maliyeti 100 puan alır. Diğer sürümlerin puanı bu maliyetin kendi ortalamalarına oranıdır. Tek sürümde maliyet puanı 100 olur. Eksik ölçümlerde genel puan gösterilmez.';
$_['text_scale']='Kaynağa uygunluğu ve anlatım kalitesini ayrı ayrı puanlayın. 1 zayıf, 3 kısmen yeterli, 5 çok iyi. Aynı yanıtı tekrar puanlamak önceki değerlendirmenizi günceller.';
$_['text_recent']='Oturum kapasitesine göre son 12 üretime kadar seçili işleme ait kayıtlar gösterilir. Kaynak ve ham yanıt önizlemeleri 12.000 karakterle sınırlıdır.';
$_['text_none']='Bu işlem için oturumda değerlendirilecek yanıt bulunmuyor.';
$_['error_review']='Yanıt bu oturumda bulunamadı veya puanlar geçersiz.';

$_['text_lab']='Şablon Testi ve Oluşturma';
$_['text_new_name']='Yeni şablon adı';
$_['text_lab_body']='Şablon metni';
$_['text_lab_source']='Örnek girdi';
$_['text_lab_language']='Yanıt dili';
$_['text_lab_try']='Gemini ile test et';
$_['text_lab_create']='Yeni şablon olarak ekle';
$_['text_lab_clear']='Boş şablon';
$_['text_lab_copy']='Seçili şablonu kopyala';
$_['text_lab_help']='Sıfırdan başlayın veya seçili şablonu kopyalayın. {language} seçilen dil ile değiştirilir. Örnek girdi ayrı gönderilir ve yeni şablonun parçası olmaz.';
$_['text_lab_cost']='Her test bir Gemini çağrısı yapar ve ücretli olabilir. Testler üretim puanlarına dahil edilmez. Kaydetmek için test yapmak gerekmez.';
$_['text_lab_running']='Yanıt bekleniyor…';
$_['text_lab_result']='Test sonucu';
$_['text_lab_tokens']='Token';
$_['text_lab_price']='Tahmini USD';
$_['text_custom']='Özel şablonlar';
$_['error_create']='Benzersiz bir ad girin (en fazla 100 karakter). Şablon metni boş olamaz ve 48.000 baytı aşamaz.';
$_['error_lab']='Test tamamlanamadı. Oturumu, metin uzunluğunu ve AI ayarlarını kontrol edin.';
$_['text_api']='API ve Model';
$_['text_api_help']='Gemini anahtarı ve etkin model AI Monitor üzerinden yönetilir. Anahtarı değiştirmek istemiyorsanız alanı boş bırakın.';
$_['text_api_ready']='Anahtar tanımlı';
$_['text_api_empty']='Anahtar tanımlanmamış';
$_['text_api_permission']='API ayarlarını düzenlemek için setting/setting değiştirme yetkisi gerekir.';
$_['text_api_saved']='API ve model ayarları kaydedildi.';


$_['text_refresh_models']='Modelleri yenile';
$_['text_model_list']='Kayıtlı API anahtarıyla Gemini’den model listesini alın. Yeni anahtar girdiyseniz önce kaydedin. Listeyi yenilemek etkin modeli değiştirmez.';
$_['text_models_found']='Listelenen model sayısı';
$_['text_lab_model']='Test modeli';
$_['text_active_model']='Etkin model';
$_['error_models']='Model listesi alınamadı. Kayıtlı API anahtarını ve bağlantıyı kontrol edin. Önceki liste korundu.';
$_['error_api']='Listeden geçerli bir model seçin ve API anahtarını kontrol edin.';

$_['text_templates']='Şablonlar';
$_['text_monitor']='İzleme';
$_['text_content_group']='İçerik';
$_['text_analysis']='Analiz';
$_['text_guide']='Puanlar nasıl hesaplanır?';
$_['text_editor']='Prompt metni';
$_['text_price_group']='Model tarifeleri';

$_['text_short_lab']='Test ve ekle';
$_['text_short_library']='Kütüphane';

$_['text_model_current']='Etkin';
$_['text_model_free']='Ücretsiz katman';
$_['text_free_help']='Yeşil etiket, ücretsiz katmanı doğrulanan modelleri gösterir. Ücretlendirme hesabınıza ve kotanıza bağlıdır. Etiketsiz modellerin ücreti doğrulanmamıştır.';

$_['text_bindings']='Örnek değişken değerleri';
$_['text_binding_help']='Örnek girdi {description} alanını doldurur. Ürün adı boşsa başlık, mağaza adı boşsa mağaza ayarı kullanılır. Üretimde diğer değerler ilgili form gönderdiğinde kullanılabilir.';
$_['text_pair']='A/B karşılaştırması';
$_['text_same_prompt']='A ile aynı metni kullanmak için boş bırakın';
$_['text_pair_help']='A ve B aynı girdiyi ve dili kullanır. Test iki ayrı Gemini çağrısı yapar. İki metin, örnek girdi, değişkenler ve yanıtlar bu şablonun A/B geçmişine kaydedilir. Hassas veri girmeyin. Yeni şablon olarak yalnızca A kaydedilir.';
$_['text_test_points']='A/B puanlarını kaydettiğinizde geçmişte görebilirsiniz. Doğruluk %50, kalite %30 ve düşük maliyet %20 ağırlıktadır. Tarife eksikse genel puan hesaplanmaz. Gemini 3.5 Flash-Lite için kayıtlı tarife yoksa standart liste fiyatı kullanılır.';
$_['text_use_b']='B metnini ve modelini A’ya aktar';
$_['text_pair_run']='A ve B’yi karşılaştır';

$_['text_assignment']='Şablon modeli';
$_['text_assign']='Modeli kaydet';
$_['text_assigned']='Şablonun model tercihi kaydedildi.';
$_['text_effective']='Üretimde kullanılacak model';
$_['text_inherit']='Genel modeli kullan';
$_['text_unavailable']='Seçilen model katalogda yok. Sıradaki geçerli model kullanılacak.';
$_['error_assignment']='Model kaydedilemedi. Güncel listeden seçim yapın.';
$_['text_pairs']='A/B geçmişim';
$_['text_empty_pairs']='Bu şablon için kayıtlı karşılaştırmanız yok.';
$_['text_pair_saved']='Karşılaştırma kaydedildi';
$_['text_score_pair']='Puanları kaydet';
$_['text_votes_saved']='Puanlar kaydedildi.';
$_['text_latest']='En yeni kayıtlar';
$_['text_older']='Önceki kayıtlar';

$_['text_profile']='Mağaza profili';
$_['text_shop_short']='Mağaza';
$_['text_profile_saved']='Mağaza profili kaydedildi.';
$_['text_voice_on']='Marka dilini içerik, SEO ve şablon testlerinde kullan';
$_['text_brand']='Marka adı';
$_['text_store_model']='Mağazanın varsayılan modeli';
$_['text_voice']='Marka dili ve hitap biçimi';
$_['text_audience']='Hedef kitle';
$_['text_rules']='Yazım kuralları ve kaçınılacak ifadeler';
$_['text_profile_info']='Model seçiminde önce bu mağazanın şablon tercihi, ardından mağaza modeli, ortak şablon modeli ve son olarak genel model kullanılır. Model seçimi marka dili kapalıyken de geçerlidir. Teknik izleme notlarına marka dili uygulanmaz.';
$_['text_local_scope']='Yeni sürümler ve model tercihleri yalnızca bu mağazaya kaydedilir.';
$_['text_shared_scope']='Ortak kütüphane açık. Burada değiştirilen şablonlar ve model atamaları, ortak ayarları kullanan mağazalara yansır.';
$_['text_shared_prompt']='Ortak şablon';
$_['text_local_prompt']='Mağazaya özel';
$_['text_old_local']='Eski mağaza sürümleri';
$_['text_reset_prompt']='Ortak şablona dön';
$_['text_auto_model']='Mağaza ve ortak ayarları izle';
$_['text_global_api']='API anahtarı, genel model ve fiyat tarifeleri tüm mağazalar için ortaktır.';
$_['error_store_changed']='Etkin mağaza değişti. Kayıt yapılmadı. Sayfayı yenileyip mağazayı kontrol edin.';
$_['error_profile']='Mağaza ayarları kaydedilemedi. Alan uzunluklarını ve modeli kontrol edin.';

$_['text_fallback_model']='Kota hatasında kullanılacak model';
$_['text_fallback_off']='Otomatik geçiş kapalı';
$_['text_fallback_help']='Gemini 429 hatası döndürürse üretim bu modelle bir kez denenir. Alternatif model kendi tarifesinden ücretlendirilebilir. A/B testlerinde seçilen modeller kullanılır.';
$_['text_daily_limit']='Günlük harcama limiti';
$_['text_monthly_limit']='Aylık harcama limiti';
$_['text_daily_spend']='Bugünkü tahmini harcama';
$_['text_monthly_spend']='Bu ayki tahmini harcama';
$_['text_budget_help']='0 limiti devre dışı bırakır. Limit dolduğunda yeni üretim ve kota yedek modeli durdurulur. Harcamalar mağazanın kayıtlı token kullanımı ve model tarifelerinden USD olarak hesaplanır.';
$_['text_budget_unknown']='Bazı çağrıların token veya fiyat bilgisi eksik. Bu kayıtlar tamamlanmadan etkin limitler yeni çağrıları güvenlik için durdurabilir.';
$_['text_thinking']='Akıl yürütme';
$_['text_thinking_auto']='Model otomatik seçsin';
$_['text_thinking_minimal']='En düşük';
$_['text_thinking_low']='Düşük';
$_['text_thinking_medium']='Orta';
$_['text_thinking_high']='Yüksek';
$_['text_thinking_xhigh']='Çok yüksek';
$_['text_thinking_help']='Destekleyen modellerde seviye üretim ve şablon testine uygulanır. Daha yüksek seviyeler yanıt süresini ve token maliyetini artırabilir. Otomatik seçim modelin varsayılanını kullanır.';
