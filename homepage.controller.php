<?php
    /**
     * @class  homepageController
     * @author NHN (developers@xpressengine.com)
     * @brief  homepage 모듈의 controller class
     **/

class homepageController extends homepage 
{

        var $site_module_info = null;
        var $site_srl = null;
        var $homepage_info = null;
        var $selected_layout = null;

        function init() {
            $oModuleModel = &getModel('module');
            $oHomepageModel = &getModel('homepage');
            $oLayoutModel = &getModel('layout');

            $logged_info = Context::get('logged_info');
            if($this->act === 'procHomepageCafeCreation') return;
            $this->site_module_info = Context::get('site_module_info');
            $this->site_srl = $this->site_module_info->site_srl;
            if(!$this->site_srl || empty($logged_info->member_srl) || !$oModuleModel->isSiteAdmin($logged_info, $this->site_srl))
                return $this->stop('msg_not_permitted');
            $this->homepage_info = $oHomepageModel->getHomepageInfo($this->site_srl);
            if(!$this->homepage_info) return $this->stop('msg_invalid_request');
            $this->selected_layout = $oLayoutModel->getLayout($this->homepage_info->layout_srl);
        }

        private function ownsMenu($menu_srl, $items = array()) {
            if(!$menu_srl || !$this->homepage_info || !in_array($menu_srl, array($this->homepage_info->first_menu_srl, $this->homepage_info->second_menu_srl))) return false;
            $model = getAdminModel('menu');
            $menu = $model->getMenu($menu_srl);
            if(!$menu || $menu->site_srl != $this->site_srl) return false;
            foreach($items as $id) {
                if(!$id) continue;
                $item = $model->getMenuItemInfo($id);
                if(!$item || $item->menu_srl != $menu_srl) return false;
            }
            return true;
        }

        private function ownsGroup($id) {
            $group = VirtualSite::validNumber($id) && $id ? getModel('member')->getGroup($id) : null;
            return $group && $group->site_srl == $this->site_srl;
        }

        function procHomepageCafeCreation() {
            if(!Security::checkManagementRequest()) return new BaseObject(-1,'msg_invalid_request');
            $args = new stdClass();
            global $lang;
            $oHomepageAdminController = &getAdminController('homepage');
            $oHomepageModel = &getModel('homepage');
            $oModuleModel = &getModel('module');
            $oModuleController = &getController('module');
            $oMemberModel = &getModel('member');
            $oMemberController = &getController('member');

            if(!$oHomepageModel->isCreationGranted()) return new BaseObject(-1,'msg_not_permitted');

            $cafe_id = VirtualSite::address(Context::get('cafe_id'), 'vid');
            if(!$cafe_id || $oModuleModel->isIDExists($cafe_id)) return new BaseObject(-1,'msg_not_enabled_id');
            $cafe_title = Context::get('cafe_title');
            if(!$cafe_title) return new BaseObject(-1,sprintf($lang->filter->isnull, $lang->cafe_title));
            $cafe_description = Context::get('cafe_description');
            if(!$cafe_description) return new BaseObject(-1,sprintf($lang->filter->isnull, $lang->cafe_description));

            $homepage_config = $oHomepageModel->getConfig();
            if($homepage_config->access_type == 'vid') $domain = $cafe_id;
            else $domain = $homepage_config->default_domain.$cafe_id;

            $db = DB::getInstance();
            $db->begin();
            $output = $oHomepageAdminController->insertHomepage($cafe_title, $domain);
            if(!$output->toBool()) { $db->rollback(); return $output; }

            $site_srl = $oHomepageAdminController->get('site_srl');

            // 홈페이지 제목/내용 변경
            $homepage_info = $oHomepageModel->getHomepageInfo($site_srl);
            $args->title = $cafe_title;
            $args->description = $cafe_description;
            $args->layout_srl = $homepage_info->layout_srl;
            $args->site_srl = $site_srl;
            $output = executeQuery('homepage.updateHomepage', $args);
            if(!$output->toBool()) { $db->rollback(); return $output; }

            // 현재 사용자 가입 및 관리자 주기
            $logged_info = Context::get('logged_info');

            $default_group = $oMemberModel->getDefaultGroup($site_srl);
			$output = $oMemberController->addMemberToGroup($logged_info->member_srl, $default_group->group_srl, $site_srl);
		
			if(!$output || !$output->toBool()) { $db->rollback(); return new BaseObject(-1,'msg_invalid_request'); }
            //계정 로그인 방식 체크
			$member_config = $oMemberModel->getMemberConfig();
			if($member_config->identifier == 'email_address') $adminKey = $logged_info->email_address;
			else $adminKey = $logged_info->user_id;

            $output = $oModuleController->insertSiteAdmin($site_srl, array($adminKey));

            if(!$output->toBool()) { $db->rollback(); return $output; }
            $db->commit();
            $this->setRedirectUrl(VirtualSite::publicUrl(VirtualSite::lookup($site_srl)));
            return $output;

        }

