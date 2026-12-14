<?php

namespace Opencart\Admin\Model\Bytao;

class AiMonitor extends \Opencart\System\Engine\Model
{
	public function generateAiNote(array $context, ?string $apiKey = null, ?string $model = null): string
	{
		$eventType   = (string)($context['eventType'] ?? '');
		$label       = (string)($context['label'] ?? '-');
		$httpCode    = (string)($context['httpCode'] ?? '-');
		$errorDetail = (string)($context['errorDetail'] ?? '');
		$prevError   = (string)($context['prevError'] ?? '-');

		$fallbackText = $errorDetail !== '' ? $errorDetail : 'Durum bilgisi alınamadı.';

		$configuredKey = $apiKey ?? (string)$this->config->get('config_ai_api_key');
		if ($configuredKey === '') {
			$configuredKey = (string)(getenv('GEMINI_API_KEY') ?: '');
		}

		$configuredModel = $model ?? (string)$this->config->get('config_ai_api_model');
		if ($configuredModel === '') {
			$configuredModel = 'gemini-2.5-flash';
		}

		if ($configuredKey === '') {
			$rawFallback = $eventType === 'DOWN'
				? $fallbackText . ' — GEMINI_API_KEY tanımlı değil.'
				: 'HTTP ' . $httpCode . ' ile normale döndü.';

			return $this->truncateToMax($rawFallback, 160);
		}

		$systemInstruction = implode(' ', [
			'Bir web sitesi izleme sisteminin yardımcı teşhis asistanısın.',
			'Sadece tek bir kısa Türkçe cümle yaz (en fazla 160 karakter).',
			'Markdown, madde işareti, emoji veya süslü ifadeler kullanma.',
			'Olay DOWN ise olası teknik nedeni ve ilk kontrol edilecek noktayı kısaca belirt.',
			'Olay DOWN değilse kesintinin kapandığını ve son durumu kısaca özetle.',
		]);

		$userPayload = implode("\n", [
			'Olay: ' . ($eventType !== '' ? $eventType : '-'),
			'Site: ' . ($label !== '' ? $label : '-'),
			'HTTP Kodu: ' . ($httpCode !== '' ? $httpCode : '-'),
			'Mevcut Hata: ' . ($errorDetail !== '' ? $errorDetail : '-'),
			'Önceki Hata: ' . ($prevError !== '' ? $prevError : '-'),
		]);

		return $this->callGemini($systemInstruction, $userPayload, 160, 0.2, $configuredKey, $configuredModel)
			?: $this->truncateToMax($fallbackText, 160);
	}

