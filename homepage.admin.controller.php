<?php
    /**
     * @class  homepageAdminController
     * @author NHN (developers@xpressengine.com)
     * @brief  homepage 모듈의 admin controller class
     **/

     class homepageAdminController extends homepage {

        private $created_site = 0;

        function init() {
        }

        /**
         * @brief 카페 설정
         **/
        function procHomepageAdminInsertConfig() {
            if(!VirtualSite::administrator(true)) return new BaseObject(-1,'msg_not_permitted');
            $args = new stdClass();
            $module_args = new stdClass();
            global $lang;
            $oModuleController = &getController('module');
            $oModuleModel = &getModel('module');
            $oHomepageModel = &getModel('homepage');
            $vars = Context::getRequestVars();
			unset($vars->module);
            unset($vars->act);
            unset($vars->body);
            $args->default_layout = $vars->default_layout;
            $args->default_mlayout = $vars->default_mlayout;
            $args->enable_change_layout = $vars->enable_change_layout;

			// for mobile skin - 12.05.31
			$args->use_mobile = $vars->use_mobile;
            $args->mskin = $vars->mskin;
            $args->mlayout_srl = $vars->mlayout_srl;

            foreach($vars as $key => $val) {
                if(strpos($key,'allow_service_')===false) continue;
                $args->allow_service[substr($key, strlen('allow_service_'))] = $val;
            }
            // 개별 카페 인 경우
            $site_srl = $vars->site_srl;
            if($site_srl) {
                if(!$oHomepageModel->getHomepageInfo($site_srl)) return new BaseObject(-1,'msg_invalid_request');
                $oModuleController->insertModulePartConfig('homepage', $site_srl, $args);
                $homepage_info = $oHomepageModel->getHomepageInfo($site_srl);
				
				$args = new stdClass();
				$args->site_srl = $vars->site_srl;
				$args->default_layout = $vars->default_layout;
				$this->insertLayout($args,$homepage_info);
				$args->default_layout = $vars->default_mlayout;
				$this->insertLayout($args,$homepage_info,'M');

            // 기본 정보 인 경우
            }else {
                $args->access_type = $vars->access_type;
                $args->default_domain = $vars->default_domain;
                if(strpos($args->default_domain,':')===false) $args->default_domain = 'http://'.$args->default_domain;
                if(substr($args->default_domain,-1)!='/') $args->default_domain .= '/';
                if($args->access_type != 'vid' && !$args->default_domain) return new BaseObject(-1,sprintf($lang->filter->isnull, $lang->domain));

                $args->cafe_main_mid = $vars->cafe_main_mid;
                $args->browser_title = $vars->browser_title;
                if(!$args->browser_title) $args->browser_title = 'cafeXE';
                if(!$args->cafe_main_mid) return new BaseObject(-1,sprintf($lang->filter->isnull,$lang->cafe_main_mid));
                $args->skin = $vars->skin;
                if(!$args->skin) $args->skin = 'xe_cafe_v2';

                $homepage_config = $oHomepageModel->getConfig(0);
                $mid = $homepage_config->cafe_main_mid;
                $module_info = $oModuleModel->getModuleInfoByMid($mid, 0);
		
				if(!$module_info->module_srl) {
                    $module_args->site_srl = 0;
                    $module_args->mid = $args->cafe_main_mid;
                    $module_args->skin = $args->skin;
                    $module_args->browser_title = $args->browser_title;
                    $module_args->module = 'homepage';
                    $module_args->layout_srl = $vars->layout_srl;
					// for mobile skin - 12.05.31
					$module_args->use_mobile = $args->use_mobile;
					$module_args->mskin = $args->mskin;
					$module_args->mlayout_srl = $args->mlayout_srl;

                    $output = $oModuleController->insertModule($module_args);
                    if(!$output->toBool()) return $output;
                } else {
                    $module_args->module = 'homepage';
                    $module_args->mid = $args->cafe_main_mid;
                    $module_args->skin = $args->skin;
                    $module_args->site_srl = 0;
                    $module_args->browser_title = $args->browser_title;
                    $module_args->module_srl = $module_info->module_srl;
                    $module_args->layout_srl = $vars->layout_srl;
					// for mobile skin - 12.05.31
					$module_args->use_mobile = $args->use_mobile;
					$module_args->mskin = $args->mskin;
					$module_args->mlayout_srl = $args->mlayout_srl;

                    $output = $oModuleController->updateModule($module_args);
                    if(!$output->toBool()) return $output;
                }

                $module_info = $oModuleModel->getModuleInfoByMid($args->cafe_main_mid, 0);
                $args->module_srl = $module_info->module_srl;
				if(in_array($vars->creation_default,array('member','group')))
				{
					$args->creation_default = $vars->creation_default;
					$args->creation_group = implode(',',explode('|@|',$vars->creation_group));
				}
                $args->layout_srl = $vars->layout_srl;
				$args->top_menu = $vars->top_menu;
				$oModuleController->insertModuleConfig('homepage', $args);
            }
        }

		function insertLayout($args,$homepage_info,$layout_type = "P")
		{
		    $home_args = new stdClass();
		    $extra_vars = new stdClass();
		    $layout_args = new stdClass();
			$oLayoutModel = &getModel('layout');
			$oLayoutAdminController = &getAdminController('layout');
			if($layout_type != 'M')
				$layout_srl = $homepage_info->layout_srl;
			else
				$layout_srl = $homepage_info->mlayout_srl;

			$layout_info = $oLayoutModel->getLayout($layout_srl);
            if($layout_info && $layout_info->site_srl != $args->site_srl) return new BaseObject(-1,'msg_invalid_request');

			if(!$layout_info || $layout_info->layout != $args->default_layout) 
			{
				if($layout_info->layout_srl)
				{
					$output = $oLayoutAdminController->deleteLayout($layout_info->layout_srl);
				}

				// don't insert layout
				if($layout_type == 'M' && !(bool)$args->default_layout) 
				{
					$home_args->mlayout_srl = 0;
					$home_args->site_srl = $args->site_srl;
				}
				else
				{
					if(!empty($layout_info->extra_var))
					{
						foreach($layout_info->extra_var as $key => $val) $extra_vars->{$key} = $val->value;
					}
					$extra_vars->main_menu = $homepage_info->first_menu_srl;
					$extra_vars->logo_text = $homepage_info->title;
					$layout_args->extra_vars = serialize($extra_vars);

					$layout_args->layout_srl = getNextSequence();
					$layout_args->site_srl = $args->site_srl;
					$layout_args->layout = $args->default_layout;
					$layout_args->title = $homepage_info->title;
					if($layout_type == 'M') $layout_args->layout_type = 'M'; 

					$output = $oLayoutAdminController->insertLayout($layout_args);

					if($layout_type != 'M')
						$home_args->layout_srl = $layout_args->layout_srl;
					else
						$home_args->mlayout_srl = $layout_args->layout_srl;
					$home_args->site_srl = $args->site_srl;
				}
				$output = executeQuery('homepage.updateHomepage', $home_args);
				return $output;
			}
			return;
		}
        /**
         * @brief 접속 방법중 domain 이나 site id나 모두 sites 테이블의 domain 컬럼에 저장이 됨
         * site id보다 domain이 우선 순위를 가짐
         **/
        function procHomepageAdminInsertHomepage() {
            if(!VirtualSite::administrator(true)) return new BaseObject(-1,'msg_not_permitted');
            $title = Context::get('cafe_title');

            $domain = preg_replace('/^(http|https):\/\//i','', trim(Context::get('domain')));
            $vid = trim(Context::get('cafe_vid'));

            if($domain && $vid) unset($vid);
            if(!$domain && $vid) $domain = $vid;

            if(!$title) return new BaseObject(-1, 'msg_invalid_request');
            if(!$domain) return new BaseObject(-1, 'msg_invalid_request');

            $output = $this->insertHomepage($title, $domain);

			if($this->get('site_srl')) $msg_code = 'success_updated';
			else $msg_code = 'msg_invalid_request';

			$this->setMessage($msg_code);

			if (Context::get('success_return_url') || !$this->get('site_srl')){
				$this->setRedirectUrl(Context::get('success_return_url'));
			}else{
				$this->setRedirectUrl(getNotEncodedUrl('', 'module', 'admin', 'act', 'dispHomepageAdminSetup', 'site_srl', $this->get('site_srl')));
			}


            return $output;
        }

        function insertHomepage($title, $domain) {
            $guard = VirtualSite::lockNames();
            if(!$guard->toBool()) return $guard;
            $db = DB::getInstance();
            $db->begin();
            $this->created_site = 0;
            $r = $this->createHomepage($title,$domain);
            if(!$r->toBool()) {
                $db->rollback();
                VirtualSite::clearCache();
                if($this->created_site) {
                    require_once _XE_PATH_.'modules/module/VirtualSiteManager.php';
                    $partial = VirtualSiteManager::detail($this->created_site);
                    if($partial && in_array($partial->owner,array('ordinary','homepage'),true))
                        VirtualSiteManager::remove($partial->site_srl,$partial->owner,$partial->revision);
                }
                return $r;
            }
            $db->commit();
            VirtualSite::clearCache();
            return $r;
        }

        private function createHomepage($title, $domain) {
            $info = new stdClass();
            $lang_args = new stdClass();
            $layout = new stdClass();
            $menu_args = new stdClass();
            $layout_module_args = new stdClass();
            $args = new stdClass();
            $site_args = new stdClass();
            $oModuleController = &getController('module');
            $oModuleAdminController = &getAdminController('module');
            $oModuleModel = &getModel('module');
            $oHomepageModel = &getModel('homepage');
            $oLayoutModel = &getModel('layout');
            $oLayoutController = &getAdminController('layout');
            $oMemberAdminController = &getAdminController('member');
            $oAddonController = &getAdminController('addon');
            $oEditorController = &getAdminController('editor');
            $oMenuAdminController = &getAdminController('menu');

            $info->module = new stdClass();
            $info->title = $title;
            $info->domain = $domain;

			// 언어 코드 추출

			$defined_lang = array();
            $supported_lang = Context::loadLangSupported();
			$now_lang_prefix = Context::getLangType();

			foreach($supported_lang as $lang_prefix => $lang_text)
			{
				Context::setLangType($lang_prefix);
				Context::loadLang(_XE_PATH_.'modules/homepage/lang/');
				$default_menus = Context::getLang('default_menus');

				if(empty($default_menus)) continue;

				foreach($default_menus as $key => $val) 
				{
					if(!isset($defined_lang[$lang_prefix])) $defined_lang[$lang_prefix] = new stdClass();
                    $defined_lang[$lang_prefix]->{$key} = $val;
				}
			}
			$default_menus = null;
			Context::setlangtype($now_lang_prefix);


            // virtual site 생성하고 site_srl을 보관
            $output = $oModuleController->insertSite($domain, 0);
            if(!$output->toBool()) return $output;
            $info->site_srl = $output->get('site_srl');
            $this->created_site = $info->site_srl;

            // 언어 코드 등록 (홈, 공지사항, 등업신청, 자유게시판, 전체 글 보기, 한줄이야기, 카페앨범, 메뉴등)
            foreach($defined_lang as $lang_code => $v) {
                foreach($v as $key => $val) {
                    $lang_args = new stdClass();
                    $lang_args->site_srl = $info->site_srl;
                    $lang_args->name = $key;
                    $lang_args->lang_code = $lang_code;
                    $lang_args->value = $val;
                    $output = executeQuery('module.insertLang', $lang_args);
                }
            }
            $oModuleAdminController->makeCacheDefinedLangCode($info->site_srl);

            $homepage_config = $oHomepageModel->getConfig(0);
            if(!$homepage_config->default_layout) $homepage_config->default_layout = 'xe_cafe_site';

            // 레이아웃 생성
            $info->layout_srl = $this->makeLayout($info->site_srl, $title,$homepage_config->default_layout);
            $info->mlayout_srl = $this->makeLayout($info->site_srl, $title,$homepage_config->default_mlayout,'M');

            if($info->layout_srl instanceof BaseObject) return $info->layout_srl;
            if($info->mlayout_srl instanceof BaseObject) return $info->mlayout_srl;

            // 기본 게시판+페이지 생성
            $info->module->home_srl = getNextSequence();
            $info->module->home_mid = $this->makePage($info->site_srl, $info->module->home_srl, 'home', '$user_lang->home', $info->layout_srl, $this->getHomeContent(),$info->mlayout_srl);
            $info->module->notice_mid = $this->makeBoard($info->site_srl, 'notice', '$user_lang->notice', $info->layout_srl,$info->mlayout_srl);
            $info->module->freeboard_mid = $this->makeBoard($info->site_srl, 'freeboard', '$user_lang->freeboard', $info->layout_srl,$info->mlayout_srl);

            foreach(array($info->module->home_mid,$info->module->notice_mid,$info->module->freeboard_mid) as $mid) if($mid instanceof BaseObject) return $mid;
            // 메뉴 생성
            $info->menu_srl = $this->makeMenu($info->site_srl, $title, 'Main Menu');

            if($info->menu_srl instanceof BaseObject) return $info->menu_srl;

            // menu 설정
            $output = $this->insertMenuItem($info->menu_srl, 0, $info->module->home_mid, '$user_lang->home');
            if($output instanceof BaseObject) return $output;
            $output = $this->insertMenuItem($info->menu_srl, 0, $info->module->notice_mid, '$user_lang->notice');
            if($output instanceof BaseObject) return $output;
            $output = $this->insertMenuItem($info->menu_srl, 0, $info->module->freeboard_mid, '$user_lang->freeboard');
            if($output instanceof BaseObject) return $output;

            // layout의 설정
            $layout_args = $oLayoutModel->getLayout($info->layout_srl);
            $layout->colorset = 'white';

            // vid 형식일 경우
            $layout->index_url = VirtualSite::publicUrl(VirtualSite::lookup($info->site_srl));
            $layout->main_menu = $info->menu_srl;

            $layout_args->extra_vars = serialize($layout);
            $oLayoutController->updateLayout($layout_args);

            //모바일 레이아웃
			if($info->mlayout_srl) 
			{
           	 // layout의 설정
            	$layout_args = $oLayoutModel->getLayout($info->mlayout_srl);

            	// vid 형식일 경우
                $layout->index_url = VirtualSite::publicUrl(VirtualSite::lookup($info->site_srl));
            	$layout->main_menu = $info->menu_srl;

            	$layout_args->extra_vars = serialize($layout);
            	$oLayoutController->updateLayout($layout_args);


			}

            // 홈페이지 등록
            $args->site_srl = $info->site_srl;
            $args->title = $info->title;
            $args->layout_srl = $info->layout_srl;
            $args->mlayout_srl = $info->mlayout_srl;
            $args->first_menu_srl = $info->menu_srl;
            $args->list_order = $info->site_srl * -1;
			// for mobile skin - 12.05.31
			$args->second_menu_srl = $info->second_menu_srl?$info->second_menu_srl:0;
            $output = executeQuery('homepage.insertHomepage', $args);
            if(!$output->toBool()) return $output;

            // site의 index_module_srl 을 변경
            $site_args->site_srl = $info->site_srl;
            $site_args->index_module_srl = $info->module->home_srl;
            $site_args->domain = $domain;
            $output = $oModuleController->updateSite($site_args);
            if(!$output->toBool()) return $output;

            // 기본그룹 추가
            $args = new stdClass();
            $args->title = '$user_lang->default_group1';
            $args->is_default = 'Y';
            $args->is_admin = 'N';
            $args->site_srl = $info->site_srl;
            $output = $oMemberAdminController->insertGroup($args);
            if(!$output->toBool()) return $output;

            $args = new stdClass();
            $args->title = '$user_lang->default_group2';
            $args->is_default = 'N';
            $args->is_admin = 'N';
            $args->site_srl = $info->site_srl;
            $output = $oMemberAdminController->insertGroup($args);
            if(!$output->toBool()) return $output;

            $args = new stdClass();
            $args->title = '$user_lang->default_group3';
            $args->is_default = 'N';
            $args->is_admin = 'N';
            $args->site_srl = $info->site_srl;
            $output = $oMemberAdminController->insertGroup($args);
            if(!$output->toBool()) return $output;

            // 기본 애드온 On
            foreach(array('autolink', 'counter', 'member_communication', 'member_extra_info', 'referer', 'resize_image') as $addon)
            {
                if(!is_dir(_XE_PATH_.'addons/'.$addon)) continue;
                $oAddonController->doInsert($addon, $info->site_srl);
                $oAddonController->doActivate($addon, $info->site_srl);
            }
            $oAddonController->makeCacheFile($info->site_srl);

            // 기본 에디터 컴포넌트 On
            foreach(array('colorpicker_text', 'colorpicker_bg', 'emoticon', 'url_link', 'image_link', 'multimedia_link', 'quotation', 'table_maker', 'poll_maker', 'image_gallery') as $component)
            {
                if(is_dir(_XE_PATH_.'modules/editor/components/'.$component))
                    $oEditorController->insertComponent($component, true, $info->site_srl);
            }

            // 메뉴 XML 파일 생성
            $oMenuAdminController->makeXmlFile($info->menu_srl, $info->site_srl);

			//설정 저장
			$oModuleController = &getController('module');
			$args = new stdClass();
			$args->default_layout = $homepage_config->default_layout;
			$args->default_mlayout = $homepage_config->default_mlayout;
			$args->enable_change_layout = $homepage_config->enable_change_layout;

			$args->use_mobile = $homepage_config->use_mobile;
			$args->mskin = $homepage_config->mskin;
			$args->mlayout_srl = $homepage_config->mlayout_srl;
			$args->allow_service = $homepage_config->allow_service;

			$site_srl = $info->site_srl;
			$oModuleController->insertModulePartConfig('homepage', $site_srl, $args);

            $this->add('site_srl', $info->site_srl);
            $this->add('url', VirtualSite::publicUrl(VirtualSite::lookup($info->site_srl)));
            $output = new BaseObject();
            $output->add('site_srl', $info->site_srl);
            return $output;
        }

        function makeBoard($site_srl, $mid, $browser_title, $layout_srl,$mlayout_srl=0) {
            $args = new stdClass();
            $args->site_srl = $site_srl;
            $args->module_srl = getNextSequence();
            $args->module = 'board';
            $args->mid = $mid;
            $args->browser_title = $browser_title;
            $args->is_default = 'N';
            $args->layout_srl = $layout_srl;
            $args->mlayout_srl = $mlayout_srl;
            $args->skin = 'default';

            $oModuleController = &getController('module');
            $output = $oModuleController->insertModule($args);

			$idx=0;
			while(!$output->toBool() && $output->message === 'msg_module_name_exists' && $idx < 100) {
				$idx++;
				$args->mid = $mid.'_'.$idx;
				$output = $oModuleController->insertModule($args);
			}

            return $output->toBool() ? $args->mid : $output;
        }

        function makePage($site_srl, $module_srl, $mid, $browser_title, $layout_srl, $content,$mlayout_srl=0) {
            $args = new stdClass();
            $args->site_srl = $site_srl;
            $args->module_srl= $module_srl;
            $args->module = 'page';
            $args->mid = $mid;
            $args->browser_title = $browser_title;
            $args->is_default = 'N';
            $args->layout_srl = $layout_srl;
            $args->mlayout_srl = $mlayout_srl;
            $args->content = $content;
			$args->page_type = 'WIDGET';

            $oModuleController = &getController('module');
            $output = $oModuleController->insertModule($args);

			$idx=0;
			while(!$output->toBool() && $output->message === 'msg_module_name_exists' && $idx < 100) {
				$idx++;
				$args->mid = $mid.'_'.$idx;
				$output = $oModuleController->insertModule($args);
			}

            return $output->toBool() ? $args->mid : $output;
        }

        function makeMenu($site_srl, $title, $menu_title) {
            $args = new stdClass();
            $args->site_srl = $site_srl;
            $args->title = $title.' - '.$menu_title;
            $args->menu_srl = getNextSequence();
            $args->listorder = $args->menu_srl * -1;

            $output = executeQuery('menu.insertMenu', $args);
            if(!$output->toBool()) return $output;

            return $args->menu_srl;
        }

        function makeLayout($site_srl, $title, $layout,$layout_type = 'P') {
            $args = new stdClass();
			if(!$layout) return false;
            $args->site_srl = $site_srl;
            $args->layout_srl = getNextSequence();
            $args->layout = $layout;
            $args->title = $title;
			$args->layout_type = $layout_type;

            $oLayoutAdminController = &getAdminController('layout');
            $output = $oLayoutAdminController->insertLayout($args);
            if(!$output->toBool()) return $output;
            return $args->layout_srl;
        }

        function insertMenuItem($menu_srl, $parent_srl, $mid, $name) {
            $args = new stdClass();
            // 변수를 다시 정리 (form문의 column과 DB column이 달라서)
            $args->menu_srl = $menu_srl;
            $args->menu_item_srl = getNextSequence();
            $args->parent_srl = $parent_srl;
            $args->name = $name;
            $args->url = $mid;
            $args->open_window = 'N';
            $args->expand = 'N';
            $args->normal_btn = null;
            $args->hover_btn = null;
            $args->active_btn = null;
            $args->group_srls = null;
            $args->listorder = $args->menu_item_srl*-1;
            $output = executeQuery('menu.insertMenuItem', $args);
            return $output->toBool() ? $args->menu_item_srl : $output;
        }

        function getHomeContent() {
            return
                '<img class="zbxe_widget_output" widget="content" skin="default" colorset="layout" content_type="document" list_type="normal" tab_type="none" option_view="title,regdate,nickname" show_browser_title="Y" show_comment_count="Y" show_trackback_count="Y" show_category="Y" show_icon="Y" order_target="list_order" order_type="desc" thumbnail_type="crop" page_count="2" duration_new="24" widgetstyle="simple" list_count="7" ws_colorset="layout" ws_title="$user_lang->view_total" ws_more_url="" ws_more_text="" style="float:left;width:100%"/>'.
                '<img class="zbxe_widget_output" widget="content" skin="default" colorset="layout" content_type="comment" list_type="normal" tab_type="none" option_view="title,regdate,nickname" show_browser_title="Y" show_comment_count="Y" show_trackback_count="Y" show_category="Y" show_icon="Y" order_target="list_order" order_type="desc" thumbnail_type="crop" page_count="2" duration_new="24" widgetstyle="simple" list_count="7" ws_colorset="layout" ws_title="$user_lang->view_comment" ws_more_url="" ws_more_text="" style="float:left;width:100%" />'.
                '<img class="zbxe_widget_output" widget="content" skin="default" colorset="layout" content_type="image" list_type="gallery" tab_type="none" option_view="title,regdate,nickname,thumbnail" show_browser_title="Y" show_comment_count="Y" show_trackback_count="Y" show_category="Y" show_icon="Y" order_target="list_order" order_type="desc" thumbnail_type="crop" thumbnail_width="100" thumbnail_height="75" list_count="10" page_count="1" cols_list_count="5" duration_new="24" content_cut_size="20" widgetstyle="simple" ws_colorset="layout" ws_title="$user_lang->cafe_album" ws_more_url="" ws_more_text="" style="float:left;width:100%"/>'.
                '';
        }

        function procHomepageAdminUpdateHomepage() {
            if(!VirtualSite::administrator(true)) return new BaseObject(-1,'msg_not_permitted');
            $oHomepageModel = &getModel('homepage');
            $oModuleController = &getController('module');

            // 카페이름, 접속방법, 카페관리자 지정
            $args = Context::gets('site_srl','title','homepage_admin','layout_srl');
            if(!$args->site_srl) return new BaseObject(-1,'msg_invalid_request');

            if(Context::get('access_type')=='domain') $args->domain = Context::get('domain');
            else $args->domain = Context::get('vid');
            if(!$args->domain) return new BaseObject(-1,'msg_invalid_request');

            $homepage_info = $oHomepageModel->getHomepageInfo($args->site_srl);
			if(!$homepage_info || !$homepage_info->site_srl) return new BaseObject(-1,'msg_invalid_request');
            unset($args->layout_srl);
            $db = DB::getInstance();
            $db->begin();

            // 관리자 지정
            $admin_list = explode(',',$args->homepage_admin);
            $output = $oModuleController->insertSiteAdmin($args->site_srl, $admin_list);
            if(!$output->toBool()) { $db->rollback(); return $output; }

            // 카페이름 변경
            $output = executeQuery('homepage.updateHomepage', $args);
			if(!$output->toBool()) { $db->rollback(); return $output; }

            // 도메인 변경
            $output = $oModuleController->updateSite($args);
            if(!$output->toBool()) { $db->rollback(); return $output; }

            // 기본 레이아웃, 레이아웃 변경, 허용 서비스 변경
            $r = $this->procHomepageAdminInsertConfig();
            if($r && !$r->toBool()) { $db->rollback(); return $r; }
            $db->commit();
            VirtualSite::clearCache();

			// 도메인 변경된 경우 캐시파일 재생성
			if($homepage_info->domain != $args->domain && $homepage_info->first_menu_srl) {
				$oMenuAdminController = &getAdminController('menu');
				$oMenuAdminController->makeXmlFile($homepage_info->first_menu_srl);
			}

			$this->setMessage('success_updated');
        }

        function procHomepageAdminDeleteHomepage() {
            if(!VirtualSite::administrator(true)) return new BaseObject(-1,'msg_invalid_request');
            require_once _XE_PATH_.'modules/module/VirtualSiteManager.php';
            $site = VirtualSiteManager::detail(Context::get('site_srl'));
            if(!$site || $site->owner !== 'homepage') return new BaseObject(-1,'msg_invalid_request');
            $r = VirtualSiteManager::remove($site->site_srl,'homepage',Context::get('revision'));
            if(!$r->toBool()) return $r;
            FileHandler::removeFile(_XE_PATH_.'files/attach/cafe_banner/'.(int)$site->site_srl.'.jpg');
            $this->setMessage('success_deleted');
            return $r;
        }

        /**
         * @brief 다른 가상 사이트에서 모듈을 이동
         **/
        function procHomepageAdminImportModule() {
            return $this->transferModule(true);
        }

        function procHomepageAdminExportModule() {
            return $this->transferModule(false);
        }

        private function transferModule($import) {
            if(!VirtualSite::administrator(true)) return new BaseObject(-1, 'msg_not_permitted');
            $guard = VirtualSite::lockNames();
            if(!$guard->toBool()) return $guard;
            $id = Context::get($import ? 'import_module_srl' : 'export_module_srl');
            $site = Context::get('site_srl');
            if(!VirtualSite::validNumber($site) || !$site || !VirtualSite::validNumber($id) || !$id)
                return new BaseObject(-1, 'msg_invalid_request');
            $db = DB::getInstance();
            $db->begin();
            $r = executeQuery('module.lockSiteNames');
            if(!$r->toBool()) { $db->rollback(); return $r; }
            $cafe = getModel('homepage')->getHomepageInfo($site);
            $module = getModel('module')->getModuleInfoByModuleSrl($id);
            $menu = $cafe ? getAdminModel('menu')->getMenu($cafe->first_menu_srl) : null;
            $source = $module ? VirtualSite::lookup($module->site_srl) : null;
            $expected = Context::get('source_site_srl');
            if(!$cafe || !$menu || $menu->site_srl != $site || !$source || !$this->isTransferableService($module->module)
                || $source->index_module_srl == $id || ($import ? $source->site_srl == $site : $source->site_srl != $site)
                || ($import && $expected !== null && $expected !== '' && (!VirtualSite::validNumber($expected) || $expected != $source->site_srl))) {
                $db->rollback();
                return new BaseObject(-1,'msg_invalid_request');
            }

            $items = executeQueryArray('homepage.getModuleMenuItemsInSite',(object)array('site_srl'=>$source->site_srl,'mid'=>$module->mid));
            if(!$items->toBool()) { $db->rollback(); return $items; }
            $oldItems = (array)$items->data;
            foreach($oldItems as $item) {
                $children = executeQuery('menu.getChildMenuCount',$item);
                if(!$children->toBool() || $children->data->count) {
                    $db->rollback();
                    return new BaseObject(-1,'msg_cannot_delete_for_child');
                }
            }
            $newItem = $import ? $this->insertMenuItem($menu->menu_srl,0,$module->mid,$module->browser_title) : 0;
            if($newItem instanceof BaseObject) { $db->rollback(); return $newItem; }
            $removed = array();
            foreach($oldItems as $item) {
                $r = executeQuery('menu.deleteMenuItem',$item);
                if(!$r->toBool()) break;
                $removed[] = $item;
            }
            if($r->toBool()) $r = getController('module')->updateModuleSite($id,$import ? $site : 0,$import ? $cafe->layout_srl : 0);
            if(!$r->toBool()) {
                // Undo menu changes before rollback so this also works on MyISAM installations.
                if($newItem) executeQuery('menu.deleteMenuItem',(object)array('menu_item_srl'=>$newItem));
                foreach($removed as $item) executeQuery('menu.insertMenuItem',$item);
                $db->rollback();
                VirtualSite::clearCache();
                return $r;
            }
            $db->commit();
            $updatedMenus = $newItem ? array($menu->menu_srl=>true) : array();
            foreach($oldItems as $item) $updatedMenus[$item->menu_srl] = true;
            foreach(array_keys($updatedMenus) as $menu_srl) getAdminController('menu')->makeXmlFile($menu_srl);
            $this->setRedirectUrl(getNotEncodedUrl('','module','admin','act','dispHomepageAdminSetup','site_srl',$site));
            $this->setMessage('success_updated');
            return $r;
        }

    }

?>
