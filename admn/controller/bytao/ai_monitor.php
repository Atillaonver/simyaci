<?php

namespace Opencart\Admin\Controller\Bytao;

class AiMonitor extends \Opencart\System\Engine\Controller
{

	private $error = array();
	private $version = '1.0.0';
	private $cPth = 'bytao/ai_monitor';
	private $C = 'ai_monitor';
	private $ID = 'ai_monitor_id';
	private $Tkn = 'user_token';
	private $model;

	public function getPth(): string
	{
		return $this->cPth;
	}

	private function getFunc($f = '', $addi = ''): string
	{
		return $f . str_replace(' ', '', ucwords(str_replace('_', ' ', $this->C))) . $addi;
	}

	private function getML($ML = ''): void
	{
		if (!isset($this->session->data['store_id'])) {
			$this->session->data['store_id'] = $this->storeId;
		} else {
			$this->storeId = $this->session->data['store_id'];
		}
		switch ($ML) {
			case 'M':
				$this->load->model($this->cPth);
				$this->model = $this->{'model_' . str_replace('/', '_', $this->cPth)};
				break;
			case 'L':
				$this->load->language($this->cPth);
				break;
			case 'ML':
			case 'LM':
				$this->load->language($this->cPth);
				$this->load->model($this->cPth);
				$this->model = $this->{'model_' . str_replace('/', '_', $this->cPth)};
				break;
			default:
		}
	}

	public function index(): void
	{
		$this->getML('ML');
		$this->document->setTitle($this->language->get('heading_title'));
		$this->response->setOutput($this->load->view($this->cPth, $data));
	}

	public function aiMeta(): void
	{
		$this->response->addHeader('Content-Type: application/json');

		$json = [
			'ok'    => false,
			'value' => '',
			'error' => ''
		];

		if (!$this->user->hasPermission('modify', $this->cPth)) {
			$json['error'] = 'Yetkiniz yok.';
			$this->response->setOutput(json_encode($json, JSON_UNESCAPED_UNICODE));
			return;
		}

		$field       = (string)($this->request->post['field'] ?? 'meta_title');
		$title       = (string)($this->request->post['title'] ?? '');
		$description = (string)($this->request->post['description'] ?? '');
		$language    = (string)($this->request->post['language'] ?? 'tr');

		$allowedFields = ['meta_title', 'meta_description', 'meta_keyword', 'seo_url'];
		if (!in_array($field, $allowedFields, true)) {
			$json['error'] = 'Geçersiz meta alanı.';
			$this->response->setOutput(json_encode($json, JSON_UNESCAPED_UNICODE));
			return;
		}

		$this->load->model('bytao/ai_monitor');

		$value = $this->model_bytao_ai_monitor->generateSeoMeta([
			'field'       => $field,
			'title'       => $title,
			'description' => $description,
			'language'    => $language,
		]);

		$json['ok']    = true;
		$json['value'] = $value;

		$this->response->setOutput(json_encode($json, JSON_UNESCAPED_UNICODE));
	}
}
