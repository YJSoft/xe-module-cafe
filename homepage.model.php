<?php
    /**
     * @class  homepageModel
     * @author NHN (developers@xpressengine.com)
     * @brief  homepage 모듈의  model class
     **/

    class homepageModel extends homepage {

        var $site_module_info = null;
        var $site_srl = 0;

        function init() {
            // site_module_info값으로 홈페이지의 정보를 구함
            $this->site_module_info = Context::get('site_module_info');
            $this->site_srl = $this->site_module_info->site_srl;
        }

        function getConfig($site_srl = 0) {
            static $configs = array();

            $oModuleModel = &getModel('module');

            if(!isset($configs[$site_srl])) {
                $config = $oModuleModel->getModuleConfig('homepage');
                if(!$config) {
                    $config = new stdClass();
                    $config->default_layout = 'xe_cafe_site';
                    $config->enable_change_layout = 'N';
                    $config->allow_service = array('board'=>10,'page'=>2);
                    $config->creation_group = array();
                    $config->cafe_main_mid = 'cafe';
                    $config->skin = 'xe_cafe_v2';
                    $config->access_type = 'vid';
                    $config->default_domain = '';
                } else {
                    if(!isset($config->cafe_main_mid)) $config->cafe_main_mid = 'cafe';
                    if(!isset($config->skin)) $config->skin = 'xe_cafe_v2';
                    if(!isset($config->access_type)) $config->access_type = 'vid';
                    if($config->default_domain) {
                        if(strpos($config->default_domain,':')===false) $config->default_domain = 'http://'.$config->default_domain;
                        if(substr($config->default_domain,-1)!='/') $config->default_domain .= '/';
                    }
                }

                if($site_srl) {
                    $part_config = $oModuleModel->getModulePartConfig('homepage', $site_srl);
                    if(!$part_config) $part_config = $config;
                    else $config = $part_config;
                }
                if(!isset($config->creation_group) || !is_array($config->creation_group)) {
                    $groups = isset($config->creation_group) ? $config->creation_group : null;
                    $config->creation_group = is_scalar($groups) && (string)$groups !== '' ? explode(',', (string)$groups) : array();
                }
                $configs[$site_srl] = $config;
            }

            return $configs[$site_srl];
        }

        function isCreationGranted($member_info = null) {
            if(!$member_info) $member_info = Context::get('logged_info');
            if(empty($member_info->member_srl)) return false;
            if($member_info->is_admin == 'Y') return true;

            $config = $this->getConfig(0);

			switch($config->creation_default)
			{
				case 'member':
					if(Context::get('is_logged')) return true;
				break;

				case 'group':
					if(empty($member_info->group_list) || !is_array($member_info->group_list)) return false;
                    foreach($member_info->group_list as $group_srl => $title) {
                        if(in_array($group_srl, $config->creation_group)) return true;
                    }
				break;
			}

            return false;
        }

        function getHomepageInfo($site_srl) {
            $args = new stdClass();
            static $infos = array();
            if(!isset($infos[$site_srl])) {
                $args->site_srl = $site_srl;
                $output = executeQuery('homepage.getHomepageInfo', $args);
                if(!$output->toBool() || !$output->data) $infos[$site_srl] = null;
                else {
                    $banner_src = 'files/attach/cafe_banner/'.$site_srl.'.jpg';
                    if(file_exists(_XE_PATH_.$banner_src)) $output->data->cafe_banner = $banner_src.'?rnd='.filemtime(_XE_PATH_.$banner_src);
					$output->data->layout_srl = $output->data->cafe_layout_srl;
					$output->data->mlayout_srl = $output->data->cafe_mlayout_srl;
                    $infos[$site_srl] = $output->data;
                }
            }
            return $infos[$site_srl];
        }

        private function menuInThisCafe($id) {
            if(!VirtualSite::validNumber($id) || !$id || !$this->site_srl) return false;
            $user = Context::get('logged_info');
            if(empty($user->member_srl) || !getModel('module')->isSiteAdmin($user,$this->site_srl)) return false;
            $menu = getAdminModel('menu');
            $item = $menu->getMenuItemInfo($id);
            $root = $item ? $menu->getMenu($item->menu_srl) : null;
            return $root && $root->site_srl == $this->site_srl ? $item : false;
        }

        function getHomepageMenuItem() {
            $node_srl = Context::get('node_srl');
            if(!$node_srl) return new BaseObject(-1,'msg_invalid_request');

            $oMenuAdminModel = &getAdminModel('menu');
            $menu_info = $this->menuInThisCafe($node_srl);
            if(!$menu_info) return new BaseObject(-1,'msg_invalid_request');

            if(!preg_match('/^http/i',$menu_info->url)) {
                $oModuleModel = &getModel('module');
                $module_info = $oModuleModel->getModuleInfoByMid($menu_info->url, $this->site_srl);
                if($module_info && $module_info->mid == $menu_info->url) {
                    $menu_info->module_type = $module_info->module;
                    $menu_info->module_id = $module_info->mid;
                    $menu_info->browser_title = $module_info->browser_title;
                    unset($menu_info->url);
                }
            } else {
                $menu_info->module_type = 'url';
                $menu_info->url = preg_replace('/^(http|https):\/\//i','',$menu_info->url);
            }
            $this->add('menu_info', $menu_info);
        }

		function getHomepageMenuTplInfo(){
		    $item_info = new stdClass();
            // 해당 메뉴의 정보를 가져오기 위한 변수 설정
            $menu_item_srl = Context::get('menu_item_srl');
            $parent_srl = Context::get('parent_srl');
            $user = Context::get('logged_info');
            if(!$this->site_srl || empty($user->member_srl) || !getModel('module')->isSiteAdmin($user,$this->site_srl)
                || ($parent_srl && !$this->menuInThisCafe($parent_srl)) || ($menu_item_srl && !$this->menuInThisCafe($menu_item_srl)))
                return new BaseObject(-1,'msg_invalid_request');
			$mode = Context::get('mode');

            // 홈페이지 정보
            $oModuleModel = &getModel('module');
            // 회원 그룹의 목록을 가져옴
            $oMemberModel = &getModel('member');
            $group_list = $oMemberModel->getGroups($this->site_srl);
            Context::set('group_list', $group_list);

            // parent_srl이 있고 menu_item_srl이 없으면 하부 메뉴 추가임
			$oMenuAdminModel =  &getAdminModel('menu');
            if($mode == 'insert') {
                // 상위 메뉴의 정보를 가져옴
                $parent_info = $oMenuAdminModel->getMenuItemInfo($parent_srl);
                $item_info->parent_srl = $parent_srl;

            // root에 메뉴 추가하거나 기존 메뉴의 수정일 경우
            } else if ($mode == 'update'){
                // menu_item_srl 이 있으면 해당 메뉴의 정보를 가져온다
                if($menu_item_srl) $item_info = $oMenuAdminModel->getMenuItemInfo($menu_item_srl);
            }

            if(!preg_match('/^http/i',$item_info->url)) {
                $oModuleModel = &getModel('module');
                $module_info = $oModuleModel->getModuleInfoByMid($item_info->url, $this->site_srl);
                if($module_info && $module_info->mid == $item_info->url) {
                    $item_info->module_type = $module_info->module;
                    $item_info->module_id = $module_info->mid;
                    $item_info->browser_title = $module_info->browser_title;
                    unset($item_info->url);
                }
            } else {
                $item_info->module_type = 'url';
                $item_info->url = preg_replace('/^(http|https):\/\//i','',$item_info->url);
            }
            Context::set('item_info', $item_info);
            $homepage_config = $this->getConfig($this->site_srl);
            if(!empty($homepage_config->allow_service)) {
                foreach($homepage_config->allow_service as $k => $v) {
                    if($v<1) continue;
                    $c = $oModuleModel->getModuleCount($this->site_srl, $k);
                    $homepage_config->allow_service[$k] -= $c;
                }
            }
            Context::set('homepage_config', $homepage_config);

            // template 파일을 직접 컴파일한후 tpl변수에 담아서 return한다.
            $oTemplate = &TemplateHandler::getInstance();
            $tpl = $oTemplate->compile($this->module_path.'tpl', 'homepage_menu_item_info');

			$oModuleController = &getController('module');
			$oModuleController->replaceDefinedLangCode($tpl);
			$this->add('tpl',$tpl);
		}

		function getAllModuleList() {

		}
    }

?>
