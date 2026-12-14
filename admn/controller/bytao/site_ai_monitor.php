<?php

namespace Opencart\Admin\Controller\Bytao;

class SiteAiMonitor extends \Opencart\System\Engine\Controller
{
	public function index(): void
	{
		$this->load->language('bytao/site_ai_monitor');

		$this->document->setTitle($this->language->get('heading_title'));

		$data['breadcrumbs'] = [];

		$data['breadcrumbs'][] = [
			'text' => $this->language->get('text_home'),
			'href' => $this->url->link('common/dashboard', 'user_token=' . $this->session->data['user_token'])
		];

		$data['breadcrumbs'][] = [
			'text' => $this->language->get('heading_title'),
			'href' => $this->url->link('bytao/site_ai_monitor', 'user_token=' . $this->session->data['user_token'])
		];

		$data['save'] = $this->url->link('bytao/site_ai_monitor.save', 'user_token=' . $this->session->data['user_token']);

		$data['bytao_site_ai_monitor_api_key'] = (string)$this->config->get('bytao_site_ai_monitor_api_key');
		$data['bytao_site_ai_monitor_model']   = (string)($this->config->get('bytao_site_ai_monitor_model') ?: 'gemini-2.5-flash');
		$data['bytao_site_ai_monitor_status']  = (bool)$this->config->get('bytao_site_ai_monitor_status');

		$data['header']      = $this->load->controller('common/header');
		$data['column_left'] = $this->load->controller('common/column_left');
		$data['footer']      = $this->load->controller('common/footer');

		$this->response->setOutput($this->load->view('bytao/site_ai_monitor', $data));
	}

	public function save(): void
	{
		$this->load->language('bytao/site_ai_monitor');

		$json = [];

		if (!$this->user->hasPermission('modify', 'bytao/site_ai_monitor')) {
			$json['error'] = $this->language->get('error_permission');
		}

		if (!$json) {
			$this->load->model('setting/setting');

			$post = [
				'bytao_site_ai_monitor_api_key' => trim((string)($this->request->post['bytao_site_ai_monitor_api_key'] ?? '')),
				'bytao_site_ai_monitor_model'   => trim((string)($this->request->post['bytao_site_ai_monitor_model'] ?? 'gemini-2.5-flash')) ?: 'gemini-2.5-flash',
				'bytao_site_ai_monitor_status'  => !empty($this->request->post['bytao_site_ai_monitor_status']) ? 1 : 0,
			];

			$this->model_setting_setting->editSetting('bytao_site_ai_monitor', $post);

			$json['success'] = $this->language->get('text_success');
		}

		$this->response->addHeader('Content-Type: application/json');
		$this->response->setOutput(json_encode($json));
	}

	public function note(): void
	{
		$this->response->addHeader('Content-Type: application/json');

		if (!$this->config->get('bytao_site_ai_monitor_status')) {
			$this->response->setOutput(json_encode([
				'ok'   => false,
				'note' => ''
			]));
			return;
		}

		$context = [
			'eventType'   => (string)($this->request->post['eventType'] ?? $this->request->get['eventType'] ?? 'DOWN'),
			'label'       => (string)($this->request->post['label'] ?? $this->request->get['label'] ?? '-'),
			'httpCode'    => (string)($this->request->post['httpCode'] ?? $this->request->get['httpCode'] ?? '-'),
			'errorDetail' => (string)($this->request->post['errorDetail'] ?? $this->request->get['errorDetail'] ?? ''),
			'prevError'   => (string)($this->request->post['prevError'] ?? $this->request->get['prevError'] ?? '-'),
		];

		$note = $this->generateSiteAiNote($context);

		$this->response->setOutput(json_encode([
			'ok'   => true,
			'note' => $note
		], JSON_UNESCAPED_UNICODE));
	}

	public function generateSiteAiNote(array $context, ?string $apiKey = null, ?string $model = null): string
	{
		$eventType   = (string)($context['eventType'] ?? '');
		$label       = (string)($context['label'] ?? '-');
		$httpCode    = (string)($context['httpCode'] ?? '-');
		$errorDetail = (string)($context['errorDetail'] ?? '');
		$prevError   = (string)($context['prevError'] ?? '-');

		$fallbackText = $errorDetail !== '' ? $errorDetail : 'Durum bilgisi alınamadı.';

		$configuredKey = $apiKey ?? (string)$this->config->get('bytao_site_ai_monitor_api_key');
		if ($configuredKey === '') {
			$configuredKey = (string)(getenv('GEMINI_API_KEY') ?: '');
		}

		$configuredModel = $model ?? (string)$this->config->get('bytao_site_ai_monitor_model');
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

	public function editor(): void
	{
		$this->response->addHeader('Content-Type: application/json');

		$json = [
			'ok'    => false,
			'html'  => '',
			'text'  => '',
			'error' => ''
		];

		if (!$this->user->hasPermission('access', 'bytao/ai_monitor') && !$this->user->hasPermission('modify', 'bytao/ai_monitor')) {
			$json['error'] = 'Yetkiniz yok.';
			$this->response->setOutput(json_encode($json, JSON_UNESCAPED_UNICODE));
			return;
		}

		$entity       = preg_replace('/[^a-z0-9_-]/i', '', (string)($this->request->post['entity'] ?? 'page')) ?: 'page';
		$language     = (string)($this->request->post['language'] ?? 'tr');
		$pageTitle    = (string)($this->request->post['pageTitle'] ?? '');
		$rowHeading   = (string)($this->request->post['rowHeading'] ?? '');
		$existingText = (string)($this->request->post['existingText'] ?? '');
		$promptHint   = (string)($this->request->post['promptHint'] ?? '');

		$this->load->model('bytao/ai_monitor');

		$html = $this->model_bytao_ai_monitor->generateEditorContent([
			'entity'       => $entity,
			'language'     => $language,
			'pageTitle'    => $pageTitle,
			'rowHeading'   => $rowHeading,
			'existingText' => $existingText,
			'promptHint'   => $promptHint,
		]);

		$text = trim((string)preg_replace('/\s+/u', ' ', strip_tags($html)));

		$json['ok']   = true;
		$json['html'] = $html;
		$json['text'] = $text;

		$this->response->setOutput(json_encode($json, JSON_UNESCAPED_UNICODE));
	}
}