	public function generateSeoMeta(array $context, ?string $apiKey = null, ?string $model = null): string
	{
		$field       = (string)($context['field'] ?? 'meta_title');
		$title       = trim((string)($context['title'] ?? ''));
		$description = trim(strip_tags((string)($context['description'] ?? '')));
		$description = trim((string)preg_replace('/\s+/u', ' ', $description));
		$language    = (string)($context['language'] ?? 'tr');

		$fallback = $title !== '' ? $title : '';

		$configuredKey = $apiKey ?? (string)$this->config->get('config_ai_api_key');
		if ($configuredKey === '') {
			$configuredKey = (string)(getenv('GEMINI_API_KEY') ?: '');
		}

		$configuredModel = $model ?? (string)$this->config->get('config_ai_api_model');
		if ($configuredModel === '') {
			$configuredModel = 'gemini-2.5-flash';
		}

		if ($configuredKey === '') {
			return $field === 'seo_url' ? $this->slugify($fallback) : $this->truncateToMax($fallback, 160);
		}

		$langRule = stripos($language, 'en') === 0
			? 'Write the output strictly in natural English.'
			: 'Çıktıyı kesinlikle doğal, akıcı ve Türkçe yaz.';

		$originalityRule = implode(' ', [
			'Sayfadaki satırların gerçek içeriğine dayanarak özgün bir ifade üret.',
			'"En iyi", "kaliteli çözümler", "profesyonel ekibimiz" gibi içi boş klişelerden kaçın.',
			'Sayfa başlığını birebir kopyalamak yerine sayfa içeriğindeki somut konuları yansıt.',
		]);

		switch ($field) {
			case 'meta_description':
				$taskRule = 'SEO meta description üret. Tek paragraf olsun, en fazla 155 karakter yaz, sayfadaki ana konuları ve değer önerisini özlü biçimde özetle.';
				$maxLen   = 155;
				break;

			case 'meta_keyword':
				$taskRule = 'SEO meta keywords üret. Sayfa içeriğindeki somut kavramlara dayalı, virgülle ayrılmış 5 ile 8 arasında özgün anahtar kelime veya kısa öbek yaz.';
				$maxLen   = 160;
				break;

			case 'seo_url':
				$taskRule = 'SEO dostu URL slug üret. Sayfa konusunu yansıtan kısa ve anlamlı bir slug oluştur; sadece küçük harf, rakam ve tire (-) kullan, Türkçe özel karakter veya noktalama işareti kullanma.';
				$maxLen   = 80;
				break;

			case 'meta_title':
			default:
				$taskRule = 'SEO meta title üret. Tek satır olsun, en fazla 60 karakter yaz, sayfanın asıl odağını öne çıkar; marka adı, süslü ifade veya tırnak kullanma.';
				$maxLen   = 60;
				break;
		}

		$systemInstruction = implode(' ', [
			'Bir web sitesi içerik ve SEO uzmanısın.',
			$langRule,
			$originalityRule,
			$taskRule,
			'Markdown, madde işareti, numara veya açıklama metni ekleme; sadece üretilen değeri döndür.',
		]);

		$userPayload = implode("\n", [
			'Dil: ' . ($language !== '' ? $language : 'tr'),
			'Sayfa Başlığı: ' . ($title !== '' ? $title : '-'),
			'Sayfa Satırları İçeriği: ' . ($description !== '' ? mb_substr($description, 0, 2500, 'UTF-8') : '-'),
		]);

		$result = $this->callGemini($systemInstruction, $userPayload, 180, 0.5, $configuredKey, $configuredModel);
		if ($result === null || $result === '') {
			return $field === 'seo_url' ? $this->slugify($fallback) : $this->truncateToMax($fallback, $maxLen);
		}

		$result = trim($result, " \t\n\r\0\x0B\"'“”‘’");

		if ($field === 'seo_url') {
			return $this->slugify($result) ?: $this->slugify($fallback);
		}

		return $this->truncateToMax($result, $maxLen);
	}
	protected function callGemini(
		string $systemInstruction,
		string $userPayload,
		int $maxOutputTokens,
		float $temperature,
		string $apiKey,
		string $model
	): ?string {
		$endpoint = sprintf(
			'https://generativelanguage.googleapis.com/v1beta/models/%s:generateContent?key=%s',
			rawurlencode($model),
			rawurlencode($apiKey)
		);

		$payload = json_encode([
			'system_instruction' => [
				'parts' => [
					['text' => $systemInstruction],
				],
			],
			'contents' => [
				[
					'parts' => [
						['text' => $userPayload],
					],
				],
			],
			'generationConfig' => [
				'temperature'     => $temperature,
				'maxOutputTokens' => $maxOutputTokens,
			],
		], JSON_UNESCAPED_UNICODE);

		if ($payload === false) {
			$this->log->write('Gemini AI JSON encode hatası.');
			return null;
		}

		$curl = curl_init($endpoint);
		curl_setopt_array($curl, [
			CURLOPT_POST           => true,
			CURLOPT_POSTFIELDS     => $payload,
			CURLOPT_RETURNTRANSFER => true,
			CURLOPT_HTTPHEADER     => [
				'Content-Type: application/json',
			],
			CURLOPT_TIMEOUT        => 15,
		]);

		$rawResponse = curl_exec($curl);
		$curlError   = curl_error($curl);
		$httpStatus  = (int)curl_getinfo($curl, CURLINFO_HTTP_CODE);
		curl_close($curl);

		if ($rawResponse === false || $curlError !== '') {
			$this->log->write('Gemini AI cURL hatası: ' . $curlError);
			return null;
		}

		if ($httpStatus !== 200) {
			$this->log->write('Gemini AI [' . $httpStatus . ']: ' . $rawResponse);
			return null;
		}

		$decoded = json_decode($rawResponse, true);
		if (!is_array($decoded)) {
			$this->log->write('Gemini AI JSON parse hatası.');
			return null;
		}

		$parts = $decoded['candidates'][0]['content']['parts'] ?? [];
		$texts = [];
		if (is_array($parts)) {
			foreach ($parts as $part) {
				if (is_array($part) && isset($part['text']) && is_string($part['text'])) {
					$texts[] = $part['text'];
				}
			}
		}

		$combined = trim((string)preg_replace('/\s+/u', ' ', implode(' ', $texts)));
		return $combined !== '' ? $combined : null;
	}

