<?php

namespace Opencart\Admin\Model\Extension\AiMonitor\Module;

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

		$configuredKey = $apiKey ?? (string)$this->config->get('config_ai_api_key') ? $this->config->get('config_ai_api_key') : '';
		if ($configuredKey === '') {
			$configuredKey = (string)(getenv('GEMINI_API_KEY') ?: '');
		}

		$configuredModel = $model ?? (string)$this->config->get('config_ai_api_model') ? $this->config->get('config_ai_api_model') : '';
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

		$endpoint = sprintf(
			'https://generativelanguage.googleapis.com/v1beta/models/%s:generateContent?key=%s',
			rawurlencode($configuredModel),
			rawurlencode($configuredKey)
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
				'temperature'     => 0.2,
				'maxOutputTokens' => 160,
			],
		], JSON_UNESCAPED_UNICODE);

		if ($payload === false) {
			$this->log->write('Gemini AI JSON encode hatası.');
			return $this->truncateToMax($fallbackText, 160);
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
			return $this->truncateToMax($fallbackText, 160);
		}

		if ($httpStatus !== 200) {
			$this->log->write('Gemini AI [' . $httpStatus . ']: ' . $rawResponse);
			return $this->truncateToMax($fallbackText, 160);
		}

		$decoded = json_decode($rawResponse, true);
		if (!is_array($decoded)) {
			$this->log->write('Gemini AI JSON parse hatası.');
			return $this->truncateToMax($fallbackText, 160);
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
		if ($combined === '') {
			return $this->truncateToMax($fallbackText, 160);
		}

		return $this->truncateToMax($combined, 160);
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
}
/*
if ($this->config->get('config_ai_api_key')) {
	$this->load->model('bytao/ai_monitor');

	$note = $this->model_bytao_ai_monitor->generateAiNote([
		'eventType'   => 'DOWN',
		'label'       => 'Mağaza Ana Sayfa',
		'httpCode'    => 503,
		'errorDetail' => 'Service Unavailable',
		'prevError'   => '-',
	]);
}
*/