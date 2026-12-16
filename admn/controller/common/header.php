<?php

namespace Opencart\Admin\Controller\Common;

class Header extends \Opencart\System\Engine\Controller
{
	public function index(): string
	{
		$data['lang'] = $this->language->get('code');
		$data['direction'] = $this->language->get('direction');

		$data['title'] = $this->document->getTitle();
		$data['base'] = HTTP_SERVER;
		$data['description'] = $this->document->getDescription();
		$data['keywords'] = $this->document->getKeywords();

		// Hard coding css so they can be replaced via the event's system.
		$data['bootstrap'] = 'view/stylesheet/bootstrap.css';
		$data['icons'] = 'view/stylesheet/fonts/fontawesome/css/all.min.css';
		$data['stylesheet'] = 'view/stylesheet/stylesheet.css?v1';
		$data['uicss'] = 'https://code.jquery.com/ui/1.14.1/themes/base/jquery-ui.css';

		//TODO byTAO added 
		$data['bytao'] = 'view/bytao/css/bytao.css?v205';
		$data['bytaoJS'] = 'view/bytao/js/bytao.js?v100';

		// Hard coding scripts so they can be replaced via the event's system.
		//$data['jquery'] = 'view/javascript/jquery/jquery-3.6.1.min.js';
		$data['jquery'] = 'https://code.jquery.com/jquery-3.7.1.js';
		$data['ui'] = 'https://code.jquery.com/ui/1.14.1/jquery-ui.js';

		$data['links'] = $this->document->getLinks();
		$data['styles'] = $this->document->getStyles();
		$data['scripts'] = $this->document->getScripts();
		$data['CSS'] = $this->document->getCss();

		$this->load->language('common/header');

		if (!isset($this->request->get['user_token']) || !isset($this->session->data['user_token']) || ($this->request->get['user_token'] != $this->session->data['user_token'])) {
			$data['logged'] = false;
			$data['home'] = $this->url->link('common/login');
		} else {
			$data['logged'] = true;
			$data['home'] = $this->url->link('common/dashboard', 'user_token=' . $this->session->data['user_token']);
			$data['language'] = $this->load->controller('common/language');

			// Notifications
			$filter_data = [
				'start' => 0,
				'limit' => 5
			];

			$data['notifications'] = [];

			$this->load->model('tool/notification');

			$results = $this->model_tool_notification->getNotifications($filter_data);

			foreach ($results as $result) {
				$data['notifications'][] = [
					'title' => $result['title'],
					'href'  => $this->url->link('tool/notification.info', 'user_token=' . $this->session->data['user_token'] . '&notification_id=' . $result['notification_id'])
				];
			}

			$data['notification_all'] = $this->url->link('tool/notification', 'user_token=' . $this->session->data['user_token']);
			$data['notification_total'] = $this->model_tool_notification->getTotalNotifications(['filter_status' => 0]);

			$data['profile'] = $this->url->link('user/profile', 'user_token=' . $this->session->data['user_token']);

			$this->load->model('tool/image');
			$data['image'] = $this->model_tool_image->resize('profile.png', 45, 45);

			$this->load->model('user/user');
			$user_info = $this->model_user_user->getUser($this->user->getId());

			$user_stores = [];

			if ($user_info) {
				$data['firstname'] = $user_info['firstname'];
				$data['lastname'] = $user_info['lastname'];
				$data['username']  = $user_info['username'];
				$data['user_group'] = $user_info['user_group'];
				$user_stores = explode(',', (string)$user_info['stores']);

				if (is_file(DIR_IMAGE . html_entity_decode($user_info['image'], ENT_QUOTES, 'UTF-8'))) {
					$data['image'] = $this->model_tool_image->resize(html_entity_decode($user_info['image'], ENT_QUOTES, 'UTF-8'), 45, 45);
				}
			} else {
				$data['firstname'] = '';
				$data['lastname'] = '';
				$data['user_group'] = '';
			}

			$data['ADM'] = $uGId = $this->user->getGroupId();

			$this->load->model('setting/store');
			$results = $this->model_setting_store->getStores();

			$all_stores = [
				[
					'store_id' => 0,
					'name'     => (string)$this->config->get('config_name'),
					'url'      => HTTP_CATALOG
				]
			];

			$data['stores'] = [];

			foreach ($results as $result) {
				$all_stores[] = $result;

				if ($uGId == '1' || in_array($result['store_id'], $user_stores)) {
					if (isset($result['store_id']) && $result['store_id']) {
						$data['stores'][$result['store_id']] = [
							'store_id' => $result['store_id'],
							'name'     => $result['name'],
							'href'     => $result['url']
						];
					}
				}
			}

			$data['tao_admin_config'] = $this->stores($all_stores);

			$data['logout'] = $this->url->link('common/logout', 'user_token=' . $this->session->data['user_token']);
		}

		$activeStoreId = isset($this->session->data['store_id'])
			? (int)$this->session->data['store_id']
			: (int)$this->config->get('config_store_id');

		if (!isset($data['tao_admin_config']) || !is_array($data['tao_admin_config'])) {
			$data['tao_admin_config'] = [
				'activeStoreId' => $activeStoreId,
				'sites'         => []
			];
		} else {
			$data['tao_admin_config']['activeStoreId'] = $activeStoreId;
		}

		return $this->load->view('common/header', $data);
	}