	public function slugify(string $text): string
	{
		$map = [
			'ç' => 'c',
			'Ç' => 'c',
			'ğ' => 'g',
			'Ğ' => 'g',
			'ı' => 'i',
			'İ' => 'i',
			'ö' => 'o',
			'Ö' => 'o',
			'ş' => 's',
			'Ş' => 's',
			'ü' => 'u',
			'Ü' => 'u',
		];

		$text = strtr($text, $map);
		$text = mb_strtolower($text, 'UTF-8');
		$text = (string)preg_replace('/[^a-z0-9]+/u', '-', $text);
		$text = trim($text, '-');
		$text = (string)preg_replace('/-+/', '-', $text);

		return mb_substr($text, 0, 80, 'UTF-8');
	}

	public function truncateToMax(string $text, int $maxLen = 160): string
	{
		$normalized = trim((string)preg_replace('/\s+/u', ' ', $text));
		if ($normalized === '') {
			return '';
		}

		if (mb_strlen($normalized, 'UTF-8') <= $maxLen) {
			return $normalized;
		}

		$slice     = mb_substr($normalized, 0, $maxLen - 1, 'UTF-8');
		$lastSpace = mb_strrpos($slice, ' ', 0, 'UTF-8');
		$threshold = (int)floor($maxLen * 0.6);

		$cut = ($lastSpace !== false && $lastSpace > $threshold)
			? mb_substr($slice, 0, $lastSpace, 'UTF-8')
			: $slice;

		return rtrim($cut) . '…';
	}

