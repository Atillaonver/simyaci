<?php

namespace Opencart\Admin\Controller\Bytao;

class AiMonitor extends \Opencart\System\Engine\Controller
{
	private string $route = 'bytao/ai_monitor';

	public function aiMeta(): void
	{
		$this->response->addHeader('Content-Type: application/json');

		$json = [
			'ok' => false,
			'value' => '',
			'values' => null,
			'error' => ''
		];

		$this->load->model($this->route);
        if (!$this->user->hasPermission('modify', $this->route) || !$this->model_bytao_ai_monitor->allowedStore()) {
			$json['error'] = 'Yetkiniz yok.';
			$this->response->setOutput(json_encode($json, JSON_UNESCAPED_UNICODE));
			return;
		}

		$field = (string)($this->request->post['field'] ?? 'meta_title');
		$title = trim((string)($this->request->post['title'] ?? ''));
		$description = (string)($this->request->post['description'] ?? '');
		$language = (string)($this->request->post['language'] ?? 'tr');
		$allowedFields = ['meta_title', 'meta_description', 'meta_keyword', 'seo_url', 'meta_bundle'];

		if (!in_array($field, $allowedFields, true)) {
			$json['error'] = 'Geçersiz meta alanı.';
			$this->response->setOutput(json_encode($json, JSON_UNESCAPED_UNICODE));
			return;
		}

		$this->load->model('bytao/ai_monitor');

		if ($field === 'meta_bundle') {
			$json['values'] = $this->model_bytao_ai_monitor->generateSeoMetaBundle([
				'title' => $title,
                'entity' => (string)($this->request->post['entity'] ?? ''),
                'brand' => (string)($this->request->post['brand'] ?? ''),
                'category' => (string)($this->request->post['category'] ?? '') ?: (($this->request->post['entity'] ?? '')==='category' ? $title : ''),
				'description' => $description,
				'language' => $language,
				'current' => [
					'meta_title' => (string)($this->request->post['current_meta_title'] ?? ''),
					'meta_description' => (string)($this->request->post['current_meta_description'] ?? ''),
					'meta_keyword' => (string)($this->request->post['current_meta_keyword'] ?? ''),
					'seo_url' => (string)($this->request->post['current_seo_url'] ?? ''),
				],
			]);

			$json['ok'] = is_array($json['values']) && count($json['values']) === 4;
			if (!$json['ok']) {
				$json['error'] = 'SEO önerileri oluşturulamadı. AI ayarlarını ve sunucu hata kaydını kontrol edin.';
			}
		} else {
			$json['value'] = $this->model_bytao_ai_monitor->generateSeoMeta([
				'field' => $field,
				'title' => $title,
                'entity' => (string)($this->request->post['entity'] ?? ''),
                'brand' => (string)($this->request->post['brand'] ?? ''),
                'category' => (string)($this->request->post['category'] ?? '') ?: (($this->request->post['entity'] ?? '')==='category' ? $title : ''),
				'description' => $description,
				'language' => $language,
			]);
			$json['ok'] = true;
		}

		$this->response->setOutput(json_encode($json, JSON_UNESCAPED_UNICODE));
	}

	public function aiPrompt(): void
	{
		$this->response->addHeader('Content-Type: application/json');

		$json = [
			'ok' => false,
			'value' => '',
			'values' => null,
			'error' => ''
		];

		$this->load->model($this->route);
        if (!$this->user->hasPermission('modify', $this->route) || !$this->model_bytao_ai_monitor->allowedStore()) {
			$json['error'] = 'Yetkiniz yok.';
			$this->response->setOutput(json_encode($json, JSON_UNESCAPED_UNICODE));
			return;
		}

		$promptType = (string)($this->request->post['promptType'] ?? 'keyword_density');
		$prompt = (string)($this->request->post['prompt'] ?? '');
		$language = (string)($this->request->post['language'] ?? 'tr');

		$this->load->model($this->route);
        $this->load->language($this->route);
        $result = $this->model_bytao_ai_monitor->runPrompt($promptType,$prompt,$language);
        $json['ok'] = $result!==null && $result!=='';
        $json['value'] = $result ?? '';
        $json['error'] = $json['ok'] ? '' : $this->language->get('error_result');
        $this->response->setOutput(json_encode($json, JSON_UNESCAPED_UNICODE));
    }