        function procHomepageChangeLayout() {
            if(!Security::checkManagementRequest()) return new BaseObject(-1,'msg_invalid_request');
            $args = new stdClass();
            $oLayoutModel = &getModel('layout');
            $oLayoutAdminController = &getAdminController('layout');
            $oHomepageModel = &getModel('homepage');

            // 레이아웃 변경 권한 체크
            $homepage_config = $oHomepageModel->getConfig($this->site_srl);
            if($homepage_config->enable_change_layout == 'N') return new BaseObject(-1,'msg_not_permitted');

            $layout = Context::get('layout');
            if(!is_string($layout) || !preg_match('/^[a-z0-9_]+$/iD',$layout) || !is_dir(_XE_PATH_.'layouts/'.$layout)) return new BaseObject(-1,'msg_invalid_request');

            // 원래 레이아웃 정보를 가져옴
            $layout_srl = $this->selected_layout->layout_srl;
            if($layout_srl) {
                $args->layout_srl = $layout_srl;
                $output = executeQuery('layout.getLayout', $args);
                if(!$output->toBool() || !$output->data) return $output;
                $layout_info = $output->data;
            }
            if(empty($layout_info) || $layout_info->site_srl != $this->site_srl) return new BaseObject(-1,'msg_invalid_request');
            if($layout == $layout_info->layout) return new BaseObject();

            $layout_info->layout = $layout;
            $output = $oLayoutAdminController->updateLayout($layout_info);
            if(!$output->toBool()) return $output;

            $oLayoutAdminController->initLayout($layout_srl, $layout);
        }

