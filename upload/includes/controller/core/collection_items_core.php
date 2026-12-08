<?php

$response['success'] = true;
User::getInstance()->hasPermissionAjax('collection_moderation');
$collection_id = (int)$_POST['collection_id'];
$collection = $collection_id ? Collection::getInstance()->getOne([
    'collection_id'         => $collection_id,
    'hide_empty_collection' => 'no'
]) : false;
if (!$collection) {
    e(lang('collection_not_exist'));
    $response['success'] = false;
}
$type = $collection['type'];
if ($type != 'videos') {
    e(lang('unknown_type'));
    $response['success'] = false;
}
if ($response['success']) {
    User::getInstance()->hasPermissionAjax('view_' . $type);
    $object = Video::getInstance() ;
    $id_field = 'videoid';
    $action = $_POST['action'] ?? 'search';
    if ($action == 'add') {
        $added = [];
        foreach (array_unique($_POST['ids']) as $id) {
            $id = (int)$id;
            if (!$object->getOne([$id_field => $id])) {
                e(lang('obj_not_exists', lang($type)));
                continue;
            }
            if (Collection::getInstance()->collectionHasItem($collection_id, $id, $type) ||
                Collection::getInstance()->addCollectionItem($id, $collection_id, $type)) {
                $added[] = $id;
            }
        }
    } elseif ($action == 'search') {
        $page = max(1, (int)($_POST['page'] ?? 1));
        $limit = max(1, $object->getSearchLimit());
        $params = ['search' => trim($_POST['query'] ?? '')];
        $params['limit'] = create_query_limit($page, $limit);
        $results = $object->getAll($params);
        $existing = array_column(Collection::getInstance()->getItems(['collection_id' => $collection_id]) ?: [], $id_field);
        $ids_to_check_progress = [];
        foreach ($results as $key => $video) {
            $results[$key]['exists'] = in_array($video[$id_field], $existing);
            if (in_array($video['status'], ['Processing', 'Waiting'])) {
                $ids_to_check_progress[] = $video['videoid'];
            }
        }
        unset($params['limit']);
        $params['count'] = true;
        $total = $object->getAll($params);
        $total_pages = (int)count_pages($total, $limit);
        pages::getInstance()->paginate($total_pages, $page, 'javascript:void(0);', 'data-page="#page#"');
        $existing = array_column(Collection::getInstance()->getItems(['collection_id' => $collection_id]) ?: [], $id_field);
        assign('items', $results);
        assign('ids_to_check_progress', $ids_to_check_progress);
        $response['ids_to_check_progress']=$ids_to_check_progress;
        $response['template'] = getTemplate('blocks/collection_items_results.html');
    }
}
echo json_encode([
    'success'               => $response['success'],
    'html'                  => $response['template'] ?? '',
    'added'                 => $added ?? [],
    'msg'                   => getTemplateMsg(),
    'page'                  => $page ?? 0,
    'pages'                 => $total_pages ?? 0,
    'ids_to_check_progress' => $response['ids_to_check_progress'] ?? []
]);
exit();