	public function stores(array $stores): array
	{
		$this->load->model('bytao/tool');
		$this->load->model('bytao/common');
		$this->load->model('sale/order');
		$this->load->model('customer/customer');
		$this->load->model('setting/setting');
		$this->load->model('user/user');

		$activeStoreId = isset($this->session->data['store_id'])
			? (int)$this->session->data['store_id']
			: (int)($this->user->getStoreId() ?: $this->config->get('config_store_id'));

		if (!isset($this->session->data['store_id']) || !isset($this->session->data['store_path'])) {
			$sconfig = $this->model_setting_setting->getSetting('config', $activeStoreId);
			$activeLogoFile = !empty($sconfig['config_icon']) ? $sconfig['config_icon'] : ($sconfig['config_logo'] ?? '');

			$this->session->data['store_id'] = $activeStoreId;
			$this->session->data['store_language_id'] = $this->model_bytao_common->getStoreLanguageByCode($sconfig['config_language'] ?? $this->config->get('config_language'));
			$this->session->data['logo'] = $activeLogoFile;
			$this->session->data['store_url'] = $sconfig['config_url'] ?? ($sconfig['url'] ?? HTTP_CATALOG);
			$this->session->data['url'] = HTTP_CATALOG;
			$this->session->data['name'] = $sconfig['config_name'] ?? '';
			$this->session->data['store_path'] = $sconfig['config_path'] ?? '';
			$this->session->data['type'] = $sconfig['config_site_type'] ?? 0;
			$this->session->data['long_name'] = strtolower(str_replace(' ', '', (string)($sconfig['config_name'] ?? '')));
		}

		$uGId = (string)$this->user->getGroupId();
		$user_stores = ($uGId !== '1') ? $this->model_user_user->getStores($this->user->getId()) : [];
		$sites = [];

		foreach ($stores as $result) {
			$storeId = (int)($result['store_id'] ?? 0);

			if ($uGId !== '1' && !in_array($storeId, $user_stores, true)) {
				continue;
			}

			$config = $this->model_setting_setting->getSetting('config', $storeId);

			$edit = $storeId
				? $this->url->link('setting/store.form', 'user_token=' . $this->session->data['user_token'] . '&store_id=' . $storeId)
				: $this->url->link('setting/setting', 'user_token=' . $this->session->data['user_token']);

			$logoFile = !empty($config['config_icon']) ? $config['config_icon'] : ($config['config_logo'] ?? '');
			$logo = ($logoFile && is_file(DIR_IMAGE . html_entity_decode($logoFile, ENT_QUOTES, 'UTF-8')))
				? '../image/' . ltrim((string)$logoFile, '/')
				: '';

			$sites[] = [
				'store_id'    => $storeId,
				'name'        => (string)($result['name'] ?? ($config['config_name'] ?? '')),
				'sitetype'    => $config['config_site_type'] ?? 0,
				'currency'    => (string)($config['config_currency'] ?? $this->config->get('config_currency')),
				'url'         => (string)($config['config_url'] ?? ($result['url'] ?? HTTP_CATALOG)),
				'setting_url' => (string)$edit,
				'logo'        => $logo
			];
		}

		return [
			'activeStoreId' => $activeStoreId,
			'sites'         => $sites
		];
	}