        function procHomepageInsertMenuItem() {
            if(!Security::checkManagementRequest()) return new BaseObject(-1,'msg_invalid_request');
            $args = new stdClass();
            global $lang;
            
			$oMenuAdminModel = &getAdminModel('menu');
            $oMenuAdminController = &getAdminController('menu');
            $oModuleController = &getController('module');
            $oModuleModel = &getModel('module');
            $oHomepageAdminController = &getAdminController('homepage');
            $oHomepageModel = &getModel('homepage');

            // 기본 변수 체크
            $source_args = Context::getRequestVars();
            unset($source_args->body);
            unset($source_args->module);
            unset($source_args->act);
            unset($source_args->module_type);
            unset($source_args->module_id);
            unset($source_args->url);
            if($source_args->menu_open_window!="Y") $source_args->menu_open_window = "N";
            if($source_args->menu_expand !="Y") $source_args->menu_expand = "N";
            $source_args->group_srls = str_replace('|@|',',',$source_args->group_srls);
            $source_args->parent_srl = (int)$source_args->parent_srl;

            $module_type = Context::get('module_type');
            if(!$module_type) {
                $module_type = Context::get('mtype');
                if(!$module_type) return new BaseObject(-1, 'msg_module_type_setting');
            }
            $browser_title = trim(Context::get('menu_name'));
            $url = trim(Context::get('url'));
            $module_id = trim(Context::get('module_id'));

            $mode = Context::get('mode');
            if(!$this->ownsMenu($source_args->menu_srl, array($source_args->parent_srl, $source_args->menu_item_srl))
                || ($module_type !== 'url' && !$this->isTransferableService($module_type))) return new BaseObject(-1,'msg_invalid_request');

            // homepage config 구함
            $homepage_config = $oHomepageModel->getConfig($this->site_srl);


            // module_type이 url이 아니면 게시판 또는 페이지를 생성한다
            if($module_type != 'url' && $mode == 'insert') {
                // 해당 모듈의 개수 검사
                $module_count = $oModuleModel->getModuleCount($this->site_srl, $module_type);

                if(empty($homepage_config->allow_service[$module_type]) || $module_count >= $homepage_config->allow_service[$module_type]) return new BaseObject(-1,'msg_module_count_exceed');

                if(!$browser_title) return new BaseObject(-1, sprintf($lang->filter->isnull, $lang->browser_title));

                // 모듈 등록
                $idx = $module_count+1;
                $args->site_srl = $this->site_srl;
                $args->mid = $module_type.'_'.$idx;
                $args->browser_title = $browser_title;
                $args->layout_srl = $this->selected_layout->layout_srl;
                $args->module = $module_type;
				if($args->module == 'page') $args->page_type = 'WIDGET';
                $args->menu_srl = $source_args->menu_srl;
                $output = $oModuleController->insertModule($args);
                while(!$output->toBool() && $output->message === 'msg_module_name_exists' && $idx < $module_count + 100) {
                    $idx++;
                    $args->mid = $module_type.'_'.$idx;
                    $output = $oModuleController->insertModule($args);
                }
                if(!$output->toBool()) return $output;
                $module_id = $args->mid;

                $module_srl = $output->get('module_srl');
            }

            // 변수 정리 (form문의 column과 DB column이 달라서)
            $args->menu_srl = $source_args->menu_srl;
            $args->menu_item_srl = $source_args->menu_item_srl;
            $args->parent_srl = $source_args->parent_srl;
            $args->name = $source_args->menu_name;
            if($module_type=='url') $args->url = 'http://'.preg_replace('/^(http|https):\/\//i','',$url);
            else $args->url = $module_id;
            $args->open_window = $source_args->menu_open_window;
            $args->expand = $source_args->menu_expand;
            $args->group_srls = $source_args->group_srls;
            switch($mode) {
                case 'insert' :
                        $args->menu_item_srl = getNextSequence();
                        $args->listorder = -1*$args->menu_item_srl;
                        $output = executeQuery('menu.insertMenuItem', $args);
                        if(!$output->toBool()) return $output;
                    break;
                case 'update' :
                        $source_menu_info = $oMenuAdminModel->getMenuItemInfo($args->menu_item_srl);
						$root_menu_info = $oMenuAdminModel->getMenu($source_menu_info->menu_srl);
						if($this->site_srl != $root_menu_info->site_srl) {
                            return new BaseObject(-1,'msg_invalid_request');
						}
                        $output = executeQuery('menu.updateMenuItem', $args);
                        if(!$output->toBool()) return $output;

                        if($module_type != 'url') {
                            $oModuleModel = &getModel('module');
                            $module_info = $oModuleModel->getModuleInfoByMid($source_menu_info->url, $this->site_srl);
                            if($module_info->mid != $module_id || $module_info->browser_title != $browser_title) {
                                $module_info->browser_title = $browser_title;
                                $module_info->mid = $module_id;
                                $oModuleController = &getController('module');
                                $oModuleController->updateModule($module_info);
                            }
                        }
                    break;
                default :
                        return new BaseObject(-1,'msg_invalid_request');
                    break;
            }

			//버튼 업로드
            foreach(array('normal_btn','hover_btn','active_btn') as $key) {
                $upload = 'menu_'.$key;
                $args->$key = !empty($source_menu_info->$key) ? $source_menu_info->$key : '';
                if(empty($_FILES[$upload]['tmp_name'])) continue;
                $image = @getimagesize($_FILES[$upload]['tmp_name']);
                $types = array(IMAGETYPE_PNG=>'png', IMAGETYPE_GIF=>'gif', IMAGETYPE_JPEG=>'jpg');
                if(!$image || !isset($types[$image[2]]) || !is_uploaded_file($_FILES[$upload]['tmp_name'])) return new BaseObject(-1,'msg_invalid_request');
                $args->$upload = $_FILES[$upload];
                $args->{$upload}['name'] = 'button.'.$types[$image[2]];
            }
            $btnOutput = (array)$oMenuAdminController->_uploadButton($args);
			if($btnOutput['normal_btn'])
			{
				$args->normal_btn = $btnOutput['normal_btn'];
			}
			if($btnOutput['hover_btn'])
			{
				$args->hover_btn = $btnOutput['hover_btn'];
			}
			if($btnOutput['active_btn'])
			{
				$args->active_btn = $btnOutput['active_btn'];
			}

			// Button delete check
			if(!$btnOutput['normal_btn'] && $source_args->isNormalDelete == 'Y')
			{
				$args->normal_btn = '';
			}
			if(!$btnOutput['hover_btn'] && $source_args->isHoverDelete == 'Y')
			{
				$args->hover_btn = '';
			}
			if(!$btnOutput['active_btn'] && $source_args->isActiveDelete == 'Y')
			{
				$args->active_btn = '';
			}

			$output = executeQuery('menu.updateMenuItem', $args);

			// XML 파일을 갱신하고 위치을 넘겨 받음
            $xml_file = $oMenuAdminController->makeXmlFile($args->menu_srl);

			$this->setMessage('success_updated');
			$returnUrl = Context::get('success_return_url') ? Context::get('success_return_url') : getNotEncodedUrl('', 'mid', Context::get('mid'), 'act', 'dispHomepageAdminSiteTopMenu');
			$this->setRedirectUrl($returnUrl);
        }

