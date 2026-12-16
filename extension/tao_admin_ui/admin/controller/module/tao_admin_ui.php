<?php
namespace Opencart\Admin\Controller\Extension\TaoAdminUi\Module;

class TaoAdminUi extends \Opencart\System\Engine\Controller {
    public function index(): void {
        $this->load->language('extension/tao_admin_ui/module/tao_admin_ui');

        $this->document->setTitle($this->language->get('heading_title'));

        $data['breadcrumbs'] = [];

        $data['breadcrumbs'][] = [
            'text' => $this->language->get('text_home'),
            'href' => $this->url->link('common/dashboard', 'user_token=' . $this->session->data['user_token'])
        ];

        $data['breadcrumbs'][] = [
            'text' => $this->language->get('text_extension'),
            'href' => $this->url->link('marketplace/extension', 'user_token=' . $this->session->data['user_token'] . '&type=module')
        ];

        $data['breadcrumbs'][] = [
            'text' => $this->language->get('heading_title'),
            'href' => $this->url->link('extension/tao_admin_ui/module/tao_admin_ui', 'user_token=' . $this->session->data['user_token'])
        ];

        $data['save'] = $this->url->link('extension/tao_admin_ui/module/tao_admin_ui.save', 'user_token=' . $this->session->data['user_token']);
        $data['back'] = $this->url->link('marketplace/extension', 'user_token=' . $this->session->data['user_token'] . '&type=module');

        $data['module_tao_admin_ui_status'] = (int)$this->config->get('module_tao_admin_ui_status');

        $data['header'] = $this->load->controller('common/header');
        $data['column_left'] = $this->load->controller('common/column_left');
        $data['footer'] = $this->load->controller('common/footer');

        $this->response->setOutput($this->load->view('extension/tao_admin_ui/module/tao_admin_ui', $data));
    }

    public function save(): void {
        $this->load->language('extension/tao_admin_ui/module/tao_admin_ui');

        $json = [];

        if (!$this->user->hasPermission('modify', 'extension/tao_admin_ui/module/tao_admin_ui')) {
            $json['error'] = $this->language->get('error_permission');
        }

        if (!$json) {
            $this->load->model('setting/setting');
            $this->model_setting_setting->editSetting('module_tao_admin_ui', $this->request->post);

            $this->registerEvents();

            $json['success'] = $this->language->get('text_success');
        }

        $this->response->addHeader('Content-Type: application/json');
        $this->response->setOutput(json_encode($json));
    }

    public function install(): void {
        if ($this->user->hasPermission('modify', 'extension/extension')) {
            $this->registerEvents();
        }
    }

    public function uninstall(): void {
        if ($this->user->hasPermission('modify', 'extension/extension')) {
            $this->load->model('setting/event');
            if (method_exists($this->model_setting_event, 'deleteEventByCode')) {
                $this->model_setting_event->deleteEventByCode('tao_admin_ui_header_inject');
            }
        }
    }

    protected function registerEvents(): void {
        $this->load->model('setting/event');
        if (method_exists($this->model_setting_event, 'deleteEventByCode')) {
            $this->model_setting_event->deleteEventByCode('tao_admin_ui_header_inject');
        }

        $code = 'tao_admin_ui_header_inject';
        $description = 'TAO Admin UI Multi-Site Strip & Edge Action Drawer';
        $trigger = 'admin/view/common/header/after';
        $action = 'extension/tao_admin_ui/module/tao_admin_ui.injectHeaderAssets';

        try {
            $this->model_setting_event->addEvent($code, $description, $trigger, $action, true, 99);
        } catch (\Throwable $e) {
            $this->model_setting_event->addEvent([
                'code'        => $code,
                'description' => $description,
                'trigger'     => $trigger,
                'action'      => $action,
                'status'      => 1,
                'sort_order'  => 99
            ]);
        }
    }

    public function injectHeaderAssets(string &$route, array &$data, mixed &$output): void {
        if (!$this->config->get('module_tao_admin_ui_status')) {
            return;
        }

        if (!isset($this->session->data['user_token'])) {
            return;
        }

        $user_token = $this->session->data['user_token'];

        $this->load->model('setting/store');
        $stores = $this->model_setting_store->getStores();

        $sites = [[
            'store_id'    => 0,
            'name'        => (string)$this->config->get('config_name') ?: 'Ana Site',
            'type'        => 'store',
            'currency'    => (string)$this->config->get('config_currency') ?: 'TRY',
            'url'         => defined('HTTP_CATALOG') ? HTTP_CATALOG : '/',
            'setting_url' => $this->url->link('setting/setting', 'user_token=' . $user_token)
        ]];

        foreach ($stores as $store) {
            $storeId = (int)($store['store_id'] ?? 0);
            $storeName = (string)($store['name'] ?? ('Site #' . $storeId));
            $lowerName = mb_strtolower($storeName, 'UTF-8');

            $siteType = $store['type'] ?? null;
            if (!$siteType) {
                if (str_contains($lowerName, 'blog') || str_contains($lowerName, 'dergi') || str_contains($lowerName, 'haber')) {
                    $siteType = 'blog';
                } elseif (str_contains($lowerName, 'kurumsal') || str_contains($lowerName, 'holding') || str_contains($lowerName, 'a.ş') || str_contains($lowerName, 'danışmanlık')) {
                    $siteType = 'corporate';
                } else {
                    $siteType = 'store';
                }
            }

            $sites[] = [
                'store_id'    => $storeId,
                'name'        => $storeName,
                'type'        => $siteType,
                'currency'    => (string)($store['currency'] ?? $this->config->get('config_currency') ?? 'TRY'),
                'url'         => (string)($store['url'] ?? (defined('HTTP_CATALOG') ? HTTP_CATALOG : '/')),
                'setting_url' => $this->url->link('setting/setting', 'user_token=' . $user_token . '&store_id=' . $storeId)
            ];
        }

        $payload = json_encode([
            'activeStoreId' => (int)($this->session->data['tao_active_store_id'] ?? $this->config->get('config_store_id') ?? 0),
            'sites'         => $sites
        ], JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP);

        $inject  = "\n<!-- TAO Admin UI Start -->\n";
        $inject .= '<link rel="stylesheet" href="../extension/tao_admin_ui/admin/view/stylesheet/tao_admin_ui.css">' . "\n";
        $inject .= '<script>window.TAO_ADMIN_CONFIG = ' . $payload . ';</script>' . "\n";
        $inject .= '<script src="../extension/tao_admin_ui/admin/view/javascript/tao_admin_ui.js" defer></script>' . "\n";
        $inject .= "<!-- TAO Admin UI End -->\n";

        if (str_contains((string)$output, '</body>')) {
            $output = str_replace('</body>', $inject . '</body>', (string)$output);
        } else {
            $output .= $inject;
        }
    }
}
