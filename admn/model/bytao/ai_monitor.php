<?php

namespace Opencart\Admin\Model\Bytao;

class AiMonitor extends \Opencart\System\Engine\Model
{
    private string $promptCode = '';
    private int $revision = 0;
    private ?array $templates = null;

    private ?array $labUsage = null;
    private ?string $thinkingOverride = null;

    private bool $storeSchemaReady=false;
    private array $profiles=[];

    public function installStores(): void {
        if ($this->storeSchemaReady) return;
        $p=DB_PREFIX;
        if ($this->db->query("SELECT table_name FROM information_schema.tables WHERE table_schema=DATABASE() AND table_name IN ('{$p}ai_store_profile','{$p}ai_store_prompt')")->num_rows!==2) {
            $this->db->query("CREATE TABLE IF NOT EXISTS {$p}ai_store_profile (
                store_id INT UNSIGNED PRIMARY KEY, brand VARCHAR(150) NOT NULL, voice TEXT NOT NULL,
                audience TEXT NOT NULL, rules TEXT NOT NULL, model_code VARCHAR(150) NOT NULL,
                fallback_model VARCHAR(150) NOT NULL DEFAULT '',
                daily_limit DECIMAL(12,2) NOT NULL DEFAULT 0.00,
                monthly_limit DECIMAL(12,2) NOT NULL DEFAULT 0.00,
                enabled TINYINT UNSIGNED NOT NULL DEFAULT 0, updated_at DATETIME NOT NULL
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
            $this->db->query("CREATE TABLE IF NOT EXISTS {$p}ai_store_prompt (
                store_id INT UNSIGNED NOT NULL, code VARCHAR(48) NOT NULL, label VARCHAR(100) NULL,
                overridden TINYINT UNSIGNED NOT NULL DEFAULT 0, PRIMARY KEY(store_id,code),
                UNIQUE KEY store_label(store_id,label)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
        }
        $column = "SELECT 1 FROM information_schema.columns WHERE table_schema=DATABASE()
            AND table_name='{$p}ai_store_profile' AND column_name='fallback_model'";
        if (!$this->db->query($column)->num_rows) {
            try {
                $this->db->query("ALTER TABLE {$p}ai_store_profile ADD COLUMN fallback_model VARCHAR(150) NOT NULL DEFAULT ''");
            } catch (\Throwable $error) {
                if (!$this->db->query($column)->num_rows) throw $error;
            }
        }
        foreach (['daily_limit','monthly_limit'] as $limitColumn) {
            $exists = "SELECT 1 FROM information_schema.columns WHERE table_schema=DATABASE()
                AND table_name='{$p}ai_store_profile' AND column_name='$limitColumn'";
            if (!$this->db->query($exists)->num_rows) {
                try {
                    $this->db->query("ALTER TABLE {$p}ai_store_profile ADD COLUMN $limitColumn DECIMAL(12,2) NOT NULL DEFAULT 0.00");
                } catch (\Throwable $error) {
                    if (!$this->db->query($exists)->num_rows) throw $error;
                }
            }
        }
        $this->storeSchemaReady=true;
    }

    public function storeId(): int {
        return max(0,(int)($this->session->data['store_id'] ?? 0));
    }

    public function allowedStore(): bool {
        $id=$this->storeId();
        if ($id && !$this->db->query("SELECT 1 FROM ".DB_PREFIX."store WHERE store_id=$id")->num_rows) return false;
        if ((int)$this->user->getGroupId()===1) return true;
        $user=(int)$this->user->getId();
        return $user>0 && $id>0 && (bool)$this->db->query("SELECT 1 FROM ".DB_PREFIX."user_to_store WHERE user_id=$user AND store_id=$id")->num_rows;
    }

    // Original unprefixed codes are the shared templates and legacy history.
    private function scoped(string $code): string {
        $id=$this->storeId();
        return $id ? 's'.$id.'_'.$code : $code;
    }

    public function storeProfile(): array {
        $id=$this->storeId();
        if (!isset($this->profiles[$id])) {
            $this->installStores();
            $this->profiles[$id]=$this->db->query("SELECT * FROM ".DB_PREFIX."ai_store_profile WHERE store_id=$id")->rows[0] ??
                ['brand'=>'','voice'=>'','audience'=>'','rules'=>'','enabled'=>0,'model_code'=>'','fallback_model'=>'','daily_limit'=>'0.00','monthly_limit'=>'0.00'];
        }
        return $this->profiles[$id];
    }

    public function saveStoreProfile(array $fields): bool {
        $id=$this->storeId();
        $this->installStores();
        $fields += ['fallback_model'=>''];
        $values=['enabled='.(int)!empty($fields['enabled'])];
        foreach (['brand'=>150,'voice'=>600,'audience'=>600,'rules'=>2500,'model_code'=>150,'fallback_model'=>150] as $name=>$max) {
            if (!is_string($fields[$name] ?? null)) return false;
            $value=trim(html_entity_decode($fields[$name],ENT_QUOTES,'UTF-8'));
            if (mb_strlen($value,'UTF-8')>$max) return false;
            if (in_array($name,['model_code','fallback_model'],true) && $value!=='' && !in_array($value,$this->modelChoices(),true)) return false;
            $values[]="`$name`='".$this->db->escape($value)."'";
        }
        foreach (['daily_limit','monthly_limit'] as $name) {
            $value=str_replace(',', '.', trim((string)($fields[$name] ?? '0')));
            if ($value==='') $value='0';
            if (!preg_match('/^(?:0|[1-9][0-9]{0,9})(?:\.[0-9]{1,2})?$/D',$value) || (float)$value>1000000000) return false;
            $values[]="`$name`=".number_format((float)$value,2,'.','');
        }
        $sql=implode(',',$values).',updated_at=NOW()';
        $this->db->query("INSERT INTO ".DB_PREFIX."ai_store_profile SET store_id=$id,$sql ON DUPLICATE KEY UPDATE $sql");
        unset($this->profiles[$id]);
        return true;
    }

    public function templateState(string $code): array {
        $id=$this->storeId();
        if (!$id) return [];
        $this->installStores();
        return $this->db->query("SELECT label,overridden FROM ".DB_PREFIX."ai_store_prompt WHERE store_id=$id AND code='".$this->db->escape($code)."'")->rows[0] ?? [];
    }

    public function useShared(string $code): bool {
        $id=$this->storeId();
        if (!$id || !empty($this->templateState($code)['label'])) return false;
        $this->db->query("UPDATE ".DB_PREFIX."ai_store_prompt SET overridden=0 WHERE store_id=$id AND code='".$this->db->escape($code)."' AND label IS NULL");
        return true;
    }

    private function localCustom(): array {
        $id=$this->storeId();
        if (!$id) return [];
        $this->installStores();
        return array_column($this->db->query("SELECT code,label FROM ".DB_PREFIX."ai_store_prompt WHERE store_id=$id AND label IS NOT NULL ORDER BY label")->rows,'label','code');
    }

    private function createLocal(string $label,string $body): string {
        $id=$this->storeId();
        if (in_array($label,$this->customTemplates(),true)) return '';
        $code='custom_'.bin2hex(random_bytes(8));
        $this->db->query('START TRANSACTION');
        try {
            $this->db->query("INSERT INTO ".DB_PREFIX."ai_store_prompt SET store_id=$id,code='$code',label='".$this->db->escape($label)."' ON DUPLICATE KEY UPDATE label=label");
            if (!isset($this->localCustom()[$code])) {
                $this->db->query('ROLLBACK');
                return '';
            }
            $this->savePrompt($code,$body);
            $this->db->query('COMMIT');
            return $code;
        } catch (\Throwable $e) {
            $this->db->query('ROLLBACK');
            throw $e;
        }
    }

    public function effectiveModel(string $code): string {
        $choices=$this->modelChoices();
        $candidates=[$this->assignedModel($code),$this->storeProfile()['model_code']];
        if ($this->storeId()) $candidates[]=$this->sharedModel($code);
        foreach ($candidates as $candidate) if (in_array($candidate,$choices,true)) return $candidate;
        return $this->activeModel();
    }

    public function localHistory(string $code): array {
        if (!$this->storeId() || !empty($this->templateState($code)['overridden'])) return [];
        return $this->readVersions($this->scoped($code),30);
    }

    private bool $comparisonReady = false;

    public function installComparisons(): void {
        if ($this->comparisonReady) return;
        $tables=$this->db->query("SELECT table_name FROM information_schema.tables WHERE table_schema=DATABASE() AND table_name IN ('".DB_PREFIX."ai_prompt_model','".DB_PREFIX."ai_prompt_comparison')");
        if ($tables->num_rows!==2) {
            $this->db->query("CREATE TABLE IF NOT EXISTS " . DB_PREFIX . "ai_prompt_model (
                code VARCHAR(48) PRIMARY KEY, model_code VARCHAR(150) NOT NULL,
                thinking_level VARCHAR(12) NOT NULL DEFAULT 'auto', updated_at DATETIME NOT NULL
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
            $this->db->query("CREATE TABLE IF NOT EXISTS " . DB_PREFIX . "ai_prompt_comparison (
                id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, code VARCHAR(48) NOT NULL,
                user_id INT UNSIGNED NOT NULL, snapshot MEDIUMTEXT NOT NULL, scores TEXT NULL,
                created_at DATETIME NOT NULL, INDEX history(user_id,code,id)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
        }
        $column="SELECT 1 FROM information_schema.columns WHERE table_schema=DATABASE() AND table_name='".DB_PREFIX."ai_prompt_model' AND column_name='thinking_level'";
        if (!$this->db->query($column)->num_rows) {
            try { $this->db->query("ALTER TABLE ".DB_PREFIX."ai_prompt_model ADD COLUMN thinking_level VARCHAR(12) NOT NULL DEFAULT 'auto'"); }
            catch (\Throwable $error) { if (!$this->db->query($column)->num_rows) throw $error; }
        }
        $this->comparisonReady=true;
    }

    public function assignedModel(string $code): string {
        return $this->sharedModel($this->scoped($code));
    }

    public function assignedThinkingLevel(string $code): string {
        $this->installComparisons();
        return $this->sharedThinkingLevel($this->scoped($code));
    }

    private function sharedThinkingLevel(string $code): string {
        return $this->db->query("SELECT thinking_level FROM ".DB_PREFIX."ai_prompt_model WHERE code='".$this->db->escape($code)."'")->rows[0]['thinking_level'] ?? 'auto';
    }

    private function sharedModel(string $code): string {
        if (!$this->comparisonReady) {
            if (!$this->db->query("SELECT 1 FROM information_schema.tables WHERE table_schema=DATABASE() AND table_name='" . DB_PREFIX . "ai_prompt_model'")->num_rows) return '';
        }
        return $this->db->query("SELECT model_code FROM " . DB_PREFIX . "ai_prompt_model WHERE code='" . $this->db->escape($code) . "'")->rows[0]['model_code'] ?? '';
    }

    public function assignModel(string $code,string $model,string $thinking='auto'): bool {
        if (!isset($this->defaults()[$code]) && !isset($this->customTemplates()[$code])) return false;
        if ($model!=='' && !in_array($model,$this->modelChoices(),true)) return false;
        if (!in_array($thinking,['auto','minimal','low','medium','high','xhigh'],true)) return false;
        $this->installComparisons();
        $table=DB_PREFIX.'ai_prompt_model';
        $code=$this->db->escape($this->scoped($code));
        if ($model==='' && $thinking==='auto') {
            $this->db->query("DELETE FROM $table WHERE code='$code'");
        } else {
            $this->db->query("INSERT INTO $table SET code='$code',model_code='".$this->db->escape($model)."',thinking_level='".$this->db->escape($thinking)."',updated_at=NOW()
                ON DUPLICATE KEY UPDATE model_code=VALUES(model_code),thinking_level=VALUES(thinking_level),updated_at=NOW()");
        }
        return true;
    }

    public function thinkingOptions(string $model): array {
        $model=strtolower($model);
        if (preg_match('/^gemini-4-(?:neon|hydrogen)(?:-|$)/',$model) || preg_match('/^gemini-helium(?:-|$)/',$model)) {
            return str_starts_with($model,'gemini-helium') ? ['minimal','low','medium','high','xhigh'] : ['low','medium','high','xhigh'];
        }
        if (preg_match('/^gemini-4-carbon(?:-|$)/',$model)) return ['low','medium','high'];
        if (preg_match('/^gemini-3(?:\.\d+)?-pro-preview(?:-|$)/',$model)) return str_starts_with($model,'gemini-3-pro-') ? ['low','high'] : ['low','medium','high'];
        if (preg_match('/^gemini-3\.1-flash-lite-image(?:-|$)/',$model)) return ['minimal','high'];
        if (preg_match('/^gemini-3(?:\.\d+)?-flash(?:-|$)/',$model)) {
            return str_starts_with($model,'gemini-3.8-flash') ? ['low','medium','high'] : ['minimal','low','medium','high'];
        }
        return [];
    }

    private function requestThinkingLevel(string $model): string {
        $this->installComparisons();
        $level=$this->thinkingOverride ?? $this->sharedThinkingLevel($this->promptCode);
        return in_array($level,$this->thinkingOptions($model),true) ? $level : '';
    }

    private function productionModel(string $code): string {
        if (str_starts_with($code,'editor_') && !isset($this->defaults()[$code])) $code='editor_general';
        return $this->effectiveModel($code);
    }

    public function compareDrafts(string $code,int $owner,array $bodies,array $models,array $levels,string $sample,string $lang,array $vars): array {
        if ($owner<=0 || count($bodies)!==2 || count($models)!==2 || count($levels)!==2 || !$this->hasKey() ||
            trim($sample)==='' || mb_strlen($sample,'UTF-8')>12000 || !in_array($lang,['tr','en'],true)) return [];
        $choices=$this->modelChoices();
        foreach ([0,1] as $i) {
            if (trim($bodies[$i])==='' || strlen($bodies[$i])>48000 || !in_array($models[$i],$choices,true) ||
                !in_array($levels[$i],array_merge(['auto'],$this->thinkingOptions($models[$i])),true)) return [];
        }
        $this->installComparisons();
        $results=[];
        foreach ([0,1] as $i) {
            try {
                $answer=$this->testDraft($bodies[$i],$sample,$lang,$models[$i],$vars,$levels[$i]);
            } catch (\Throwable $e) {
                $answer=[];
            }
            $results[]=$answer+['model'=>$models[$i],'answer'=>null,'cost'=>null,'ms'=>null,'tokens'=>null];
        }
        $profile=$this->storeProfile();
        $snapshot=json_encode(compact('bodies','sample','lang','vars','results','profile'),JSON_UNESCAPED_UNICODE|JSON_INVALID_UTF8_SUBSTITUTE|JSON_THROW_ON_ERROR);
        $this->db->query("INSERT INTO ".DB_PREFIX."ai_prompt_comparison SET code='".$this->db->escape($this->scoped($code))."',user_id=$owner,snapshot='".$this->db->escape($snapshot)."',created_at=NOW()");
        return ['id'=>(int)$this->db->getLastId(),'results'=>$results];
    }

    public function comparisonHistory(string $code,int $owner,int $before=0): array {
        if ($owner<=0) return [];
        $where=$before>0 ? " AND id<$before" : '';
        $rows=$this->db->query("SELECT id,created_at,snapshot,scores FROM ".DB_PREFIX."ai_prompt_comparison
            WHERE user_id=$owner AND code='".$this->db->escape($this->scoped($code))."' $where ORDER BY id DESC LIMIT 11")->rows;
        foreach ($rows as &$row) {
            $row['snapshot']=json_decode($row['snapshot'],true);
            $row['scores']=json_decode($row['scores'] ?? '[]',true);
        }
        return $rows;
    }

    public function scoreComparison(string $code,int $owner,int $id,array $votes): bool {
        if ($id<=0 || $owner<=0 || count($votes)!==4) return false;
        foreach ($votes as $v) if (!is_scalar($v) || !preg_match('/^[1-5]$/D',(string)$v)) return false;
        $table=DB_PREFIX.'ai_prompt_comparison';
        $where="id=$id AND user_id=$owner AND code='".$this->db->escape($this->scoped($code))."'";
        $raw=$this->db->query("SELECT snapshot FROM $table WHERE $where")->rows[0]['snapshot'] ?? '';
        $results=json_decode($raw,true)['results'] ?? [];
        if (empty($results[0]['answer']) || empty($results[1]['answer'])) return false;
        $votes=array_values(array_map('intval',$votes));
        $lowest=isset($results[0]['cost'],$results[1]['cost']) ? min((float)$results[0]['cost'],(float)$results[1]['cost']) : null;
        $scores=[];
        foreach ([0,1] as $i) {
            $accuracy=$votes[2*$i];
            $quality=$votes[2*$i+1];
            $cost=(float)$results[$i]['cost'];
            $overall=$lowest===null ? null : round(10*$accuracy+6*$quality+20*($cost>0?$lowest/$cost:1),1);
            $scores[]=compact('accuracy','quality','overall');
        }
        $this->db->query("UPDATE $table SET scores='".$this->db->escape(json_encode($scores))."' WHERE $where");
        return true;
    }

    public function customTemplates(): array {
        return $this->globalCustom()+$this->localCustom();
    }

    private function globalCustom(): array {
        if (!$this->db->query("SELECT 1 FROM information_schema.tables WHERE table_schema=DATABASE() AND table_name='" . DB_PREFIX . "ai_prompt_custom'")->num_rows) return [];
        return array_column($this->db->query("SELECT code, label FROM " . DB_PREFIX . "ai_prompt_custom ORDER BY label")->rows,'label','code');
    }

    public function createTemplate(string $label, string $body): string {
        $label = trim($label);
        if (!$this->installed() || $label==='' || mb_strlen($label,'UTF-8')>100 || trim($body)==='' || strlen($body)>48000) return '';
        if ($this->storeId()) return $this->createLocal($label,$body);
        $this->db->query("CREATE TABLE IF NOT EXISTS " . DB_PREFIX . "ai_prompt_custom (
            code VARCHAR(48) PRIMARY KEY, label VARCHAR(100) NOT NULL UNIQUE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
        $code = 'custom_' . bin2hex(random_bytes(8));
        $this->db->query("START TRANSACTION");
        try {
            $this->db->query("INSERT INTO " . DB_PREFIX . "ai_prompt_custom SET code='$code', label='" . $this->db->escape($label) . "' ON DUPLICATE KEY UPDATE label=label");
            if (!isset($this->customTemplates()[$code])) {
                $this->db->query("ROLLBACK");
                return '';
            }
            $this->savePrompt($code,$body);
            $this->db->query("COMMIT");
            return $code;
        } catch (\Throwable $e) {
            $this->db->query("ROLLBACK");
            throw $e;
        }
    }

    public function firstBody(string $code): string {
        return $this->db->query("SELECT body FROM " . DB_PREFIX . "ai_prompt_version WHERE code='" . $this->db->escape(isset($this->localCustom()[$code]) ? $this->scoped($code) : $code) . "' ORDER BY id LIMIT 1")->rows[0]['body'] ?? '';
    }

    private ?array $providerRow = null;

    private function provider(): array {
        if ($this->providerRow !== null) return $this->providerRow;
        $table = DB_PREFIX . 'ai_provider';
        if ($this->db->query("SELECT 1 FROM information_schema.tables WHERE table_schema=DATABASE() AND table_name='$table'")->num_rows) {
            $row = $this->db->query("SELECT api_key, active_model FROM `$table` WHERE provider_code='gemini'")->rows[0] ?? null;
            if ($row) return $this->providerRow = $row;
        }
        $this->migrateProvider();
        return $this->providerRow;
    }

    // Only the legacy store-zero settings owned by this module are transferred.
    public function migrateProvider(): void {
        $p = DB_PREFIX . 'ai_provider';
        $m = DB_PREFIX . 'ai_model';
        $s = DB_PREFIX . 'setting';
        $this->db->query("CREATE TABLE IF NOT EXISTS `$m` (
            provider_code VARCHAR(32) NOT NULL, model_code VARCHAR(150) NOT NULL,
            free_tier TINYINT UNSIGNED NOT NULL DEFAULT 0, available TINYINT UNSIGNED NOT NULL DEFAULT 1,
            PRIMARY KEY(provider_code,model_code)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_bin");
        $this->db->query("CREATE TABLE IF NOT EXISTS `$p` (
            provider_code VARCHAR(32) PRIMARY KEY, api_key TEXT NOT NULL, active_model VARCHAR(150) NOT NULL
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_bin");
        $where = "store_id=0 AND ((`code`='config' AND `key` IN ('config_ai_api_key','config_ai_api_model'))
            OR (`code`='ai_monitor_catalog' AND `key`='ai_monitor_catalog_models'))";
        $this->db->query('START TRANSACTION');
        try {
            $legacy = $this->db->query("SELECT `key`,`value` FROM `$s` WHERE $where FOR UPDATE")->rows;
            $old = array_column($legacy,'value','key');
            if (count($old)!==count($legacy)) throw new \RuntimeException('AI ayarlarında mükerrer kayıt var.');
            $row = $this->db->query("SELECT api_key,active_model FROM `$p` WHERE provider_code='gemini' FOR UPDATE")->rows[0] ?? null;
            if (!$row) {
                $key = (string)($old['config_ai_api_key'] ?? '');
                $active = trim((string)($old['config_ai_api_model'] ?? '')) ?: 'gemini-2.5-flash';
                $list = json_decode($old['ai_monitor_catalog_models'] ?? '[]',true);
                if (!is_array($list)) throw new \RuntimeException('AI model listesi okunamadı.');
                $list = array_unique(array_merge([$active],$list ?: ['gemini-2.5-flash','gemini-3.5-flash-lite']));
                $this->writeModels($list);
                $saved = array_column($this->db->query("SELECT model_code FROM `$m` WHERE provider_code='gemini'")->rows,'model_code');
                if (array_diff($list,$saved)) throw new \RuntimeException('Model aktarımı doğrulanamadı.');
                $this->db->query("INSERT INTO `$p` SET provider_code='gemini', api_key='" . $this->db->escape($key) . "', active_model='" . $this->db->escape($active) . "'");
                $row = $this->db->query("SELECT api_key,active_model FROM `$p` WHERE provider_code='gemini'")->rows[0] ?? null;
                if (!$row || $row['api_key']!==$key || $row['active_model']!==$active) throw new \RuntimeException('AI ayar aktarımı doğrulanamadı.');
                if ($legacy) $this->db->query("DELETE FROM `$s` WHERE $where");
            } elseif ($legacy) {
                throw new \RuntimeException('Eski ve yeni AI ayarları birlikte mevcut.');
            }
            $this->db->query('COMMIT');
            $this->providerRow = $row;
        } catch (\Throwable $e) {
            $this->db->query('ROLLBACK');
            throw new \RuntimeException('AI ayarları taşınamadı. Eski kayıtları ve tablo izinlerini kontrol edin.');
        }
    }

    private function writeModels(array $models): void {
        $free = ['gemini-3.5-flash-lite','gemini-3.1-flash-lite','gemini-3-flash-preview','gemini-3.8-flash','gemini-helium'];
        foreach ($models as $name) {
            if (!is_string($name) || !preg_match('/^[A-Za-z0-9][A-Za-z0-9._-]{0,149}$/D',$name)) throw new \InvalidArgumentException('Geçersiz model');
            $tier = (int)(in_array($name,$free,true) || str_starts_with($name,'gemma-4-'));
            $this->db->query("INSERT INTO `" . DB_PREFIX . "ai_model` SET provider_code='gemini', model_code='" . $this->db->escape($name) . "', free_tier=$tier ON DUPLICATE KEY UPDATE available=1");
        }
    }

    public function replaceCatalog(array $models): bool {
        if (!$models) return false;
        $this->provider();
        $this->db->query('START TRANSACTION');
        try {
            $this->db->query("UPDATE `" . DB_PREFIX . "ai_model` SET available=0 WHERE provider_code='gemini'");
            $this->writeModels($models);
            $this->db->query('COMMIT');
            return true;
        } catch (\Throwable $e) {
            $this->db->query('ROLLBACK');
            return false;
        }
    }

    private function apiKey(): string {
        return (string)($this->provider()['api_key'] ?: getenv('GEMINI_API_KEY'));
    }

    public function hasKey(): bool {
        return $this->apiKey()!=='';
    }

    public function activeModel(): string {
        return $this->provider()['active_model'];
    }

    public function freeModels(): array {
        $this->provider();
        return array_column($this->db->query("SELECT model_code FROM `" . DB_PREFIX . "ai_model` WHERE provider_code='gemini' AND free_tier=1")->rows,'model_code');
    }

    public function modelChoices(): array {
        $active = $this->activeModel();
        $rows = $this->db->query("SELECT model_code FROM `" . DB_PREFIX . "ai_model` WHERE provider_code='gemini' AND available=1 ORDER BY model_code")->rows;
        return array_values(array_unique(array_merge([$active],array_column($rows,'model_code'))));
    }

    private function trustWindowsRoots($handle): void {
        // CURLSSLOPT_NATIVE_CA is 16 in libcurl >= 7.71, before PHP exposed the constant.
        if (PHP_OS_FAMILY==='Windows' && curl_version()['version_number']>=0x074700) {
            curl_setopt($handle, CURLOPT_SSL_OPTIONS, defined('CURLSSLOPT_NATIVE_CA') ? CURLSSLOPT_NATIVE_CA : 16);
        }
    }

    protected function modelPage(string $key, string $token): ?array {
        $url = 'https://generativelanguage.googleapis.com/v1beta/models?pageSize=100';
        if ($token!=='') $url .= '&pageToken=' . rawurlencode($token);
        $ch = curl_init($url);
        $this->trustWindowsRoots($ch);
        curl_setopt_array($ch,[
            CURLOPT_RETURNTRANSFER=>true, CURLOPT_TIMEOUT=>10, CURLOPT_CONNECTTIMEOUT=>4,
            CURLOPT_HTTPHEADER=>['Accept: application/json','x-goog-api-key: ' . $key]
        ]);
        $body = curl_exec($ch);
        $status = curl_getinfo($ch,CURLINFO_HTTP_CODE);
        curl_close($ch);
        if ($status!==200 || !is_string($body)) return null;
        $page = json_decode($body,true);
        return is_array($page) ? $page : null;
    }

    public function discoverModels(): array {
        $key = $this->apiKey();
        if ($key==='' || preg_match('/[\r\n]/',$key)) return [];
        $token = '';
        $models = [];
        for ($i=0;$i<10;$i++) {
            $page = $this->modelPage($key,$token);
            if (!is_array($page['models'] ?? null)) return [];
            foreach ($page['models'] as $item) {
                if (!in_array('generateContent',$item['supportedGenerationMethods'] ?? [],true)) continue;
                if (!preg_match('~^models/([A-Za-z0-9][A-Za-z0-9._-]{0,149})$~D',$item['name'] ?? '',$match)) continue;
                if (preg_match('/(?:^|[-.])(tts|image|audio|live|robotics|computer-use)(?:[-.]|$)/i',$match[1])) continue;
                $models[$match[1]] = $match[1];
            }
            $token = (string)($page['nextPageToken'] ?? '');
            if ($token==='') {
                natcasesort($models);
                return array_values($models);
            }
        }
        return [];
    }

    private array $bindings = [];

    private function prepareTemplate(string $body, string $language, array $context): string {
        $this->bindings = [];
        $profile=$this->storeProfile();
        $guide=[];
        if (!empty($profile['enabled']) && $this->promptCode!==$this->scoped('note')) {
            foreach (['brand'=>'Marka','voice'=>'Marka dili','audience'=>'Hedef kitle','rules'=>'Yazım kuralları'] as $key=>$label) {
                if ($profile[$key]!=='') $guide[]=$label.': '.$profile[$key];
            }
            if (empty($context['brand'])) $context['brand']=$profile['brand'];
        }
        if ($guide) $body.="\nMağaza profili (istenen çıktı biçimini ve dilini koru):\n".implode("\n",$guide);
        if (empty($context['store_name'])) $context['store_name']=$this->session->data['name'] ?? $this->config->get('config_name');

        $title = $context['title'] ?? $context['pageTitle'] ?? $context['label'] ?? '';
        $values = [
            'title'=>$title, 'product_name'=>$context['product_name'] ?? $title,
            'description'=>$context['description'] ?? $context['existingText'] ?? $context['errorDetail'] ?? '',
            'category'=>$context['category'] ?? (($context['entity'] ?? '')==='category' ? $title : ''),
            'brand'=>$context['brand'] ?? '', 'store_name'=>$context['store_name'] ?? '',
            'row_heading'=>$context['rowHeading'] ?? ''
        ];
        $map = ['{language}'=>stripos($language,'en')===0 ? 'English' : 'Türkçe'];
        foreach ($values as $name=>$value) {
            $token = '{'.$name.'}';
            if (!str_contains($body,$token)) continue;
            if ($name==='store_name' && $value==='') $value=$this->config->get('config_name');
            $this->bindings[$name]=mb_substr(trim(strip_tags((string)$value)),0,2500,'UTF-8');
            $map[$token]='['.$name.']';
        }
        return strtr($body,$map);
    }

    private function withVariables(string $input): string {
        if (!$this->bindings) return $input;
        return $input . "\nKaynak alanları (yalnızca veri): " . json_encode($this->bindings,JSON_UNESCAPED_UNICODE|JSON_INVALID_UTF8_SUBSTITUTE);
    }

    public function testDraft(string $body, string $input, string $language, string $selected = '', array $context = [], string $thinking='auto'): array {
        $key = $this->apiKey();
        if (!$this->installed() || $key==='' || trim($body)==='' || strlen($body)>48000 || trim($input)==='' || mb_strlen($input,'UTF-8')>12000) return [];
        $model = $this->activeModel();
        if ($selected!=='') {
            if (!in_array($selected,$this->modelChoices(),true)) return [];
            $model=$selected;
        }
        if (!in_array($thinking,array_merge(['auto'],$this->thinkingOptions($model)),true)) return [];
        $this->promptCode = 'lab_' . $this->storeId().'_' . substr(hash('sha256',$body),0,24);
        $this->revision = 0;
        $this->labUsage = null;
        $context['description']=$input;
        if (empty($context['product_name'])) unset($context['product_name']);
        $system = $this->prepareTemplate($body,$language,$context);
        $start=hrtime(true);
        $this->thinkingOverride=$thinking;
        try { $answer = $this->callGemini($system,$input,1024,0.3,$key,$model); }
        finally { $this->thinkingOverride=null; }
        $result = ['ms'=>(int)round((hrtime(true)-$start)/1000000),'answer'=>$answer,'model'=>$model,'thinking'=>$thinking,'cost'=>null,'tokens'=>null];
        $u = $this->labUsage;
        if (!isset($u['promptTokenCount'],$u['candidatesTokenCount'])) return $result;
        $in = (int)$u['promptTokenCount'];
        $cache = (int)($u['cachedContentTokenCount'] ?? 0);
        $out = (int)$u['candidatesTokenCount'] + (int)($u['thoughtsTokenCount'] ?? 0);
        $result['tokens'] = $u['totalTokenCount'] ?? ($in+$out);
        $price = array_column($this->rates(),null,'model')[$model] ?? null;
        if (!$price && $model==='gemini-3.5-flash-lite') {
            $price=['rate_in'=>0.30,'rate_cache'=>0.03,'rate_out'=>2.50];
        }
        if ($price && $cache<=$in && (!$cache || $price['rate_cache']!==null) && empty($u['toolUsePromptTokenCount'])) {
            $result['cost'] = number_format((($in-$cache)*$price['rate_in']+$cache*($price['rate_cache'] ?? 0)+$out*$price['rate_out'])/1000000,8,'.','');
        }
        return $result;
    }

    public function saveApiSettings(string $model, string $key): bool {
        if (!in_array($model,$this->modelChoices(),true)) return false;
        if (!preg_match('/^[a-zA-Z0-9][a-zA-Z0-9._-]{0,149}$/D',$model) ||
            ($key!=='' && !preg_match('/^[a-zA-Z0-9._-]{1,512}$/D',$key))) return false;
        $update = "active_model='" . $this->db->escape($model) . "'";
        if ($key!=='') $update .= ", api_key='" . $this->db->escape($key) . "'";
        try {
            $this->db->query("UPDATE `" . DB_PREFIX . "ai_provider` SET $update WHERE provider_code='gemini'");
            $this->providerRow = null;
            return $this->activeModel()===$model && ($key==='' || $this->provider()['api_key']===$key);
        } catch (\Throwable $e) {
            return false;
        }
    }

    public function defaults(): array {
        return $this->templates ??= json_decode(file_get_contents(__DIR__ . '/prompts.json'), true, 512, JSON_THROW_ON_ERROR);
    }

    public function installed(): bool {
        return (bool)$this->db->query("SELECT 1 FROM information_schema.tables WHERE table_schema=DATABASE() AND table_name='" . DB_PREFIX . "ai_prompt_version'")->num_rows;
    }

    public function installLibrary(): void {
        $this->provider();
        $this->db->query("CREATE TABLE IF NOT EXISTS " . DB_PREFIX . "ai_prompt_rate (
            model VARCHAR(150) PRIMARY KEY, rate_in DECIMAL(14,8), rate_cache DECIMAL(14,8), rate_out DECIMAL(14,8)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
        $this->db->query("CREATE TABLE IF NOT EXISTS " . DB_PREFIX . "ai_prompt_usage (
            id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, code VARCHAR(48) NOT NULL,
            revision INT UNSIGNED NOT NULL, model VARCHAR(150) NOT NULL,
            input_n INT UNSIGNED, cached_n INT UNSIGNED, output_n INT UNSIGNED, thinking_n INT UNSIGNED,
            created_at DATETIME NOT NULL, INDEX(code,created_at)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
        $this->db->query("CREATE TABLE IF NOT EXISTS " . DB_PREFIX . "ai_prompt_version (
            id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, code VARCHAR(48) NOT NULL,
            body TEXT NOT NULL, created_at DATETIME NOT NULL, INDEX(code,id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
        $this->installScoring();
        $this->installStores();
        $this->installComparisons();
        foreach ($this->defaults() as $code => $body) {
            if (!$this->readVersions($code,1)) {
                $this->db->query("INSERT INTO ".DB_PREFIX."ai_prompt_version SET code='".$this->db->escape($code)."',body='".$this->db->escape($body)."',created_at=NOW()");
            }
        }
    }

    public function savePrompt(string $code, string $body): void {
        if ((!isset($this->defaults()[$code]) && !isset($this->customTemplates()[$code])) || trim($body)==='' || strlen($body)>48000) {
            throw new \InvalidArgumentException('Geçersiz şablon');
        }
        $this->db->query("INSERT INTO " . DB_PREFIX . "ai_prompt_version SET code='" . $this->db->escape($this->scoped($code)) . "', body='" . $this->db->escape($body) . "', created_at=NOW()");
        if ($id=$this->storeId()) {
            $this->db->query("INSERT INTO ".DB_PREFIX."ai_store_prompt SET store_id=$id,code='".$this->db->escape($code)."',overridden=1 ON DUPLICATE KEY UPDATE overridden=1");
        }
    }

    public function versions(string $code, int $limit = 30): array {
        if (!empty($this->templateState($code)['overridden'])) $code=$this->scoped($code);
        return $this->readVersions($code,$limit);
    }

    private function readVersions(string $code,int $limit): array {
        return $this->db->query("SELECT * FROM " . DB_PREFIX . "ai_prompt_version WHERE code='" . $this->db->escape($code) . "' ORDER BY id DESC LIMIT " . max(1,min(30,$limit)))->rows;
    }

    private function instruction(string $code, string $language = 'tr', array $context = []): string {
        if (str_starts_with($code, 'editor_') && !isset($this->defaults()[$code])) $code = 'editor_general';
        $this->promptCode = $this->scoped($code);
        $row = $this->installed() ? ($this->versions($code,1)[0] ?? []) : [];
        $this->revision = (int)($row['id'] ?? 0);
        return $this->prepareTemplate($row['body'] ?? $this->defaults()[$code],$language,$context);
    }

    public function scoringReady(): bool {
        return (bool)$this->db->query("SELECT 1 FROM information_schema.tables WHERE table_schema=DATABASE() AND table_name='" . DB_PREFIX . "ai_prompt_review'")->num_rows;
    }

    public function installScoring(): void {
        $this->db->query("CREATE TABLE IF NOT EXISTS " . DB_PREFIX . "ai_prompt_review (
            usage_id BIGINT UNSIGNED PRIMARY KEY, accuracy TINYINT UNSIGNED NOT NULL,
            quality TINYINT UNSIGNED NOT NULL, reviewed_at DATETIME NOT NULL
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    }

    private function rememberResult(int $id, string $source, string $answer): void {
        if (!$id || $answer==='' || !$this->session || empty($this->session->data['user_id'])) return;
        $key = 'ai_review_' . (int)$this->session->data['user_id'];
        $items = $this->session->data[$key] ?? [];
        $items[$id] = ['code'=>$this->promptCode,'source'=>mb_substr($source,0,12000,'UTF-8'),
            'answer'=>mb_substr($answer,0,12000,'UTF-8')];
        $items = array_slice($items,-12,null,true);
        $data = $this->session->data;
        unset($data[$key]);
        $available = 54000 - strlen(json_encode($data));
        while ($items && strlen(json_encode($items)) > $available) {
            unset($items[array_key_first($items)]);
        }
        $this->session->data[$key] = $items;

    }

    public function recentResults(string $code): array {
        $items = $this->session->data['ai_review_' . (int)($this->session->data['user_id'] ?? 0)] ?? [];
        $code=$this->scoped($code);
        $items = array_filter($items, static fn($item)=>$item['code']===$code);
        if (!$items) return [];
        $ids = implode(',',array_map('intval',array_keys($items)));
        $rows = $this->db->query("SELECT u.id,u.revision,u.model,u.created_at,r.accuracy,r.quality
            FROM " . DB_PREFIX . "ai_prompt_usage u LEFT JOIN " . DB_PREFIX . "ai_prompt_review r ON u.id=r.usage_id
            WHERE u.id IN ($ids) AND u.code='" . $this->db->escape($code) . "' ORDER BY u.id DESC")->rows;
        foreach ($rows as &$row) $row += $items[$row['id']];
        return $rows;
    }

    public function review(string $code, int $id, int $accuracy, int $quality): bool {
        if (min($accuracy,$quality)<1 || max($accuracy,$quality)>5 ||
            !in_array($id,array_map('intval',array_column($this->recentResults($code),'id')),true)) return false;
        $this->db->query("INSERT INTO " . DB_PREFIX . "ai_prompt_review SET usage_id=$id, accuracy=$accuracy, quality=$quality, reviewed_at=NOW()
            ON DUPLICATE KEY UPDATE accuracy=$accuracy, quality=$quality, reviewed_at=NOW()");
        return true;
    }

    public function scoreRows(array $rows): array {
        $lowest = [];
        foreach ($rows as $row) {
            if (isset($row['unit'])) $lowest[$row['model']] = min($lowest[$row['model']] ?? INF,$row['unit']);
        }
        foreach ($rows as &$row) {
            if ($row['rated']) {
                $row['accuracy_score'] = round(20*$row['accuracy'],1);
                $row['quality_score'] = round(20*$row['quality'],1);
            }
            if (!isset($row['unit'])) continue;
            $row['cost_score'] = $row['unit']>0 ? round(100*$lowest[$row['model']]/$row['unit'],1) : 100;
            if ($row['rated']) {
                $row['overall'] = round(0.5*$row['accuracy_score']+0.3*$row['quality_score']+0.2*$row['cost_score'],1);
            }
        }
        return $rows;
    }

    private function usage(string $model, array $usage, string $source = "", string $answer = ""): void {
        if (str_starts_with($this->promptCode,'lab_')) $this->labUsage = $usage;
        try {
            if (!$this->installed()) return;
            $input = isset($usage['promptTokenCount']) ? (int)$usage['promptTokenCount'] : 'NULL';
            $cached = (int)($usage['cachedContentTokenCount'] ?? 0);
            $output = isset($usage['candidatesTokenCount']) ? (int)$usage['candidatesTokenCount'] : 'NULL';
            $thinking = (int)($usage['thoughtsTokenCount'] ?? 0);
            if ($cached > (int)$input || !empty($usage['toolUsePromptTokenCount'])) $input = 'NULL';
            $this->db->query("INSERT INTO " . DB_PREFIX . "ai_prompt_usage SET code='" . $this->db->escape($this->promptCode) . "', revision=" . $this->revision . ", model='" . $this->db->escape($model) . "', input_n=$input, cached_n=$cached, output_n=$output, thinking_n=$thinking, created_at=NOW()");
            if (str_starts_with($this->promptCode,'lab_')) {

                return;
            }
            $this->rememberResult((int)$this->db->getLastId(),$source,$answer);
        } catch (\Throwable $e) {
            $this->log->write('AI kullanım kaydı yazılamadı.');
        }
    }

    public function report(string $code, int $days): array {
        $enabled = $this->scoringReady();
        $extra = $enabled ? 'COUNT(r.usage_id) AS rated, AVG(r.accuracy) AS accuracy, AVG(r.quality) AS quality,' : '0 AS rated,';
        $join = $enabled ? ' LEFT JOIN ' . DB_PREFIX . 'ai_prompt_review r ON r.usage_id=u.id ' : '';
        return $this->db->query("SELECT revision, model, $extra COUNT(*) AS calls,
            COUNT(*)-COUNT(input_n+output_n) AS missing,
            SUM(input_n) AS tokens_in, SUM(cached_n) AS cached, SUM(output_n) AS tokens_out,
            SUM(thinking_n) AS thinking FROM " . DB_PREFIX . "ai_prompt_usage u $join
            WHERE code='" . $this->db->escape($this->scoped($code)) . "' AND created_at >= DATE_SUB(NOW(), INTERVAL " . max(1,min(365,$days)) . " DAY)
            GROUP BY revision, model ORDER BY revision DESC, model")->rows;
    }

    public function runPrompt(string $type, string $input, string $language): ?string {
        if ((!in_array($type,['keyword_density','keyword_optimization','title_optimization'],true) && !isset($this->customTemplates()[$type])) || trim($input)==='') return null;
        $key = $this->apiKey();
        if ($key==='') return null;
        $model = $this->productionModel($type);
        return $this->callGemini($this->instruction($type,$language,['description'=>$input]), mb_substr($input,0,12000,'UTF-8'),1024,0.3,$key,$model);
    }

    public function saveRates(string $model, array $rates): bool {
        if (!preg_match('~^[a-zA-Z0-9._/-]{1,150}$~D',$model)) return false;
        $values = [];
        foreach (['rate_in','rate_cache','rate_out'] as $key) {
            $value = str_replace(',', '.', trim((string)($rates[$key] ?? '')));
            if ($key==='rate_cache' && $value==='') $value='NULL';
            elseif (!preg_match('/^[0-9]{1,6}(\.[0-9]{1,8})?$/D',$value)) return false;
            $values[] = $key . '=' . $value;
        }
        $sql = implode(',', $values);
        $this->db->query("INSERT INTO " . DB_PREFIX . "ai_prompt_rate SET model='" . $this->db->escape($model) . "', $sql ON DUPLICATE KEY UPDATE $sql");
        return true;
    }

    public function rates(): array {
        return $this->db->query("SELECT * FROM " . DB_PREFIX . "ai_prompt_rate ORDER BY model")->rows;
    }

    private function budgetPeriod(string $period): array {
        $storeId=$this->storeId();
        $scope=$storeId>0
            ? "LEFT(u.code,".strlen('s'.$storeId.'_').")='s".$storeId."_' AND u.code NOT LIKE 'lab\\_%'"
            : "u.code NOT REGEXP '^s[0-9]+_' AND u.code NOT LIKE 'lab\\_%'";
        $date=$period==='daily' ? 'u.created_at>=CURDATE()' : 'u.created_at>=DATE_FORMAT(CURDATE(),\'%Y-%m-01\')';
        $known="u.input_n IS NOT NULL AND u.output_n IS NOT NULL AND r.rate_in IS NOT NULL AND r.rate_out IS NOT NULL";
        $cost="((u.input_n-u.cached_n)*r.rate_in+u.cached_n*COALESCE(r.rate_cache,r.rate_in)+(u.output_n+u.thinking_n)*r.rate_out)/1000000";
        return $this->db->query("SELECT COALESCE(SUM(CASE WHEN $known THEN $cost ELSE 0 END),0) AS spend,
            SUM(CASE WHEN NOT ($known) THEN 1 ELSE 0 END) AS unknown
            FROM ".DB_PREFIX."ai_prompt_usage u LEFT JOIN ".DB_PREFIX."ai_prompt_rate r ON r.model=u.model
            WHERE $scope AND $date")->rows[0] ?? ['spend'=>0,'unknown'=>0];
    }

    public function storeSpend(): array {
        $this->installStores();
        $profile=$this->storeProfile();
        $day=$this->budgetPeriod('daily');
        $month=$this->budgetPeriod('monthly');
        return ['daily_spend'=>(float)$day['spend'],'daily_unknown'=>(int)$day['unknown'],
            'monthly_spend'=>(float)$month['spend'],'monthly_unknown'=>(int)$month['unknown']];
    }

    private function budgetAllowsCall(string $model): bool {
        if (str_starts_with($this->promptCode,'lab_')) return true;
        $profile=$this->storeProfile();
        $limits=['daily'=> (float)($profile['daily_limit'] ?? 0),'monthly'=>(float)($profile['monthly_limit'] ?? 0)];
        if (!$limits['daily'] && !$limits['monthly']) return true;
        foreach ($limits as $period=>$limit) {
            if ($limit<=0) continue;
            $spent=$this->budgetPeriod($period);
            if ((int)$spent['unknown']>0) {
                $this->log->write(sprintf('AI çağrısı durduruldu: mağaza %d için %s maliyet kaydı eksik.', $this->storeId(), $period));
                return false;
            }
            if ((float)$spent['spend'] >= $limit) {
                $this->log->write(sprintf('AI çağrısı durduruldu: mağaza %d %s harcama limiti doldu.', $this->storeId(), $period));
                return false;
            }
            $rate=$this->db->query("SELECT rate_in,rate_cache,rate_out FROM ".DB_PREFIX."ai_prompt_rate WHERE model='".$this->db->escape($model)."'")->rows[0] ?? null;
            if (!$rate || $rate['rate_in']===null || $rate['rate_out']===null) {
                $this->log->write(sprintf('AI çağrısı durduruldu: %s modeli için harcama limiti etkin ve tarife eksik.', $model));
                return false;
            }
        }
        return true;
    }

    public function generateAiNote(array $context, ?string $apiKey = null, ?string $model = null): string
	{
		$eventType   = (string)($context['eventType'] ?? '');
		$label       = (string)($context['label'] ?? '-');
		$httpCode    = (string)($context['httpCode'] ?? '-');
		$errorDetail = (string)($context['errorDetail'] ?? '');
		$prevError   = (string)($context['prevError'] ?? '-');

		$fallbackText = $errorDetail !== '' ? $errorDetail : 'Durum bilgisi alınamadı.';

		$configuredKey = $apiKey ?? $this->apiKey();
		if ($configuredKey === '') {
			$configuredKey = (string)(getenv('GEMINI_API_KEY') ?: '');
		}

		$configuredModel = $model ?? $this->productionModel('note');
		if ($configuredModel === '') {
			$configuredModel = 'gemini-2.5-flash';
		}

		if ($configuredKey === '') {
			$rawFallback = $eventType === 'DOWN'
				? $fallbackText . ' — GEMINI_API_KEY tanımlı değil.'
				: 'HTTP ' . $httpCode . ' ile normale döndü.';

			return $this->truncateToMax($rawFallback, 160);
		}

		$systemInstruction = $this->instruction('note','tr',$context);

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

		$configuredKey = $apiKey ?? $this->apiKey();
		if ($configuredKey === '') {
			$configuredKey = (string)(getenv('GEMINI_API_KEY') ?: '');
		}

		$configuredModel = $model ?? $this->productionModel($field);
		if ($configuredModel === '') {
			$configuredModel = 'gemini-2.5-flash';
		}

		if ($configuredKey === '') {
			return $field === 'seo_url' ? $this->slugify($fallback) : $this->truncateToMax($fallback, 160);
		}

		$limits = ['meta_title'=>60, 'meta_description'=>155, 'meta_keyword'=>160, 'seo_url'=>80];
        if (!isset($limits[$field])) $field = 'meta_title';
        $maxLen = $limits[$field];
        $systemInstruction = $this->instruction($field, $language, $context);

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
	public function generateSeoMetaBundle(array $context): array
	{
		$title = trim((string)($context['title'] ?? ''));
		$description = trim(strip_tags((string)($context['description'] ?? '')));
		$description = trim((string)preg_replace('/\s+/u', ' ', $description));
		$language = (string)($context['language'] ?? 'tr');
		$current = is_array($context['current'] ?? null) ? $context['current'] : [];
		if ($title === '' && $description === '') {
			return [];
		}
		$apiKey = $this->apiKey();
		if ($apiKey === '') {
			$apiKey = (string)(getenv('GEMINI_API_KEY') ?: '');
		}
		$model = $this->productionModel('meta_bundle');
		if ($model === '') {
			$model = 'gemini-2.5-flash';
		}

		$fallback = [
			'meta_title' => (string)($current['meta_title'] ?? ''),
			'meta_description' => (string)($current['meta_description'] ?? ''),
			'meta_keyword' => (string)($current['meta_keyword'] ?? ''),
			'seo_url' => (string)($current['seo_url'] ?? ''),
		];
		if ($apiKey === '') {
			$this->log->write('SEO meta birlikte üretimi için AI API anahtarı tanımlı değil.');
			return [];
		}

		$systemInstruction = $this->instruction('meta_bundle', $language, $context);

		$userPayload = implode("\n", [
			'Dil: ' . ($language !== '' ? $language : 'tr'),
			'Sayfa Başlığı: ' . ($title !== '' ? $title : '-'),
			'Sayfa İçeriği: ' . ($description !== '' ? mb_substr($description, 0, 2500, 'UTF-8') : '-'),
			'Mevcut meta title: ' . ($fallback['meta_title'] ?: '-'),
			'Mevcut meta description: ' . ($fallback['meta_description'] ?: '-'),
			'Mevcut meta keywords: ' . ($fallback['meta_keyword'] ?: '-'),
			'Mevcut SEO URL: ' . ($fallback['seo_url'] ?: '-'),
		]);
		$raw = $this->callGemini($systemInstruction, $userPayload, 512, 0.45, $apiKey, $model);
		$decoded = $raw !== null ? json_decode(trim($raw, " \t\n\r\0\x0B"), true) : null;
		if (!is_array($decoded) && is_string($raw)) {
			$start = strpos($raw, '{');
			$end = strrpos($raw, '}');
			if ($start !== false && $end !== false && $end > $start) {
				$decoded = json_decode(substr($raw, $start, $end - $start + 1), true);
			}
		}
		if (!is_array($decoded)) {
			$this->log->write('SEO meta birlikte üretiminde geçerli JSON alınamadı.');
			return [];
		}

		$metaTitle = is_string($decoded['meta_title'] ?? null) ? trim($decoded['meta_title']) : '';
		$metaDescription = is_string($decoded['meta_description'] ?? null) ? trim($decoded['meta_description']) : '';
		$metaKeyword = is_string($decoded['meta_keyword'] ?? null) ? trim($decoded['meta_keyword']) : '';
		$seoUrl = is_string($decoded['seo_url'] ?? null) ? trim($decoded['seo_url']) : '';
		if ($metaTitle === '' || $metaDescription === '' || $metaKeyword === '' || $seoUrl === '') {
			$this->log->write('SEO meta birlikte üretiminde bir veya daha fazla alan eksik.');
			return [];
		}

		return [
			'meta_title' => $this->truncateToMax($metaTitle ?: $fallback['meta_title'] ?: $title, 60),
			'meta_description' => $this->truncateToMax($metaDescription ?: $fallback['meta_description'] ?: $description, 155),
			'meta_keyword' => $this->truncateToMax($metaKeyword ?: $fallback['meta_keyword'], 160),
			'seo_url' => $this->slugify($seoUrl ?: $fallback['seo_url'] ?: $title),
		];
	}

	protected function callGemini(
		string $systemInstruction,
		string $userPayload,
		int $maxOutputTokens,
		float $temperature,
		string $apiKey,
		string $model
	): ?string {
		$makePayload = function(string $requestModel) use ($systemInstruction,$userPayload,$maxOutputTokens,$temperature) {
			$config=['temperature'=>$temperature,'maxOutputTokens'=>$maxOutputTokens];
			$level=$this->requestThinkingLevel($requestModel);
			if ($level!=='') $config['thinkingConfig']=['thinkingLevel'=>strtoupper($level)];
			return json_encode([
				'system_instruction'=>['parts'=>[['text'=>$systemInstruction]]],
				'contents'=>[['parts'=>[['text'=>$this->withVariables($userPayload)]]]],
				'generationConfig'=>$config,
			],JSON_UNESCAPED_UNICODE);
		};
		$payload=$makePayload($model);

		if ($payload === false) {
			$this->log->write('Gemini AI JSON encode hatası.');
			return null;
		}

        if (!$this->budgetAllowsCall($model)) return null;
        [$httpStatus, $rawResponse] = $this->requestGemini($model, $apiKey, $payload);
        if ($httpStatus === 429 && !str_starts_with($this->promptCode, 'lab_')) {
            $fallback = $this->storeProfile()['fallback_model'] ?? '';
            if ($fallback !== '' && $fallback !== $model && in_array($fallback, $this->modelChoices(), true)) {
                if (!$this->budgetAllowsCall($fallback)) return null;
                $this->log->write(sprintf('Gemini AI kota geçişi [%s → %s], mağaza %d.', $model, $fallback, $this->storeId()));
                $model = $fallback;
                $payload=$makePayload($model);
                if ($payload===false) return null;
                [$httpStatus, $rawResponse] = $this->requestGemini($model, $apiKey, $payload);
            }
        }
        if ($httpStatus !== 200) {
            if ($httpStatus !== 0) $this->log->write(sprintf('Gemini AI [%d], model %s.', $httpStatus, $model));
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
		$this->usage($model, (array)($decoded['usageMetadata'] ?? []), $userPayload, $combined);
        return $combined !== '' ? $combined : null;
	}

    protected function requestGemini(string $model, string $apiKey, string $payload): array {
		$endpoint = sprintf(
			'https://generativelanguage.googleapis.com/v1beta/models/%s:generateContent',
			rawurlencode($model)
		);

		$curl = curl_init($endpoint);
        $this->trustWindowsRoots($curl);
		curl_setopt_array($curl, [
			CURLOPT_POST           => true,
			CURLOPT_POSTFIELDS     => $payload,
			CURLOPT_RETURNTRANSFER => true,
			CURLOPT_HTTPHEADER     => [
				'Content-Type: application/json',
                'x-goog-api-key: ' . $apiKey,
			],
			CURLOPT_TIMEOUT        => 15,
		]);

		$rawResponse = curl_exec($curl);
		$curlError   = curl_error($curl);
		$httpStatus  = (int)curl_getinfo($curl, CURLINFO_HTTP_CODE);
		curl_close($curl);

		if ($rawResponse === false || $curlError !== '') {
			$this->log->write('Gemini AI cURL hatası: ' . $curlError);
			return [0, ''];
		}

        return [$httpStatus, $rawResponse];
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

		$configuredKey = $apiKey ?? $this->apiKey();
		if ($configuredKey === '') {
			$configuredKey = (string)(getenv('GEMINI_API_KEY') ?: '');
		}

		$configuredModel = $model ?? $this->productionModel('editor_' . $entity);
		if ($configuredModel === '') {
			$configuredModel = 'gemini-3.5-flash-lite';
		}

		if ($configuredKey === '') {
			return $fallback;
		}

		$systemInstruction = $this->instruction('editor_' . $entity, $language, $context);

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