	public function generateEditorContent(array $context, ?string $apiKey = null, ?string $model = null): string
	{
		$entity       = (string)($context['entity'] ?? 'page');
		$language     = (string)($context['language'] ?? 'tr');
		$pageTitle    = trim((string)($context['pageTitle'] ?? ''));
		$rowHeading   = trim((string)($context['rowHeading'] ?? ''));
		$existingText = trim(strip_tags((string)($context['existingText'] ?? '')));
		$existingText = trim((string)preg_replace('/\s+/u', ' ', $existingText));
		$promptHint   = trim((string)($context['promptHint'] ?? ''));

		$fallback = $existingText !== '' ? $existingText : ($rowHeading !== '' ? $rowHeading : $pageTitle);

		$configuredKey = $apiKey ?? (string)$this->config->get('config_ai_api_key');
		if ($configuredKey === '') {
			$configuredKey = (string)(getenv('GEMINI_API_KEY') ?: '');
		}

		$configuredModel = $model ?? (string)$this->config->get('config_ai_api_model');
		if ($configuredModel === '') {
			$configuredModel = 'gemini-3.5-flash-lite';
		}

		if ($configuredKey === '') {
			return $fallback;
		}

		$langRule = stripos($language, 'en') === 0
			? 'Write the output strictly in natural, fluent English.'
			: 'Çıktıyı kesinlikle doğal, akıcı ve Türkçe yaz.';

		$entityRules = [
			'product'     => 'Ürün sayfası içerik bloğu hazırla; kullanım alanlarını, öne çıkan özellikleri ve alıcıya sağladığı faydayı net anlat.',
			'category'    => 'Kategori sayfası içerik bloğu hazırla; kapsadığı ürün/içerik gruplarını ve arama niyetini açıklayıcı biçimde sun.',
			'blog'        => 'Blog yazısı içerik bloğu hazırla; konuyu anlaşılır, bilgilendirici ve okunaklı paragraflarla aç.',
			'news'        => 'Haber/duyuru içerik bloğu hazırla; konunun temel detaylarını ve önemini net aktar.',
			'information' => 'Bilgilendirme sayfası içerik bloğu hazırla; okuyucunun ihtiyaç duyduğu bilgileri açık ve düzenli ver.',
			'page'        => 'Sayfa içeriği bloğu hazırla; sayfa başlığı ve satır başlığına uygun, somut ve özgün paragraflar yaz.',
			'general'     => 'Web sayfası içerik bloğu hazırla; konuya uygun, anlaşılır ve özgün paragraflar üret.',
		];
		$entityRule = $entityRules[$entity] ?? $entityRules['general'];

		$systemInstruction = implode(' ', [
			'Bir web sitesi içerik yazarı ve editörüsün.',
			$langRule,
			$entityRule,
			'"En iyi", "kaliteli çözümler", "profesyonel ekibimiz" gibi içi boş klişelerden kaçın.',
			'Sadece editöre basılacak temiz HTML paragraflar (<p>...</p>) döndür; kod bloğu (```), başlık etiketi veya dış açıklama ekleme.',
			'Mevcut metin veya satır başlığı (örneğin Misyonumuz, Vizyonumuz veya belirli bir konu) varsa onu geliştirip zenginleştir.',
		]);

		$userLines = [
			'İçerik Türü: ' . $entity,
			'Dil: ' . ($language !== '' ? $language : 'tr'),
			'Sayfa Başlığı: ' . ($pageTitle !== '' ? $pageTitle : '-'),
			'Satır / Bölüm Başlığı: ' . ($rowHeading !== '' ? $rowHeading : '-'),
			'Mevcut Metin / Not: ' . ($existingText !== '' ? mb_substr($existingText, 0, 1500, 'UTF-8') : '-'),
		];
		if ($promptHint !== '') {
			$userLines[] = 'Ek Yönerge: ' . mb_substr($promptHint, 0, 500, 'UTF-8');
		}

		$result = $this->callGemini($systemInstruction, implode("\n", $userLines), 500, 0.55, $configuredKey, $configuredModel);
		if ($result === null || $result === '') {
			return $fallback !== '' ? '<p>' . htmlspecialchars($fallback, ENT_QUOTES, 'UTF-8') . '</p>' : '';
		}

		$cleanHtml = preg_replace('/^```(?:html)?\s*|\s*```$/i', '', trim($result));
		$cleanHtml = trim((string)$cleanHtml);

		if (stripos($cleanHtml, '<p') === false) {
			$paragraphs = preg_split('/\n{2,}|\r\n\r\n/', $cleanHtml) ?: [$cleanHtml];
			$wrapped    = [];
			foreach ($paragraphs as $p) {
				$p = trim((string)$p);
				if ($p !== '') {
					$wrapped[] = '<p>' . nl2br(htmlspecialchars(strip_tags($p), ENT_QUOTES, 'UTF-8')) . '</p>';
				}
			}
			$cleanHtml = implode("\n", $wrapped);
		}

		return $cleanHtml;
	}
}