	public function clickstore(): void
	{
		$json = [];

		$this->load->model('setting/store');
		$this->load->model('setting/setting');
		$this->load->model('bytao/common');

		$store_id = isset($this->request->get['store_id']) ? (int)$this->request->get['store_id'] : 0;
		$json['storeId'] = $store_id;

		if ($store_id === 0) {
			$storeData = [
				'name'     => (string)$this->config->get('config_name'),
				'url'      => HTTP_CATALOG,
				'currency' => (string)$this->config->get('config_currency'),
				'config'   => [
					'config_language'  => $this->config->get('config_language'),
					'config_icon'      => $this->config->get('config_icon'),
					'config_logo'      => $this->config->get('config_logo'),
					'config_url'       => HTTP_CATALOG,
					'config_name'      => $this->config->get('config_name'),
					'config_path'      => $this->config->get('config_path'),
					'config_site_type' => $this->config->get('config_site_type') ?? ($this->config->get('config_store_type') ?? 0),
					'config_currency'  => $this->config->get('config_currency')
				]
			];

			$this->applyStoreSession(0, $storeData);
			$json['success'] = true;
		} else {
			$store = $this->model_setting_store->getStore($store_id);
			$config = $this->model_setting_setting->getSetting('config', $store_id);

			if ($store) {
				$storeData = [
					'name'     => (string)($store['name'] ?? ($config['config_name'] ?? '')),
					'url'      => (string)($config['config_url'] ?? ($store['url'] ?? HTTP_CATALOG)),
					'currency' => (string)($config['config_currency'] ?? $this->config->get('config_currency')),
					'config'   => $config
				];

				$this->applyStoreSession($store_id, $storeData);
				$json['success'] = true;
			} else {
				$json['success'] = false;
				$json['error'] = 'Store not found';
			}
		}

		$this->response->addHeader('Content-Type: application/json');
		$this->response->setOutput(json_encode($json));
	}

	private function applyStoreSession(int $storeId, array $storeData): void
	{
		$config = $storeData['config'] ?? [];
		$name = (string)($storeData['name'] ?? ($config['config_name'] ?? ''));
		$url = (string)($storeData['url'] ?? ($config['config_url'] ?? HTTP_CATALOG));
		$langCode = $config['config_language'] ?? $this->config->get('config_language');
		$logoFile = !empty($config['config_icon']) ? $config['config_icon'] : ($config['config_logo'] ?? '');

		$this->session->data['store_id'] = $storeId;
		$this->session->data['store_language_id'] = $this->model_bytao_common->getStoreLanguageByCode($langCode);
		$this->session->data['logo'] = (string)$logoFile;
		$this->session->data['store_url'] = $url;
		$this->session->data['url'] = HTTP_CATALOG;
		$this->session->data['name'] = $name;
		$this->session->data['store_path'] = (string)($config['config_path'] ?? '');
		$this->session->data['type'] = $config['config_site_type'] ?? ($config['config_store_type'] ?? 0);
		$this->session->data['long_name'] = strtolower(str_replace(' ', '', $name));
	}
}