        function procHomepageDeleteMenuItem() {
            if(!Security::checkManagementRequest()) return new BaseObject(-1,'msg_invalid_request');
            $oModuleModel = &getModel('module');
            $oMenuAdminModel = &getAdminModel('menu');
            $oMenuAdminController = &getAdminController('menu');
            $oHomepageModel = &getModel('homepage');
            $oModuleController = &getController('module');

            $menu_item_srl = Context::get('menu_item_srl');
            if(!$menu_item_srl) return new BaseObject(-1,'msg_invalid_request');

            $menu_info = $oMenuAdminModel->getMenuItemInfo($menu_item_srl);
            if(!$menu_info || !$this->ownsMenu($menu_info->menu_srl,array($menu_item_srl))) return new BaseObject(-1,'msg_invalid_request');

            $mid = $menu_info->url;
            $module_info = $oModuleModel->getModuleInfoByMid($mid, $this->site_srl);
            if($module_info->module_srl) {
                $homepage_info = $oHomepageModel->getHomepageInfo($this->site_srl);
                if($homepage_info->module_srl == $module_info->module_srl) return new BaseObject(-1,'msg_default_mid_cannot_delete');
            }

            Context::set('menu_srl', $menu_info->menu_srl);
            $output = $oMenuAdminController->procMenuAdminDeleteItem();
            if(is_object($output) && !$output->toBool()) return $output;
            $this->add('xml_file', $oMenuAdminController->get('xml_file'));

            if($module_info && $module_info->module_srl) $output = $oModuleController->deleteModule($module_info->module_srl);
        }

        function procHomepageDeleteButton() {
            if(!Security::checkManagementRequest()) return new BaseObject(-1,'msg_invalid_request');
            $menu_srl = Context::get('menu_srl');
            $menu_item_srl = Context::get('menu_item_srl');
            $target = Context::get('target');
            if(!$this->ownsMenu($menu_srl,array($menu_item_srl)) || !in_array($target,array('menu_normal_btn','menu_hover_btn','menu_active_btn'),true))
                return new BaseObject(-1,'msg_invalid_request');
            $item = getAdminModel('menu')->getMenuItemInfo($menu_item_srl);
            $key = substr($target,5);
            $path = './files/attach/menu_button/'.(int)$menu_srl.'/';
            if(!empty($item->$key) && strpos($item->$key,$path.(int)$menu_item_srl.'.') === 0 && dirname($item->$key) === rtrim($path,'/'))
                FileHandler::removeFile($item->$key);
            $args = (object)array('menu_item_srl'=>$menu_item_srl, $key=>'');
            $r = executeQuery('menu.updateMenuItem',$args);
            if(!$r->toBool()) return $r;
            $this->add('target', $target);
        }

