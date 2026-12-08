<?php
const THIS_PAGE = 'channels';
require 'includes/config.inc.php';

User::getInstance()->hasPermissionOrRedirect('view_channels');
pages::getInstance()->page_redir();


if( !isSectionEnabled('channels') ){
    redirect_to(DirPath::getUrl('root'));
}
$params_featured = [
    'featured'       => 'yes',
    'channel_enable' => 'yes',
    'limit'          => 5
];
assign('featured_users', User::getInstance()->getAll($params_featured));
$params = [];
$category_id = config('enable_user_category') == 'yes' ? ($_GET['cat'] ?? null) : null;
if (Update::IsCurrentDBVersionIsHigherOrEqualTo('5.5.1', '299')) {
    $sort_list = User::getInstance()->getSortList();
    $sort_id = Category::resolveSortId('user', $sort_list, $category_id, $_GET['sort'] ?? null);
    $params = User::getInstance()->getFilterParams($sort_list[$sort_id] ?? '', []);

    assign('sort_list', display_sort_lang_array($sort_list));
    assign('sort_link', $sort_id);
    assign('default_sort', SortType::getDefaultByType('channels'));
}
$time_list = time_links();
$time = $_GET['time'] ?? '';
if (is_string($time) && isset($time_list[$time])) {
    $params = User::getInstance()->getFilterParams($time, $params);
}

if (is_numeric($category_id)) {
    $params['category'] = (int)$category_id;
}

$params['channel_enable'] = true;
$params['not_userid'] =  userquery::getInstance()->get_anonymous_user();
$params['count'] = true;
$params['ban_status'] = 'no';
$count = User::getInstance()->getAll($params);

unset($params['count']);
$page = $_GET['page'] ?? 0;
$params['limit'] = create_query_limit($page, config('channels_list_per_page'));
$users = User::getInstance()->getAll($params);

$total_pages = count_pages($count, config('channels_list_per_page'));
//Pagination
$extra_params = null;
$tag = '<li><a #params#>#page#</a><li>';
pages::getInstance()->paginate($total_pages, $page, null, $extra_params, $tag);
subtitle(lang('channels'));
assign('users', $users);

assign('time_list', $time_list);

template_files('channels.html');
display_it();
