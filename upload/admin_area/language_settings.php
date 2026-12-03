<?php
const THIS_PAGE = 'language_setting';

require_once dirname(__FILE__, 2) . '/includes/admin_config.php';

$permission = 'basic_settings';
if( !Update::IsCurrentDBVersionIsHigherOrEqualTo('5.5.1', '275') ){
    $permission = 'web_config_access';
}
User::getInstance()->hasPermissionOrRedirect($permission,true);
pages::getInstance()->page_redir();

if (isset($_POST['activate_language']) || isset($_POST['deactivate_language'])) {
    $id = filter_var($_POST['activate_language'] ?? $_POST['deactivate_language'], FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
    if (!$id || !Language::getLangById($id)) {
        e(lang('language_does_not_exist'));
    } else {
        $active = isset($_POST['activate_language']) ? 'yes' : 'no';
        if (Clipbucket_db::getInstance()->update(tbl('languages'), ['language_active'], [$active], 'language_id = ' . $id)) {
            CacheRedis::flushAll();
            Language::getInstance()->init();
            e(lang('lang_updated'), 'm');
        }
    }
}

/* Generating breadcrumb */
global $breadcrumb;
$breadcrumb[0] = ['title' => lang('configurations'), 'url' => ''];
$breadcrumb[1] = ['title' => lang('languages_settings'), 'url' => DirPath::getUrl('admin_area') . 'language_settings.php'];

$ll = Language::getInstance()->get_langs(false, true);
foreach ($ll as &$language) {
    $language['pourcentage_traduction'] = $language['nb_trads'] * 100 / $language['nb_codes'];
    if ($language['language_code'] == 'en' && $language['pourcentage_traduction'] < 100) {
        e(lang('error_missing_translation_please_use_tool', DirPath::getUrl('admin_area') . 'admin_tool.php?code_tool=install_missing_translation'),'w',false);
    }
}

$restorable_langs = get_restorable_languages($ll);
assign('restore_lang_options', $restorable_langs);
//Get List Of Languages
assign('language_list', $ll);
Assign('msg', $msg);

if (!empty($_GET['edit_language']) && Language::getInstance()->getLangById($_GET['edit_language'])) {
    assign('edit_lang', 'yes');
    $detail = Language::getInstance()->getLangById($_GET['edit_language']);
    assign('lang_details', $detail);
    $breadcrumb[2] = ['title' => 'Editing : ' . display_clean($detail['language_name']), 'url' => DirPath::getUrl('admin_area') . 'language_settings.php?edit_language=' . display_clean($_GET['edit_language'])];
    $edit_id = mysql_clean($_GET['edit_language']);
    $limit = config('admin_pages');

    $current_page = $_GET['page'];
    $current_page = is_numeric($current_page) && $current_page > 0 ? $current_page : 1;

    $curr_limit = ($current_page - 1) * $limit . ',' . $limit;

    if (!empty($_GET['search'])) {
        $extra_param = " ( translation LIKE '%" . mysql_clean($_GET['search']) . "%' OR language_key LIKE '%" . mysql_clean($_GET['search']) . "%')";
    }

    $lang_phrases = Language::getInstance()->getAllTranslations($edit_id, 'LK.id_language_key, LT.language_id, language_key, translation', $curr_limit, $extra_param);
    $total_phrases = Language::getInstance()->countTranslations($edit_id, $extra_param);

    assign('lang_phrases', $lang_phrases);

    //Collecting Data for Pagination
    $total_pages = $total_phrases / $limit;
    $total_pages = round($total_pages + 0.49, 0);
    //Pagination
    pages::getInstance()->paginate($total_pages, $current_page);
}

$min_suffixe = System::isInDev() ? '' : '.min';
ClipBucket::getInstance()->addAdminJS(['pages/language_settings/language_settings'.$min_suffixe.'.js' => 'admin']);

assign('client_id', Clipbucket::getInstance()->configs['clientid']);
assign('secret_Id', Clipbucket::getInstance()->configs['secretId']);
subtitle(lang('languages_settings'));
template_files('language_settings.html');
display_it();