        function procHomepageMenuItemMove() {
            if(!Security::checkManagementRequest()) return new BaseObject(-1,'msg_invalid_request');
            $menu_srl = Context::get('menu_srl');
            $mode = Context::get('mode');
            $parent_srl = Context::get('parent_srl');
            $source_srl = Context::get('source_srl');
            $target_srl = Context::get('target_srl');

            if(!$this->ownsMenu($menu_srl,array($source_srl,$target_srl,$parent_srl)) || !$mode || !$target_srl) return new BaseObject(-1,'msg_invalid_request');
            $oMenuAdminController = &getAdminController('menu');
            $xml_file = $oMenuAdminController->moveMenuItem($menu_srl,$parent_srl,$source_srl,$target_srl,$mode);
            $this->add('xml_file', $xml_file);
        }

        function procHomepageDeleteGroup() {
            if(!Security::checkManagementRequest()) return new BaseObject(-1,'msg_invalid_request');
            $oMemberAdminController = &getAdminController('member');
            $group_srl = Context::get('group_srl');
            if(!$this->ownsGroup($group_srl)) return new BaseObject(-1,'msg_invalid_request');
            $output = $oMemberAdminController->deleteGroup($group_srl, $this->site_srl);
            if(!$output->toBool()) return $output;
        }

	function procHomepageInsertGroup() 
	{
            if(!Security::checkManagementRequest()) return new BaseObject(-1,'msg_invalid_request');
		if(!$this->site_srl) return new BaseObject(-1,'msg_invalid_request');
		$vars = Context::getRequestVars();

		$oMemberModel = &getModel('member');
		$oModuleController = &getController('module');
		$oMemberAdminController = &getAdminController('member');
		
		$defaultGroup = $oMemberModel->getDefaultGroup($this->site_srl);
		$defaultGroupSrl = $defaultGroup->group_srl;
		$group_srls = $vars->group_srls;

		foreach($group_srls as $order=>$group_srl)
		{
			$isInsert = false;
			$update_args = new stdClass();
			$update_args->site_srl = $this->site_srl;
			$update_args->title = $vars->group_titles[$order];
			$update_args->description = $vars->descriptions[$order];
			$update_args->list_order = $order + 1;

			if(!$update_args->title) continue;
			if(is_numeric($group_srl)) {
                if(!$this->ownsGroup($group_srl)) return new BaseObject(-1,'msg_invalid_request');
				$update_args->group_srl = $group_srl;
				$output = $oMemberAdminController->updateGroup($update_args);
			}
			else {
				$update_args->group_srl = getNextSequence();
				$output = $oMemberAdminController->insertGroup($update_args);
			}
			if($vars->defaultGroup == $group_srl) {
				$defaultGroupSrl = $update_args->group_srl;
			}
		}

		//set default group
		$default_args = $oMemberModel->getGroup($defaultGroupSrl);
		$default_args->is_default = 'Y';
		$default_args->group_srl = $defaultGroupSrl;
		$output = $oMemberAdminController->updateGroup($default_args);

		$this->setMessage(Context::getLang('success_updated').' ('.Context::getLang('msg_insert_group_name_detail').')');
		$returnUrl = Context::get('success_return_url') ? Context::get('success_return_url') : getNotEncodedUrl('', 'mid', Context::get('mid'), 'act', 'dispHomepageAdminSiteMemberGroupManage');
		$this->setRedirectUrl($returnUrl);
	}

        function procHomepageDeleteMember() {
            if(!Security::checkManagementRequest()) return new BaseObject(-1,'msg_invalid_request');
            $args = new stdClass();
            $member_srl = Context::get('member_srl');
            if(!$member_srl) return new BaseObject(-1,'msg_invalid_request');

            $args->site_srl= $this->site_srl;
            $args->member_srl = $member_srl;
            $output = executeQuery('member.deleteMembersGroup', $args);
            if(!$output->toBool()) return $output;
            $this->setMessage('success_deleted');
        }

        function procHomepageUpdateMemberGroup() {
            if(!Security::checkManagementRequest()) return new BaseObject(-1,'msg_invalid_request');
            $args = new stdClass();
            if(!Context::get('cart')) return new BaseObject();
            $args->site_srl = $this->site_srl;
            $args->member_srl = explode('|@|',Context::get('cart'));
            $args->group_srl = Context::get('group_srl');
            if(!$this->ownsGroup($args->group_srl)) return new BaseObject(-1,'msg_invalid_request');
            $oMemberController = &getController('member');
            return $oMemberController->replaceMemberGroup($args);
        }