    public function index(): void {
        $this->load->language($this->route);
        if (!$this->user->hasPermission('access', $this->route)) {
            $this->response->setOutput($this->language->get('error_access'));
            return;
        }
        $this->load->model($this->route);
        $library = $this->model_bytao_ai_monitor;
        if (!$library->allowedStore()) {
            $this->response->setOutput($this->language->get('error_access'));
            return;
        }
        $defaults = $library->defaults();
        $code = (string)($this->request->get['code'] ?? 'meta_title');
        $custom = $library->customTemplates();
        $labels = $custom;
        foreach ($defaults as $key=>$value) $labels[$key]=$this->language->get('prompt_'.$key);
        $defaults += array_fill_keys(array_keys($custom),'');
        if (isset($custom[$code])) $defaults[$code]=$library->firstBody($code);
        if (!isset($defaults[$code])) $code = 'meta_title';
        $days = (int)($this->request->get['days'] ?? 30);
        if (!in_array($days,[1,7,30,90,365],true)) $days = 30;
        $url = function(string $key, int $period): string {
            return html_entity_decode($this->url->link($this->route,'user_token=' . $this->session->data['user_token'] . '&code=' . $key . '&days=' . $period . '&ai_store=' . (int)($this->session->data['store_id'] ?? 0)), ENT_QUOTES, 'UTF-8');
        };
        $data = ['code'=>$code,'days'=>$days,'action'=>$url($code,$days),'default_body'=>$defaults[$code],
            'can_edit'=>$this->user->hasPermission('modify',$this->route),'ready'=>$library->installed()];
        $data['dashboard']=html_entity_decode($this->url->link('common/dashboard','user_token=' . $this->session->data['user_token']),ENT_QUOTES,'UTF-8');
        $data['store_id']=$library->storeId();
        $data['store_name']=$this->session->data['name'] ?? $this->config->get('config_name');
        $data['profile']=$library->storeProfile();
        $data['store_spend']=$data['ready'] ? $library->storeSpend() : ['daily_spend'=>0,'daily_unknown'=>0,'monthly_spend'=>0,'monthly_unknown'=>0];
        $data['store_saved']=!empty($this->session->data['ai_store_saved']);
        unset($this->session->data['ai_store_saved']);
        $state=$library->templateState($code);
        $data['local_override']=!empty($state['overridden']);
        $data['local_only']=isset($state['label']);
        $data['labels']=$labels;
        $data['first_custom']=array_key_first($custom);
        $data['can_api']=$data['can_edit'] && $this->user->hasPermission('modify','setting/setting');
        $data['has_key']=$library->hasKey();
        $owner=(int)($this->session->data['user_id'] ?? 0);
        $tab=$this->request->get['tab'] ?? '';
        $data['tab']=in_array($tab,['lab','api','store'],true)?$tab:'library';
        $data['api_saved']=!empty($this->session->data['ai_api_saved']);
        unset($this->session->data['ai_api_saved']);
        $data['models']=$library->modelChoices();
        $data['models_found']=$this->session->data['ai_models_found'] ?? 0;
        unset($this->session->data['ai_models_found']);
        $data['rates']=$data['ready'] ? $library->rates() : [];
        $data['price_models']=array_unique(array_merge($data['models'],array_column($data['rates'],'model')));
        $data['scoring'] = $data['ready'] && $library->scoringReady();
        if (($this->request->server['REQUEST_METHOD'] ?? '') === 'POST') {
            $post = $this->request->post;
            $action = $post['action'] ?? '';
            $body = trim(html_entity_decode((string)($post['body'] ?? ''), ENT_QUOTES, 'UTF-8'));
            if (!$data['can_edit'] || !isset($this->session->data['user_token']) ||
                !hash_equals($this->session->data['user_token'], (string)($this->request->get['user_token'] ?? ''))) {
                $data['error'] = $this->language->get('error_permission');
            } elseif ((int)($this->request->get['ai_store'] ?? -1)!==$data['store_id']) {
                $data['error']=$this->language->get('error_store_changed');
            } elseif ($action==='store_profile') {
                $data['tab']='store';
                if (!$library->saveStoreProfile((array)($post['profile'] ?? []))) {
                    $data['error']=$this->language->get('error_profile');
                } else {
                    $this->session->data['ai_store_saved']=true;
                    $this->response->redirect($data['action'].'&tab=store');
                    return;
                }
            } elseif ($action==='inherit_prompt') {
                if (!$library->useShared($code)) $data['error']=$this->language->get('error_profile');
            } elseif ($action==='refresh_models') {
                $data['tab']='api';
                if (!$data['can_api']) {
                    $data['error']=$this->language->get('error_permission');
                } else {
                    $found=$library->discoverModels();
                    if ($found && $library->replaceCatalog($found)) {
                        $this->session->data['ai_models_found']=count($found);
                        $this->response->redirect($data['action'].'&tab=api');
                        return;
                    }
                    $data['error']=$this->language->get('error_models');
                }
            } elseif ($action==='assign' && $data['ready']) {
                if (!isset($post['assigned']) || !$library->assignModel($code,(string)$post['assigned'],(string)($post['thinking_level'] ?? 'auto'))) {
                    $data['error']=$this->language->get('error_assignment');
                } else {
                    $this->session->data['assignment_saved']=true;
                }
            } elseif ($action==='score_pair' && $data['ready']) {
                $data['tab']='lab';
                if (!$library->scoreComparison($code,$owner,(int)($post['pair_id'] ?? 0),(array)($post['votes'] ?? []))) {
                    $data['error']=$this->language->get('error_review');
                } else {
                    $this->session->data['pair_saved']=true;
                    $this->response->redirect($data['action'].'&tab=lab#ai-history');
                    return;
                }
            } elseif (in_array($action,['test','compare'],true) && $data['ready']) {
                $input = trim(html_entity_decode((string)($post['sample'] ?? ''),ENT_QUOTES,'UTF-8'));
                $context=[];
                foreach (['title','brand','category','product_name','store_name','row_heading'] as $field) {
                    $value=$post['vars'][$field] ?? '';
                    if (is_string($value)) $context[$field==='row_heading'?'rowHeading':$field]=mb_substr(html_entity_decode($value,ENT_QUOTES,'UTF-8'),0,250,'UTF-8');
                }
                $language=(string)($post['language'] ?? 'tr');
                $selected=(string)($post['test_model'] ?? '');
                if ($action==='compare') {
                    $second=trim(html_entity_decode((string)($post['body_b'] ?? ''),ENT_QUOTES,'UTF-8'));
                    $result=$library->compareDrafts($code,$owner,[$body,$second===''?$body:$second],[$selected,(string)($post['model_b'] ?? '')],[(string)($post['test_thinking'] ?? 'auto'),(string)($post['thinking_b'] ?? 'auto')],$input,$language,$context);
                    if (!$result) $result=['error'=>$this->language->get('error_lab')];
                } else {
                    $result=$library->testDraft($body,$input,$language,$selected,$context,(string)($post['test_thinking'] ?? 'auto'));
                    if (($result['answer'] ?? '')==='') $result['error']=$this->language->get('error_result');
                }
                $this->response->addHeader('Content-Type: application/json');
                $this->response->setOutput(json_encode($result,JSON_UNESCAPED_UNICODE|JSON_INVALID_UTF8_SUBSTITUTE));
                return;
            } elseif ($action==='create' && $data['ready']) {
                $name = trim(html_entity_decode((string)($post['label'] ?? ''),ENT_QUOTES,'UTF-8'));
                $newCode = in_array(mb_strtolower($name,'UTF-8'),array_map(static fn($label)=>mb_strtolower($label,'UTF-8'),$data['labels']),true)
                    ? '' : $library->createTemplate($name,$body);
                if ($newCode!=='') {
                    $this->response->redirect($url($newCode,$days));
                    return;
                }
                $data['tab']='lab';
                $data['lab_body']=$body;
                $data['lab_name']=$name;
                $data['sample']=html_entity_decode((string)($post['sample'] ?? ''),ENT_QUOTES,'UTF-8');
                $data['lab_language']=$post['language'] ?? 'tr';
                $data['error']=$this->language->get('error_create');
            } elseif ($action==='api') {
                $data['tab']='api';
                if (!$data['can_api']) {
                    $data['error']=$this->language->get('error_permission');
                } elseif (!$library->saveApiSettings(trim((string)($post['model'] ?? '')),trim((string)($post['api_key'] ?? '')))) {
                    $data['error']=$this->language->get('error_api');
                } else {
                    $this->session->data['ai_api_saved']=true;
                    $this->response->redirect($data['action'].'&tab=api');
                    return;
                }
            } elseif ($action==='install' && !$data['ready']) {
                $library->installLibrary();
            } elseif ($action==='upgrade' && $data['ready']) {
                $library->installScoring();
            } elseif ($action==='review' && $data['scoring']) {
                if (!$library->review($code,(int)($post['usage_id'] ?? 0),(int)($post['accuracy'] ?? 0),(int)($post['quality'] ?? 0))) {
                    $data['error']=$this->language->get('error_review');
                }
            } elseif ($action==='rates' && $data['ready']) {
                if (!$data['can_api'] || !in_array($post['model'] ?? '',$data['price_models'],true) || !$library->saveRates(trim((string)($post['model'] ?? '')),$post)) $data['error']=$this->language->get('error_rates');
            } elseif ($action==='save' && $data['ready'] && $body!=='' && strlen($body)<=48000) {
                $library->savePrompt($code,$body);
            } else {
                $data['error'] = $this->language->get('error_body');
                $data['draft'] = $body;
            }
            if (!isset($data['error'])) {
                $this->response->redirect($data['action']);
                return;
            }
        }
        foreach (array_keys($defaults) as $key) $data['links'][$key] = $url($key,$days);
        foreach ([1,7,30,90,365] as $period) $data['periods'][$period] = $url($code,$period);
        $data['versions'] = $data['ready'] ? $library->versions($code) : [];
        $data['old_local']=$data['ready'] ? $library->localHistory($code) : [];
        $data['body'] = $data['draft'] ?? $data['versions'][0]['body'] ?? $defaults[$code];
        $data['rows'] = $data['ready'] ? $library->report($code,$days) : [];
        
        $data['model_name'] = $library->activeModel();
        $data['assigned']=$library->assignedModel($code);
        $data['assigned_thinking']=$library->assignedThinkingLevel($code);
        $data['effective']=$library->effectiveModel($code);
        $data['assignment_saved']=!empty($this->session->data['assignment_saved']);
        $data['pair_saved']=!empty($this->session->data['pair_saved']);
        unset($this->session->data['assignment_saved'],$this->session->data['pair_saved']);
        $data['history']=[];
        if ($data['can_edit'] && $data['ready'] && $owner>0) {
            $library->installComparisons();
            $history=$library->comparisonHistory($code,$owner,max(0,(int)($this->request->get['before'] ?? 0)));
            $data['history']=array_slice($history,0,10);
            if (count($history)>10) $data['older']=$data['action'].'&tab=lab&before='.$history[9]['id'].'#ai-history';
        }
        $data['free_models']=$library->freeModels();
        $data['thinking_models']=[];
        foreach (array_unique(array_merge($data['models'],$data['price_models'] ?? [])) as $thinkingModel) {
            $data['thinking_models'][$thinkingModel]=$library->thinkingOptions($thinkingModel);
        }
        $prices = array_column($data['rates'],null,'model');
        foreach ($data['rows'] as &$row) {
            $rate = $prices[$row['model']] ?? null;
            if (!$rate || $row['missing'] || ($row['cached'] && $rate['rate_cache']===null)) continue;
            $cost = (($row['tokens_in']-$row['cached'])*$rate['rate_in'] + $row['cached']*($rate['rate_cache'] ?? 0) + ($row['tokens_out']+$row['thinking'])*$rate['rate_out'])/1000000;
            $row['cost'] = number_format($cost,8,'.','');
            $row['unit'] = $cost/$row['calls'];
            $row['average'] = number_format($cost/$row['calls'],8,'.','');
        }
        unset($row);
        $data['rows'] = $library->scoreRows($data['rows']);
        $data['recent'] = $data['scoring'] && $data['can_edit'] ? $library->recentResults($code) : [];

        $this->document->setTitle($this->language->get('heading_title'));
        foreach (['header','column_left','footer'] as $part) $data[$part] = $this->load->controller('common/' . $part);
        $this->response->setOutput($this->load->view($this->route,$data));
    }

}