        function procHomepageInsertBoardGrant() {
            if(!Security::checkManagementRequest()) return new BaseObject(-1,'msg_invalid_request');
            $module_srl = Context::get('module_srl');

            $module = getModel('module')->getModuleInfoByModuleSrl($module_srl);
            if(!$module || $module->site_srl != $this->site_srl || $module->module !== 'board') return new BaseObject(-1,'msg_invalid_request');
            $xml = getModel('module')->getModuleActionXml('board');
            $db = DB::getInstance();
            $db->begin();
            foreach($xml->grant as $name=>$definition) {
                $args = (object)array('module_srl'=>$module_srl,'name'=>$name);
                $r = executeQuery('homepage.deleteBoardGrant',$args);
                if(!$r->toBool()) { $db->rollback(); return $r; }
                $value = Context::get($name);
                if($value === null || $value === '') continue;
                $groups = is_array($value) ? $value : explode('|@|',$value);
                foreach(array_unique($groups) as $id) {
                    if(!in_array((string)$id, array('0','-1','-2','-3'),true) && !$this->ownsGroup($id)) {
                        $db->rollback(); return new BaseObject(-1,'msg_invalid_request');
                    }
                    $args->group_srl = $id;
                    $r = executeQuery('module.insertModuleGrant',$args);
                    if(!$r->toBool()) { $db->rollback(); return $r; }
                }
            }
            $db->commit();
            VirtualSite::clearCache();
            $this->add('module_srl',Context::get('module_srl'));
            $this->setMessage('success_registed');
        }


		function procHomepageUpdateSiteConfig()
		{
            if(!Security::checkManagementRequest()) return new BaseObject(-1,'msg_invalid_request');
			$output = $this->updateCafeInfo();
			if(!$output->toBool()) return $output;

			$output = $this->updateSiteInfo();
			if(!$output->toBool()) return $output;

			$this->setRedirectUrl(Context::get('error_return_url'), $output);
		}

        function updateCafeInfo() {
            $args = new stdClass();
			global $lang;
            $oHomepageModel = &getModel('homepage');
            $site_srl = Context::get('site_srl');
            if(!$site_srl || $site_srl != $this->site_srl) return new BaseObject(-1,'msg_invalid_request');

            $title = Context::get('cafe_title');
            if(!$title) return new BaseObject(-1,sprintf($lang->filter->isnull,$lang->cafe_title));
			$description = Context::get('cafe_description');

            // 홈페이지 제목/내용 변경
            $homepage_info = $oHomepageModel->getHomepageInfo($site_srl);
            if(!$homepage_info->site_srl) return new BaseObject(-1,'msg_invalid_request');
            $args->title = $title;
            $args->description = $description;
            $args->layout_srl = $homepage_info->layout_srl;
            $args->site_srl = $homepage_info->site_srl;
            $output = executeQuery('homepage.updateHomepage', $args);
            if(!$output->toBool()) return $output;

            $cafe_banner = Context::get('cafe_banner');
			$banner_src = 'files/attach/cafe_banner/'.$homepage_info->site_srl.'.jpg';
			if (Context::get('banner_del') == 'Y')
			{
				FileHandler::removeFile($banner_src);
			}
			else if(!empty($_FILES['cafe_banner']['tmp_name']) && is_uploaded_file($_FILES['cafe_banner']['tmp_name']))
			{
				FileHandler::createImageFile($_FILES['cafe_banner']['tmp_name'], $banner_src,100,100,'jpg','crop');
			}

			return $output;
        }

        function updateSiteInfo() {
            $args = new stdClass();
            $index_mid = Context::get('index_mid');
            $lang_code = Context::get('language');
            
			if(!$index_mid || !$lang_code) return new BaseObject(-1,'msg_invalid_request');

            $args->index_module_srl = $index_mid;
            $args->default_language = $lang_code;
            $args->domain = $this->homepage_info->domain;
            $args->site_srl= $this->site_srl;
            $oModuleController = &getController('module');
            $output = $oModuleController->updateSite($args);
            return $output;
        }
		function procHomepageUpdateLayoutConfig()
		{
            if(!Security::checkManagementRequest()) return new BaseObject(-1,'msg_invalid_request');
			if(Context::get('layout')) {
                $r = $this->procHomepageChangeLayout();
                if($r && !$r->toBool()) return $r;
            }
            // This core action accepts executable layout templates and header scripts.
            if(!VirtualSite::administrator()) return new BaseObject(0,'success_updated');
            $layout_srl = Context::get('layout_srl');
            if(!$layout_srl || $layout_srl!=$this->selected_layout->layout_srl) return new BaseObject(-1,'msg_invalid_request');
            $oLayoutAdminController = &getAdminController('layout');
            $output = $oLayoutAdminController->procLayoutAdminUpdate();
			return $this->setRedirectUrl(Context::get('error_return_url'), $output);
		}
        function triggerMemberMenu(&$content) {
            $site_module_info = Context::get('site_module_info');
            $logged_info = Context::get('logged_info');
            if(!$site_module_info->site_srl || !$logged_info->member_srl) return new BaseObject();

            if($logged_info->is_admin == 'Y' || $logged_info->is_site_admin) {
                $oHomepageModel = &getModel('homepage');
                $oMemberController = &getController('member');
                $homepage_info = $oHomepageModel->getHomepageInfo($site_module_info->site_srl);
                if($homepage_info->site_srl) $oMemberController->addMemberMenu('dispHomepageAdminSiteManage','cmd_cafe_setup');
            }
            return new BaseObject();
        }

        function triggerApplyLayout(&$oModule) {
            $args = new stdClass();
            // It does not site, return
            $site_module_info = Context::get('site_module_info');
            if($site_module_info->site_srl<1) return new BaseObject();

            // If XMLRPC, JSON, do return 
            if(in_array(Context::getRequestMethod(),array('XMLRPC','JSON'))) return new BaseObject();

            // If admin page, do return
            if(Context::get('module')=='admin') return new BaseObject();

            // If popup layout, do return 
            if(!$oModule || $oModule->getLayoutFile()=='popup_layout.html') return new BaseObject();

            $args->site_srl = $site_module_info->site_srl;
            $output = executeQuery('homepage.getHomepage', $args);
            $layout_srl = $output->data->layout_srl;

			if(!$layout_srl) return new BaseObject();

            $current_module_info = Context::get('current_module_info');

			$oModule->module_info->layout_srl = $layout_srl;
			$current_module_info->layout_srl = $layout_srl;

            Context::set('current_module_info', $current_module_info);

			// 상단 메뉴 설정
			$oModuleModel = &getModel('module');
			$config = $oModuleModel->getModuleConfig('homepage');
			if ($config->top_menu){
				$oMenuModel = &getAdminModel('menu');
				$menu_info = $oMenuModel->getMenu($config->top_menu);
				@include $menu_info->php_file;
				Context::set('cafe_xe_top_menu', $menu);
			}
            Context::set('is_homepage', true);

            return new BaseObject();
        }

		function triggerApplyMLayout(&$oModule)
		{
		    $args = new stdClass();
            // It does not site, return
            $site_module_info = Context::get('site_module_info');
            if($site_module_info->site_srl<1) return new BaseObject();

            // If XMLRPC, JSON, do return 
            if(in_array(Context::getRequestMethod(),array('XMLRPC','JSON'))) return new BaseObject();

            // If admin page, do return
            if(Context::get('module')=='admin') return new BaseObject();

            $args->site_srl = $site_module_info->site_srl;
            $output = executeQuery('homepage.getHomepage', $args);
            $mlayout_srl = $output->data->mlayout_srl;

			if(!$mlayout_srl) return new BaseObject();

            $current_module_info = Context::get('current_module_info');
			$oModule->mlayout_srl = $mlayout_srl;
			$current_module_info->mlayout_srl = $mlayout_srl;

			$oModule->use_mobile = 'Y';
			$current_module_info->use_mobile = 'Y';

            Context::set('current_module_info', $current_module_info);
		}
    }
?>
